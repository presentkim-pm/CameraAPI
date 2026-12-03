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

/**
 * A Player that was never constructed (no server, world or network needed), which only knows its network session.
 */
final class StubPlayer extends Player{

    private NetworkSession $stubSession;
    private ?World $stubWorld = null;

    public static function create(NetworkSession $networkSession) : self{
        $player = (new \ReflectionClass(self::class))->newInstanceWithoutConstructor();
        $player->stubSession = $networkSession;
        return $player;
    }

    public function isConnected() : bool{
        return true;
    }

    public function setWorld(World $world) : void{
        $this->stubWorld = $world;
    }

    public function getWorld() : World{
        return $this->stubWorld ?? throw new \LogicException("This stub player has no world, call setWorld() first");
    }

    public function getNetworkSession() : NetworkSession{
        return $this->stubSession;
    }

    public function __destruct(){
        //Nothing was initialized, so the regular destructor (which closes the entity) must not run
    }
}
