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

use kim\present\cameraapi\aimassist\AimAssistBuilder;
use kim\present\cameraapi\aimassist\AimAssistPresetRegistry;
use kim\present\cameraapi\aimassist\DefaultAimAssistPresetIds;
use kim\present\cameraapi\Camera;
use kim\present\cameraapi\camera\preset\CameraPresetRegistry;
use kim\present\cameraapi\hud\HudPreset;
use kim\present\cameraapi\hud\HudPresetRegistry;
use kim\present\cameraapi\session\CameraSessionManager;
use kim\present\cameraapi\utils\PluginConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\NetworkSession;
use pocketmine\network\mcpe\protocol\CameraAimAssistPacket;
use pocketmine\network\mcpe\protocol\CameraAimAssistPresetsPacket;
use pocketmine\network\mcpe\protocol\CameraInstructionPacket;
use pocketmine\network\mcpe\protocol\ClientboundControlSchemeSetPacket;
use pocketmine\network\mcpe\protocol\ClientboundPacket;
use pocketmine\network\mcpe\protocol\SetHudPacket;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistActionType;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistCategory;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistCategoryPriorities;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistPreset;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistPresetExclusionDefinition;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistPresetItemSettings;
use pocketmine\network\mcpe\protocol\types\ControlScheme;

/**
 * Session lifecycle, state tracking, reset() and the validation of aim assist values.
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
        $session->clear()->shake();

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

    public function testSetWithRelativePositionToOfflinePlayerSendsNothing() : void{
        $player = SwitchableStubPlayer::create($this->createStubNetworkSession());
        $session = Camera::of($player);
        $player->setConnected(false);

        $result = $session->set()
                          ->preset(CameraPresetRegistry::PRESET_FREE)
                          ->positionOffset(new Vector3(0, 1, 0))
                          ->send();

        self::assertSame($session, $result);
        self::assertSame([], $this->drain());
        CameraSessionManager::removeSession($player);
    }

    public function testRemapCameraPresetFollowsReindexedIds() : void{
        $this->session->set()->preset(CameraPresetRegistry::PRESET_FREE)->send();
        $freeId = $this->session->getCurrentSet()?->getPreset();
        self::assertNotNull($freeId);

        $this->session->remapCameraPreset([$freeId => 42]);
        self::assertSame(42, $this->session->getCurrentSet()?->getPreset());

        $this->session->remapCameraPreset([42 => null]);
        self::assertNull($this->session->getCurrentSet());
    }

    public function testResetSendsNothingWhenNothingWasChanged() : void{
        $this->session->reset();

        self::assertSame([], $this->drain());
    }

    public function testResetClearsTheCameraOnlyWhenOneIsActive() : void{
        $this->session->set()->preset(CameraPresetRegistry::PRESET_FREE)->send();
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
        $this->session->fov()->set(90.0)->send();
        $this->drain();

        $this->session->reset();
        $fovClears = array_filter(
            $this->drain(),
            static fn(ClientboundPacket $pk) : bool => $pk instanceof CameraInstructionPacket &&
                $pk->getFieldOfView()?->getClear() === true
        );
        self::assertCount(1, $fovClears);
        self::assertNull($this->session->getCurrentFov());
    }

    public function testResetRestoresTheDefaultControlScheme() : void{
        $this->session->controlScheme()->cameraRelative();
        self::assertNotNull($this->session->getCurrentControlScheme());
        $this->drain();

        $this->session->reset();
        $sent = $this->drain();
        self::assertCount(1, $sent);
        self::assertInstanceOf(ClientboundControlSchemeSetPacket::class, $sent[0]);
        self::assertSame(ControlScheme::LOCKED_PLAYER_RELATIVE_STRAFE, $sent[0]->getScheme());
        self::assertNull($this->session->getCurrentControlScheme());

        $this->session->reset();
        self::assertSame([], $this->drain());
    }

    public function testResetDetachesOnlyWhenAttached() : void{
        $this->session->attachToEntity(7);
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
        $this->session->hud(HudPresetRegistry::PRESET_CLEAR);
        self::assertNotNull($this->session->getCurrentHud());
        $this->drain();

        $this->session->reset();
        $hudPackets = array_filter($this->drain(), static fn(ClientboundPacket $pk) : bool => $pk instanceof SetHudPacket);
        self::assertNotSame([], $hudPackets);
        self::assertNull($this->session->getCurrentHud());

        // Nothing changed since then, so a second reset must not touch the HUD again
        $this->session->reset();
        $hudPackets = array_filter($this->drain(), static fn(ClientboundPacket $pk) : bool => $pk instanceof SetHudPacket);
        self::assertSame([], $hudPackets);
    }

    public function testHudPresetSendGoesThroughTheSession() : void{
        $player = StubPlayer::create($this->createStubNetworkSession());
        $preset = HudPreset::fromVisibleElements([]);

        $preset->send($player);

        $session = Camera::get($player);
        self::assertNotNull($session);
        self::assertSame($preset, $session->getCurrentHud());
        self::assertNotSame([], $this->sent);
        CameraSessionManager::removeSession($player);
    }

    public function testReapplyKeepsTheIgnoreStartingValuesFlag() : void{
        $this->session->set()->preset(CameraPresetRegistry::PRESET_FREE)->removeIgnoreStartingValues()->send();
        $this->drain();

        $this->session->reapply();
        $sent = array_values(array_filter(
            $this->drain(),
            static fn(ClientboundPacket $pk) : bool => $pk instanceof CameraInstructionPacket
        ));
        self::assertCount(1, $sent);
        self::assertTrue($sent[0]->getSet()?->isIgnoringStartingValuesComponent());
    }

    public function testAimAssistStateIsReappliedAndReset() : void{
        $this->session->aimAssist()
            ->preset(DefaultAimAssistPresetIds::ENTITY_ONLY)
            ->viewAngle(30.0, 20.0)
            ->distance(8.0)
            ->send();

        $current = $this->session->getCurrentAimAssist();
        self::assertNotNull($current);
        self::assertSame(DefaultAimAssistPresetIds::ENTITY_ONLY, $current->getPresetId());
        $this->drain();

        $this->session->reapply();
        $resent = array_values(array_filter(
            $this->drain(),
            static fn(ClientboundPacket $pk) : bool => $pk instanceof CameraAimAssistPacket
        ));
        self::assertCount(1, $resent);
        self::assertSame(CameraAimAssistActionType::SET, $resent[0]->getActionType());
        self::assertSame(DefaultAimAssistPresetIds::ENTITY_ONLY, $resent[0]->getPresetId());

        $this->session->reset();
        $cleared = array_values(array_filter(
            $this->drain(),
            static fn(ClientboundPacket $pk) : bool => $pk instanceof CameraAimAssistPacket
        ));
        self::assertCount(1, $cleared);
        self::assertSame(CameraAimAssistActionType::CLEAR, $cleared[0]->getActionType());
        self::assertNull($this->session->getCurrentAimAssist());

        $this->session->reapply();
        self::assertSame([], array_filter(
            $this->drain(),
            static fn(ClientboundPacket $pk) : bool => $pk instanceof CameraAimAssistPacket
        ));
    }

    public function testClearingAimAssistForgetsTheState() : void{
        $this->session->aimAssist()->send();
        self::assertNotNull($this->session->getCurrentAimAssist());

        $this->session->aimAssist()->clear()->send();
        self::assertNull($this->session->getCurrentAimAssist());
    }

    /**
     * @return array<string, array{float, float}>
     */
    public static function invalidViewAngles() : array{
        return [
            "zero" => [0.0, 0.0],
            "negative" => [-10.0, 50.0],
            "not a number" => [NAN, 50.0],
            "infinite" => [50.0, INF]
        ];
    }

    #[DataProvider("invalidViewAngles")]
    public function testInvalidViewAngleIsRejected(float $horizontal, float $vertical) : void{
        $this->expectException(\InvalidArgumentException::class);
        $this->session->aimAssist()->viewAngle($horizontal, $vertical);
    }

    public function testViewAngleIsClampedToTheDocumentedRange() : void{
        $this->session->aimAssist()->viewAngle(5.0, 120.0)->send();

        $current = $this->session->getCurrentAimAssist();
        self::assertNotNull($current);
        self::assertSame(AimAssistBuilder::MIN_VIEW_ANGLE, $current->getViewAngle()->x);
        self::assertSame(AimAssistBuilder::MAX_VIEW_ANGLE, $current->getViewAngle()->y);
    }

    public function testViewAngleBoundsAreAccepted() : void{
        $this->session->aimAssist()
            ->viewAngle(AimAssistBuilder::MIN_VIEW_ANGLE, AimAssistBuilder::MAX_VIEW_ANGLE)
            ->send();

        $current = $this->session->getCurrentAimAssist();
        self::assertNotNull($current);
        self::assertSame(10.0, $current->getViewAngle()->x);
        self::assertSame(90.0, $current->getViewAngle()->y);
    }

    public function testPresetWithUnregisteredCategoryIsStillRegistered() : void{
        $preset = new CameraAimAssistPreset(
            "cameraapi_test:bad_preset",
            new CameraAimAssistPresetExclusionDefinition([], [], [], []),
            [],
            [new CameraAimAssistPresetItemSettings("minecraft:stick", "cameraapi_test:missing_category")],
            null,
            null
        );

        AimAssistPresetRegistry::registerPreset($preset);
        self::assertTrue(AimAssistPresetRegistry::isPresetRegistered("cameraapi_test:bad_preset"));
        AimAssistPresetRegistry::unregisterPreset("cameraapi_test:bad_preset");
    }

    public function testAimAssistRegistryUnregister() : void{
        AimAssistPresetRegistry::registerCategoryDirect("cameraapi_test:category", defaultBlockPriority: 1);
        AimAssistPresetRegistry::registerPresetDirect(
            "cameraapi_test:preset",
            defaultItemSettings: "cameraapi_test:category"
        );

        try{
            AimAssistPresetRegistry::unregisterCategory("cameraapi_test:category");
            self::fail("A category that is still used must not be removed");
        }catch(\LogicException){
            self::assertTrue(AimAssistPresetRegistry::isCategoryRegistered("cameraapi_test:category"));
        }

        self::assertTrue(AimAssistPresetRegistry::unregisterPreset("cameraapi_test:preset"));
        self::assertFalse(AimAssistPresetRegistry::unregisterPreset("cameraapi_test:preset"));
        self::assertTrue(AimAssistPresetRegistry::unregisterCategory("cameraapi_test:category"));
        self::assertFalse(AimAssistPresetRegistry::isCategoryRegistered("cameraapi_test:category"));
    }

    public function testAimAssistNamesAreNormalizedToLowercase() : void{
        AimAssistPresetRegistry::registerCategory(new CameraAimAssistCategory(
            "CameraAPI_Test:Cat",
            new CameraAimAssistCategoryPriorities([], [], [], [], null, 1)
        ));
        AimAssistPresetRegistry::registerPreset(new CameraAimAssistPreset(
            "CameraAPI_Test:Mixed",
            new CameraAimAssistPresetExclusionDefinition([], [], [], []),
            [],
            [new CameraAimAssistPresetItemSettings("minecraft:Stick", "CameraAPI_Test:CAT")],
            "CameraAPI_Test:Cat",
            "CAMERAAPI_TEST:cat"
        ));

        try{
            $category = AimAssistPresetRegistry::getCategory("cameraapi_test:CAT");
            self::assertSame("cameraapi_test:cat", $category?->getName());
            $preset = AimAssistPresetRegistry::getPreset("CAMERAAPI_TEST:MIXED");
            self::assertNotNull($preset);
            self::assertSame("cameraapi_test:mixed", $preset->getIdentifier());
            self::assertSame("cameraapi_test:cat", $preset->getItemSettings()[0]->getCategoryName());
            self::assertSame("minecraft:Stick", $preset->getItemSettings()[0]->getItemIdentifier());
            self::assertSame("cameraapi_test:cat", $preset->getDefaultItemSettings());
            self::assertSame("cameraapi_test:cat", $preset->getDefaultHandSettings());

            $packet = AimAssistPresetRegistry::createCameraAimAssistPresetsPacket();
            self::assertContains("cameraapi_test:mixed", array_map(
                static fn(CameraAimAssistPreset $p) => $p->getIdentifier(),
                $packet->getPresets()
            ));
            self::assertContains("cameraapi_test:cat", array_map(
                static fn(CameraAimAssistCategory $c) => $c->getName(),
                $packet->getCategories()
            ));

            $this->session->aimAssist()->preset("CameraAPI_Test:MIXED")->send();
            self::assertSame("cameraapi_test:mixed", $this->session->getCurrentAimAssist()?->getPresetId());
            self::assertSame("cameraapi_test:mixed", $this->sentOne(CameraAimAssistPacket::class)->getPresetId());
        }finally{
            AimAssistPresetRegistry::unregisterPreset("cameraapi_test:mixed");
            AimAssistPresetRegistry::unregisterCategory("cameraapi_test:cat");
        }
    }

    public function testUnregisteringAnAimAssistPresetClearsSessionsUsingIt() : void{
        AimAssistPresetRegistry::registerPresetDirect("cameraapi_test:gone");
        $session = CameraSessionManager::createSession($this->player);
        $this->setOnlinePlayers([$this->player]);
        $session->aimAssist()->preset("cameraapi_test:gone")->send();
        $this->sent = [];

        try{
            AimAssistPresetRegistry::registerPresetDirect("cameraapi_test:kept");
            AimAssistPresetRegistry::unregisterPreset("cameraapi_test:kept");
            self::assertNotNull($session->getCurrentAimAssist(), "an unrelated preset leaves the aim assist alone");
        }finally{
            AimAssistPresetRegistry::unregisterPreset("cameraapi_test:kept");
        }

        $this->sent = [];
        AimAssistPresetRegistry::unregisterPreset("cameraapi_test:gone");
        self::assertNull($session->getCurrentAimAssist());
        $clear = $this->sentOne(CameraAimAssistPacket::class);
        self::assertInstanceOf(CameraAimAssistPacket::class, $clear);
        self::assertSame(CameraAimAssistActionType::CLEAR, $clear->getActionType());
    }

    public function testAimAssistRegistryOnlyBroadcastsToPlayersWithASession() : void{
        $this->setOnlinePlayers([$this->player]);
        try{
            AimAssistPresetRegistry::registerPresetDirect("cameraapi_test:early");
            self::assertSame([], $this->sent);

            CameraSessionManager::createSession($this->player);
            AimAssistPresetRegistry::registerPresetDirect("cameraapi_test:later");
            self::assertCount(1, $this->sent);
            self::assertInstanceOf(CameraAimAssistPresetsPacket::class, $this->sent[0]);
        }finally{
            AimAssistPresetRegistry::unregisterPreset("cameraapi_test:early");
            AimAssistPresetRegistry::unregisterPreset("cameraapi_test:later");
        }
    }

    public function testBuiltInAimAssistEntriesCannotBeUnregistered() : void{
        foreach([DefaultAimAssistPresetIds::MINECRAFT_DEFAULT, DefaultAimAssistPresetIds::ENTITY_ONLY] as $id){
            try{
                AimAssistPresetRegistry::unregisterPreset(strtoupper($id));
                self::fail("Expected an InvalidArgumentException for $id");
            }catch(\InvalidArgumentException){
                self::assertTrue(AimAssistPresetRegistry::isPresetRegistered($id));
            }
        }
        foreach([
            DefaultAimAssistPresetIds::CATEGORY_BUCKET,
            DefaultAimAssistPresetIds::CATEGORY_EMPTY_HAND,
            DefaultAimAssistPresetIds::CATEGORY_DEFAULT,
            DefaultAimAssistPresetIds::CATEGORY_ENTITY_ONLY
        ] as $id){
            try{
                AimAssistPresetRegistry::unregisterCategory($id);
                self::fail("Expected an InvalidArgumentException for $id");
            }catch(\InvalidArgumentException){
                self::assertTrue(AimAssistPresetRegistry::isCategoryRegistered($id));
            }
        }
    }

    public function testBuiltInHudPresetsCannotBeUnregistered() : void{
        foreach([HudPresetRegistry::PRESET_DEFAULT, HudPresetRegistry::PRESET_CLEAR, "clear"] as $name){
            try{
                HudPresetRegistry::unregister($name);
                self::fail("Expected an InvalidArgumentException for $name");
            }catch(\InvalidArgumentException){
                self::assertTrue(HudPresetRegistry::isRegistered($name));
            }
        }
    }

    public function testHudRegistryUnregister() : void{
        HudPresetRegistry::register("cameraapi_test", new HudPreset());
        self::assertTrue(HudPresetRegistry::isRegistered("CAMERAAPI_TEST"));

        self::assertTrue(HudPresetRegistry::unregister("CameraAPI_Test"));
        self::assertFalse(HudPresetRegistry::isRegistered("cameraapi_test"));
        self::assertFalse(HudPresetRegistry::unregister("cameraapi_test"));
    }

    public function testConfigFallsBackToDefaults() : void{
        self::assertTrue(PluginConfig::fromConfig([])->enableCreatorCamerasExperiment);
        self::assertTrue(PluginConfig::fromConfig(["enable-creator-cameras-experiment" => "yes"])
            ->enableCreatorCamerasExperiment);
        self::assertFalse(PluginConfig::fromConfig(["enable-creator-cameras-experiment" => false])
            ->enableCreatorCamerasExperiment);
    }
}
