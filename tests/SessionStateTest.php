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

namespace kim\present\cameraapi\tests;

use kim\present\cameraapi\aimassist\AimAssistPresetRegistry;
use kim\present\cameraapi\Camera;
use kim\present\cameraapi\camera\preset\CameraPresetRegistry;
use kim\present\cameraapi\command\CameraAimAssist;
use kim\present\cameraapi\command\CameraAttach;
use kim\present\cameraapi\command\CameraClear;
use kim\present\cameraapi\command\CameraControlScheme;
use kim\present\cameraapi\command\CameraFog;
use kim\present\cameraapi\command\CameraFov;
use kim\present\cameraapi\command\CameraHud;
use kim\present\cameraapi\command\CameraSet;
use kim\present\cameraapi\command\CameraShake;
use kim\present\cameraapi\command\CameraSpline;
use kim\present\cameraapi\command\CameraTarget;
use kim\present\cameraapi\hud\HudPresetRegistry;
use kim\present\cameraapi\session\CameraSession;
use kim\present\cameraapi\session\CameraSessionInternals;
use kim\present\cameraapi\session\CameraSessionManager;
use kim\present\cameraapi\type\ControlScheme;
use kim\present\cameraapi\type\EaseType;
use kim\present\cameraapi\type\FogLayer;
use kim\present\cameraapi\type\HudElement;
use kim\present\cameraapi\type\ShakeType;
use kim\present\cameraapi\utils\PluginConfig;
use pocketmine\math\Vector2;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\NetworkSession;
use pocketmine\network\mcpe\protocol\CameraAimAssistPacket;
use pocketmine\network\mcpe\protocol\CameraInstructionPacket;
use pocketmine\network\mcpe\protocol\CameraShakePacket;
use pocketmine\network\mcpe\protocol\ClientboundControlSchemeSetPacket;
use pocketmine\network\mcpe\protocol\ClientboundPacket;
use pocketmine\network\mcpe\protocol\PlayerFogPacket;
use pocketmine\network\mcpe\protocol\SetHudPacket;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistActionType;
use pocketmine\network\mcpe\protocol\types\camera\CameraSetInstruction;
use pocketmine\network\mcpe\protocol\types\ControlScheme as ProtocolControlScheme;

/**
 * Session lifecycle, state tracking and reset().
 */
final class SessionStateTest extends PacketTestCase{

    /**
     * @return list<ClientboundPacket> Packets sent since the last call
     */
    private function drain() : array{
        $sent = $this->sent;
        $this->sent = [];
        return $sent;
    }

    private function createStubNetworkSession() : NetworkSession{
        $networkSession = $this->createStub(NetworkSession::class);
        $networkSession->method("sendDataPacket")->willReturnCallback(function(ClientboundPacket $pk) : bool{
            $this->sent[] = $pk;
            return true;
        });
        return $networkSession;
    }

    public function testThePublicSessionHasNoSettersAndOnlyTwoInternalMethods() : void{
        $setters = [];
        $internal = [];
        foreach((new \ReflectionClass(CameraSession::class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method){
            if(str_starts_with($method->getName(), "set")){
                $setters[] = $method->getName();
            }
            if(str_contains((string) $method->getDocComment(), "@internal")){
                $internal[] = $method->getName();
            }
        }
        self::assertSame([], $setters, "state is changed by commands");
        self::assertSame(["__construct", "internals"], $internal, "the recorders live in CameraSessionInternals");
        self::assertStringContainsString(
            "@internal",
            (string) (new \ReflectionClass(CameraSessionInternals::class))->getDocComment()
        );
        self::assertInstanceOf(CameraSessionInternals::class, $this->session->internals());
        self::assertSame($this->session->internals(), $this->session->internals(), "one for each session");
        self::assertNotSame($this->session->internals(), (new CameraSession($this->player))->internals());
        foreach(["sendPacket", "recordFogStack", "recordHud", "recordClientAimAssistAllowed", "trackRun", "untrackRun",
            "remapCameraPreset", "clearAimAssist", "refreshAimAssistPriority", "recordAimAssistPriority"] as $name){
            self::assertFalse(method_exists(CameraSession::class, $name), "$name moved to the internals");
            self::assertTrue(method_exists(CameraSessionInternals::class, $name));
        }
    }

    public function testCreateSessionKeepsTheExistingSession() : void{
        $player = StubPlayer::create($this->createStubNetworkSession());

        $first = CameraSessionManager::createSession($player);
        $second = CameraSessionManager::createSession($player);

        self::assertSame($first, $second);
        self::assertSame($first, CameraSessionManager::getSession($player));
        self::assertSame($first, Camera::of($player));

        CameraSessionManager::removeSession($player);
        self::assertNull(CameraSessionManager::getSession($player));
    }

    public function testCameraGetDoesNotCreateASession() : void{
        $player = StubPlayer::create($this->createStubNetworkSession());

        self::assertNull(Camera::get($player));
        $session = Camera::of($player);
        self::assertSame($session, Camera::get($player));

        CameraSessionManager::removeSession($player);
    }

    public function testCameraOfOfflinePlayerIsNotStored() : void{
        $player = SwitchableStubPlayer::create($this->createStubNetworkSession(), false);

        $session = Camera::of($player);
        $session->clear()->apply(CameraShake::start());

        self::assertNull(Camera::get($player));
        self::assertNull(CameraSessionManager::getSession($player));
        self::assertSame([], $this->sent, "A detached session must not send packets");
    }

    public function testCameraOfOfflinePlayerKeepsAnExistingSession() : void{
        $player = SwitchableStubPlayer::create($this->createStubNetworkSession());
        $session = Camera::of($player);

        // The player quits after the session exists: the stored session is still returned until it is removed
        $player->setConnected(false);
        self::assertSame($session, Camera::of($player));
        CameraSessionManager::removeSession($player);
    }

    public function testFogOfAnOfflinePlayerIsNotRecorded() : void{
        $player = SwitchableStubPlayer::create($this->createStubNetworkSession());
        $session = Camera::of($player);
        $session->apply(CameraFog::push("minecraft:fog_hell", "online"));
        $this->drain();
        $player->setConnected(false);

        $session->apply(CameraFog::push("minecraft:fog_hell", "offline"));
        self::assertSame(["online"], array_map(
            static fn(FogLayer $layer) : string => $layer->getUserProvidedId(),
            $session->getFogStack()
        ));
        $session->apply(CameraFog::clear());
        self::assertCount(1, $session->getFogStack(), "the client still has the layer");
        self::assertSame([], $this->drain());
        CameraSessionManager::removeSession($player);
    }

    public function testCommandsToAnOfflinePlayerSendNothing() : void{
        $player = SwitchableStubPlayer::create($this->createStubNetworkSession());
        $session = Camera::of($player);
        $player->setConnected(false);

        $result = $session->apply(
            CameraSet::preset(CameraPresetRegistry::PRESET_FREE)->positionOffset(new Vector3(0, 1, 0))
        );

        self::assertSame($session, $result);
        self::assertSame([], $this->drain());
        CameraSessionManager::removeSession($player);
    }

    public function testRemapCameraPresetFollowsReindexedIds() : void{
        $this->session->apply(CameraSet::preset(CameraPresetRegistry::PRESET_FREE));
        self::assertSame(CameraPresetRegistry::PRESET_FREE, $this->session->getCameraPreset());
        $freeId = CameraPresetRegistry::getNetworkId(CameraPresetRegistry::PRESET_FREE);
        self::assertNotNull($freeId);

        $this->session->internals()->remapCameraPreset([$freeId => $freeId]);
        self::assertSame(CameraPresetRegistry::PRESET_FREE, $this->session->getCameraPreset());

        $this->session->internals()->remapCameraPreset([$freeId => null]);
        self::assertNull($this->session->getCameraPreset());
    }

    public function testResetSendsNothingWhenNothingWasChanged() : void{
        $this->session->reset();

        self::assertSame([], $this->drain());
    }

    public function testResetClearsTheCameraOnlyWhenOneIsActive() : void{
        $this->session->apply(CameraSet::preset(CameraPresetRegistry::PRESET_FREE));
        $this->drain();

        $this->session->reset();
        $sent = $this->drain();
        self::assertCount(1, $sent);
        $pk = $sent[0];
        self::assertInstanceOf(CameraInstructionPacket::class, $pk);
        self::assertTrue($pk->getClear());
        self::assertNull($pk->getDetachFromEntity());

        $this->session->reset();
        self::assertSame([], $this->drain());
    }

    public function testResetClearsTheFov() : void{
        $this->session->apply(CameraFov::set(90.0));
        self::assertSame(90.0, $this->session->getFov());
        $this->drain();

        $this->session->reset();
        $fovClears = array_filter(
            $this->drain(),
            static fn(ClientboundPacket $pk) : bool => $pk instanceof CameraInstructionPacket &&
                $pk->getFieldOfView()?->getClear() === true
        );
        self::assertCount(1, $fovClears);
        self::assertNull($this->session->getFov());
    }

    public function testClearKeepsTheFovLikeTheVanillaCommand() : void{
        $this->session->apply(CameraFov::set(90.0), CameraSet::preset(CameraPresetRegistry::PRESET_FREE));
        $this->drain();

        $this->session->clear();
        self::assertSame(90.0, $this->session->getFov(), "the client keeps the FOV, so the session must know");
        self::assertNull($this->session->getCameraPreset());

        // reapply() sends the FOV that the client still has
        $this->session->reapply();
        $fovs = array_filter(
            $this->drain(),
            static fn(ClientboundPacket $pk) : bool => $pk instanceof CameraInstructionPacket &&
                $pk->getFieldOfView() !== null && !$pk->getFieldOfView()->getClear()
        );
        self::assertCount(1, $fovs);
    }

    public function testResetAfterClearStillTakesTheFovBack() : void{
        $this->session->apply(CameraFov::set(90.0), CameraSet::preset(CameraPresetRegistry::PRESET_FREE));
        $this->session->clear();
        $this->drain();

        $this->session->reset();
        $sent = $this->drain();
        self::assertCount(1, $sent, "the camera is cleared already, only the FOV is left");
        self::assertInstanceOf(CameraInstructionPacket::class, $sent[0]);
        self::assertTrue($sent[0]->getFieldOfView()?->getClear());
        self::assertNull($this->session->getFov());
    }

    public function testResetWithOnlyAFovSendsNoClear() : void{
        $this->session->apply(CameraFov::set(90.0));
        $this->drain();

        $this->session->reset();
        $clears = array_filter(
            $this->drain(),
            static fn(ClientboundPacket $pk) : bool => $pk instanceof CameraInstructionPacket &&
                $pk->getClear() === true
        );
        self::assertSame([], $clears);
    }

    public function testClearKeepsTheAttachment() : void{
        $this->session->apply(CameraAttach::entity(33));
        $this->session->clear();
        self::assertSame(33, $this->session->getAttachedEntityId());

        $this->session->apply(CameraAttach::clear());
        self::assertNull($this->session->getAttachedEntityId());
    }

    public function testReapplyAfterASplineDoesNotMoveTheCameraToTheFreeDefault() : void{
        $spline = CameraSpline::create(new Vector3(0, 0, 0), new Vector3(5, 5, 5));
        $isSet = static fn(ClientboundPacket $pk) : bool => $pk instanceof CameraInstructionPacket &&
            $pk->getSet() !== null;

        // The spline switches the camera to the free preset on its own
        $this->session->apply(CameraSet::preset(CameraPresetRegistry::PRESET_FOLLOW_ORBIT), $spline);
        $this->drain();
        $this->session->reapply();
        self::assertSame([], array_filter($this->drain(), $isSet), "no set is sent after a spline");
        self::assertSame(CameraPresetRegistry::PRESET_FREE, $this->session->getCameraPreset());

        // The free preset that was set before the spline is not sent again either
        $this->session->apply(CameraSet::preset(CameraPresetRegistry::PRESET_FREE)->position(new Vector3(1, 2, 3)));
        $this->session->apply($spline);
        $this->drain();
        $this->session->reapply();
        self::assertSame([], array_filter($this->drain(), $isSet));

        // A new set after the spline is remembered and sent again
        $this->session->apply(CameraSet::preset(CameraPresetRegistry::PRESET_FREE)->position(new Vector3(4, 5, 6)));
        $this->drain();
        $this->session->reapply();
        self::assertCount(1, array_filter($this->drain(), $isSet));

        // And so is nothing after a clear
        $this->session->apply($spline, CameraClear::create());
        $this->drain();
        $this->session->reapply();
        self::assertSame([], array_filter($this->drain(), $isSet));
    }

    /**
     * @return CameraSetInstruction The `set` that a reapply sends, after the commands were applied and drained.
     */
    private function reappliedSet() : CameraSetInstruction{
        $this->drain();
        $this->session->reapply();
        $sets = array_values(array_filter(
            array_map(
                static fn(ClientboundPacket $pk) : ?CameraSetInstruction => $pk instanceof CameraInstructionPacket
                    ? $pk->getSet()
                    : null,
                $this->drain()
            ),
            static fn(?CameraSetInstruction $set) : bool => $set !== null
        ));
        self::assertCount(1, $sets, "one set is sent again");
        return $sets[0];
    }

    public function testReapplyMergesConsecutiveSetsOfTheSamePresetLikeTheClient() : void{
        $free = CameraPresetRegistry::PRESET_FREE;
        $this->session->apply(CameraSet::preset($free)->position(new Vector3(1, 2, 3)));
        $this->session->apply(CameraSet::preset($free)->rotation(10.0, 20.0));
        $this->session->apply(
            CameraSet::preset($free)->viewOffset(new Vector2(0.5, 0.25))->ease(EaseType::LINEAR, 1.0)
        );

        $set = $this->reappliedSet();
        self::assertEquals(new Vector3(1, 2, 3), $set->getCameraPosition(), "the earlier position is kept");
        self::assertSame(20.0, $set->getRotation()?->getYaw());
        self::assertEquals(new Vector2(0.5, 0.25), $set->getViewOffset());
        self::assertNull($set->getEase(), "a reapply sends no ease");

        // A later value of the same kind replaces the earlier one
        $this->session->apply(CameraSet::preset($free)->position(new Vector3(7, 8, 9)));
        self::assertEquals(new Vector3(7, 8, 9), $this->reappliedSet()->getCameraPosition());
        self::assertSame(20.0, $this->reappliedSet()->getRotation()?->getYaw());
    }

    public function testAFacingPositionAndARotationReplaceEachOtherWhenMerged() : void{
        $free = CameraPresetRegistry::PRESET_FREE;
        $this->session->apply(CameraSet::preset($free)->rotation(10.0, 20.0));
        $this->session->apply(CameraSet::preset($free)->facing(new Vector3(4, 5, 6)));
        $set = $this->reappliedSet();
        self::assertNull($set->getRotation());
        self::assertEquals(new Vector3(4, 5, 6), $set->getFacingPosition());

        $this->session->apply(CameraSet::preset($free)->rotation(30.0, 40.0));
        $set = $this->reappliedSet();
        self::assertNull($set->getFacingPosition());
        self::assertSame(40.0, $set->getRotation()?->getYaw());
    }

    public function testASetOfAnotherPresetADefaultSetAndAClearStartFromScratch() : void{
        $free = CameraPresetRegistry::PRESET_FREE;
        $orbit = CameraPresetRegistry::PRESET_FOLLOW_ORBIT;

        $this->session->apply(CameraSet::preset($free)->position(new Vector3(1, 2, 3)));
        $this->session->apply(CameraSet::preset($orbit)->rotation(10.0, 20.0));
        $set = $this->reappliedSet();
        self::assertNull($set->getCameraPosition(), "another preset does not take the position over");
        self::assertSame(CameraPresetRegistry::getNetworkId($orbit), $set->getPreset());

        $this->session->apply(CameraSet::preset($orbit)->asDefault());
        $set = $this->reappliedSet();
        self::assertNull($set->getRotation(), "a default set is not merged with what came before");
        self::assertTrue($set->getDefault());

        $this->session->apply(CameraSet::preset($orbit)->viewOffset(new Vector2(1, 1)));
        $set = $this->reappliedSet();
        self::assertNotTrue($set->getDefault(), "a set after a default one starts from scratch");
        self::assertEquals(new Vector2(1, 1), $set->getViewOffset());

        $this->session->apply(CameraSet::preset($free)->position(new Vector3(1, 2, 3)));
        $this->session->clear();
        $this->session->apply(CameraSet::preset($free)->rotation(1.0, 2.0));
        $set = $this->reappliedSet();
        self::assertNull($set->getCameraPosition(), "a clear forgets the position");

        $this->session->apply(CameraSet::preset($free)->position(new Vector3(1, 2, 3)));
        $this->session->apply(CameraSpline::create(new Vector3(0, 0, 0), new Vector3(5, 5, 5)));
        $this->session->apply(CameraSet::preset($free)->rotation(3.0, 4.0));
        self::assertNull($this->reappliedSet()->getCameraPosition(), "a spline moved the camera away");
    }

    public function testTheIgnoreStartingValuesFlagIsKeptWhenSetsAreMerged() : void{
        $free = CameraPresetRegistry::PRESET_FREE;
        $this->session->apply(CameraSet::preset($free)->removeIgnoreStartingValues()->position(new Vector3(1, 2, 3)));
        $this->session->apply(CameraSet::preset($free)->rotation(10.0, 20.0));
        self::assertTrue($this->reappliedSet()->isIgnoringStartingValuesComponent());
    }

    public function testReapplySendsTheTargetAndTheAttachmentOnlyForEntitiesInTheWorldOfThePlayer() : void{
        $this->entitiesInWorld = [5, 9];
        $this->session->apply(CameraTarget::entity(5), CameraAttach::entity(9));
        $this->drain();

        $this->session->reapply();
        $sent = $this->drain();
        self::assertCount(2, $sent);
        self::assertInstanceOf(CameraInstructionPacket::class, $sent[0]);
        self::assertSame(5, $sent[0]->getTarget()?->getActorUniqueId());
        self::assertInstanceOf(CameraInstructionPacket::class, $sent[1]);
        self::assertSame(9, $sent[1]->getAttachToEntity());
        self::assertSame(5, $this->session->getTargetEntityId());
        self::assertSame(9, $this->session->getAttachedEntityId());
    }

    public function testReapplyDropsATargetAndAnAttachmentWhoseEntityIsGone() : void{
        $this->entitiesInWorld = [5, 9];
        $this->session->apply(CameraTarget::entity(5), CameraAttach::entity(9), CameraFov::set(70.0));
        $this->drain();

        // The target died and the attached entity is in another world now
        $this->entitiesInWorld = [];
        $this->session->reapply();
        $sent = $this->drain();
        self::assertCount(1, $sent, "only the FOV is sent again");
        self::assertInstanceOf(CameraInstructionPacket::class, $sent[0]);
        self::assertNotNull($sent[0]->getFieldOfView());
        self::assertNull($this->session->getTargetEntityId(), "the tracking is dropped");
        self::assertNull($this->session->getAttachedEntityId());

        // So they stay gone, even if the entity ID is used again later
        $this->entitiesInWorld = [5, 9];
        $this->session->reapply();
        self::assertCount(1, $this->drain());

        // And reset() has nothing to detach
        $this->session->reset();
        self::assertSame([], array_filter(
            $this->drain(),
            static fn(ClientboundPacket $pk) : bool => $pk instanceof CameraInstructionPacket &&
                ($pk->getDetachFromEntity() === true || $pk->getRemoveTarget() === true)
        ));
    }

    /**
     * @return list<CameraShakePacket>
     */
    private function drainShakes() : array{
        return array_values(array_filter(
            $this->drain(),
            static fn(ClientboundPacket $pk) : bool => $pk instanceof CameraShakePacket
        ));
    }

    public function testResetStopsTheShakesThatAreStillRunning() : void{
        $this->session->apply(
            CameraShake::start(0.5, 600.0, ShakeType::POSITIONAL),
            CameraShake::start(0.5, 600.0, ShakeType::ROTATIONAL)
        );
        $this->drain();

        $this->session->reset();
        $stops = $this->drainShakes();
        self::assertCount(2, $stops);
        self::assertSame(
            [CameraShakePacket::TYPE_POSITIONAL, CameraShakePacket::TYPE_ROTATIONAL],
            array_map(static fn(CameraShakePacket $pk) : int => $pk->getShakeType(), $stops)
        );
        foreach($stops as $stop){
            self::assertSame(CameraShakePacket::ACTION_STOP, $stop->getShakeAction());
        }

        $this->session->reset();
        self::assertSame([], $this->drainShakes(), "the shakes are not tracked any more");
    }

    public function testResetDoesNotStopAShakeThatIsOverOrWasStopped() : void{
        $this->session->apply(
            CameraShake::start(0.5, 0.0, ShakeType::POSITIONAL),
            CameraShake::start(0.5, 600.0, ShakeType::ROTATIONAL),
            CameraShake::stop(ShakeType::ROTATIONAL)
        );
        $this->drain();

        $this->session->reset();
        self::assertSame([], $this->drainShakes(), "a finished shake and a stopped shake need no stop");
    }

    public function testOnlyTheLastShakeOfAKindIsTracked() : void{
        $this->session->apply(
            CameraShake::start(0.5, 600.0, ShakeType::POSITIONAL),
            CameraShake::start(0.5, 0.0, ShakeType::POSITIONAL)
        );
        $this->drain();
        $this->session->reset();
        self::assertSame([], $this->drainShakes(), "the client replaced the long shake with the one that is over");

        $this->session->apply(
            CameraShake::start(0.5, 0.0, ShakeType::POSITIONAL),
            CameraShake::start(0.5, 600.0, ShakeType::POSITIONAL)
        );
        $this->drain();
        $this->session->reset();
        self::assertCount(1, $this->drainShakes());
    }

    public function testTheFogStackHoldsAtMostSixteenLayersAndThePushPastItThrowsWhenApplied() : void{
        self::assertSame(16, CameraFog::MAX_LAYERS);
        for($i = 1; $i <= 16; ++$i){
            $this->session->apply(CameraFog::push("minecraft:fog_hell", "layer$i"));
        }
        self::assertCount(16, $this->session->getFogStack());
        $this->drain();

        // The command is valid by itself: only the stack of the session tells that it is full
        $seventeenth = CameraFog::push("minecraft:fog_hell", "layer17");
        try{
            $this->session->apply($seventeenth);
            self::fail("Expected a LogicException");
        }catch(\LogicException $e){
            self::assertStringContainsString("at most 16", $e->getMessage());
        }
        self::assertCount(16, $this->session->getFogStack(), "the stack is not changed");
        self::assertSame([], $this->drain(), "nothing is sent");

        $this->session->apply(CameraFog::remove("layer3"), $seventeenth);
        self::assertCount(16, $this->session->getFogStack());
        self::assertSame("layer17", $this->session->getFogStack()[15]->getUserProvidedId());

        $this->session->apply(CameraFog::clear(), CameraFog::push("minecraft:fog_hell"));
        self::assertCount(1, $this->session->getFogStack());
    }

    public function testResetRestoresTheDefaultControlScheme() : void{
        $this->session->apply(CameraControlScheme::of(ControlScheme::CAMERA_RELATIVE));
        self::assertSame(ControlScheme::CAMERA_RELATIVE, $this->session->getControlScheme());
        $this->drain();

        $this->session->reset();
        $sent = $this->drain();
        self::assertCount(1, $sent);
        self::assertInstanceOf(ClientboundControlSchemeSetPacket::class, $sent[0]);
        self::assertSame(ProtocolControlScheme::LOCKED_PLAYER_RELATIVE_STRAFE, $sent[0]->getScheme());
        self::assertNull($this->session->getControlScheme());

        $this->session->reset();
        self::assertSame([], $this->drain());
    }

    public function testResetDetachesOnlyWhenAttached() : void{
        $this->session->apply(CameraAttach::entity(7));
        $this->drain();

        $this->session->reset();

        $detached = array_filter(
            $this->drain(),
            static fn(ClientboundPacket $pk) : bool => $pk instanceof CameraInstructionPacket &&
                $pk->getDetachFromEntity() === true
        );
        self::assertCount(1, $detached);
        self::assertNull($this->session->getAttachedEntityId());
    }

    public function testResetRestoresTheHudOnlyWhenItWasChanged() : void{
        $this->session->apply(CameraHud::preset(HudPresetRegistry::PRESET_CLEAR));
        self::assertSame("clear", $this->session->getHud());
        self::assertSame([], $this->session->getVisibleHudElements());
        $this->drain();

        $this->session->reset();
        $hudPackets = array_filter(
            $this->drain(),
            static fn(ClientboundPacket $pk) : bool => $pk instanceof SetHudPacket
        );
        self::assertNotSame([], $hudPackets);
        self::assertNull($this->session->getHud());
        self::assertNull($this->session->getVisibleHudElements());

        // Nothing changed since then, so a second reset must not touch the HUD again
        $this->session->reset();
        $hudPackets = array_filter(
            $this->drain(),
            static fn(ClientboundPacket $pk) : bool => $pk instanceof SetHudPacket
        );
        self::assertSame([], $hudPackets);
    }

    public function testResetClearsTheFogStackOnlyWhenItIsNotEmpty() : void{
        $this->session->reset();
        self::assertSame([], $this->drain());

        $this->session->apply(CameraFog::push("minecraft:fog_hell"));
        $this->drain();
        $this->session->reset();
        $sent = $this->drain();
        self::assertCount(1, $sent);
        self::assertInstanceOf(PlayerFogPacket::class, $sent[0]);
        self::assertSame([], $this->session->getFogStack());
    }

    public function testHudStateIsReapplied() : void{
        $this->session->apply(CameraHud::preset("clear"));
        $this->drain();

        $this->session->reapply();
        $packets = $this->drain();
        self::assertCount(1, $packets, "a HUD without visible elements only sends the hide packet");
        self::assertInstanceOf(SetHudPacket::class, $packets[0]);
        self::assertSame("clear", $this->session->getHud());

        $this->session->apply(CameraHud::elements(HudElement::HEALTH));
        self::assertNull($this->session->getHud());
        self::assertSame([HudElement::HEALTH], $this->session->getVisibleHudElements());
    }

    public function testHudClearShowsEveryElementWithoutARegistryEntry() : void{
        self::assertFalse(method_exists(CameraHud::class, "reset"), "the verb of the HUD is clear(), like the others");
        self::assertSame([], CameraHud::clear()->getRequirements());

        $this->session->apply(CameraHud::preset(HudPresetRegistry::PRESET_CLEAR));
        $this->drain();
        $this->session->apply(CameraHud::clear());

        $packets = $this->drain();
        self::assertCount(2, $packets, "hide everything, then show everything again");
        self::assertContainsOnlyInstancesOf(SetHudPacket::class, $packets);
        self::assertNull($this->session->getHud());
        self::assertSame(HudElement::cases(), $this->session->getVisibleHudElements());
    }

    public function testReapplyKeepsTheIgnoreStartingValuesFlag() : void{
        $this->session->apply(CameraSet::preset(CameraPresetRegistry::PRESET_FREE)->removeIgnoreStartingValues());
        $this->drain();

        $this->session->reapply();
        $sent = array_values(array_filter(
            $this->drain(),
            static fn(ClientboundPacket $pk) : bool => $pk instanceof CameraInstructionPacket
        ));
        self::assertCount(1, $sent);
        self::assertTrue($sent[0]->getSet()?->isIgnoringStartingValuesComponent());
    }

    public function testReapplyDropsTheEase() : void{
        $this->session->apply(
            CameraSet::preset(CameraPresetRegistry::PRESET_FREE)->ease(EaseType::LINEAR, 2.0)
        );
        $this->drain();

        $this->session->reapply();
        $sent = $this->drain();
        self::assertCount(1, $sent);
        self::assertInstanceOf(CameraInstructionPacket::class, $sent[0]);
        self::assertNull($sent[0]->getSet()?->getEase());
    }

    public function testTargetStateIsTracked() : void{
        $this->session->apply(CameraTarget::entity(12));
        self::assertSame(12, $this->session->getTargetEntityId());
        $this->session->apply(CameraTarget::clear());
        self::assertNull($this->session->getTargetEntityId());
    }

    public function testAimAssistStateIsReappliedAndReset() : void{
        $this->session->apply(
            CameraAimAssist::preset(AimAssistPresetRegistry::PRESET_ENTITY_ONLY)->viewAngle(30.0, 20.0)->distance(8.0)
        );
        self::assertSame(AimAssistPresetRegistry::PRESET_ENTITY_ONLY, $this->session->getAimAssistPreset());
        $this->drain();

        $this->session->reapply();
        $resent = array_values(array_filter(
            $this->drain(),
            static fn(ClientboundPacket $pk) : bool => $pk instanceof CameraAimAssistPacket
        ));
        self::assertCount(1, $resent);
        self::assertSame(CameraAimAssistActionType::SET, $resent[0]->getActionType());
        self::assertSame(AimAssistPresetRegistry::PRESET_ENTITY_ONLY, $resent[0]->getPresetId());

        $this->session->reset();
        $cleared = array_values(array_filter(
            $this->drain(),
            static fn(ClientboundPacket $pk) : bool => $pk instanceof CameraAimAssistPacket
        ));
        self::assertCount(1, $cleared);
        self::assertSame(CameraAimAssistActionType::CLEAR, $cleared[0]->getActionType());
        self::assertNull($this->session->getAimAssistPreset());

        $this->session->reapply();
        self::assertSame([], array_filter(
            $this->drain(),
            static fn(ClientboundPacket $pk) : bool => $pk instanceof CameraAimAssistPacket
        ));
    }

    public function testClearingAimAssistForgetsTheState() : void{
        $this->session->apply(CameraAimAssist::preset(AimAssistPresetRegistry::PRESET_DEFAULT));
        self::assertNotNull($this->session->getAimAssistPreset());

        $this->session->apply(CameraAimAssist::clear());
        self::assertNull($this->session->getAimAssistPreset());
    }

    public function testAimAssistNamesAreSentAsRegistered() : void{
        $this->session->apply(CameraAimAssist::preset("Minecraft:AIM_ASSIST_Default"));

        self::assertSame(
            AimAssistPresetRegistry::PRESET_DEFAULT,
            $this->sentOne(CameraAimAssistPacket::class)->getPresetId()
        );
    }

    public function testConfigFallsBackToDefaults() : void{
        self::assertTrue(PluginConfig::fromConfig([])->enableCreatorCamerasExperiment);
        self::assertTrue(PluginConfig::fromConfig(["enable-creator-cameras-experiment" => "yes"])
            ->enableCreatorCamerasExperiment);
        self::assertFalse(PluginConfig::fromConfig(["enable-creator-cameras-experiment" => false])
            ->enableCreatorCamerasExperiment);
    }
}
