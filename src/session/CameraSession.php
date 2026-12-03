<?php

/**
 *  ____                           _   _  ___
 * |  _ \ _ __ ___  ___  ___ _ __ | |_| |/ (_)_ __ ___
 * | |_) | '__/ _ \/ __|/ _ \ '_ \| __| ' /| | '_ ` _ \
 * |  __/| | |  __/\__ \  __/ | | | |_| . \| | | | | | |
 * |_|   |_|  \___||___/\___|_| |_|\__|_|\_\_|_| |_| |_|
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * @author       PresentKim (debe3721@gmail.com)
 * @link         https://github.com/PresentKim
 * @license      https://www.gnu.org/licenses/lgpl-3.0 LGPL-3.0 License
 *
 *   (\ /)
 *  ( . .) ♥
 *  c(")(")
 *
 * @noinspection PhpUnused
 */

declare(strict_types=1);

namespace kim\present\cameraapi\session;

use kim\present\cameraapi\camera\preset\CameraPresetRegistry;
use kim\present\cameraapi\command\AimAssist;
use kim\present\cameraapi\command\CameraAttach;
use kim\present\cameraapi\command\CameraClear;
use kim\present\cameraapi\command\CameraCommand;
use kim\present\cameraapi\command\CameraFov;
use kim\present\cameraapi\command\InstructionPackets;
use kim\present\cameraapi\command\SetControlScheme;
use kim\present\cameraapi\command\SetHud;
use kim\present\cameraapi\event\CameraTimelineStopEvent;
use kim\present\cameraapi\timeline\CameraTimeline;
use kim\present\cameraapi\type\ControlScheme;
use kim\present\cameraapi\type\FogLayer;
use kim\present\cameraapi\type\HudElement;
use kim\present\cameraapi\type\ProtocolConverter;
use pocketmine\network\mcpe\protocol\CameraAimAssistPacket;
use pocketmine\network\mcpe\protocol\CameraInstructionPacket;
use pocketmine\network\mcpe\protocol\ClientboundControlSchemeSetPacket;
use pocketmine\network\mcpe\protocol\ClientboundPacket;
use pocketmine\network\mcpe\protocol\PlayerFogPacket;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistActionType;
use pocketmine\network\mcpe\protocol\types\camera\CameraFovInstruction;
use pocketmine\network\mcpe\protocol\types\camera\CameraSetInstruction;
use pocketmine\network\mcpe\protocol\types\camera\CameraTargetInstruction;
use pocketmine\player\Player;
use pocketmine\scheduler\Task;
use pocketmine\scheduler\TaskHandler;

/**
 * The camera state and the way to change it for a single player.
 *
 * Everything is sent through {@see self::apply()} with {@see CameraCommand}s. The session remembers what was sent, so
 * it can be queried ({@see self::getCameraPreset()} and the other getters), sent again ({@see self::reapply()}) and
 * undone ({@see self::reset()}).
 *
 * Get a session with {@see \kim\present\cameraapi\Camera::of()}.
 */
final class CameraSession{

    /** @var list<TaskHandler<covariant Task>> */
    private array $activeTasks = [];
    /** @var \WeakReference<Player> */
    private \WeakReference $playerRef;
    private ?string $waitingSignal = null;
    /** @var array<string, true> Signals emitted while the timeline was not waiting for them */
    private array $latchedSignals = [];
    /** Whether the last step of the running timeline is running, see {@see isTimelineFinishing()} */
    private bool $timelineFinishing = false;
    /**
     * Remaining timeline steps as [delay seconds, action]. The action is a closure taking this session, or the
     * internal marker of a signal wait; its exact shape is owned by {@see CameraTimeline}.
     *
     * @var array<int, array{float, (\Closure(CameraSession) : mixed)|string}>
     */
    private array $pausedTimelineQueue = [];
    private ?CameraTimeline $pausedTimeline = null;
    /** @var list<FogLayer> */
    private array $fogStack = [];
    private ?bool $clientAimAssistAllowed = null;

    // Client state as last sent through this session (see reapply())
    private ?CameraSetInstruction $currentSet = null;

    /** Incremented whenever the running timeline is cancelled, so steps of a cancelled run can tell they are stale. */
    private int $timelineGeneration = 0;
    /** Incremented by every {@see stop()} call. */
    private int $stopCount = 0;
    private ?CameraFovInstruction $currentFov = null;
    private ?CameraTargetInstruction $currentTarget = null;
    private ?int $attachedEntityId = null;
    private ?string $hudName = null;
    /** @var list<HudElement>|null */
    private ?array $hudElements = null;
    private ?ClientboundControlSchemeSetPacket $currentControlScheme = null;
    private ?CameraAimAssistPacket $currentAimAssist = null;

    /**
     * @param Player $player The player associated with this session.
     *
     * @internal Sessions are created by {@see CameraSessionManager}; use {@see \kim\present\cameraapi\Camera::of()}.
     */
    public function __construct(Player $player){
        $this->playerRef = \WeakReference::create($player);
    }

    /**
     * Retrieves the player object if they are still online.
     *
     * @return Player|null The player instance or null if offline.
     */
    public function getPlayer() : ?Player{
        return $this->playerRef->get();
    }

    /**
     * Applies commands to this session's player, in the given order. This is the only way to send camera, HUD, aim
     * assist and control scheme changes.
     *
     * A command is a value object that can be applied to any number of sessions. Commands do nothing when the player
     * is offline.
     *
     * Example: `$session->apply(CameraFade::create()->in(1.0), CameraShake::start(0.3, 1.0))`
     *
     * @param CameraCommand ...$commands The commands to apply.
     *
     * @return self
     *
     * @throws \InvalidArgumentException If a command refers to a registry entry that is not registered. The commands
     *                                   before it have been applied.
     */
    public function apply(CameraCommand ...$commands) : self{
        foreach($commands as $command){
            $command->applyTo($this);
        }
        return $this;
    }

    /**
     * Returns the fog stack last sent to the client through {@see \kim\present\cameraapi\command\CameraFog}, the
     * bottom layer first.
     *
     * @return list<FogLayer>
     */
    public function getFogStack() : array{
        return $this->fogStack;
    }

    /**
     * @param list<FogLayer> $fogStack
     *
     * @internal Called by {@see \kim\present\cameraapi\command\CameraFog}.
     */
    public function setFogStack(array $fogStack) : void{
        $this->fogStack = $fogStack;
    }

    /**
     * Whether the client allows aim assist, as last reported by the client; null if it has not reported yet.
     */
    public function isClientAimAssistAllowed() : ?bool{
        return $this->clientAimAssistAllowed;
    }

    /**
     * @internal Called when the client reports a change of its aim assist setting.
     */
    public function setClientAimAssistAllowed(bool $allowed) : void{
        $this->clientAimAssistAllowed = $allowed;
    }

    /**
     * Clears all camera instructions and resets to the default view.
     *
     * Shorthand for applying {@see CameraClear}.
     *
     * @return self
     */
    public function clear() : self{
        return $this->apply(CameraClear::create());
    }

    /**
     * Stops all timeline tasks and restores the client's camera, FOV, aim assist, fog, HUD and control scheme to
     * their defaults.
     *
     * Only state that was changed through this session is restored: no clear packet is sent if no camera preset,
     * FOV or target is active, no detach packet if the camera was never attached, no HUD packets if the HUD was
     * never changed and no control scheme packet if the control scheme was never changed. The control scheme returns
     * to {@see ControlScheme::LOCKED_PLAYER_RELATIVE_STRAFE}, the default of the client.
     *
     * Used when the plugin is disabled, so players are not left with a frozen camera, leftover fog layers or a
     * hidden HUD once nothing is controlling them anymore.
     *
     * @return self
     */
    public function reset() : self{
        $this->stop();
        $hadFov = $this->currentFov !== null;
        if($this->currentSet !== null || $this->currentTarget !== null || $hadFov){
            $this->clear();
        }
        if($hadFov){
            // The clear instruction does not reset the FOV on its own
            $this->apply(CameraFov::clear());
            $this->currentFov = null;
        }
        if($this->attachedEntityId !== null){
            $this->apply(CameraAttach::detach());
        }
        $this->clearAimAssist();

        if($this->currentControlScheme !== null){
            $default = ProtocolConverter::toControlScheme(ControlScheme::LOCKED_PLAYER_RELATIVE_STRAFE);
            if($this->currentControlScheme->getScheme() !== $default){
                $this->apply(SetControlScheme::of(ControlScheme::LOCKED_PLAYER_RELATIVE_STRAFE));
            }
            $this->currentControlScheme = null;
        }

        if($this->fogStack !== []){
            $this->fogStack = [];
            $this->sendPacket(PlayerFogPacket::create([]));
        }

        if($this->hudElements !== null){
            // Not looked up through HudPresetRegistry, since the built-in names cannot be changed there anyway
            $this->apply(SetHud::elements(...HudElement::cases()));
            $this->hudName = null;
            $this->hudElements = null;
        }
        return $this;
    }

    /**
     * Clears the aim assist that was activated through this session. Does nothing if none is active.
     *
     * @return self
     *
     * @internal Called by {@see \kim\present\cameraapi\aimassist\AimAssistRegistry::unregisterPreset()}; apply
     *           {@see AimAssist::clear()} instead.
     */
    public function clearAimAssist() : self{
        $current = $this->currentAimAssist;
        if($current !== null){
            $this->sendPacket(CameraAimAssistPacket::create(
                "",
                $current->getViewAngle(),
                $current->getDistance(),
                $current->getTargetMode(),
                CameraAimAssistActionType::CLEAR,
                false
            ));
        }
        return $this;
    }

    /**
     * Sends a packet to the player if they are online, and remembers the client state it changes.
     *
     * @param ClientboundPacket $pk The packet to send.
     *
     * @return self
     *
     * @internal Used by the commands; the packets are protocol types.
     */
    public function sendPacket(ClientboundPacket $pk) : self{
        $player = $this->getPlayer();
        if($player !== null && $player->isConnected()){
            $player->getNetworkSession()->sendDataPacket($pk);
            $this->track($pk);
        }
        return $this;
    }

    /**
     * Remembers the client state a packet sent through this session changes.
     */
    private function track(ClientboundPacket $pk) : void{
        if($pk instanceof ClientboundControlSchemeSetPacket){
            $this->currentControlScheme = $pk;
            return;
        }
        if($pk instanceof CameraAimAssistPacket){
            $this->currentAimAssist = $pk->getActionType() === CameraAimAssistActionType::CLEAR ? null : $pk;
            return;
        }
        if(!$pk instanceof CameraInstructionPacket){
            return;
        }

        if($pk->getClear() === true){
            $this->currentSet = null;
            $this->currentFov = null;
            $this->currentTarget = null;
        }
        if($pk->getSet() !== null){
            $this->currentSet = $pk->getSet();
        }
        $fov = $pk->getFieldOfView();
        if($fov !== null){
            $this->currentFov = $fov->getClear() ? null : $fov;
        }
        if($pk->getTarget() !== null){
            $this->currentTarget = $pk->getTarget();
        }
        if($pk->getRemoveTarget() === true){
            $this->currentTarget = null;
        }
        if($pk->getAttachToEntity() !== null){
            $this->attachedEntityId = $pk->getAttachToEntity();
        }
        if($pk->getDetachFromEntity() === true){
            $this->attachedEntityId = null;
        }
    }

    /**
     * Returns the name of the camera preset the camera is set to, or null if there is none (nothing was set yet, or
     * the camera was cleared).
     */
    public function getCameraPreset() : ?string{
        return $this->currentSet === null
            ? null
            : CameraPresetRegistry::getNameByNetworkId($this->currentSet->getPreset());
    }

    /**
     * Returns the field of view in degrees that is active on the client, or null if it was not changed.
     */
    public function getFov() : ?float{
        return $this->currentFov?->getFieldOfView();
    }

    /**
     * Returns the runtime ID of the entity the camera is targeting, or null if there is no target.
     */
    public function getTargetEntityId() : ?int{
        return $this->currentTarget?->getActorUniqueId();
    }

    /**
     * Returns the runtime ID of the entity the camera is attached to, or null if it is not attached.
     */
    public function getAttachedEntityId() : ?int{
        return $this->attachedEntityId;
    }

    /**
     * Returns the name of the HUD preset applied through {@see \kim\present\cameraapi\command\SetHud::preset()},
     * or null if the HUD was never changed or was set from a list of elements.
     */
    public function getHud() : ?string{
        return $this->hudName;
    }

    /**
     * Returns the HUD elements that are visible after the last {@see \kim\present\cameraapi\command\SetHud}, or
     * null if the HUD was never changed through this session.
     *
     * @return list<HudElement>|null
     */
    public function getVisibleHudElements() : ?array{
        return $this->hudElements;
    }

    /**
     * Returns the control scheme last set through this session, or null if none was set.
     */
    public function getControlScheme() : ?ControlScheme{
        return $this->currentControlScheme === null
            ? null
            : ProtocolConverter::fromControlScheme($this->currentControlScheme->getScheme());
    }

    /**
     * Returns the name of the aim assist preset that is active on the client, or null if there is none (nothing was
     * sent yet, or it was cleared).
     */
    public function getAimAssistPreset() : ?string{
        return $this->currentAimAssist?->getPresetId();
    }

    /**
     * @param string|null      $name     Name of the applied HUD preset, if it was applied by name.
     * @param list<HudElement> $elements The visible elements.
     *
     * @internal Called by {@see SetHud}.
     */
    public function setHud(?string $name, array $elements) : void{
        $this->hudName = $name;
        $this->hudElements = $elements;
    }

    /**
     * Sends the remembered camera, FOV, target, attachment, aim assist, HUD, control scheme and fog state to the
     * client again.
     *
     * Use it when the client may have lost that state, for example after a respawn or dimension change. Eases are
     * dropped so the restored state is applied immediately instead of animating again.
     *
     * @return self
     */
    public function reapply() : self{
        if($this->currentSet !== null){
            $set = $this->currentSet;
            $this->sendPacket(InstructionPackets::set(new CameraSetInstruction(
                $set->getPreset(),
                null,
                $set->getCameraPosition(),
                $set->getRotation(),
                $set->getFacingPosition(),
                $set->getViewOffset(),
                $set->getEntityOffset(),
                $set->getDefault(),
                $set->isIgnoringStartingValuesComponent()
            )));
        }
        if($this->currentFov !== null){
            $fov = $this->currentFov;
            $this->sendPacket(InstructionPackets::fov(
                new CameraFovInstruction($fov->getFieldOfView(), 0.0, $fov->getEaseType(), false)
            ));
        }
        if($this->currentTarget !== null){
            $this->sendPacket(InstructionPackets::target($this->currentTarget));
        }
        if($this->attachedEntityId !== null){
            $this->apply(CameraAttach::entity($this->attachedEntityId));
        }
        if($this->currentAimAssist !== null){
            $this->sendPacket($this->currentAimAssist);
        }
        if($this->hudElements !== null){
            $name = $this->hudName;
            $this->apply(SetHud::elements(...$this->hudElements));
            $this->hudName = $name;
        }
        if($this->currentControlScheme !== null){
            $this->sendPacket($this->currentControlScheme);
        }
        if($this->fogStack !== []){
            $this->sendPacket(PlayerFogPacket::create(array_map(
                static fn(FogLayer $layer) : string => $layer->getFogId(),
                $this->fogStack
            )));
        }
        return $this;
    }

    /**
     * Stops the timeline running for this session, calling {@see CameraTimelineStopEvent} when one was running.
     *
     * @return self For chaining.
     */
    public function stop() : self{
        $this->stopCount++;
        $wasPlaying = $this->isTimelinePlaying();
        $this->cancelTimelineTasks();
        if($wasPlaying){
            CameraTimeline::onSessionStopped($this);
        }
        return $this;
    }

    /**
     * Cancels the scheduled steps of the running timeline without calling {@see CameraTimelineStopEvent}.
     *
     * @return self For chaining.
     *
     * @internal Called by {@see CameraTimeline}, which calls the stop event with its own reason.
     */
    public function cancelTimelineTasks() : self{
        $this->timelineGeneration++;
        foreach($this->activeTasks as $task){
            if(!$task->isCancelled()){
                $task->cancel();
            }
        }
        $this->activeTasks = [];

        $this->waitingSignal = null;
        $this->latchedSignals = [];
        $this->timelineFinishing = false;
        $this->pausedTimelineQueue = [];
        $this->pausedTimeline = null;

        return $this;
    }

    /**
     * Returns how often {@see stop()} was called.
     *
     * @internal Used by {@see CameraTimeline} to end a run that was stopped by one of its own steps.
     */
    public function getStopCount() : int{
        return $this->stopCount;
    }

    /**
     * Returns a number that changes whenever the running timeline is cancelled.
     *
     * @internal Used by {@see CameraTimeline} to skip steps of a timeline run that was stopped or replaced.
     */
    public function getTimelineGeneration() : int{
        return $this->timelineGeneration;
    }

    /**
     * Updates the camera preset ID of the remembered `set` instruction after the preset list was re-indexed. If the
     * preset of the instruction was removed, the camera is cleared on the client ({@see self::clear()}).
     *
     * @param array<int, int|null> $idMap old preset ID => new preset ID, or null when the preset was removed
     *
     * @internal Called by {@see \kim\present\cameraapi\camera\preset\CameraPresetRegistry::unregister()}.
     */
    public function remapCameraPreset(array $idMap) : void{
        $set = $this->currentSet;
        if($set === null || !array_key_exists($set->getPreset(), $idMap)){
            return;
        }
        $newId = $idMap[$set->getPreset()];
        if($newId === null){
            // The preset is gone, so the client has to drop the camera instead of keeping a stale preset ID
            $this->currentSet = null;
            $this->clear();
            return;
        }
        $this->currentSet = new CameraSetInstruction(
            $newId,
            $set->getEase(),
            $set->getCameraPosition(),
            $set->getRotation(),
            $set->getFacingPosition(),
            $set->getViewOffset(),
            $set->getEntityOffset(),
            $set->getDefault(),
            $set->isIgnoringStartingValuesComponent()
        );
    }

    /**
     * Whether a timeline is currently running for this session, i.e. it still has scheduled steps or is paused on
     * {@see CameraTimeline::waitUntil()}.
     */
    public function isTimelinePlaying() : bool{
        if($this->waitingSignal !== null){
            return true;
        }
        foreach($this->activeTasks as $task){
            if(!$task->isCancelled()){
                return true;
            }
        }
        return false;
    }

    /**
     * Returns the name of the signal the current timeline is waiting for, or null if it is not waiting.
     */
    public function getWaitingSignal() : ?string{
        return $this->waitingSignal;
    }

    /**
     * Registers a timeline task to be managed by this session (cancelled when {@see self::stop()} is called).
     *
     * Handles of tasks that were cancelled or already ran are dropped from the list.
     *
     * @param TaskHandler<covariant Task> $task The scheduled task handle returned by the scheduler.
     *
     * @return self
     *
     * @internal Called by {@see CameraTimeline} when it schedules a step.
     */
    public function addTimelineTask(TaskHandler $task) : self{
        $this->activeTasks = array_values(array_filter(
            $this->activeTasks,
            static fn(TaskHandler $handler) : bool => !$handler->isCancelled()
        ));
        $this->activeTasks[] = $task;
        return $this;
    }

    /**
     * @param string         $signalName
     * @param array<int, array{float, (\Closure(CameraSession) : mixed)|string}> $remainingQueue
     * @param CameraTimeline $timeline
     *
     * @internal Called by {@see CameraTimeline} when a signal wait is encountered.
     */
    public function setWaitingSignal(string $signalName, array $remainingQueue, CameraTimeline $timeline) : void{
        $this->waitingSignal = $signalName;
        $this->pausedTimelineQueue = $remainingQueue;
        $this->pausedTimeline = $timeline;
    }

    /**
     * Whether the last step of the running timeline is executing right now. A timeline played by that step takes over
     * from a timeline that is ending, so it does not replace anything.
     *
     * @internal Used by {@see CameraTimeline::play()}.
     */
    public function isTimelineFinishing() : bool{
        return $this->timelineFinishing;
    }

    /**
     * @internal Called by {@see CameraTimeline} right before it runs its last step.
     */
    public function setTimelineFinishing(bool $finishing) : void{
        $this->timelineFinishing = $finishing;
    }

    /**
     * Forgets the task of a timeline that has run its last step, along with every task that is no longer active.
     * Signals that were remembered are dropped once nothing is left to run or wait.
     *
     * @param TaskHandler<covariant Task>|null $finished The task that ran the last step, if one was scheduled.
     *
     * @internal Called by {@see CameraTimeline} when a timeline ends.
     */
    public function releaseTimelineTask(?TaskHandler $finished) : void{
        $this->timelineFinishing = false;
        $this->activeTasks = array_values(array_filter(
            $this->activeTasks,
            static fn(TaskHandler $handler) : bool => $handler !== $finished && !$handler->isCancelled()
        ));
        if($this->activeTasks === [] && $this->waitingSignal === null){
            $this->latchedSignals = [];
        }
    }

    /**
     * Pauses the timeline on a signal wait it has reached. A signal that was emitted earlier is used up and the
     * timeline continues right away.
     *
     * @param string                                                             $signalName
     * @param array<int, array{float, (\Closure(CameraSession) : mixed)|string}> $remainingQueue
     * @param CameraTimeline                                                     $timeline
     *
     * @internal Called by {@see CameraTimeline} when it reaches a signal wait.
     */
    public function reachSignal(string $signalName, array $remainingQueue, CameraTimeline $timeline) : void{
        if(isset($this->latchedSignals[$signalName])){
            unset($this->latchedSignals[$signalName]);
            $timeline->playFromQueue($this, $remainingQueue);
            return;
        }
        $this->setWaitingSignal($signalName, $remainingQueue, $timeline);
    }

    /**
     * Emits a signal to this session. If the session is currently waiting for the given signal, the paused timeline
     * resumes from where it stopped.
     *
     * Otherwise the signal is remembered, so a timeline that has not reached its {@see CameraTimeline::waitUntil()}
     * yet resumes as soon as it gets there. Remembered signals are dropped when the timeline stops, is replaced or
     * ends, and when a timeline starts.
     *
     * @param string $signalName
     *
     * @return self
     */
    public function emitSignal(string $signalName) : self{
        if($this->waitingSignal !== $signalName || $this->pausedTimeline === null){
            $this->latchedSignals[$signalName] = true;
            return $this;
        }

        $this->waitingSignal = null;

        $queueToResume = $this->pausedTimelineQueue;
        $this->pausedTimelineQueue = [];

        $timeline = $this->pausedTimeline;
        $this->pausedTimeline = null;

        $timeline->playFromQueue($this, $queueToResume);
        return $this;
    }
}
