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

use pocketmine\network\mcpe\NetworkSession;
use pocketmine\player\Player;
use pocketmine\world\World;
use Ramsey\Uuid\UuidInterface;

/**
 * A Player that was never constructed, which lives in one world, has received every chunk and only knows its UUID and
 * network session. Used to test what an entity sends to the players who see it.
 */
final class ViewerStubPlayer extends Player{

    private NetworkSession $stubSession;
    private UuidInterface $stubUuid;
    private World $stubWorld;

    public static function create(NetworkSession $networkSession, UuidInterface $uuid, World $world) : self{
        $player = (new \ReflectionClass(self::class))->newInstanceWithoutConstructor();
        $player->stubSession = $networkSession;
        $player->stubUuid = $uuid;
        $player->stubWorld = $world;
        return $player;
    }

    public function isConnected() : bool{
        return true;
    }

    public function getUniqueId() : UuidInterface{
        return $this->stubUuid;
    }

    public function getWorld() : World{
        return $this->stubWorld;
    }

    public function hasReceivedChunk(int $chunkX, int $chunkZ) : bool{
        return true;
    }

    public function getNetworkSession() : NetworkSession{
        return $this->stubSession;
    }

    public function __destruct(){
        //Nothing was initialized, so the regular destructor (which closes the entity) must not run
    }
}
