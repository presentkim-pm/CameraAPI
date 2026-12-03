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

use kim\present\cameraapi\session\CameraSession;
use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use PHPUnit\Framework\TestCase;
use pocketmine\entity\Entity;
use pocketmine\network\mcpe\NetworkSession;
use pocketmine\network\mcpe\protocol\ClientboundPacket;
use pocketmine\network\mcpe\protocol\DataPacket;
use pocketmine\player\Player;
use pocketmine\Server;
use pocketmine\world\World;

/**
 * Base class that provides a camera session backed by a stub player, which records every packet sent to it, and
 * helpers to prove that a packet survives a real encode / decode round trip of the bedrock protocol.
 */
abstract class PacketTestCase extends TestCase{

    /** @var ClientboundPacket[] */
    protected array $sent = [];

    protected Player $player;
    protected CameraSession $session;

    /** @var list<int> IDs of the entities that exist in the world of the player. */
    protected array $entitiesInWorld = [];

    protected function tearDown() : void{
        $this->setOnlinePlayers([]);
        parent::tearDown();
    }

    /**
     * Makes the given players the online players of the server instance, for the registries that broadcast to them.
     *
     * @param list<Player> $players
     */
    protected function setOnlinePlayers(array $players) : void{
        (new \ReflectionProperty(Server::class, "playerList"))
            ->setValue(Server::getInstance(), $players);
    }

    protected function setUp() : void{
        parent::setUp();

        // The registries broadcast to Server::getInstance()->getOnlinePlayers(), which needs a Server instance
        $serverClass = new \ReflectionClass(Server::class);
        $property = $serverClass->getProperty('instance');
        if($property->getValue() === null){
            $property->setValue(null, $serverClass->newInstanceWithoutConstructor());
        }

        $this->sent = [];
        $networkSession = $this->createStub(NetworkSession::class);
        $networkSession->method('sendDataPacket')->willReturnCallback(function(ClientboundPacket $pk) : bool{
            $this->sent[] = $pk;
            return true;
        });

        $player = StubPlayer::create($networkSession);
        $world = $this->createStub(World::class);
        $world->method("getEntity")->willReturnCallback(
            fn(int $id) : ?Entity => in_array($id, $this->entitiesInWorld, true) ? StubEntity::create() : null
        );
        $player->setWorld($world);
        $this->player = $player;

        $this->session = new CameraSession($this->player);
    }

    /**
     * Encodes the packet, decodes it into a fresh instance and checks that nothing is left over and that
     * re-encoding the decoded packet gives the same bytes.
     *
     * @template T of DataPacket
     * @param T $packet
     *
     * @return T The decoded copy.
     */
    protected function assertRoundTrip(DataPacket $packet) : DataPacket{
        $out = new ByteBufferWriter();
        $packet->encode($out);
        $bytes = $out->getData();
        self::assertNotSame("", $bytes);

        $class = $packet::class;
        $copy = new $class();
        $in = new ByteBufferReader($bytes);
        $copy->decode($in);
        self::assertSame(0, $in->getUnreadLength(), "$class left unread bytes after decoding");

        $out2 = new ByteBufferWriter();
        $copy->encode($out2);
        self::assertSame(bin2hex($bytes), bin2hex($out2->getData()), "$class changed after a round trip");

        return $copy;
    }

    /**
     * @template T of ClientboundPacket
     * @param class-string<T> $class
     *
     * @return T The only packet of that class that was sent
     */
    protected function sentOne(string $class) : ClientboundPacket{
        $found = array_values(array_filter(
            $this->sent,
            static fn(ClientboundPacket $pk) : bool => $pk instanceof $class
        ));
        self::assertCount(1, $found, "Expected exactly one $class to be sent");
        return $found[0];
    }
}
