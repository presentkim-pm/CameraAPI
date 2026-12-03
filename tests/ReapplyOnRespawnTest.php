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

use kim\present\cameraapi\camera\preset\CameraPresetRegistry;
use kim\present\cameraapi\command\CameraFov;
use kim\present\cameraapi\command\CameraSet;
use kim\present\cameraapi\Main;
use kim\present\cameraapi\session\CameraSession;
use kim\present\cameraapi\session\CameraSessionManager;
use kim\present\cameraapi\utils\PluginConfig;
use pocketmine\event\entity\EntityTeleportEvent;
use pocketmine\event\player\PlayerRespawnEvent;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\CameraInstructionPacket;
use pocketmine\world\Position;
use pocketmine\world\World;

/**
 * The `reapply-on-respawn` option sends the remembered camera state again one tick after a respawn or a change of
 * world.
 */
final class ReapplyOnRespawnTest extends TimelineTestCase{

    private CameraSession $tracked;

    protected function setUp() : void{
        parent::setUp();
        $this->tracked = CameraSessionManager::createSession($this->player);
        $this->tracked->apply(
            CameraSet::preset(CameraPresetRegistry::PRESET_FREE)->position(new Vector3(1, 2, 3)),
            CameraFov::set(90.0)
        );
        $this->sent = [];
    }

    protected function tearDown() : void{
        CameraSessionManager::removeSession($this->player);
        parent::tearDown();
    }

    private function configure(bool $reapplyOnRespawn) : void{
        (new \ReflectionProperty(Main::class, "pluginConfig"))->setValue(
            $this->main,
            PluginConfig::fromConfig(["reapply-on-respawn" => $reapplyOnRespawn])
        );
    }

    private function createWorld() : World{
        $world = $this->createStub(World::class);
        $world->method("isLoaded")->willReturn(true);
        return $world;
    }

    private function position(World $world) : Position{
        return new Position(0.0, 64.0, 0.0, $world);
    }

    private function createRespawn() : PlayerRespawnEvent{
        return new PlayerRespawnEvent($this->player, $this->position($this->createWorld()));
    }

    private function createTeleport(World $from, World $to) : EntityTeleportEvent{
        return new EntityTeleportEvent($this->player, $this->position($from), $this->position($to));
    }

    /**
     * @return int Number of camera instructions that were sent so far.
     */
    private function sentInstructions() : int{
        return count(array_filter(
            $this->sent,
            static fn($pk) : bool => $pk instanceof CameraInstructionPacket
        ));
    }

    public function testTheConfigDefaultsToOff() : void{
        self::assertFalse(PluginConfig::fromConfig([])->reapplyOnRespawn);
        self::assertFalse(PluginConfig::fromConfig(["reapply-on-respawn" => "yes"])->reapplyOnRespawn);
        self::assertTrue(PluginConfig::fromConfig(["reapply-on-respawn" => true])->reapplyOnRespawn);
    }

    public function testNothingHappensWhenTheOptionIsOff() : void{
        $this->configure(false);

        $this->main->onPlayerRespawn($this->createRespawn());
        $this->main->onEntityTeleport($this->createTeleport($this->createWorld(), $this->createWorld()));
        $this->tick(5);

        self::assertSame([], $this->sent);
    }

    public function testARespawnReappliesOnTheNextTick() : void{
        $this->configure(true);

        $this->main->onPlayerRespawn($this->createRespawn());
        self::assertSame([], $this->sent, "the respawn is not done yet in the same tick");
        $this->tick(1);

        self::assertSame(2, $this->sentInstructions(), "the set and the FOV are sent again");
    }

    public function testAChangeOfWorldReappliesButAMoveInTheSameWorldDoesNot() : void{
        $this->configure(true);
        $overworld = $this->createWorld();
        $nether = $this->createWorld();

        $this->main->onEntityTeleport($this->createTeleport($overworld, $overworld));
        $this->tick(2);
        self::assertSame([], $this->sent);

        $this->main->onEntityTeleport($this->createTeleport($overworld, $nether));
        $this->tick(1);
        self::assertSame(2, $this->sentInstructions());
    }

    public function testOtherEntitiesAreIgnored() : void{
        $this->configure(true);
        $entity = StubEntity::create();

        $this->main->onEntityTeleport(new EntityTeleportEvent(
            $entity,
            $this->position($this->createWorld()),
            $this->position($this->createWorld())
        ));
        $this->tick(2);

        self::assertSame([], $this->sent);
    }

    public function testAPlayerWithoutASessionIsIgnored() : void{
        $this->configure(true);
        CameraSessionManager::removeSession($this->player);

        $this->main->onPlayerRespawn($this->createRespawn());
        $this->tick(2);

        self::assertSame([], $this->sent);
    }
}
