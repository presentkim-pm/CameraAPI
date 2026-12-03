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

/**
 * The one rule for the names of registry entries (presets, categories): surrounding whitespace is dropped and the
 * case is ignored, so `" Minecraft:Free "` and `"minecraft:free"` are the same entry.
 *
 * The registries, the definitions and the command factories all normalize through this class.
 *
 * @internal Not part of the API; may change in any release.
 */
final class RegistryNames{

    private function __construct(){}

    /**
     * Normalizes a name: trimmed and lowercase. An empty result is returned as it is; see {@see self::require()}.
     *
     * @param string $name The name as it was given.
     *
     * @return string The normalized name.
     */
    public static function normalize(string $name) : string{
        return strtolower(trim($name));
    }

    /**
     * Normalizes a name and rejects an empty one.
     *
     * @param string $name  The name as it was given.
     * @param string $label What the name is of, for the message (e.g. "camera preset").
     *
     * @return string The normalized name.
     *
     * @throws \InvalidArgumentException If the name is empty or only whitespace.
     */
    public static function require(string $name, string $label) : string{
        $normalized = self::normalize($name);
        if($normalized === ""){
            throw new \InvalidArgumentException("The $label name must not be empty");
        }
        return $normalized;
    }
}
