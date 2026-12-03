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

use kim\present\cameraapi\aimassist\AimAssistCategoryDefinition;
use kim\present\cameraapi\aimassist\AimAssistPresetDefinition;
use kim\present\cameraapi\aimassist\AimAssistRegistry;
use kim\present\cameraapi\aimassist\DefaultAimAssistPresetIds;
use kim\present\cameraapi\command\CameraAimAssist;
use kim\present\cameraapi\hud\HudPreset;
use kim\present\cameraapi\hud\HudPresetRegistry;
use kim\present\cameraapi\session\CameraSessionManager;
use kim\present\cameraapi\type\HudElement;
use pocketmine\network\mcpe\protocol\CameraAimAssistPacket;
use pocketmine\network\mcpe\protocol\CameraAimAssistPresetsPacket;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistActionType;

/**
 * The aim assist and HUD registries follow the same rules as the camera preset registry: register() rejects a taken
 * name, replace() needs a registered one, names are lowercase, built-in entries are protected.
 */
final class RegistryRulesTest extends PacketTestCase{

    protected function tearDown() : void{
        foreach(["cameraapi_test:mixed", "cameraapi_test:preset", "cameraapi_test:gone", "cameraapi_test:kept",
            "cameraapi_test:early", "cameraapi_test:later", "cameraapi_test:bad_preset"] as $name){
            AimAssistRegistry::unregisterPreset($name);
        }
        foreach(["cameraapi_test:cat", "cameraapi_test:category"] as $name){
            AimAssistRegistry::unregisterCategory($name);
        }
        HudPresetRegistry::unregister("cameraapi_test");
        parent::tearDown();
    }

    public function testPresetWithUnregisteredCategoryIsStillRegistered() : void{
        AimAssistRegistry::registerPreset(
            new AimAssistPresetDefinition(
                "cameraapi_test:bad_preset",
                itemSettings: ["minecraft:stick" => "cameraapi_test:missing_category"]
            )
        );
        self::assertTrue(AimAssistRegistry::hasPreset("cameraapi_test:bad_preset"));
    }

    public function testAimAssistRegistryUnregister() : void{
        AimAssistRegistry::registerCategory(
            new AimAssistCategoryDefinition("cameraapi_test:category", defaultBlockPriority: 1)
        );
        AimAssistRegistry::registerPreset(
            new AimAssistPresetDefinition("cameraapi_test:preset", defaultItemSettings: "cameraapi_test:category")
        );

        try{
            AimAssistRegistry::unregisterCategory("cameraapi_test:category");
            self::fail("A category that is still used must not be removed");
        }catch(\LogicException){
            self::assertTrue(AimAssistRegistry::hasCategory("cameraapi_test:category"));
        }

        self::assertTrue(AimAssistRegistry::unregisterPreset("cameraapi_test:preset"));
        self::assertFalse(AimAssistRegistry::unregisterPreset("cameraapi_test:preset"));
        self::assertTrue(AimAssistRegistry::unregisterCategory("cameraapi_test:category"));
        self::assertFalse(AimAssistRegistry::hasCategory("cameraapi_test:category"));
    }

    public function testRegisterRejectsATakenNameAndReplaceNeedsOne() : void{
        AimAssistRegistry::registerPreset(new AimAssistPresetDefinition("cameraapi_test:preset"));

        try{
            AimAssistRegistry::registerPreset(new AimAssistPresetDefinition("CameraAPI_Test:PRESET"));
            self::fail("Expected an InvalidArgumentException");
        }catch(\InvalidArgumentException){
            $this->addToAssertionCount(1);
        }

        AimAssistRegistry::replacePreset(
            new AimAssistPresetDefinition("cameraapi_test:preset", exclusionEntities: ["minecraft:cow"])
        );
        self::assertSame(
            ["minecraft:cow"],
            AimAssistRegistry::getPreset("cameraapi_test:preset")?->getExclusionEntities()
        );

        try{
            AimAssistRegistry::replacePreset(new AimAssistPresetDefinition("cameraapi_test:never"));
            self::fail("Expected an InvalidArgumentException");
        }catch(\InvalidArgumentException){
            self::assertFalse(AimAssistRegistry::hasPreset("cameraapi_test:never"));
        }

        AimAssistRegistry::registerCategory(new AimAssistCategoryDefinition("cameraapi_test:cat"));
        $this->expectException(\InvalidArgumentException::class);
        AimAssistRegistry::registerCategory(new AimAssistCategoryDefinition("cameraapi_test:CAT"));
    }

    public function testReplaceKeepsThePositionInTheList() : void{
        AimAssistRegistry::registerPreset(new AimAssistPresetDefinition("cameraapi_test:preset"));
        AimAssistRegistry::registerPreset(new AimAssistPresetDefinition("cameraapi_test:kept"));
        $index = AimAssistRegistry::getPresetIndex("cameraapi_test:preset");

        AimAssistRegistry::replacePreset(
            new AimAssistPresetDefinition("cameraapi_test:preset", liquidTargetingList: ["x"])
        );

        self::assertSame($index, AimAssistRegistry::getPresetIndex("cameraapi_test:preset"));
        self::assertSame(["x"], AimAssistRegistry::getPreset("cameraapi_test:preset")?->getLiquidTargetingList());
    }

    public function testAimAssistNamesAreNormalizedToLowercase() : void{
        AimAssistRegistry::registerCategory(
            new AimAssistCategoryDefinition("CameraAPI_Test:Cat", defaultBlockPriority: 1)
        );
        AimAssistRegistry::registerPreset(new AimAssistPresetDefinition(
            "CameraAPI_Test:Mixed",
            itemSettings: ["minecraft:Stick" => "CameraAPI_Test:CAT"],
            defaultItemSettings: "CameraAPI_Test:Cat",
            defaultHandSettings: "CAMERAAPI_TEST:cat"
        ));

        $category = AimAssistRegistry::getCategory("cameraapi_test:CAT");
        self::assertSame("cameraapi_test:cat", $category?->getName());
        $preset = AimAssistRegistry::getPreset("CAMERAAPI_TEST:MIXED");
        self::assertNotNull($preset);
        self::assertSame("cameraapi_test:mixed", $preset->getName());
        self::assertSame(["minecraft:Stick" => "cameraapi_test:cat"], $preset->getItemSettings());
        self::assertSame("cameraapi_test:cat", $preset->getDefaultItemSettings());
        self::assertSame("cameraapi_test:cat", $preset->getDefaultHandSettings());
        self::assertArrayHasKey("cameraapi_test:mixed", AimAssistRegistry::getPresets());

        $packet = AimAssistRegistry::createCameraAimAssistPresetsPacket();
        self::assertContains("cameraapi_test:mixed", array_map(
            static fn($p) => $p->getIdentifier(),
            $packet->getPresets()
        ));
        self::assertContains("cameraapi_test:cat", array_map(
            static fn($c) => $c->getName(),
            $packet->getCategories()
        ));

        $this->session->apply(CameraAimAssist::preset("CameraAPI_Test:MIXED"));
        self::assertSame("cameraapi_test:mixed", $this->session->getAimAssistPreset());
        self::assertSame("cameraapi_test:mixed", $this->sentOne(CameraAimAssistPacket::class)->getPresetId());
    }

    public function testUnregisteringAnAimAssistPresetClearsSessionsUsingIt() : void{
        AimAssistRegistry::registerPreset(new AimAssistPresetDefinition("cameraapi_test:gone"));
        $session = CameraSessionManager::createSession($this->player);
        $this->setOnlinePlayers([$this->player]);
        $session->apply(CameraAimAssist::preset("cameraapi_test:gone"));
        $this->sent = [];

        AimAssistRegistry::registerPreset(new AimAssistPresetDefinition("cameraapi_test:kept"));
        AimAssistRegistry::unregisterPreset("cameraapi_test:kept");
        self::assertNotNull($session->getAimAssistPreset(), "an unrelated preset leaves the aim assist alone");

        $this->sent = [];
        AimAssistRegistry::unregisterPreset("cameraapi_test:gone");
        self::assertNull($session->getAimAssistPreset());
        $clear = $this->sentOne(CameraAimAssistPacket::class);
        self::assertInstanceOf(CameraAimAssistPacket::class, $clear);
        self::assertSame(CameraAimAssistActionType::CLEAR, $clear->getActionType());
        CameraSessionManager::removeSession($this->player);
    }

    public function testAimAssistRegistryOnlyBroadcastsToPlayersWithASession() : void{
        $this->setOnlinePlayers([$this->player]);
        AimAssistRegistry::registerPreset(new AimAssistPresetDefinition("cameraapi_test:early"));
        self::assertSame([], $this->sent);

        CameraSessionManager::createSession($this->player);
        AimAssistRegistry::registerPreset(new AimAssistPresetDefinition("cameraapi_test:later"));
        self::assertCount(1, $this->sent);
        self::assertInstanceOf(CameraAimAssistPresetsPacket::class, $this->sent[0]);
        CameraSessionManager::removeSession($this->player);
    }

    public function testBuiltInAimAssistEntriesCannotBeReplacedOrUnregistered() : void{
        foreach([DefaultAimAssistPresetIds::MINECRAFT_DEFAULT, DefaultAimAssistPresetIds::ENTITY_ONLY] as $id){
            foreach([
                static fn() => AimAssistRegistry::unregisterPreset(strtoupper($id)),
                static fn() => AimAssistRegistry::replacePreset(new AimAssistPresetDefinition($id))
            ] as $change){
                try{
                    $change();
                    self::fail("Expected an InvalidArgumentException for $id");
                }catch(\InvalidArgumentException){
                    self::assertTrue(AimAssistRegistry::hasPreset($id));
                }
            }
        }
        foreach([
            DefaultAimAssistPresetIds::CATEGORY_BUCKET,
            DefaultAimAssistPresetIds::CATEGORY_EMPTY_HAND,
            DefaultAimAssistPresetIds::CATEGORY_DEFAULT,
            DefaultAimAssistPresetIds::CATEGORY_ENTITY_ONLY
        ] as $id){
            foreach([
                static fn() => AimAssistRegistry::unregisterCategory($id),
                static fn() => AimAssistRegistry::replaceCategory(new AimAssistCategoryDefinition($id))
            ] as $change){
                try{
                    $change();
                    self::fail("Expected an InvalidArgumentException for $id");
                }catch(\InvalidArgumentException){
                    self::assertTrue(AimAssistRegistry::hasCategory($id));
                }
            }
        }
    }

    public function testBuiltInHudPresetsCannotBeReplacedOrUnregistered() : void{
        foreach([HudPresetRegistry::PRESET_DEFAULT, HudPresetRegistry::PRESET_CLEAR, "CLEAR"] as $name){
            foreach([
                static fn() => HudPresetRegistry::unregister($name),
                static fn() => HudPresetRegistry::replace(HudPreset::create($name))
            ] as $change){
                try{
                    $change();
                    self::fail("Expected an InvalidArgumentException for $name");
                }catch(\InvalidArgumentException){
                    self::assertTrue(HudPresetRegistry::has($name));
                }
            }
        }
    }

    public function testHudRegistryRules() : void{
        HudPresetRegistry::register(HudPreset::create("CameraAPI_Test", HudElement::HEALTH));
        self::assertTrue(HudPresetRegistry::has("CAMERAAPI_TEST"));
        self::assertArrayHasKey("cameraapi_test", HudPresetRegistry::getAll());

        try{
            HudPresetRegistry::register(HudPreset::create("cameraapi_test"));
            self::fail("Expected an InvalidArgumentException");
        }catch(\InvalidArgumentException){
            $this->addToAssertionCount(1);
        }

        HudPresetRegistry::replace(HudPreset::create("cameraapi_test", HudElement::XP, HudElement::FOOD));
        self::assertSame(
            [HudElement::XP, HudElement::FOOD],
            HudPresetRegistry::get("cameraapi_test")?->getVisibleElements()
        );

        self::assertTrue(HudPresetRegistry::unregister("CameraAPI_Test"));
        self::assertFalse(HudPresetRegistry::has("cameraapi_test"));
        self::assertFalse(HudPresetRegistry::unregister("cameraapi_test"));

        $this->expectException(\InvalidArgumentException::class);
        HudPresetRegistry::replace(HudPreset::create("cameraapi_test"));
    }

    public function testBuiltInHudPresetsShowEverythingOrNothing() : void{
        $default = HudPresetRegistry::get(HudPresetRegistry::PRESET_DEFAULT);
        self::assertSame(HudElement::cases(), $default?->getVisibleElements());
        $clear = HudPresetRegistry::get(HudPresetRegistry::PRESET_CLEAR);
        self::assertSame([], $clear?->getVisibleElements());
    }
}
