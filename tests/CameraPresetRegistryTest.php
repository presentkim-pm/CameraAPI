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

use kim\present\cameraapi\camera\preset\CameraPresetBuilder;
use kim\present\cameraapi\camera\preset\CameraPresetRegistry;
use kim\present\cameraapi\command\CameraSet;
use kim\present\cameraapi\RegistrySync;
use kim\present\cameraapi\session\CameraSessionManager;
use pocketmine\network\mcpe\protocol\CameraInstructionPacket;
use pocketmine\network\mcpe\protocol\CameraPresetsPacket;

/**
 * Covers the preset registry rules: parent validation, name normalization and the network ID bookkeeping of
 * unregister() and registerAll().
 */
final class CameraPresetRegistryTest extends PacketTestCase{

    /** @var list<string> */
    private array $registered = [];

    protected function tearDown() : void{
        // children were registered after their parents, so remove in reverse order
        foreach(array_reverse($this->registered) as $name){
            CameraPresetRegistry::unregister($name);
        }
        parent::tearDown();
    }

    private function register(string $name, string $parent = "") : void{
        CameraPresetRegistry::register(CameraPresetBuilder::create($name)->parent($parent)->build());
        $this->registered[] = $name;
    }

    public function testUnregisteredParentIsStillRegistered() : void{
        CameraPresetRegistry::register(
            CameraPresetBuilder::create("cameraapi_test:orphan")->parent("cameraapi_test:nothing")->build()
        );
        self::assertSame("cameraapi_test:nothing", CameraPresetRegistry::get("cameraapi_test:orphan")?->getParent());
        CameraPresetRegistry::unregister("cameraapi_test:orphan");
    }

    public function testVanillaAndCustomParentsAreAccepted() : void{
        $this->register("cameraapi_test:a", CameraPresetRegistry::PRESET_FREE);
        $this->register("cameraapi_test:b", "CameraAPI_Test:A"); // case-insensitive

        self::assertTrue(CameraPresetRegistry::has("cameraapi_test:b"));
        self::assertSame("cameraapi_test:a", CameraPresetRegistry::get("cameraapi_test:b")?->getParent());
    }

    public function testNameIsNormalizedForRegistryAndPacket() : void{
        $this->register("CameraAPI_Test:Mixed");

        $data = CameraPresetRegistry::get("cameraapi_test:MIXED");
        self::assertNotNull($data);
        self::assertSame("cameraapi_test:mixed", $data->getName());

        $names = array_map(
            static fn($preset) => $preset->getName(),
            RegistrySync::createCameraPresetsPacket()->getPresets()
        );
        self::assertContains("cameraapi_test:mixed", $names);
        self::assertNotContains("CameraAPI_Test:Mixed", $names);
    }

    public function testDuplicateRegistrationStillThrows() : void{
        $this->register("cameraapi_test:dup");

        $this->expectException(\InvalidArgumentException::class);
        CameraPresetRegistry::register(CameraPresetBuilder::create("CAMERAAPI_TEST:DUP")->build());
    }

    public function testUnregisterRecalculatesIds() : void{
        $this->register("cameraapi_test:first");
        $this->register("cameraapi_test:second");
        $this->register("cameraapi_test:third");
        $firstId = CameraPresetRegistry::getNetworkId("cameraapi_test:first");
        self::assertNotNull($firstId);
        self::assertSame($firstId + 2, CameraPresetRegistry::getNetworkId("cameraapi_test:third"));

        self::assertTrue(CameraPresetRegistry::unregister("cameraapi_test:second"));

        self::assertNull(CameraPresetRegistry::get("cameraapi_test:second"));
        self::assertSame($firstId, CameraPresetRegistry::getNetworkId("cameraapi_test:first"));
        self::assertSame($firstId + 1, CameraPresetRegistry::getNetworkId("cameraapi_test:third"));
        self::assertFalse(CameraPresetRegistry::unregister("cameraapi_test:second"));

        // the packet order has to match the IDs
        $presets = RegistrySync::createCameraPresetsPacket()->getPresets();
        self::assertSame("cameraapi_test:third", $presets[$firstId + 1]->getName());
        $this->registered = ["cameraapi_test:first", "cameraapi_test:third"];
    }

    public function testVanillaPresetsAndParentsCannotBeUnregistered() : void{
        try{
            CameraPresetRegistry::unregister(CameraPresetRegistry::PRESET_FREE);
            self::fail("Expected an InvalidArgumentException");
        }catch(\InvalidArgumentException){
            self::assertTrue(CameraPresetRegistry::has(CameraPresetRegistry::PRESET_FREE));
        }

        $this->register("cameraapi_test:parent");
        $this->register("cameraapi_test:child", "cameraapi_test:parent");
        $this->expectException(\LogicException::class);
        CameraPresetRegistry::unregister("cameraapi_test:parent");
    }

    public function testRegisterAllAssignsSequentialIds() : void{
        CameraPresetRegistry::registerAll(
            CameraPresetBuilder::create("cameraapi_test:batch1")->build(),
            CameraPresetBuilder::create("cameraapi_test:batch2")->parent("cameraapi_test:batch1")->build()
        );
        $this->registered = ["cameraapi_test:batch1", "cameraapi_test:batch2"];

        $first = CameraPresetRegistry::getNetworkId("cameraapi_test:batch1");
        self::assertNotNull($first);
        self::assertSame($first + 1, CameraPresetRegistry::getNetworkId("cameraapi_test:batch2"));
    }

    public function testRegisterAllIsAllOrNothing() : void{
        $count = count(CameraPresetRegistry::getAll());

        try{
            CameraPresetRegistry::registerAll(
                CameraPresetBuilder::create("cameraapi_test:ok")->build(),
                CameraPresetBuilder::create("cameraapi_test:ok")->build()
            );
            self::fail("Expected an InvalidArgumentException");
        }catch(\InvalidArgumentException){
            self::assertCount($count, CameraPresetRegistry::getAll());
            self::assertFalse(CameraPresetRegistry::has("cameraapi_test:ok"));
        }

        // the next registration still gets the next free ID
        $this->register("cameraapi_test:after");
        self::assertSame($count, CameraPresetRegistry::getNetworkId("cameraapi_test:after"));
    }

    public function testUnregisterClearsTheCameraOfSessionsUsingThePreset() : void{
        $this->register("cameraapi_test:shot");
        $this->register("cameraapi_test:other");
        $session = CameraSessionManager::createSession($this->player);
        $this->setOnlinePlayers([$this->player]);
        $session->apply(CameraSet::preset("cameraapi_test:shot"));

        $this->sent = [];
        CameraPresetRegistry::unregister("cameraapi_test:other");
        $this->registered = ["cameraapi_test:shot"];
        $clears = array_filter(
            $this->sent,
            static fn($pk) => $pk instanceof CameraInstructionPacket && $pk->getClear() === true
        );
        self::assertSame([], $clears, "a session that does not use the preset keeps its camera");
        self::assertSame("cameraapi_test:shot", $session->getCameraPreset());

        $this->sent = [];
        CameraPresetRegistry::unregister("cameraapi_test:shot");
        $this->registered = [];
        self::assertNull($session->getCameraPreset());
        self::assertInstanceOf(CameraPresetsPacket::class, $this->sent[0]);
        $clear = $this->sentOne(CameraInstructionPacket::class);
        self::assertInstanceOf(CameraInstructionPacket::class, $clear);
        self::assertTrue($clear->getClear());
    }

    public function testReplaceKeepsThePositionAndSendsTheList() : void{
        $this->register("cameraapi_test:one");
        $this->register("cameraapi_test:two");
        $id = CameraPresetRegistry::getNetworkId("cameraapi_test:one");
        CameraSessionManager::createSession($this->player);
        $this->setOnlinePlayers([$this->player]);

        CameraPresetRegistry::replace(CameraPresetBuilder::create("CameraAPI_Test:ONE")->radius(3.0)->build());

        self::assertSame($id, CameraPresetRegistry::getNetworkId("cameraapi_test:one"));
        self::assertSame(3.0, CameraPresetRegistry::get("cameraapi_test:one")?->getRadius());
        self::assertInstanceOf(CameraPresetsPacket::class, $this->sent[0]);
    }

    public function testReplaceNeedsARegisteredNameAndRejectsVanilla() : void{
        try{
            CameraPresetRegistry::replace(CameraPresetBuilder::create("cameraapi_test:never")->build());
            self::fail("Expected an InvalidArgumentException");
        }catch(\InvalidArgumentException){
            self::assertFalse(CameraPresetRegistry::has("cameraapi_test:never"));
        }

        $this->expectException(\InvalidArgumentException::class);
        CameraPresetRegistry::replace(CameraPresetBuilder::create(CameraPresetRegistry::PRESET_FREE)->build());
    }

    public function testGetAllIsKeyedByNormalizedName() : void{
        $this->register("CameraAPI_Test:Keyed");

        $all = CameraPresetRegistry::getAll();
        self::assertArrayHasKey("cameraapi_test:keyed", $all);
        self::assertSame("cameraapi_test:keyed", $all["cameraapi_test:keyed"]->getName());
        self::assertSame(
            ["minecraft:first_person", "minecraft:fixed_boom"],
            array_slice(array_keys($all), 0, 2)
        );
    }

    public function testAParentCycleIsRejectedOnRegister() : void{
        CameraPresetRegistry::register(
            CameraPresetBuilder::create("cameraapi_test:cycle_a")->parent("cameraapi_test:cycle_b")->build()
        );
        $this->registered[] = "cameraapi_test:cycle_a";
        try{
            $this->register("cameraapi_test:cycle_b", "cameraapi_test:cycle_a");
            self::fail("a cycle was registered");
        }catch(\LogicException){
            self::assertFalse(CameraPresetRegistry::has("cameraapi_test:cycle_b"));
        }
    }

    public function testAParentCycleIsRejectedOnReplaceAndRegisterAllRollsBack() : void{
        $this->register("cameraapi_test:r_a");
        $this->register("cameraapi_test:r_b", "cameraapi_test:r_a");
        try{
            CameraPresetRegistry::replace(
                CameraPresetBuilder::create("cameraapi_test:r_a")->parent("cameraapi_test:r_b")->build()
            );
            self::fail("a cycle was accepted by replace()");
        }catch(\LogicException){
            self::assertSame("", CameraPresetRegistry::get("cameraapi_test:r_a")?->getParent());
        }

        try{
            CameraPresetRegistry::registerAll(
                CameraPresetBuilder::create("cameraapi_test:r_c")->build(),
                CameraPresetBuilder::create("cameraapi_test:r_d")->parent("cameraapi_test:r_e")->build(),
                CameraPresetBuilder::create("cameraapi_test:r_e")->parent("cameraapi_test:r_d")->build()
            );
            self::fail("a cycle was accepted by registerAll()");
        }catch(\LogicException){
            self::assertFalse(CameraPresetRegistry::has("cameraapi_test:r_c"));
            self::assertFalse(CameraPresetRegistry::has("cameraapi_test:r_d"));
        }
    }

    public function testSendToAllSkipsPlayersWithoutASession() : void{
        $this->setOnlinePlayers([$this->player]);

        $this->register("cameraapi_test:early");
        self::assertSame([], $this->sent, "a player without a session is not sent anything");

        CameraSessionManager::createSession($this->player);
        $this->register("cameraapi_test:later");
        self::assertCount(1, $this->sent);
        self::assertInstanceOf(CameraPresetsPacket::class, $this->sent[0]);
    }
}
