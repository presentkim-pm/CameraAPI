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

namespace kim\present\cameraapi\utils;

use kim\present\cameraapi\command\CameraSet;
use pocketmine\math\Vector2;
use pocketmine\math\Vector3;

/**
 * Value range checks shared by the commands and builders.
 *
 * Plain values (ranges, NaN / INF) are validated when a command or definition is created, so the mistake is reported
 * at the offending call. References to registries (such as preset names) are checked later, when a command is applied.
 *
 * @internal Not part of the API; may change in any release.
 */
final class CameraValueGuard{

    private function __construct(){}

    /**
     * Requires a finite number (not NaN and not infinite).
     *
     * @param float  $value The value to check.
     * @param string $label A short description of the value for the error message (e.g. "Camera radius").
     *
     * @return float The same value.
     *
     * @throws \InvalidArgumentException If the value is NaN or infinite.
     */
    public static function finite(float $value, string $label) : float{
        if(!is_finite($value)){
            throw new \InvalidArgumentException("$label must be a finite number, got " . self::format($value));
        }
        return $value;
    }

    /**
     * Requires all components of a vector to be finite numbers.
     *
     * @template T of Vector2|Vector3
     *
     * @param T      $vector The vector to check.
     * @param string $label  A short description of the vector for the error message.
     *
     * @return T The same vector.
     *
     * @throws \InvalidArgumentException If a component is NaN or infinite.
     */
    public static function finiteVector(Vector2|Vector3 $vector, string $label) : Vector2|Vector3{
        self::finite($vector->x, $label);
        self::finite($vector->y, $label);
        if($vector instanceof Vector3){
            self::finite($vector->z, $label);
        }
        return $vector;
    }

    /**
     * Requires a finite number that is zero or greater (a duration, for example).
     *
     * @param float  $value The value to check.
     * @param string $label A short description of the value for the error message (e.g. "Fade-in time").
     *
     * @return float The same value.
     *
     * @throws \InvalidArgumentException If the value is NaN, infinite or negative.
     */
    public static function nonNegative(float $value, string $label) : float{
        if(!is_finite($value) || $value < 0.0){
            throw new \InvalidArgumentException(
                "$label must be a finite number of 0 or more, got " . self::format($value)
            );
        }
        return $value;
    }

    /**
     * Requires a finite number that is greater than zero.
     *
     * @param float  $value The value to check.
     * @param string $label A short description of the value for the error message (e.g. "Spline duration").
     *
     * @return float The same value.
     *
     * @throws \InvalidArgumentException If the value is NaN, infinite, zero or negative.
     */
    public static function positive(float $value, string $label) : float{
        if(!is_finite($value) || $value <= 0.0){
            throw new \InvalidArgumentException(
                "$label must be a finite number greater than 0, got " . self::format($value)
            );
        }
        return $value;
    }

    /**
     * Requires a finite number inside an inclusive range.
     *
     * @param float  $value The value to check.
     * @param float  $min   Smallest allowed value.
     * @param float  $max   Largest allowed value.
     * @param string $label A short description of the value for the error message.
     *
     * @return float The same value.
     *
     * @throws \InvalidArgumentException If the value is NaN, infinite or outside of the range.
     */
    public static function range(float $value, float $min, float $max, string $label) : float{
        if(!is_finite($value) || $value < $min || $value > $max){
            throw new \InvalidArgumentException(
                "$label must be a number between " . self::format($min) . " and " . self::format($max) .
                ", got " . self::format($value)
            );
        }
        return $value;
    }

    /**
     * Requires a pitch from -90 to 90 degrees, see {@see CameraSet::MAX_PITCH}.
     *
     * @param float  $value The pitch in degrees.
     * @param string $label A short description of the value for the error message.
     *
     * @return float The same value.
     *
     * @throws \InvalidArgumentException If the value is NaN, infinite or outside of -90 to 90.
     */
    public static function pitch(float $value, string $label) : float{
        return self::range($value, -CameraSet::MAX_PITCH, CameraSet::MAX_PITCH, $label);
    }

    /**
     * Requires an integer color channel between 0 and 255.
     *
     * @param int    $value The channel value.
     * @param string $label A short description of the channel for the error message (e.g. "Red").
     *
     * @return int The same value.
     *
     * @throws \InvalidArgumentException If the value is outside of 0-255.
     */
    public static function colorChannel(int $value, string $label) : int{
        if($value < 0 || $value > 255){
            throw new \InvalidArgumentException("$label must be an integer between 0 and 255, got $value");
        }
        return $value;
    }

    /**
     * Requires an integer that fits a signed 32-bit field of the protocol.
     *
     * @param int    $value The value to check.
     * @param string $label A short description of the value for the error message.
     *
     * @return int The same value.
     *
     * @throws \InvalidArgumentException If the value does not fit a signed 32-bit integer.
     */
    public static function int32(int $value, string $label) : int{
        if($value < -2147483648 || $value > 2147483647){
            throw new \InvalidArgumentException("$label must fit a signed 32-bit integer, got $value");
        }
        return $value;
    }

    /**
     * Requires an identifier (a block, an entity, an item, a tag) that is not empty or only whitespace.
     *
     * @param string $value The identifier to check.
     * @param string $label A short description of the identifier for the error message (e.g. "The entity
     *                      identifier of an aim assist category").
     *
     * @return string The same identifier.
     *
     * @throws \InvalidArgumentException If the identifier is empty.
     */
    public static function identifier(string $value, string $label) : string{
        if(trim($value) === ""){
            throw new \InvalidArgumentException("$label must not be empty");
        }
        return $value;
    }

    private static function format(float $value) : string{
        return is_nan($value) ? "NaN" : (string) $value;
    }
}
