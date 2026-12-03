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
 * How the client maps movement input to the player and the camera.
 *
 * The camera relative and player relative schemes only have a visible effect with a matching camera preset (see the
 * description of each case).
 */
enum ControlScheme{

    /** Move relative to the player and follow the facing. This is the default of the client. */
    case LOCKED_PLAYER_RELATIVE_STRAFE;
    /**
     * Move relative to the camera, keep the viewing angle horizontal and follow the direction of movement.
     * Needs the camera preset `minecraft:follow_orbit` or `minecraft:fixed_boom`.
     */
    case CAMERA_RELATIVE;
    /**
     * Move relative to the camera, keep the viewing angle horizontal and follow the facing.
     * Needs the camera preset `minecraft:follow_orbit` or `minecraft:fixed_boom`.
     */
    case CAMERA_RELATIVE_STRAFE;
    /**
     * Move relative to the player, keep the viewing angle horizontal and follow the direction of movement.
     * Needs the camera preset `minecraft:fixed_boom`.
     */
    case PLAYER_RELATIVE;
    /**
     * Move relative to the player, keep the viewing angle horizontal and follow the facing.
     * Needs the camera preset `minecraft:fixed_boom`.
     */
    case PLAYER_RELATIVE_STRAFE;

    /**
     * Returns the control scheme with the given name (case-insensitive), e.g. "camera_relative".
     *
     * @param string $name Name of the case.
     *
     * @return self The control scheme with that name.
     * @throws \InvalidArgumentException If no control scheme has that name.
     */
    public static function fromName(string $name) : self{
        $upper = strtoupper(trim($name));
        foreach(self::cases() as $case){
            if($case->name === $upper){
                return $case;
            }
        }
        throw new \InvalidArgumentException(
            "Invalid control scheme: \"$name\". Available: " .
            implode(", ", array_map(static fn(self $case) : string => strtolower($case->name), self::cases()))
        );
    }
}
