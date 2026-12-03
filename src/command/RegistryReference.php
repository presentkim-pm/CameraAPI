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

namespace kim\present\cameraapi\command;

use kim\present\cameraapi\aimassist\AimAssistCategoryRegistry;
use kim\present\cameraapi\aimassist\AimAssistPresetRegistry;
use kim\present\cameraapi\camera\preset\CameraPresetRegistry;
use kim\present\cameraapi\hud\HudPresetRegistry;

/**
 * A reference to an entry of one of the registries, returned by {@see CameraCommand::getRequirements()}.
 */
final readonly class RegistryReference{

    private function __construct(
        private RegistryKind $kind,
        private string $name
    ){}

    /**
     * Creates a reference to a camera preset of {@see CameraPresetRegistry}.
     *
     * @param string $name Name of the entry; it is not looked up here.
     *
     * @return self The reference.
     * @throws \InvalidArgumentException If the name is empty.
     */
    public static function cameraPreset(string $name) : self{
        return new self(RegistryKind::CAMERA_PRESET, self::requireName($name, "camera preset"));
    }

    /**
     * Creates a reference to an aim assist preset of {@see AimAssistPresetRegistry}.
     *
     * @param string $name Name of the entry; it is not looked up here.
     *
     * @return self The reference.
     * @throws \InvalidArgumentException If the name is empty.
     */
    public static function aimAssistPreset(string $name) : self{
        return new self(RegistryKind::AIM_ASSIST_PRESET, self::requireName($name, "aim assist preset"));
    }

    /**
     * Creates a reference to an aim assist category of {@see AimAssistCategoryRegistry}.
     *
     * @param string $name Name of the entry; it is not looked up here.
     *
     * @return self The reference.
     * @throws \InvalidArgumentException If the name is empty.
     */
    public static function aimAssistCategory(string $name) : self{
        return new self(RegistryKind::AIM_ASSIST_CATEGORY, self::requireName($name, "aim assist category"));
    }

    /**
     * Creates a reference to a HUD preset of {@see HudPresetRegistry}.
     *
     * @param string $name Name of the entry; it is not looked up here.
     *
     * @return self The reference.
     * @throws \InvalidArgumentException If the name is empty.
     */
    public static function hudPreset(string $name) : self{
        return new self(RegistryKind::HUD_PRESET, self::requireName($name, "HUD preset"));
    }

    private static function requireName(string $name, string $label) : string{
        if(trim($name) === ""){
            throw new \InvalidArgumentException("The $label name must not be empty");
        }
        return $name;
    }

    /**
     * Returns which registry the entry belongs to.
     *
     * @return RegistryKind The kind of the registry.
     */
    public function getKind() : RegistryKind{
        return $this->kind;
    }

    /**
     * Returns the name as it was given (the registries compare names case-insensitively).
     */
    public function getName() : string{
        return $this->name;
    }

    /**
     * Whether the entry is registered right now.
     */
    public function isRegistered() : bool{
        return match($this->kind){
            RegistryKind::CAMERA_PRESET => CameraPresetRegistry::has($this->name),
            RegistryKind::AIM_ASSIST_PRESET => AimAssistPresetRegistry::has($this->name),
            RegistryKind::AIM_ASSIST_CATEGORY => AimAssistCategoryRegistry::has($this->name),
            RegistryKind::HUD_PRESET => HudPresetRegistry::has($this->name)
        };
    }

    /**
     * Returns the names that are registered in the registry of this reference.
     *
     * @return list<string>
     */
    public function getRegisteredNames() : array{
        return array_keys(match($this->kind){
            RegistryKind::CAMERA_PRESET => CameraPresetRegistry::getAll(),
            RegistryKind::AIM_ASSIST_PRESET => AimAssistPresetRegistry::getAll(),
            RegistryKind::AIM_ASSIST_CATEGORY => AimAssistCategoryRegistry::getAll(),
            RegistryKind::HUD_PRESET => HudPresetRegistry::getAll()
        });
    }

    /**
     * Describes the entry and the registered ones, e.g. `camera preset 'x' (registered: a, b)`.
     */
    public function describe() : string{
        $label = match($this->kind){
            RegistryKind::CAMERA_PRESET => "camera preset",
            RegistryKind::AIM_ASSIST_PRESET => "aim assist preset",
            RegistryKind::AIM_ASSIST_CATEGORY => "aim assist category",
            RegistryKind::HUD_PRESET => "HUD preset"
        };
        return "$label '{$this->name}' (registered: " . implode(", ", $this->getRegisteredNames()) . ")";
    }

    /**
     * Creates the exception for an entry that is not registered.
     *
     * @return \InvalidArgumentException The exception, ready to be thrown by the caller.
     */
    public function createUnknownException() : \InvalidArgumentException{
        return new \InvalidArgumentException("Unknown " . $this->describe());
    }
}
