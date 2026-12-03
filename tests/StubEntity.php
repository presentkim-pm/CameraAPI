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

use pocketmine\entity\Entity;
use pocketmine\entity\EntitySizeInfo;

/**
 * An entity that was never constructed (no server or world needed), for events whose entity is not a player.
 */
final class StubEntity extends Entity{

    public static function create() : self{
        return (new \ReflectionClass(self::class))->newInstanceWithoutConstructor();
    }

    protected function getInitialSizeInfo() : EntitySizeInfo{
        return new EntitySizeInfo(1.0, 1.0);
    }

    protected function getInitialDragMultiplier() : float{
        return 0.0;
    }

    protected function getInitialGravity() : float{
        return 0.0;
    }

    public static function getNetworkTypeId() : string{
        return "cameraapi:stub";
    }

    public function __destruct(){
        //Nothing was initialized, so the regular destructor (which closes the entity) must not run
    }
}
