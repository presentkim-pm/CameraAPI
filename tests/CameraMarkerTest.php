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

use kim\present\cameraapi\marker\CameraMarker;
use kim\present\cameraapi\marker\CameraMarkerEntity;
use kim\present\cameraapi\marker\CameraMarkerRegistry;
use kim\present\cameraapi\session\CameraSession;
use kim\present\cameraapi\type\EaseType;
use PHPUnit\Framework\TestCase;
use pocketmine\entity\Entity;
use pocketmine\entity\Location;
use pocketmine\entity\Skin;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\convert\SkinAdapter;
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\network\mcpe\EntityEventBroadcaster;
use pocketmine\network\mcpe\NetworkSession;
use pocketmine\network\mcpe\protocol\CameraInstructionPacket;
use pocketmine\network\mcpe\protocol\ClientboundPacket;
use pocketmine\network\mcpe\protocol\types\camera\CameraSetInstructionEaseType;
use pocketmine\network\mcpe\protocol\types\inventory\ItemStack;
use pocketmine\network\mcpe\protocol\types\skin\SkinData;
use pocketmine\network\mcpe\protocol\types\skin\SkinImage;
use pocketmine\player\Player;
use pocketmine\Server;
use pocketmine\world\Position;
use pocketmine\world\World;
use Ramsey\Uuid\Uuid;

/**
 * Covers the marker behaviour that is not about packets: attack callbacks, the player-like position offset, the
 * lifecycle (alive checks, tracking, chunk loading) and {@see CameraMarkerRegistry::closeAll()}.
 */
final class CameraMarkerTest extends TestCase{

    private World $world;

    protected function setUp() : void{
        parent::setUp();

        $serverClass = new \ReflectionClass(Server::class);
        $server = $serverClass->newInstanceWithoutConstructor();

        // The preset registry broadcasts to Server::getInstance()->getOnlinePlayers() when it is created on first use,
        // so a test that runs alone needs the instance too, not only after another test has set it
        $instance = $serverClass->getProperty("instance");
        if($instance->getValue() === null){
            $instance->setValue(null, $server);
        }

        $this->world = $this->createStub(World::class);
        $this->world->method("getServer")->willReturn($server);
        $this->world->method("isLoaded")->willReturn(true);

        CameraMarkerEntity::setSkin(new Skin("cameraapi:test", str_repeat("\x00", 64 * 64 * 4)));
    }

    protected function tearDown() : void{
        CameraMarkerRegistry::closeAll();
        parent::tearDown();
    }

    private function createEntity(float $x = 1.5, float $z = -3.5) : CameraMarkerEntity{
        return new CameraMarkerEntity(new Location($x, 64.0, $z, $this->world, 0.0, 0.0));
    }

    private function createAttack(?Entity $damager) : EntityDamageByEntityEvent{
        $event = $this->createStub(EntityDamageByEntityEvent::class);
        $event->method("getDamager")->willReturn($damager);
        return $event;
    }

    /**
     * A player in the world of the markers who has every chunk, with a network session that accepts the packets of a
     * spawn and a despawn.
     */
    private function createViewer() : Player{
        static $next = 1;
        $converter = $this->createStub(TypeConverter::class);
        $converter->method("coreItemStackToNet")->willReturn(ItemStack::null());
        $converter->method("getSkinAdapter")->willReturn(
            new class implements SkinAdapter{
                public function toSkinData(Skin $skin) : SkinData{
                    return new SkinData("id", "", new SkinImage(1, 1, "\x00\x00\x00\x00"));
                }

                public function fromSkinData(SkinData $data) : Skin{
                    return new Skin("id", str_repeat("\x00", 64 * 64 * 4));
                }
            }
        );
        $networkSession = $this->createStub(NetworkSession::class);
        $networkSession->method("getTypeConverter")->willReturn($converter);
        $networkSession->method("getEntityEventBroadcaster")->willReturn(
            $this->createStub(EntityEventBroadcaster::class)
        );
        return ViewerStubPlayer::create($networkSession, Uuid::uuid3(Uuid::NIL, "viewer" . $next++), $this->world);
    }

    /**
     * @return list<Player>
     */
    private function spawnedTo(CameraMarkerEntity $marker) : array{
        return array_values($marker->getViewers());
    }

    private function createPlayer() : Player{
        return StubPlayer::create($this->createStub(NetworkSession::class));
    }

    public function testAttackCallbackIsCalledForPlayers() : void{
        $entity = $this->createEntity();
        $marker = new CameraMarker($entity);
        $player = $this->createPlayer();

        /** @var list<array{CameraMarker, Player}> $calls */
        $calls = [];
        $marker->setOnAttack(function(CameraMarker $m, Player $p) use (&$calls) : void{
            $calls[] = [$m, $p];
        });

        $entity->attack($this->createAttack($player));

        self::assertCount(1, $calls);
        self::assertSame($marker, $calls[0][0]);
        self::assertSame($player, $calls[0][1]);
    }

    public function testAttackIgnoresNonPlayerAndMissingAttackers() : void{
        $entity = $this->createEntity();
        $marker = new CameraMarker($entity);
        $calls = 0;
        $marker->setOnAttack(function() use (&$calls) : void{
            ++$calls;
        });

        // a mob / arrow (any entity that is not a player), an attacker that already despawned (null) and damage
        // that has no attacker at all must not reach the callback (it needs a Player) nor throw a TypeError
        $entity->attack($this->createAttack($this->createEntity(10.5, 10.5)));
        $entity->attack($this->createAttack(null));
        $entity->attack($this->createStub(EntityDamageEvent::class));

        self::assertSame(0, $calls);
    }

    public function testAttackIsCancelled() : void{
        $entity = $this->createEntity();
        $event = $this->createMock(EntityDamageEvent::class);
        $event->expects(self::once())->method("cancel");
        $entity->attack($event);
    }

    public function testOffsetPositionMatchesPlayerEyeLevel() : void{
        $offset = $this->createEntity()->getOffsetPosition(new Vector3(1.0, 64.0, 2.0));

        self::assertSame(1.0, $offset->x);
        self::assertEqualsWithDelta(65.621, $offset->y, 0.0001);
        self::assertSame(2.0, $offset->z);
    }

    public function testTheEyesAreAtPlayerHeightLikeTheFakePlayerTheClientDraws() : void{
        $entity = $this->createEntity();

        self::assertSame(1.62, $entity->getEyeHeight());
        self::assertSame(1.62, CameraMarkerEntity::EYE_HEIGHT);
        self::assertEqualsWithDelta(65.62, $entity->getEyePos()->y, 0.0001);
        // The position the client gets for the fake player is its eyes as well (a player's feet + 1.621)
        self::assertEqualsWithDelta(1.62, $entity->getOffsetPosition(new Vector3(0, 0, 0))->y, 0.01);

        $marker = new CameraMarker($entity);
        $marker->lookAt(new Vector3(1.5, 64.0 + 1.62 - 4.0, 0.5));
        self::assertEqualsWithDelta(45.0, $entity->getLocation()->pitch, 0.0001, "4 blocks below the eyes, 4 away");

        $marker->lookAt(new Vector3(1.5, 64.0 + 1.62, 20.0));
        self::assertEqualsWithDelta(0.0, $entity->getLocation()->pitch, 0.0001, "a target at 1.62 is straight ahead");
    }

    public function testToCommandUsesTheEyeLevelThatLookAtAimsFrom() : void{
        /** @var list<ClientboundPacket> $sent */
        $sent = [];
        $networkSession = $this->createStub(NetworkSession::class);
        $networkSession->method("sendDataPacket")->willReturnCallback(
            function(ClientboundPacket $pk) use (&$sent) : bool{
                $sent[] = $pk;
                return true;
            }
        );
        $player = StubPlayer::create($networkSession);
        $session = new CameraSession($player);

        $entity = $this->createEntity();
        $marker = new CameraMarker($entity);
        $eyeY = 64.0 + $entity->getEyeHeight();
        $marker->lookAt(new Vector3(1.5, $eyeY, 6.5));
        $session->apply($marker->toCommand());

        self::assertCount(1, $sent);
        self::assertInstanceOf(CameraInstructionPacket::class, $sent[0]);
        $position = $sent[0]->getSet()?->getCameraPosition();
        self::assertNotNull($position);
        self::assertEqualsWithDelta($eyeY, $position->y, 0.0001);
        self::assertGreaterThan(64.0, $position->y);
        self::assertEqualsWithDelta(0.0, $entity->getLocation()->pitch, 0.0001, "the target is at camera height");
    }

    public function testToCommandIsASnapshotWithOptionalEase() : void{
        $marker = new CameraMarker($this->createEntity());
        $command = $marker->toCommand(EaseType::IN_OUT_SINE, 2.0);
        $marker->setPosition(new Vector3(10.0, 70.0, 10.0));

        /** @var list<ClientboundPacket> $sent */
        $sent = [];
        $networkSession = $this->createStub(NetworkSession::class);
        $networkSession->method("sendDataPacket")->willReturnCallback(
            function(ClientboundPacket $pk) use (&$sent) : bool{
                $sent[] = $pk;
                return true;
            }
        );
        $player = StubPlayer::create($networkSession);
        (new CameraSession($player))->apply($command);

        self::assertInstanceOf(CameraInstructionPacket::class, $sent[0]);
        $set = $sent[0]->getSet();
        self::assertNotNull($set);
        $ease = $set->getEase();
        self::assertNotNull($ease);
        self::assertSame(CameraSetInstructionEaseType::IN_OUT_SINE, $ease->getType());
        self::assertEqualsWithDelta(2.0, $ease->getDuration(), 0.0001);
        self::assertEqualsWithDelta(1.5, $set->getCameraPosition()?->x, 0.0001, "the pose is read when it is made");
    }

    public function testToCommandThrowsForARemovedMarker() : void{
        $marker = new CameraMarker($this->createEntity());
        $marker->remove();
        $this->expectException(\LogicException::class);
        $marker->toCommand();
    }

    public function testRemoveAndAliveChecks() : void{
        $marker = new CameraMarker($this->createEntity());
        self::assertTrue($marker->isAlive());

        $marker->remove();
        self::assertFalse($marker->isAlive());

        $marker->remove(); // removing twice is harmless

        $this->expectException(\LogicException::class);
        $marker->setPosition(new Vector3(0, 0, 0));
    }

    public function testClosedMarkerRejectsOperations() : void{
        $entity = $this->createEntity();
        $marker = new CameraMarker($entity);
        $entity->close();

        self::assertFalse($marker->isAlive());
        foreach([
            fn() => $marker->setNameTag("x"),
            fn() => $marker->setInteractButton("x"),
            fn() => $marker->lookAt(new Vector3(0, 0, 0)),
            fn() => $marker->setOnAttack(null),
            fn() => $marker->setOnClick(null),
            fn() => $marker->setViewers(null)
        ] as $operation){
            try{
                $operation();
                self::fail("Expected a LogicException for a closed marker");
            }catch(\LogicException){
                // expected
            }
        }
    }

    public function testMissingSkinMessageHintsAtDependency() : void{
        $entity = $this->createEntity();
        $method = new \ReflectionMethod($entity, "sendSpawnPacket");
        $skin = new \ReflectionProperty(CameraMarkerEntity::class, "skin");
        $oldSkin = $skin->getValue();
        $skin->setValue(null, null);
        try{
            $this->expectException(\LogicException::class);
            $this->expectExceptionMessage("depend: [CameraAPI]");
            $method->invoke($entity, $this->createPlayer());
        }finally{
            $skin->setValue(null, $oldSkin);
        }
    }

    public function testRegistryTracksAndClosesMarkers() : void{
        self::assertSame(0, CameraMarkerRegistry::count());

        $first = $this->createEntity();
        $second = $this->createEntity(5.5, 5.5);
        self::assertSame(2, CameraMarkerRegistry::count());
        self::assertContains($first, CameraMarkerRegistry::getAll());

        $first->close();
        self::assertSame([$second], CameraMarkerRegistry::getAll());

        CameraMarkerRegistry::closeAll();
        self::assertTrue($second->isClosed());
        self::assertSame(0, CameraMarkerRegistry::count());
    }

    public function testMarkerKeepsItsChunkLoadedUntilClosed() : void{
        $this->world = $this->createMock(World::class);
        $server = (new \ReflectionClass(Server::class))->newInstanceWithoutConstructor();
        $this->world->method("getServer")->willReturn($server);
        $this->world->method("isLoaded")->willReturn(true);

        $this->world->expects(self::once())->method("registerChunkLoader")
                    ->with(self::isInstanceOf(CameraMarkerEntity::class), 0, -1);
        $this->world->expects(self::once())->method("unregisterChunkLoader")
                    ->with(self::isInstanceOf(CameraMarkerEntity::class), 0, -1);

        $marker = $this->createEntity(1.5, -3.5);
        $marker->close();
    }

    public function testMovingAcrossAChunkBorderRegistersTheNewChunkBeforeReleasingTheOldOne() : void{
        $this->world = $this->createStub(World::class);
        $server = (new \ReflectionClass(Server::class))->newInstanceWithoutConstructor();
        $this->world->method("getServer")->willReturn($server);
        $this->world->method("isLoaded")->willReturn(true);

        /** @var list<string> $calls */
        $calls = [];
        $this->world->method("registerChunkLoader")->willReturnCallback(
            function($loader, int $chunkX, int $chunkZ) use (&$calls) : void{
                $calls[] = "register $chunkX,$chunkZ";
            }
        );
        $this->world->method("unregisterChunkLoader")->willReturnCallback(
            function($loader, int $chunkX, int $chunkZ) use (&$calls) : void{
                $calls[] = "unregister $chunkX,$chunkZ";
            }
        );

        $marker = $this->createEntity(1.5, 1.5);
        self::assertSame(["register 0,0"], $calls);

        $setPosition = new \ReflectionMethod($marker, "setPosition");
        $setPosition->invoke($marker, new Vector3(15.5, 64.0, 15.5));
        self::assertSame(["register 0,0"], $calls, "a move inside the chunk changes nothing");

        $setPosition->invoke($marker, new Vector3(16.5, 64.0, 15.5));
        self::assertSame(["register 0,0", "register 1,0", "unregister 0,0"], $calls);

        $marker->close();
        self::assertSame(["register 0,0", "register 1,0", "unregister 0,0", "unregister 1,0"], $calls);
        self::assertSame(0, CameraMarkerRegistry::count());
    }

    public function testMovingToAnotherWorldRegistersTheNewChunkBeforeReleasingTheOldOne() : void{
        $server = (new \ReflectionClass(Server::class))->newInstanceWithoutConstructor();
        /** @var list<string> $calls */
        $calls = [];
        $worlds = [];
        foreach(["first", "second"] as $name){
            $world = $this->createStub(World::class);
            $world->method("getServer")->willReturn($server);
            $world->method("isLoaded")->willReturn(true);
            $world->method("registerChunkLoader")->willReturnCallback(
                function($loader, int $chunkX, int $chunkZ) use (&$calls, $name) : void{
                    $calls[] = "$name register $chunkX,$chunkZ";
                }
            );
            $world->method("unregisterChunkLoader")->willReturnCallback(
                function($loader, int $chunkX, int $chunkZ) use (&$calls, $name) : void{
                    $calls[] = "$name unregister $chunkX,$chunkZ";
                }
            );
            $worlds[$name] = $world;
        }
        $this->world = $worlds["first"];

        $marker = $this->createEntity(1.5, 1.5);
        self::assertSame(["first register 0,0"], $calls);

        // The same chunk coordinates in another world are still another chunk: the loader moves to the new world
        $setPosition = new \ReflectionMethod($marker, "setPosition");
        $setPosition->invoke($marker, new Position(1.5, 64.0, 1.5, $worlds["second"]));
        self::assertSame(["first register 0,0", "second register 0,0", "first unregister 0,0"], $calls);

        $marker->close();
        self::assertSame(
            ["first register 0,0", "second register 0,0", "first unregister 0,0", "second unregister 0,0"],
            $calls
        );
    }

    public function testRemovedMarkerIsGoneFromTheRegistryAndClosingItAgainChangesNothing() : void{
        $entity = $this->createEntity();
        $other = $this->createEntity(8.5, 8.5);
        $marker = new CameraMarker($entity);
        self::assertSame(2, CameraMarkerRegistry::count());

        $marker->remove();

        self::assertFalse($marker->isAlive());
        self::assertSame(1, CameraMarkerRegistry::count());
        self::assertSame([$other], CameraMarkerRegistry::getAll());

        // The world closes a flagged entity on its next tick
        $entity->close();
        self::assertTrue($entity->isClosed());
        self::assertSame([$other], CameraMarkerRegistry::getAll());
    }

    public function testClosingAMarkerDropsTheCallbacksAndTheViewersSoNothingKeepsItAlive() : void{
        gc_disable();
        try{
            $entity = $this->createEntity();
            $marker = new CameraMarker($entity);
            $viewer = $this->createViewer();
            $marker->setViewers([$viewer]);
            $calls = 0;
            // Both callbacks hold the marker, which holds the entity, which holds the callbacks
            $marker->setOnAttack(function(CameraMarker $m) use (&$calls) : void{
                ++$calls;
                $m->remove();
            });
            $marker->setOnClick(function(CameraMarker $m) use (&$calls) : void{
                ++$calls;
                $m->remove();
            });
            $reference = \WeakReference::create($marker);

            $entity->close();
            $entity->attack($this->createAttack($this->createPlayer()));
            self::assertFalse($entity->onInteract($this->createPlayer(), new Vector3(0, 0, 0)));
            self::assertSame(0, $calls, "no callback runs for a closed marker");
            self::assertTrue($entity->canBeSeenBy($this->createPlayer()), "the viewer list is dropped too");

            unset($marker, $entity);
            self::assertNull($reference->get(), "the closed marker is freed without the garbage collector");
        }finally{
            gc_enable();
        }
    }

    public function testSetViewersRestrictsWhoCanSeeTheMarker() : void{
        $marker = $this->createEntity();
        $allowed = $this->createViewer();
        $other = $this->createViewer();

        self::assertTrue($marker->canBeSeenBy($allowed));
        self::assertTrue($marker->canBeSeenBy($other));

        $marker->setViewers([$allowed]);
        self::assertTrue($marker->canBeSeenBy($allowed));
        self::assertFalse($marker->canBeSeenBy($other));

        $marker->setViewers(null);
        self::assertTrue($marker->canBeSeenBy($other));
    }

    public function testSetViewersDespawnsFromPlayersWhoLostAccessAndSpawnsForTheOnesWhoGainedIt() : void{
        $marker = $this->createEntity();
        $first = $this->createViewer();
        $second = $this->createViewer();
        $this->world->method("getPlayers")->willReturn([$first, $second]);
        $marker->spawnTo($first);
        $marker->spawnTo($second);
        self::assertSame([$first, $second], $this->spawnedTo($marker));

        $marker->setViewers([$first]);
        self::assertSame([$first], $this->spawnedTo($marker));

        // The player who was removed does not get the marker again, whoever spawnTo() is called for
        $marker->spawnTo($second);
        self::assertSame([$first], $this->spawnedTo($marker));

        $marker->setViewers(null);
        self::assertSame([$first, $second], $this->spawnedTo($marker));
    }

    public function testSetViewersDoesNothingForAClosedMarker() : void{
        $marker = $this->createEntity();
        $viewer = $this->createViewer();
        $marker->spawnTo($viewer);
        $marker->close();

        $marker->setViewers([]);
        self::assertFalse($marker->canBeSeenBy($viewer));
    }
}
