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
 * Kind of camera shake.
 */
enum ShakeType{

    /** The camera moves back and forth. */
    case POSITIONAL;
    /** The camera rotates back and forth. */
    case ROTATIONAL;

    /**
     * Returns the shake type with the given name (case-insensitive), e.g. "positional".
     *
     * @param string $name Name of the case.
     *
     * @return self The shake type with that name.
     * @throws \InvalidArgumentException If no shake type has that name.
     */
    public static function fromName(string $name) : self{
        return match(strtolower(trim($name))){
            "positional" => self::POSITIONAL,
            "rotational" => self::ROTATIONAL,
            default => throw new \InvalidArgumentException(
                "Invalid shake type: \"$name\". Available: positional, rotational"
            )
        };
    }
}
