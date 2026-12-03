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

namespace kim\present\cameraapi\type;

/**
 * A fog layer of the fog stack of a player, see {@see \kim\present\cameraapi\session\CameraSession::getFogStack()}.
 */
final readonly class FogLayer{

    /**
     * Creates a fog layer; CameraAPI creates them when a {@see \kim\present\cameraapi\command\CameraFog} is applied.
     *
     * @param string $fogId          Vanilla or resource pack fog ID, e.g. "minecraft:fog_hell".
     * @param string $userProvidedId ID used to remove the layer again, see
     *                               {@see \kim\present\cameraapi\command\CameraFog::remove()}.
     */
    public function __construct(
        private string $fogId,
        private string $userProvidedId
    ){}

    /**
     * Returns the fog ID that is sent to the client.
     */
    public function getFogId() : string{
        return $this->fogId;
    }

    /**
     * Returns the ID that identifies this layer in the fog stack.
     */
    public function getUserProvidedId() : string{
        return $this->userProvidedId;
    }
}
