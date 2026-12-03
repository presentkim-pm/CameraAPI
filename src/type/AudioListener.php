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
 * Where the client hears sounds from while a camera preset is active.
 */
enum AudioListener{

    /** Sounds are heard from the position of the camera. */
    case CAMERA;
    /** Sounds are heard from the position of the player. */
    case PLAYER;

    /**
     * Returns the audio listener with the given name (case-insensitive), e.g. "camera".
     *
     * @param string $name Name of the case.
     *
     * @return self The audio listener with that name.
     * @throws \InvalidArgumentException If no audio listener has that name.
     */
    public static function fromName(string $name) : self{
        return match(strtolower(trim($name))){
            "camera" => self::CAMERA,
            "player" => self::PLAYER,
            default => throw new \InvalidArgumentException(
                "Invalid audio listener: \"$name\". Available: camera, player"
            )
        };
    }
}
