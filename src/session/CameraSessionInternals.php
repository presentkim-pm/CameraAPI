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

use kim\present\cameraapi\command\CameraAimAssistPriority;
use kim\present\cameraapi\command\CameraAttach;
use kim\present\cameraapi\command\CameraControlScheme;
use kim\present\cameraapi\command\CameraFov;
use kim\present\cameraapi\command\CameraHud;
use kim\present\cameraapi\command\CameraShake;
use kim\present\cameraapi\command\InstructionPackets;
use kim\present\cameraapi\timeline\TimelineRun;
use kim\present\cameraapi\type\ControlScheme;
use kim\present\cameraapi\type\FogLayer;
use kim\present\cameraapi\type\HudElement;
use kim\present\cameraapi\type\ProtocolConverter;
use pocketmine\network\mcpe\protocol\CameraAimAssistPacket;
use pocketmine\network\mcpe\protocol\CameraInstructionPacket;
use pocketmine\network\mcpe\protocol\CameraShakePacket;
use pocketmine\network\mcpe\protocol\ClientboundControlSchemeSetPacket;
use pocketmine\network\mcpe\protocol\ClientboundPacket;
use pocketmine\network\mcpe\protocol\PlayerFogPacket;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistActionType;
use pocketmine\network\mcpe\protocol\types\camera\CameraFovInstruction;
use pocketmine\network\mcpe\protocol\types\camera\CameraSetInstruction;
use pocketmine\network\mcpe\protocol\types\camera\CameraTargetInstruction;

/**
 * The state that a {@see CameraSession} remembers about its client, and the code that changes it. There is one for
 * each session, reached with {@see CameraSession::internals()}.
 *
 * The commands, the registries and the timelines use it to send packets and to record what they changed, which keeps
 * those methods off the public session (its autocompletion shows only what plugins call). The state is only changed
 * by the commands: nothing here is a setter for plugins.
 *
 * @internal Not part of the API; may change in any release.
 */
final class CameraSessionInternals{

    private ?TimelineRun $run = null;
    /** @var list<FogLayer> */
    private array $fogStack = [];
    private ?bool $clientAimAssistAllowed = null;

    // Client state as last sent through the session (see reapply())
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
    /** @var array<int, array{float, float}> CameraShakePacket::TYPE_* => [start time, duration] of its last shake. */
    private array $shakes = [];

    /**
     * @param CameraSession $session The session this belongs to.
     */
    public function __construct(private readonly CameraSession $session){}

    /**
     * Sends a packet to the player if they are online, and remembers the client state it changes.
     *
     * @param ClientboundPacket $pk The packet to send.
     */
    public function sendPacket(ClientboundPacket $pk) : void{
        $player = $this->session->getPlayer();
        if($player !== null && $player->isConnected()){
            $player->getNetworkSession()->sendDataPacket($pk);
            $this->track($pk);
        }
    }

    /**
     * Remembers the client state a packet sent through the session changes.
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
        if($pk instanceof CameraShakePacket){
            $type = $pk->getShakeType();
            if($pk->getShakeAction() === CameraShakePacket::ACTION_STOP){
                unset($this->shakes[$type]);
            }else{
                // Only the last shake of a kind counts: the client replaces the running one
                $this->shakes[$type] = [microtime(true), $pk->getDuration()];
            }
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
            // A spline moved the camera away from the pose of the earlier instructions
            $this->currentSet = self::mergeSet($this->setIsFromSpline ? null : $this->currentSet, $pk->getSet());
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
     * Combines a `set` instruction with the one before it, the way the client does: it keeps the values of the earlier
     * instruction that the new one does not give, as long as both are for the same preset. A new preset, a default
     * instruction (before or after) and a clear start from scratch, so what is kept is what the client shows.
     *
     * A rotation and a facing position exclude each other: the one that arrives replaces the other.
     *
     * @param CameraSetInstruction|null $previous The remembered instruction, if there is one.
     * @param CameraSetInstruction      $next     The instruction that was just sent.
     *
     * @return CameraSetInstruction What the client has built up after both.
     */
    private static function mergeSet(
        ?CameraSetInstruction $previous,
        CameraSetInstruction $next
    ) : CameraSetInstruction{
        if(
            $previous === null || $previous->getPreset() !== $next->getPreset() ||
            $previous->getDefault() === true || $next->getDefault() === true
        ){
            return $next;
        }
        return new CameraSetInstruction(
            $next->getPreset(),
            $next->getEase(),
            $next->getCameraPosition() ?? $previous->getCameraPosition(),
            $next->getRotation() ?? ($next->getFacingPosition() === null ? $previous->getRotation() : null),
            $next->getFacingPosition() ?? ($next->getRotation() === null ? $previous->getFacingPosition() : null),
            $next->getViewOffset() ?? $previous->getViewOffset(),
            $next->getEntityOffset() ?? $previous->getEntityOffset(),
            $next->getDefault(),
            $next->isIgnoringStartingValuesComponent() || $previous->isIgnoringStartingValuesComponent()
        );
    }

    /**
     * @return list<FogLayer> The fog stack last sent, the bottom layer first.
     */
    public function getFogStack() : array{
        return $this->fogStack;
    }

    /**
     * @param list<FogLayer> $fogStack
     */
    public function recordFogStack(array $fogStack) : void{
        $this->fogStack = $fogStack;
    }

    public function getClientAimAssistAllowed() : ?bool{
        return $this->clientAimAssistAllowed;
    }

    /**
     * Called when the client reports a change of its aim assist setting.
     */
    public function recordClientAimAssistAllowed(bool $allowed) : void{
        $this->clientAimAssistAllowed = $allowed;
    }

    public function getCurrentSet() : ?CameraSetInstruction{
        return $this->currentSet;
    }

    public function getCurrentFov() : ?CameraFovInstruction{
        return $this->currentFov;
    }

    public function getCurrentTarget() : ?CameraTargetInstruction{
        return $this->currentTarget;
    }

    public function getAttachedEntityId() : ?int{
        return $this->attachedEntityId;
    }

    public function getCurrentControlScheme() : ?ClientboundControlSchemeSetPacket{
        return $this->currentControlScheme;
    }

    public function getCurrentAimAssist() : ?CameraAimAssistPacket{
        return $this->currentAimAssist;
    }

    /**
     * @return string|null Name of the HUD preset applied by name, or null.
     */
    public function getHudName() : ?string{
        return $this->hudName;
    }

    /**
     * @return list<HudElement>|null The visible HUD elements, or null if the HUD was never changed.
     */
    public function getHudElements() : ?array{
        return $this->hudElements;
    }

    /**
     * @param string|null      $name     Name of the applied HUD preset, if it was applied by name.
     * @param list<HudElement> $elements The visible elements.
     */
    public function recordHud(?string $name, array $elements) : void{
        $this->hudName = $name;
        $this->hudElements = $elements;
    }

    /**
     * @param CameraAimAssistPriority|null $priority The overrides that are active on the client, or null for none.
     */
    public function recordAimAssistPriority(?CameraAimAssistPriority $priority) : void{
        $this->currentAimAssistPriority = $priority;
    }

    /**
     * Sends the last {@see CameraAimAssistPriority} again, without the overrides whose preset, category or actor is
     * not registered any more. The client refers to presets, categories and actors by their position, which changes
     * when a registry is changed.
     */
    public function refreshAimAssistPriority() : void{
        if($this->currentAimAssistPriority !== null){
            $this->session->apply($this->currentAimAssistPriority->retainRegistered());
        }
    }

    /**
     * Clears the aim assist that was activated through the session. Does nothing if none is active.
     */
    public function clearAimAssist() : void{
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
    }

    public function getRun() : ?TimelineRun{
        return $this->run;
    }

    public function trackRun(TimelineRun $run) : void{
        $this->run = $run;
    }

    public function untrackRun(TimelineRun $run) : void{
        if($this->run === $run){
            $this->run = null;
        }
    }

    /**
     * Updates the camera preset ID of the remembered `set` instruction after the preset list was re-indexed. If the
     * preset of the instruction was removed, the camera is cleared on the client.
     *
     * @param array<int, int|null> $idMap old preset ID => new preset ID, or null when the preset was removed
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
            $this->session->clear();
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
     * Whether an entity exists in the world the player is in.
     */
    private function isInWorldOfPlayer(int $entityId) : bool{
        $player = $this->session->getPlayer();
        return $player !== null && $player->getWorld()->getEntity($entityId) !== null;
    }

    /**
     * Sends the remembered state to the client again, see {@see CameraSession::reapply()}.
     */
    public function reapply() : void{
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
        // An entity that is not in the world of the player any more (it died or was removed, or the player went to
        // another world) cannot be targeted or ridden: sending it again would leave the camera on nothing, so the
        // session forgets it instead
        if($this->currentTarget !== null){
            if($this->isInWorldOfPlayer($this->currentTarget->getActorUniqueId())){
                $this->sendPacket(InstructionPackets::target($this->currentTarget));
            }else{
                $this->currentTarget = null;
            }
        }
        if($this->attachedEntityId !== null){
            if($this->isInWorldOfPlayer($this->attachedEntityId)){
                $this->session->apply(CameraAttach::entity($this->attachedEntityId));
            }else{
                $this->attachedEntityId = null;
            }
        }
        if($this->currentAimAssist !== null){
            $this->sendPacket($this->currentAimAssist);
        }
        if($this->currentAimAssistPriority !== null){
            $this->session->apply($this->currentAimAssistPriority->retainRegistered());
        }
        if($this->hudElements !== null){
            $name = $this->hudName;
            $this->session->apply(CameraHud::elements(...$this->hudElements));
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
    }

    /**
     * Takes back everything that was changed through the session, see {@see CameraSession::reset()}.
     */
    public function reset() : void{
        $this->session->stop();
        $now = microtime(true);
        foreach($this->shakes as $type => [$start, $duration]){
            // A shake that has run its time is over on the client as well, so only the others need a stop
            if($start + $duration > $now){
                $this->session->apply(CameraShake::stop(ProtocolConverter::fromShake($type)));
            }
        }
        $this->shakes = [];
        if($this->currentSet !== null || $this->currentTarget !== null){
            $this->session->clear();
        }
        if($this->currentFov !== null){
            // The clear instruction does not reset the FOV on its own
            $this->session->apply(CameraFov::clear());
        }
        if($this->attachedEntityId !== null){
            $this->session->apply(CameraAttach::clear());
        }
        $this->clearAimAssist();
        if($this->currentAimAssistPriority !== null){
            // An empty list of overrides takes the earlier ones back
            $this->session->apply(CameraAimAssistPriority::create());
        }

        if($this->currentControlScheme !== null){
            $default = ProtocolConverter::toControlScheme(ControlScheme::LOCKED_PLAYER_RELATIVE_STRAFE);
            if($this->currentControlScheme->getScheme() !== $default){
                $this->session->apply(CameraControlScheme::of(ControlScheme::LOCKED_PLAYER_RELATIVE_STRAFE));
            }
            $this->currentControlScheme = null;
        }

        if($this->fogStack !== []){
            $this->fogStack = [];
            $this->sendPacket(PlayerFogPacket::create([]));
        }

        if($this->hudElements !== null){
            // Not looked up through HudPresetRegistry, since the built-in names cannot be changed there anyway
            $this->session->apply(CameraHud::clear());
            $this->hudName = null;
            $this->hudElements = null;
        }
    }
}
