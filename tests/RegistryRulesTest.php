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

use kim\present\cameraapi\aimassist\AimAssistCategoryBuilder;
use kim\present\cameraapi\aimassist\AimAssistCategoryDefinition;
use kim\present\cameraapi\aimassist\AimAssistCategoryRegistry;
use kim\present\cameraapi\aimassist\AimAssistPresetBuilder;
use kim\present\cameraapi\aimassist\AimAssistPresetDefinition;
use kim\present\cameraapi\aimassist\AimAssistPresetRegistry;
use kim\present\cameraapi\camera\preset\CameraPresetBuilder;
use kim\present\cameraapi\camera\preset\CameraPresetRegistry;
use kim\present\cameraapi\camera\preset\PresetAimAssist;
use kim\present\cameraapi\command\CameraAimAssist;
use kim\present\cameraapi\command\CameraAimAssistPriority;
use kim\present\cameraapi\hud\HudPreset;
use kim\present\cameraapi\hud\HudPresetRegistry;
use kim\present\cameraapi\RegistrySync;
use kim\present\cameraapi\session\CameraSessionManager;
use kim\present\cameraapi\type\HudElement;
use pocketmine\network\mcpe\protocol\CameraAimAssistActorPriorityPacket;
use pocketmine\network\mcpe\protocol\CameraAimAssistPacket;
use pocketmine\network\mcpe\protocol\CameraAimAssistPresetsPacket;
use pocketmine\network\mcpe\protocol\ClientboundPacket;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistActionType;

/**
 * The aim assist and HUD registries follow the same rules as the camera preset registry: register() rejects a taken
 * name, replace() needs a registered one, names are lowercase, built-in entries are protected.
 */
final class RegistryRulesTest extends PacketTestCase{

    protected function tearDown() : void{
        foreach(["cameraapi_test:mixed", "cameraapi_test:preset", "cameraapi_test:gone", "cameraapi_test:kept",
            "cameraapi_test:early", "cameraapi_test:later", "cameraapi_test:bad_preset", "cameraapi_test:bulk1",
            "cameraapi_test:bulk2"] as $name){
            AimAssistPresetRegistry::unregister($name);
        }
        foreach(["cameraapi_test:cat", "cameraapi_test:category", "cameraapi_test:cat1", "cameraapi_test:cat2",
            "cameraapi_test:bulk1", "cameraapi_test:bulk2"] as $name){
            AimAssistCategoryRegistry::unregister($name);
        }
        HudPresetRegistry::unregister("cameraapi_test");
        HudPresetRegistry::unregister("cameraapi_test_a");
        HudPresetRegistry::unregister("cameraapi_test_b");
        parent::tearDown();
    }

    public function testPresetWithUnregisteredCategoryIsStillRegistered() : void{
        AimAssistPresetRegistry::register(
            new AimAssistPresetDefinition(
                "cameraapi_test:bad_preset",
                itemSettings: ["minecraft:stick" => "cameraapi_test:missing_category"]
            )
        );
        self::assertTrue(AimAssistPresetRegistry::has("cameraapi_test:bad_preset"));
    }

    public function testAimAssistRegistriesUnregister() : void{
        AimAssistCategoryRegistry::register(
            new AimAssistCategoryDefinition("cameraapi_test:category", defaultBlockPriority: 1)
        );
        AimAssistPresetRegistry::register(
            new AimAssistPresetDefinition("cameraapi_test:preset", defaultItemSettings: "cameraapi_test:category")
        );

        try{
            AimAssistCategoryRegistry::unregister("cameraapi_test:category");
            self::fail("A category that is still used must not be removed");
        }catch(\LogicException){
            self::assertTrue(AimAssistCategoryRegistry::has("cameraapi_test:category"));
        }

        self::assertTrue(AimAssistPresetRegistry::unregister("cameraapi_test:preset"));
        self::assertFalse(AimAssistPresetRegistry::unregister("cameraapi_test:preset"));
        self::assertTrue(AimAssistCategoryRegistry::unregister("cameraapi_test:category"));
        self::assertFalse(AimAssistCategoryRegistry::has("cameraapi_test:category"));
    }

    public function testRegisterRejectsATakenNameAndReplaceNeedsOne() : void{
        AimAssistPresetRegistry::register(new AimAssistPresetDefinition("cameraapi_test:preset"));

        try{
            AimAssistPresetRegistry::register(new AimAssistPresetDefinition("CameraAPI_Test:PRESET"));
            self::fail("Expected an InvalidArgumentException");
        }catch(\InvalidArgumentException){
            $this->addToAssertionCount(1);
        }

        AimAssistPresetRegistry::replace(
            new AimAssistPresetDefinition("cameraapi_test:preset", exclusionEntities: ["minecraft:cow"])
        );
        self::assertSame(
            ["minecraft:cow"],
            AimAssistPresetRegistry::get("cameraapi_test:preset")?->getExclusionEntities()
        );

        try{
            AimAssistPresetRegistry::replace(new AimAssistPresetDefinition("cameraapi_test:never"));
            self::fail("Expected an InvalidArgumentException");
        }catch(\InvalidArgumentException){
            self::assertFalse(AimAssistPresetRegistry::has("cameraapi_test:never"));
        }

        AimAssistCategoryRegistry::register(new AimAssistCategoryDefinition("cameraapi_test:cat"));
        $this->expectException(\InvalidArgumentException::class);
        AimAssistCategoryRegistry::register(new AimAssistCategoryDefinition("cameraapi_test:CAT"));
    }

    public function testReplaceKeepsThePositionInTheList() : void{
        AimAssistPresetRegistry::register(new AimAssistPresetDefinition("cameraapi_test:preset"));
        AimAssistPresetRegistry::register(new AimAssistPresetDefinition("cameraapi_test:kept"));
        $index = AimAssistPresetRegistry::getIndex("cameraapi_test:preset");

        AimAssistPresetRegistry::replace(
            new AimAssistPresetDefinition("cameraapi_test:preset", liquidTargetingList: ["x"])
        );

        self::assertSame($index, AimAssistPresetRegistry::getIndex("cameraapi_test:preset"));
        self::assertSame(["x"], AimAssistPresetRegistry::get("cameraapi_test:preset")?->getLiquidTargetingList());
    }

    public function testAimAssistNamesAreNormalizedToLowercase() : void{
        AimAssistCategoryRegistry::register(
            new AimAssistCategoryDefinition("CameraAPI_Test:Cat", defaultBlockPriority: 1)
        );
        AimAssistPresetRegistry::register(new AimAssistPresetDefinition(
            "CameraAPI_Test:Mixed",
            itemSettings: ["minecraft:Stick" => "CameraAPI_Test:CAT"],
            defaultItemSettings: "CameraAPI_Test:Cat",
            defaultHandSettings: "CAMERAAPI_TEST:cat"
        ));

        $category = AimAssistCategoryRegistry::get("cameraapi_test:CAT");
        self::assertSame("cameraapi_test:cat", $category?->getName());
        $preset = AimAssistPresetRegistry::get("CAMERAAPI_TEST:MIXED");
        self::assertNotNull($preset);
        self::assertSame("cameraapi_test:mixed", $preset->getName());
        self::assertSame(["minecraft:Stick" => "cameraapi_test:cat"], $preset->getItemSettings());
        self::assertSame("cameraapi_test:cat", $preset->getDefaultItemSettings());
        self::assertSame("cameraapi_test:cat", $preset->getDefaultHandSettings());
        self::assertArrayHasKey("cameraapi_test:mixed", AimAssistPresetRegistry::getAll());

        $packet = RegistrySync::createAimAssistPresetsPacket();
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

    public function testAimAssistPresetUsedByACameraPresetCannotBeUnregistered() : void{
        AimAssistPresetRegistry::register(new AimAssistPresetDefinition("cameraapi_test:referenced"));
        CameraPresetRegistry::register(
            CameraPresetBuilder::create("cameraapi_test:aiming")
                ->aimAssist(new PresetAimAssist(" CameraAPI_Test:Referenced "))
                ->build()
        );
        try{
            try{
                AimAssistPresetRegistry::unregister("CAMERAAPI_TEST:REFERENCED");
                self::fail("Expected a LogicException");
            }catch(\LogicException $e){
                self::assertStringContainsString("cameraapi_test:referenced", $e->getMessage());
                self::assertStringContainsString("cameraapi_test:aiming", $e->getMessage());
            }
            self::assertTrue(AimAssistPresetRegistry::has("cameraapi_test:referenced"));
        }finally{
            CameraPresetRegistry::unregister("cameraapi_test:aiming");
        }

        self::assertTrue(AimAssistPresetRegistry::unregister("cameraapi_test:referenced"));
    }

    public function testUnregisteringAnAimAssistPresetClearsSessionsUsingIt() : void{
        AimAssistPresetRegistry::register(new AimAssistPresetDefinition("cameraapi_test:gone"));
        $session = CameraSessionManager::createSession($this->player);
        $this->setOnlinePlayers([$this->player]);
        $session->apply(CameraAimAssist::preset("cameraapi_test:gone"));
        $this->sent = [];

        AimAssistPresetRegistry::register(new AimAssistPresetDefinition("cameraapi_test:kept"));
        AimAssistPresetRegistry::unregister("cameraapi_test:kept");
        self::assertNotNull($session->getAimAssistPreset(), "an unrelated preset leaves the aim assist alone");

        $this->sent = [];
        AimAssistPresetRegistry::unregister("cameraapi_test:gone");
        self::assertNull($session->getAimAssistPreset());
        $clear = $this->sentOne(CameraAimAssistPacket::class);
        self::assertInstanceOf(CameraAimAssistPacket::class, $clear);
        self::assertSame(CameraAimAssistActionType::CLEAR, $clear->getActionType());
        CameraSessionManager::removeSession($this->player);
    }

    public function testAimAssistRegistriesOnlyBroadcastToPlayersWithASession() : void{
        $this->setOnlinePlayers([$this->player]);
        AimAssistPresetRegistry::register(new AimAssistPresetDefinition("cameraapi_test:early"));
        self::assertSame([], $this->sent);

        CameraSessionManager::createSession($this->player);
        AimAssistPresetRegistry::register(new AimAssistPresetDefinition("cameraapi_test:later"));
        self::assertCount(1, $this->sent);
        self::assertInstanceOf(CameraAimAssistPresetsPacket::class, $this->sent[0]);
        CameraSessionManager::removeSession($this->player);
    }

    public function testBuiltInAimAssistEntriesCannotBeReplacedOrUnregistered() : void{
        foreach([AimAssistPresetRegistry::PRESET_DEFAULT, AimAssistPresetRegistry::PRESET_ENTITY_ONLY] as $id){
            foreach([
                static fn() => AimAssistPresetRegistry::unregister(strtoupper($id)),
                static fn() => AimAssistPresetRegistry::replace(new AimAssistPresetDefinition($id))
            ] as $change){
                try{
                    $change();
                    self::fail("Expected an InvalidArgumentException for $id");
                }catch(\InvalidArgumentException){
                    self::assertTrue(AimAssistPresetRegistry::has($id));
                }
            }
        }
        foreach([
            AimAssistCategoryRegistry::CATEGORY_BUCKET,
            AimAssistCategoryRegistry::CATEGORY_EMPTY_HAND,
            AimAssistCategoryRegistry::CATEGORY_DEFAULT,
            AimAssistCategoryRegistry::CATEGORY_ENTITY_ONLY
        ] as $id){
            foreach([
                static fn() => AimAssistCategoryRegistry::unregister($id),
                static fn() => AimAssistCategoryRegistry::replace(new AimAssistCategoryDefinition($id))
            ] as $change){
                try{
                    $change();
                    self::fail("Expected an InvalidArgumentException for $id");
                }catch(\InvalidArgumentException){
                    self::assertTrue(AimAssistCategoryRegistry::has($id));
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

    public function testAimAssistRegisterAllSendsOnceAndIsAtomic() : void{
        CameraSessionManager::createSession($this->player);
        $this->setOnlinePlayers([$this->player]);

        AimAssistCategoryRegistry::registerAll(
            AimAssistCategoryBuilder::create("cameraapi_test:bulk1")->build(),
            AimAssistCategoryBuilder::create("cameraapi_test:bulk2")->build()
        );
        self::assertCount(1, $this->sent, "the lists are sent once for the whole call");
        AimAssistPresetRegistry::registerAll(
            AimAssistPresetBuilder::create("cameraapi_test:bulk1")->build(),
            AimAssistPresetBuilder::create("cameraapi_test:bulk2")->build()
        );
        self::assertCount(2, $this->sent);
        self::assertTrue(AimAssistPresetRegistry::has("cameraapi_test:bulk2"));

        $this->sent = [];
        foreach([
            static fn() => AimAssistCategoryRegistry::registerAll(
                AimAssistCategoryBuilder::create("cameraapi_test:cat")->build(),
                AimAssistCategoryBuilder::create("cameraapi_test:bulk1")->build()
            ),
            static fn() => AimAssistPresetRegistry::registerAll(
                AimAssistPresetBuilder::create("cameraapi_test:preset")->build(),
                AimAssistPresetBuilder::create("cameraapi_test:bulk1")->build()
            )
        ] as $registerAll){
            try{
                $registerAll();
                self::fail("Expected an InvalidArgumentException");
            }catch(\InvalidArgumentException){
                $this->addToAssertionCount(1);
            }
        }
        self::assertFalse(AimAssistCategoryRegistry::has("cameraapi_test:cat"));
        self::assertFalse(AimAssistPresetRegistry::has("cameraapi_test:preset"));
        self::assertSame([], $this->sent, "a failed call sends nothing");
        CameraSessionManager::removeSession($this->player);
    }

    public function testHudRegisterAllIsAtomic() : void{
        HudPresetRegistry::registerAll(
            HudPreset::create("cameraapi_test_a", HudElement::HEALTH),
            HudPreset::create("cameraapi_test_b")
        );
        self::assertTrue(HudPresetRegistry::has("cameraapi_test_a"));
        self::assertTrue(HudPresetRegistry::has("cameraapi_test_b"));

        HudPresetRegistry::unregister("cameraapi_test_b");
        try{
            HudPresetRegistry::registerAll(
                HudPreset::create("cameraapi_test_b"),
                HudPreset::create("cameraapi_test_a")
            );
            self::fail("Expected an InvalidArgumentException");
        }catch(\InvalidArgumentException){
            self::assertFalse(HudPresetRegistry::has("cameraapi_test_b"), "none of the presets is registered");
        }
    }

    /**
     * @return list<CameraAimAssistActorPriorityPacket>
     */
    private function sentPriorities() : array{
        return array_values(array_filter(
            $this->sent,
            static fn(ClientboundPacket $pk) : bool => $pk instanceof CameraAimAssistActorPriorityPacket
        ));
    }

    public function testAimAssistPriorityFollowsTheListsWhenTheyChange() : void{
        AimAssistCategoryRegistry::register(
            AimAssistCategoryBuilder::create("cameraapi_test:cat1")->entity("minecraft:cow", 10)->build()
        );
        AimAssistCategoryRegistry::register(
            AimAssistCategoryBuilder::create("cameraapi_test:cat2")->entity("minecraft:pig", 10)->build()
        );
        $session = CameraSessionManager::createSession($this->player);
        $this->setOnlinePlayers([$this->player]);
        $session->apply(CameraAimAssistPriority::create()->withActor(
            AimAssistPresetRegistry::PRESET_DEFAULT,
            "cameraapi_test:cat2",
            "minecraft:pig",
            70
        ));
        $before = $this->sentPriorities()[0]->getPriorityData()[0];
        $this->sent = [];

        // The category in front of it is removed, so the position of cat2 shifts by one
        AimAssistCategoryRegistry::unregister("cameraapi_test:cat1");
        $resent = $this->sentPriorities();
        self::assertCount(1, $resent, "the priority is sent again after the new lists");
        self::assertInstanceOf(CameraAimAssistPresetsPacket::class, $this->sent[0]);
        $after = $resent[0]->getPriorityData()[0];
        self::assertSame($before->getCategoryIndex() - 1, $after->getCategoryIndex());
        self::assertSame($before->getPresetIndex(), $after->getPresetIndex());
        self::assertSame(70, $after->getPriority());

        // reapply() sends it as well
        $this->sent = [];
        $session->reapply();
        self::assertCount(1, $this->sentPriorities());

        // The category is gone, so nothing is left to override: an empty list takes the old overrides back
        $this->sent = [];
        AimAssistCategoryRegistry::unregister("cameraapi_test:cat2");
        $resent = $this->sentPriorities();
        self::assertCount(1, $resent);
        self::assertSame([], $resent[0]->getPriorityData());
        $this->sent = [];
        $session->reapply();
        self::assertSame([], $this->sentPriorities(), "nothing is remembered any more");
        CameraSessionManager::removeSession($this->player);
    }

    public function testClearTakesTheAimAssistPriorityBackAndForgetsIt() : void{
        AimAssistCategoryRegistry::register(
            AimAssistCategoryBuilder::create("cameraapi_test:cat2")->entity("minecraft:cow", 10)->build()
        );
        $this->session->apply(CameraAimAssistPriority::create()->withActor(
            AimAssistPresetRegistry::PRESET_DEFAULT,
            "cameraapi_test:cat2",
            "minecraft:cow",
            70
        ));
        $this->sent = [];

        $clear = CameraAimAssistPriority::clear();
        self::assertTrue($clear->isEmpty());
        self::assertSame([], $clear->getRequirements());
        $this->session->apply($clear);
        $sent = $this->sentPriorities();
        self::assertCount(1, $sent);
        self::assertSame([], $sent[0]->getPriorityData());

        $this->sent = [];
        $this->session->reapply();
        self::assertSame([], $this->sentPriorities(), "nothing is remembered any more");
    }

    public function testResetTakesTheAimAssistPriorityBack() : void{
        AimAssistCategoryRegistry::register(
            AimAssistCategoryBuilder::create("cameraapi_test:cat1")->entity("minecraft:cow", 10)->build()
        );
        $this->session->apply(CameraAimAssistPriority::create()->withActor(
            AimAssistPresetRegistry::PRESET_DEFAULT,
            "cameraapi_test:cat1",
            "minecraft:cow",
            70
        ));
        $this->sent = [];

        $this->session->reset();
        $sent = $this->sentPriorities();
        self::assertCount(1, $sent);
        self::assertSame([], $sent[0]->getPriorityData());

        $this->sent = [];
        $this->session->reset();
        self::assertSame([], $this->sentPriorities(), "nothing is left to take back");
    }

    public function testBuiltInHudPresetsShowEverythingOrNothing() : void{
        $default = HudPresetRegistry::get(HudPresetRegistry::PRESET_DEFAULT);
        self::assertSame(HudElement::cases(), $default?->getVisibleElements());
        $clear = HudPresetRegistry::get(HudPresetRegistry::PRESET_CLEAR);
        self::assertSame([], $clear?->getVisibleElements());
    }
}
