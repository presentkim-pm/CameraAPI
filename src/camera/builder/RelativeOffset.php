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

namespace kim\present\cameraapi\camera\builder;

use pocketmine\math\Vector3;
use pocketmine\player\Player;

/**
 * An offset from a player, kept unresolved until the instruction is built.
 *
 * Resolving at build time (instead of when the builder method is called) keeps the result correct when the builder
 * is used inside a delayed timeline step, and removes the need to call the builder methods in a certain order.
 *
 * @internal Used by {@see CameraSetBuilder}.
 */
final readonly class RelativeOffset{

    /**
     * @param Vector3 $offset      The offset, in world axes or in the player's local axes.
     * @param bool    $local       Whether the offset is local to the player's view (see {@see self::resolve()}).
     * @param bool    $followPitch Whether a local offset also follows the player's pitch.
     */
    private function __construct(
        private Vector3 $offset,
        private bool $local,
        private bool $followPitch
    ){}

    /**
     * Creates an offset in world coordinates.
     *
     * @param Vector3 $offset Offset in world coordinates.
     *
     * @return self
     */
    public static function world(Vector3 $offset) : self{
        return new self($offset, false, false);
    }

    /**
     * Creates an offset in the player's local coordinates.
     *
     * @param Vector3 $offset      Local-space offset.
     * @param bool    $followPitch Whether the offset also follows the player's pitch.
     *
     * @return self
     */
    public static function local(Vector3 $offset, bool $followPitch) : self{
        return new self($offset, true, $followPitch);
    }

    /**
     * Calculates the world position of this offset from the player's current location.
     *
     * Local axes: X is right (+) / left (-), Y is up (+) / down (-), Z is forward (+) / backward (-).
     *
     * PMMP / Minecraft yaw convention:
     * - 0°   = South (+Z)
     * - 90°  = West (-X)
     * - 180° = North (-Z)
     * - 270° = East (+X)
     *
     * Forward vector: X = -sin(yaw), Z = cos(yaw). Right vector: X = -cos(yaw), Z = -sin(yaw).
     * With a pitch, forward becomes (-sin(yaw)cos(pitch), -sin(pitch), cos(yaw)cos(pitch)) and up becomes
     * (-sin(yaw)sin(pitch), cos(pitch), cos(yaw)sin(pitch)).
     *
     * @param Player $player The player the offset is relative to.
     *
     * @return Vector3 World-space position.
     */
    public function resolve(Player $player) : Vector3{
        $location = $player->getLocation();
        if(!$this->local){
            return new Vector3(
                $location->x + $this->offset->x,
                $location->y + $this->offset->y,
                $location->z + $this->offset->z
            );
        }

        $rad = deg2rad($location->yaw);
        $sinYaw = sin($rad);
        $cosYaw = cos($rad);
        $pitchRad = deg2rad($this->followPitch ? $location->pitch : 0.0);
        $sinPitch = sin($pitchRad);
        $cosPitch = cos($pitchRad);

        // The right vector stays horizontal; forward and up are tilted by the pitch (identity when pitch is 0)
        $rightX = -$cosYaw;
        $rightZ = -$sinYaw;

        $forwardX = -$sinYaw * $cosPitch;
        $forwardY = -$sinPitch;
        $forwardZ = $cosYaw * $cosPitch;

        $upX = -$sinYaw * $sinPitch;
        $upY = $cosPitch;
        $upZ = $cosYaw * $sinPitch;

        return new Vector3(
            $location->x + $rightX * $this->offset->x + $upX * $this->offset->y + $forwardX * $this->offset->z,
            $location->y + $upY * $this->offset->y + $forwardY * $this->offset->z,
            $location->z + $rightZ * $this->offset->x + $upZ * $this->offset->y + $forwardZ * $this->offset->z
        );
    }
}
