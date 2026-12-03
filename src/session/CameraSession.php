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
use kim\present\cameraapi\command\CameraAimAssist;
use kim\present\cameraapi\command\CameraAimAssistPriority;
use kim\present\cameraapi\command\CameraAttach;
use kim\present\cameraapi\command\CameraClear;
use kim\present\cameraapi\command\CameraCommand;
use kim\present\cameraapi\command\CameraControlScheme;
use kim\present\cameraapi\command\CameraFov;
use kim\present\cameraapi\command\CameraHud;
use kim\present\cameraapi\command\InstructionPackets;
use kim\present\cameraapi\timeline\CameraTimeline;
use kim\present\cameraapi\timeline\TimelineRun;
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

/**
 * The camera state and the way to change it for a single player.
 *
 * Everything is sent through {@see self::apply()} with {@see CameraCommand}s. The session remembers what was sent, so
 * it can be queried ({@see self::getCameraPreset()} and the other getters), sent again ({@see self::reapply()}) and
 * undone ({@see self::reset()}).
 *
 * Get a session with {@see \kim\present\cameraapi\Camera::of()}.
 *
 * The state of a session is only changed by the commands. The `record*()` and `track*()` methods that the commands call
 * are `@internal`; the session has no setters.
 */
final class CameraSession{

    /** @var \WeakReference<Player> */
    private \WeakReference $playerRef;
    private ?TimelineRun $run = null;
    /** @var list<FogLayer> */
    private array $fogStack = [];
    private ?bool $clientAimAssistAllowed = null;

    // Client state as last sent through this session (see reapply())
    private ?CameraSetInstruction $currentSet = null;
    /** Whether the camera was last moved by a spline, which cannot be sent again (see reapply()). */
    private bool $setIsFromSpline = false;

    private ?CameraFovInstruction $currentFov = null;
    private ?CameraTargetInstruction $currentTarget = null;
    private ?int $attachedEntityId = null;
    private ?string $hudName = null;
    /** @var list<HudElement>|null */
    private ?array $hudElements = null;
    private ?ClientboundControlSchemeSetPacket $currentControlScheme = null;
    private ?CameraAimAssistPacket $currentAimAssist = null;
    private ?CameraAimAssistPriority $currentAimAssistPriority = null;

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
    public function recordFogStack(array $fogStack) : void{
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
    public function recordClientAimAssistAllowed(bool $allowed) : void{
        $this->clientAimAssistAllowed = $allowed;
    }

    /**
     * Clears all camera instructions and resets to the default view.
     *
     * Shorthand for applying {@see CameraClear}. The FOV and an attachment to an entity stay: take them back with
     * {@see CameraFov::clear()} and {@see CameraAttach::clear()}.
     *
     * @return self
     */
    public function clear() : self{
        return $this->apply(CameraClear::create());
    }

    /**
     * Stops the current run ({@see stop()}) and restores the client's camera, FOV, aim assist, fog, HUD and control
     * scheme to their defaults.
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
        if($this->currentSet !== null || $this->currentTarget !== null){
            $this->clear();
        }
        if($this->currentFov !== null){
            // The clear instruction does not reset the FOV on its own
            $this->apply(CameraFov::clear());
        }
        if($this->attachedEntityId !== null){
            $this->apply(CameraAttach::clear());
        }
        $this->clearAimAssist();
        if($this->currentAimAssistPriority !== null){
            // An empty list of overrides takes the earlier ones back
            $this->apply(CameraAimAssistPriority::create());
        }

        if($this->currentControlScheme !== null){
            $default = ProtocolConverter::toControlScheme(ControlScheme::LOCKED_PLAYER_RELATIVE_STRAFE);
            if($this->currentControlScheme->getScheme() !== $default){
                $this->apply(CameraControlScheme::of(ControlScheme::LOCKED_PLAYER_RELATIVE_STRAFE));
            }
            $this->currentControlScheme = null;
        }

        if($this->fogStack !== []){
            $this->fogStack = [];
            $this->sendPacket(PlayerFogPacket::create([]));
        }

        if($this->hudElements !== null){
            // Not looked up through HudPresetRegistry, since the built-in names cannot be changed there anyway
            $this->apply(CameraHud::clear());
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
     * @internal Called by {@see \kim\present\cameraapi\aimassist\AimAssistPresetRegistry::unregister()}; apply
     *           {@see CameraAimAssist::clear()} instead.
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
            // Like the vanilla /camera clear: the FOV (it has its own fov_clear) and the attachment stay
            $this->currentSet = null;
            $this->setIsFromSpline = false;
            $this->currentTarget = null;
        }
        if($pk->getSet() !== null){
            $this->currentSet = $pk->getSet();
            $this->setIsFromSpline = false;
        }
        if($pk->getSpline() !== null){
            // The camera follows the path now, whatever `set` was sent before it
            $this->setIsFromSpline = true;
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
     *
     * {@see CameraClear} does not change it, like the vanilla `/camera clear`: only {@see CameraFov::clear()} (and
     * {@see reset()}) takes it back.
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
     * Returns the name of the HUD preset applied through {@see \kim\present\cameraapi\command\CameraHud::preset()},
     * or null if the HUD was never changed or was set from a list of elements.
     */
    public function getHud() : ?string{
        return $this->hudName;
    }

    /**
     * Returns the HUD elements that are visible after the last {@see \kim\present\cameraapi\command\CameraHud}, or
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
     * @param CameraAimAssistPriority|null $priority The overrides that are active on the client, or null for none.
     *
     * @internal Called by {@see CameraAimAssistPriority}.
     */
    public function recordAimAssistPriority(?CameraAimAssistPriority $priority) : void{
        $this->currentAimAssistPriority = $priority;
    }

    /**
     * Sends the last {@see CameraAimAssistPriority} again, without the overrides whose preset, category or actor is
     * not registered any more. The client refers to presets, categories and actors by their position, which changes
     * when a registry is changed.
     *
     * @internal Called after the aim assist presets and categories were sent to the player.
     */
    public function refreshAimAssistPriority() : void{
        if($this->currentAimAssistPriority !== null){
            $this->apply($this->currentAimAssistPriority->retainRegistered());
        }
    }

    /**
     * @param string|null      $name     Name of the applied HUD preset, if it was applied by name.
     * @param list<HudElement> $elements The visible elements.
     *
     * @internal Called by {@see CameraHud}.
     */
    public function recordHud(?string $name, array $elements) : void{
        $this->hudName = $name;
        $this->hudElements = $elements;
    }

    /**
     * Sends the remembered camera, FOV, target, attachment, aim assist (and its priority overrides), HUD, control
     * scheme and fog state to the client again.
     *
     * Use it when the client may have lost that state, for example after a respawn or dimension change. Eases are
     * dropped so the restored state is applied immediately instead of animating again. The `reapply-on-respawn`
     * option of the config does this after a respawn and a change of world.
     *
     * Limits: the session remembers one `set` instruction, the last one, so a camera that the client built up from
     * several partial `set` instructions (a position first, a rotation later) is restored from the last one only.
     * Send the whole pose in one {@see \kim\present\cameraapi\command\CameraSet} when it has to survive a reapply.
     * A spline is not sent again, and neither is the `set` that came before it: after a spline the camera is left
     * alone instead of jumping to the default position of the `minecraft:free` preset. A fade and a shake are not
     * repeated.
     *
     * @return self
     */
    public function reapply() : self{
        if($this->currentSet !== null && !$this->setIsFromSpline){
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
        if($this->currentAimAssistPriority !== null){
            $this->apply($this->currentAimAssistPriority->retainRegistered());
        }
        if($this->hudElements !== null){
            $name = $this->hudName;
            $this->apply(CameraHud::elements(...$this->hudElements));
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
     * Returns the run that is playing on this session, or null if there is none. A run that finished or was stopped is
     * not returned.
     */
    public function getRun() : ?TimelineRun{
        return $this->run;
    }

    /**
     * @internal Called by {@see \kim\present\cameraapi\timeline\CameraTimeline::play()}.
     */
    public function trackRun(TimelineRun $run) : void{
        $this->run = $run;
    }

    /**
     * @internal Called by {@see TimelineRun} when it ends.
     */
    public function untrackRun(TimelineRun $run) : void{
        if($this->run === $run){
            $this->run = null;
        }
    }

    /**
     * Stops the current run, if there is one. Shorthand for {@see TimelineRun::stop()}.
     *
     * @return self For chaining.
     */
    public function stop() : self{
        $this->run?->stop();
        return $this;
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
            $this->setIsFromSpline = false;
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
     * Emits a signal to the current run. If it is waiting for the signal ({@see CameraTimeline::waitUntil()}), it
     * resumes. Otherwise the run remembers the signal for when it gets there. Does nothing without a run.
     *
     * @param string $signalName The name of the signal.
     *
     * @return self For chaining.
     */
    public function emitSignal(string $signalName) : self{
        $this->run?->emitSignal($signalName);
        return $this;
    }
}
