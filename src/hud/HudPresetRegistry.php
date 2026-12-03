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

namespace kim\present\cameraapi\hud;

use kim\present\cameraapi\utils\RegistryNames;

/**
 * Registry of HUD presets.
 *
 * The registry follows the same rules as {@see \kim\present\cameraapi\camera\preset\CameraPresetRegistry} and
 * {@see \kim\present\cameraapi\aimassist\AimAssistPresetRegistry}:
 * {@see self::register()} rejects a name that is taken,
 * {@see self::replace()} needs a name that is registered, names are case-insensitive (normalized to lowercase), and
 * the built-in presets can be neither replaced nor unregistered. Nothing is sent to the clients when the registry
 * changes: a preset is sent when it is applied.
 */
final class HudPresetRegistry{

    /** Built-in preset that shows every HUD element. */
    public const PRESET_DEFAULT = "default";

    /** Built-in preset that hides every HUD element. */
    public const PRESET_CLEAR = "clear";

    /** @var array<string, HudPreset> */
    private static array $members;

    private static function checkInit() : void{
        if(!isset(self::$members)){
            self::$members = [];
            self::$members[self::PRESET_DEFAULT] = HudPreset::createHiding(self::PRESET_DEFAULT);
            self::$members[self::PRESET_CLEAR] = HudPreset::create(self::PRESET_CLEAR);
        }
    }

    private static function isBuiltIn(string $name) : bool{
        return $name === self::PRESET_DEFAULT || $name === self::PRESET_CLEAR;
    }

    /**
     * Registers a HUD preset.
     *
     * @param HudPreset $preset The preset to add; its name must not be registered yet.
     *
     * @throws \InvalidArgumentException If a preset with that name is already registered.
     */
    public static function register(HudPreset $preset) : void{
        self::checkInit();
        $name = $preset->getName();
        if(isset(self::$members[$name])){
            throw new \InvalidArgumentException("The HUD preset \"$name\" is already registered");
        }
        self::$members[$name] = $preset;
    }

    /**
     * Registers several HUD presets in order. Either all presets are registered or, if one is invalid, none of them.
     *
     * @param HudPreset ...$presets The presets.
     *
     * @throws \InvalidArgumentException If a name is already registered (or repeated in the call).
     */
    public static function registerAll(HudPreset ...$presets) : void{
        self::checkInit();
        $before = self::$members;
        try{
            foreach($presets as $preset){
                self::register($preset);
            }
        }catch(\InvalidArgumentException $e){
            self::$members = $before;
            throw $e;
        }
    }

    /**
     * Replaces a registered HUD preset. Sessions that already applied it keep what they have until it is applied
     * again.
     *
     * @param HudPreset $preset The new preset; the name selects the preset to replace.
     *
     * @throws \InvalidArgumentException If no preset is registered under that name, or it is a built-in one.
     */
    public static function replace(HudPreset $preset) : void{
        self::checkInit();
        $name = $preset->getName();
        if(!isset(self::$members[$name])){
            throw new \InvalidArgumentException("The HUD preset \"$name\" is not registered, use register()");
        }
        if(self::isBuiltIn($name)){
            throw new \InvalidArgumentException("The built-in HUD preset \"$name\" cannot be replaced");
        }
        self::$members[$name] = $preset;
    }

    /**
     * Removes a HUD preset.
     *
     * @param string $name Case-insensitive preset name.
     *
     * @return bool Whether a preset was removed.
     *
     * @throws \InvalidArgumentException If the preset is a built-in one.
     */
    public static function unregister(string $name) : bool{
        self::checkInit();
        $key = RegistryNames::normalize($name);
        if(self::isBuiltIn($key)){
            throw new \InvalidArgumentException("The built-in HUD preset \"$key\" cannot be unregistered");
        }
        if(!isset(self::$members[$key])){
            return false;
        }
        unset(self::$members[$key]);
        return true;
    }

    /**
     * Retrieves a preset by name.
     *
     * @param string $name Case-insensitive preset name (e.g. {@see self::PRESET_DEFAULT}).
     *
     * @return HudPreset|null The preset if found, null otherwise.
     */
    public static function get(string $name) : ?HudPreset{
        self::checkInit();

        return self::$members[RegistryNames::normalize($name)] ?? null;
    }

    /**
     * Checks whether a preset with the given name is registered.
     *
     * @param string $name Case-insensitive preset name.
     */
    public static function has(string $name) : bool{
        return self::get($name) !== null;
    }

    /**
     * Returns all registered presets (built-in and custom).
     *
     * @return array<string, HudPreset> Name => preset, in registration order.
     */
    public static function getAll() : array{
        self::checkInit();

        return self::$members;
    }
}
