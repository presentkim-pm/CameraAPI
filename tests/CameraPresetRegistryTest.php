<?php

declare(strict_types=1);

namespace kim\present\cameraapi\tests;

use kim\present\cameraapi\camera\preset\CameraPresetBuilder;
use kim\present\cameraapi\camera\preset\CameraPresetRegistry;
use kim\present\cameraapi\camera\preset\VanillaCameraPresetIds;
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
        CameraPresetRegistry::register(CameraPresetBuilder::create($name)->setParent($parent)->build());
        $this->registered[] = $name;
    }

    public function testUnregisteredParentIsStillRegistered() : void{
        $data = CameraPresetRegistry::register(
            CameraPresetBuilder::create("cameraapi_test:orphan")->setParent("cameraapi_test:nothing")->build()
        );
        self::assertSame("cameraapi_test:nothing", $data->getPreset()->getParent());
        CameraPresetRegistry::unregister("cameraapi_test:orphan");
    }

    public function testVanillaAndCustomParentsAreAccepted() : void{
        $this->register("cameraapi_test:a", CameraPresetRegistry::PRESET_FREE);
        $this->register("cameraapi_test:b", "CameraAPI_Test:A"); // case-insensitive

        self::assertTrue(CameraPresetRegistry::isRegistered("cameraapi_test:b"));
        self::assertSame("cameraapi_test:a", CameraPresetRegistry::get("cameraapi_test:b")?->getPreset()->getParent());
    }

    public function testNameIsNormalizedForRegistryAndPacket() : void{
        $this->register("CameraAPI_Test:Mixed");

        $data = CameraPresetRegistry::get("cameraapi_test:MIXED");
        self::assertNotNull($data);
        self::assertSame("cameraapi_test:mixed", $data->getName());
        self::assertSame("cameraapi_test:mixed", $data->getPreset()->getName());

        $names = array_map(
            static fn($preset) => $preset->getName(),
            CameraPresetRegistry::createCameraPresetsPacket()->getPresets()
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
        $firstId = CameraPresetRegistry::getIdByName("cameraapi_test:first");
        self::assertNotNull($firstId);
        self::assertSame($firstId + 2, CameraPresetRegistry::getIdByName("cameraapi_test:third"));

        self::assertTrue(CameraPresetRegistry::unregister("cameraapi_test:second"));

        self::assertNull(CameraPresetRegistry::get("cameraapi_test:second"));
        self::assertSame($firstId, CameraPresetRegistry::getIdByName("cameraapi_test:first"));
        self::assertSame($firstId + 1, CameraPresetRegistry::getIdByName("cameraapi_test:third"));
        self::assertFalse(CameraPresetRegistry::unregister("cameraapi_test:second"));

        // the packet order has to match the IDs
        $presets = CameraPresetRegistry::createCameraPresetsPacket()->getPresets();
        self::assertSame("cameraapi_test:third", $presets[$firstId + 1]->getName());
        $this->registered = ["cameraapi_test:first", "cameraapi_test:third"];
    }

    public function testVanillaPresetsAndParentsCannotBeUnregistered() : void{
        try{
            CameraPresetRegistry::unregister(CameraPresetRegistry::PRESET_FREE);
            self::fail("Expected an InvalidArgumentException");
        }catch(\InvalidArgumentException){
            self::assertSame(VanillaCameraPresetIds::FREE, CameraPresetRegistry::getIdByName(CameraPresetRegistry::PRESET_FREE));
        }

        $this->register("cameraapi_test:parent");
        $this->register("cameraapi_test:child", "cameraapi_test:parent");
        $this->expectException(\LogicException::class);
        CameraPresetRegistry::unregister("cameraapi_test:parent");
    }

    public function testRegisterAllAssignsSequentialIds() : void{
        $data = CameraPresetRegistry::registerAll(
            CameraPresetBuilder::create("cameraapi_test:batch1")->build(),
            CameraPresetBuilder::create("cameraapi_test:batch2")->setParent("cameraapi_test:batch1")->build()
        );
        $this->registered = ["cameraapi_test:batch1", "cameraapi_test:batch2"];

        self::assertCount(2, $data);
        self::assertSame($data[0]->getId() + 1, $data[1]->getId());
        self::assertSame($data[1]->getId(), CameraPresetRegistry::getIdByName("cameraapi_test:batch2"));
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
            self::assertFalse(CameraPresetRegistry::isRegistered("cameraapi_test:ok"));
        }

        // the next registration still gets the next free ID
        $this->register("cameraapi_test:after");
        self::assertSame($count, CameraPresetRegistry::getIdByName("cameraapi_test:after"));
    }

    public function testUnregisterClearsTheCameraOfSessionsUsingThePreset() : void{
        $this->register("cameraapi_test:shot");
        $this->register("cameraapi_test:other");
        $session = CameraSessionManager::createSession($this->player);
        $this->setOnlinePlayers([$this->player]);
        $session->set()->preset("cameraapi_test:shot")->send();

        $this->sent = [];
        CameraPresetRegistry::unregister("cameraapi_test:other");
        $this->registered = ["cameraapi_test:shot"];
        $clears = array_filter(
            $this->sent,
            static fn($pk) => $pk instanceof CameraInstructionPacket && $pk->getClear() === true
        );
        self::assertSame([], $clears, "a session that does not use the preset keeps its camera");
        self::assertNotNull($session->getCurrentSet());

        $this->sent = [];
        CameraPresetRegistry::unregister("cameraapi_test:shot");
        $this->registered = [];
        self::assertNull($session->getCurrentSet());
        self::assertInstanceOf(CameraPresetsPacket::class, $this->sent[0]);
        $clear = $this->sentOne(CameraInstructionPacket::class);
        self::assertInstanceOf(CameraInstructionPacket::class, $clear);
        self::assertTrue($clear->getClear());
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
