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

namespace kim\present\cameraapi\aimassist;

use kim\present\cameraapi\Camera;
use kim\present\cameraapi\camera\preset\CameraPresetRegistry;
use kim\present\cameraapi\utils\RegistryNames;
use pocketmine\Server;

/**
 * Registry of the aim assist presets, which synchronizes them with the clients.
 *
 * The registry follows the same rules as {@see AimAssistCategoryRegistry},
 * {@see \kim\present\cameraapi\camera\preset\CameraPresetRegistry} and
 * {@see \kim\present\cameraapi\hud\HudPresetRegistry}: {@see self::register()} rejects a name that is taken,
 * {@see self::replace()} needs a name that is registered, names are case-insensitive (normalized to lowercase,
 * including the category names a preset refers to), and the built-in presets ({@see self::PRESET_DEFAULT} and
 * {@see self::PRESET_ENTITY_ONLY}) can be neither replaced nor unregistered.
 *
 * Categories and presets are sent to the clients together, so a change of either list sends both.
 */
final class AimAssistPresetRegistry{

    /** The default aim assist preset of the client. */
    public const PRESET_DEFAULT = "minecraft:aim_assist_default";
    /**
     * Preset of CameraAPI that assists on entities only (uses {@see AimAssistCategoryRegistry::CATEGORY_ENTITY_ONLY}).
     */
    public const PRESET_ENTITY_ONLY = "cameraapi:aim_assist_entity_only";

    /** Built-in presets, which can be neither replaced nor unregistered */
    private const BUILT_IN = [
        self::PRESET_DEFAULT,
        self::PRESET_ENTITY_ONLY
    ];

    /** @var array<string, AimAssistPresetDefinition> normalized name => definition, in registration order */
    private static array $members;

    /**
     * Registers the built-in presets if that has not happened yet.
     *
     * @internal Called by the plugin; any other access initializes the registry lazily as well.
     */
    public static function init() : void{
        self::checkInit();
    }

    private static function checkInit() : void{
        if(!isset(self::$members)){
            self::$members = [];
            self::registerVanillaDefaults();
            self::registerDefaultDefaults();
        }
    }

    /**
     * Registers the vanilla aim assist presets, in the order of the vanilla Minecraft BE client.
     *
     * The values are derived from analyzing the vanilla 'CameraAimAssistPresetsPacket'.
     */
    private static function registerVanillaDefaults() : void{
        self::add(AimAssistPresetBuilder::create(self::PRESET_DEFAULT)
            ->exclusionBlocks("minecraft:bedrock")
            ->exclusionEntities("minecraft:arrow")
            ->liquidTargeting(
                "minecraft:bucket",
                "minecraft:oak_boat",
                "minecraft:birch_boat",
                "minecraft:spruce_boat",
                "minecraft:jungle_boat",
                "minecraft:acacia_boat",
                "minecraft:dark_oak_boat",
                "minecraft:mangrove_boat",
                "minecraft:cherry_boat",
                "minecraft:bamboo_raft",
                "minecraft:oak_chest_boat",
                "minecraft:birch_chest_boat",
                "minecraft:spruce_chest_boat",
                "minecraft:jungle_chest_boat",
                "minecraft:acacia_chest_boat",
                "minecraft:dark_oak_chest_boat",
                "minecraft:mangrove_chest_boat",
                "minecraft:cherry_chest_boat",
                "minecraft:bamboo_chest_raft"
            )
            ->itemSetting("minecraft:bucket", AimAssistCategoryRegistry::CATEGORY_BUCKET)
            ->defaultItemSettings(AimAssistCategoryRegistry::CATEGORY_DEFAULT)
            ->defaultHandSettings(AimAssistCategoryRegistry::CATEGORY_EMPTY_HAND)
            ->build());
    }

    /**
     * Registers the aim assist presets of this plugin for developers.
     *
     * - ENTITY_ONLY : Supports for targeting only entity.
     */
    private static function registerDefaultDefaults() : void{
        self::add(AimAssistPresetBuilder::create(self::PRESET_ENTITY_ONLY)
            ->exclusionEntities("minecraft:arrow")
            ->defaultItemSettings(AimAssistCategoryRegistry::CATEGORY_ENTITY_ONLY)
            ->defaultHandSettings(AimAssistCategoryRegistry::CATEGORY_ENTITY_ONLY)
            ->build());
    }

    /**
     * Adds a preset to the member list without sending anything.
     *
     * A category that is not registered yet only logs a warning.
     *
     * @throws \InvalidArgumentException If the name is already registered.
     */
    private static function add(AimAssistPresetDefinition $preset) : void{
        $name = $preset->getName();
        if(isset(self::$members[$name])){
            throw new \InvalidArgumentException("The aim assist preset \"$name\" is already registered");
        }
        self::warnIfCategoryIsMissing($preset);
        self::$members[$name] = $preset;
    }

    private static function warnIfCategoryIsMissing(AimAssistPresetDefinition $preset) : void{
        foreach($preset->getReferencedCategories() as $category){
            if(!AimAssistCategoryRegistry::has($category)){
                // Allowed: the category can still be registered afterwards
                \GlobalLogger::get()->warning(
                    "Aim assist preset \"{$preset->getName()}\" refers to category \"$category\", " .
                    "which is not registered yet. Register the categories first"
                );
            }
        }
    }

    /**
     * Registers an aim assist preset and sends the updated lists to all online players.
     *
     * A preset that refers to a category that is not registered yet is still registered, and a warning is logged.
     * Register the categories first.
     *
     * To register several presets at once, use {@see self::registerAll()}, which sends the lists once.
     *
     * @param AimAssistPresetDefinition $preset The preset, typically built via {@see AimAssistPresetBuilder}.
     *
     * @throws \InvalidArgumentException If a preset with that name is already registered.
     */
    public static function register(AimAssistPresetDefinition $preset) : void{
        self::checkInit();
        self::add($preset);
        AimAssistSync::sendToAll();
    }

    /**
     * Registers several aim assist presets in order and sends the lists to all online players only once.
     *
     * Either all presets are registered or, if one is invalid, none of them.
     *
     * @param AimAssistPresetDefinition ...$presets The presets, typically built via {@see AimAssistPresetBuilder}.
     *
     * @throws \InvalidArgumentException If a name is already registered (or repeated in the call).
     */
    public static function registerAll(AimAssistPresetDefinition ...$presets) : void{
        self::checkInit();

        $before = self::$members;
        try{
            foreach($presets as $preset){
                self::add($preset);
            }
        }catch(\InvalidArgumentException $e){
            self::$members = $before;
            throw $e;
        }

        if($presets !== []){
            AimAssistSync::sendToAll();
        }
    }

    /**
     * Replaces a registered aim assist preset, keeping its position, and sends the updated lists to all online
     * players.
     *
     * @param AimAssistPresetDefinition $preset The new definition; the name selects the preset to replace.
     *
     * @throws \InvalidArgumentException If no preset is registered under that name, or it is a built-in one.
     */
    public static function replace(AimAssistPresetDefinition $preset) : void{
        self::checkInit();
        $name = $preset->getName();
        if(!isset(self::$members[$name])){
            throw new \InvalidArgumentException("The aim assist preset \"$name\" is not registered, use register()");
        }
        if(in_array($name, self::BUILT_IN, true)){
            throw new \InvalidArgumentException("The built-in aim assist preset \"$name\" cannot be replaced");
        }
        self::warnIfCategoryIsMissing($preset);
        self::$members[$name] = $preset;
        AimAssistSync::sendToAll();
    }

    /**
     * Removes an aim assist preset and sends the updated lists to all online players.
     *
     * Presets after the removed one move up in the list. The plugin keeps the sessions in sync: sessions whose
     * current aim assist uses the removed preset get it cleared, and the
     * {@see \kim\present\cameraapi\command\CameraAimAssistPriority} that a session applied is calculated again.
     *
     * @param string $name Case-insensitive preset name.
     *
     * @return bool Whether a preset was removed.
     *
     * @throws \InvalidArgumentException If the preset is a built-in one ({@see self::PRESET_DEFAULT} or
     *                                   {@see self::PRESET_ENTITY_ONLY}).
     * @throws \LogicException           If a registered camera preset still refers to the preset in its aim assist
     *                                   settings ({@see PresetAimAssist}).
     */
    public static function unregister(string $name) : bool{
        self::checkInit();
        $key = RegistryNames::normalize($name);
        if(in_array($key, self::BUILT_IN, true)){
            throw new \InvalidArgumentException("The built-in aim assist preset \"$key\" cannot be unregistered");
        }
        if(!isset(self::$members[$key])){
            return false;
        }
        foreach(CameraPresetRegistry::getAll() as $cameraPreset){
            $presetId = $cameraPreset->getAimAssist()?->getPresetId();
            if($presetId !== null && RegistryNames::normalize($presetId) === $key){
                throw new \LogicException(
                    "The aim assist preset \"$key\" is still used by the camera preset " .
                    "\"{$cameraPreset->getName()}\". Replace or unregister the camera preset first"
                );
            }
        }
        unset(self::$members[$key]);
        AimAssistSync::sendToAll();
        foreach(Server::getInstance()->getOnlinePlayers() as $player){
            $session = Camera::get($player);
            if($session !== null && $session->getAimAssistPreset() === $key){
                $session->clearAimAssist();
            }
        }
        return true;
    }

    /**
     * Returns a registered preset.
     *
     * @param string $name Case-insensitive preset name.
     *
     * @return AimAssistPresetDefinition|null Null if no preset is registered under that name.
     */
    public static function get(string $name) : ?AimAssistPresetDefinition{
        self::checkInit();
        return self::$members[RegistryNames::normalize($name)] ?? null;
    }

    /**
     * Whether a preset with the given name is registered.
     *
     * @param string $name Case-insensitive preset name.
     */
    public static function has(string $name) : bool{
        return self::get($name) !== null;
    }

    /**
     * Returns all registered presets.
     *
     * @return array<string, AimAssistPresetDefinition> Name => definition, in registration order.
     */
    public static function getAll() : array{
        self::checkInit();
        return self::$members;
    }

    /**
     * Returns the position of the preset in the list sent to clients, or null if it is not registered.
     *
     * @internal Used to build packets; positions shift when a preset is unregistered.
     */
    public static function getIndex(string $name) : ?int{
        self::checkInit();
        $index = array_search(RegistryNames::normalize($name), array_keys(self::$members), true);
        return $index === false ? null : $index;
    }
}
