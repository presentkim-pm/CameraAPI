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
use pocketmine\network\mcpe\protocol\CameraAimAssistPresetsPacket;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistCategory;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistCategoryPriorities;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistCategoryPriority;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistPreset;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistPresetExclusionDefinition;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistPresetItemSettings;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistPresetsPacketOperation;
use pocketmine\player\Player;
use pocketmine\Server;

/**
 * Registry of the aim assist categories and presets, which synchronizes them with the clients.
 *
 * The registry follows the same rules as {@see \kim\present\cameraapi\camera\preset\CameraPresetRegistry} and
 * {@see \kim\present\cameraapi\hud\HudPresetRegistry}, once for presets and once for categories:
 * `register...()` rejects a name that is taken, `replace...()` needs a name that is registered, names are
 * case-insensitive (normalized to lowercase, including the category names a preset refers to), and the built-in
 * entries (see {@see DefaultAimAssistPresetIds}) can be neither replaced nor unregistered.
 */
final class AimAssistRegistry{

    /** Built-in presets, which can be neither replaced nor unregistered */
    private const BUILT_IN_PRESETS = [
        DefaultAimAssistPresetIds::MINECRAFT_DEFAULT,
        DefaultAimAssistPresetIds::ENTITY_ONLY
    ];
    /** Built-in categories, which can be neither replaced nor unregistered */
    private const BUILT_IN_CATEGORIES = [
        DefaultAimAssistPresetIds::CATEGORY_BUCKET,
        DefaultAimAssistPresetIds::CATEGORY_EMPTY_HAND,
        DefaultAimAssistPresetIds::CATEGORY_DEFAULT,
        DefaultAimAssistPresetIds::CATEGORY_ENTITY_ONLY
    ];

    /** @var array<string, AimAssistCategoryDefinition> */
    private static array $categories;

    /** @var array<string, AimAssistPresetDefinition> */
    private static array $presets;

    /** Whether the built-in entries are being registered, so that they are sent once at the end. */
    private static bool $initializing = false;

    /**
     * Registers the built-in categories and presets. Called when the plugin enables; later calls do nothing.
     *
     * @internal Called by the plugin.
     */
    public static function init() : void{
        self::checkInit();
    }

    private static function checkInit() : void{
        if(!isset(self::$categories, self::$presets)){
            self::$categories = [];
            self::$presets = [];
            self::setup();
        }
    }

    private static function setup() : void{
        self::$initializing = true;
        try{
            self::registerVanillaDefaults();
            self::registerDefaultDefaults();
        }finally{
            self::$initializing = false;
        }
        self::sendToAll();
    }

    /**
     * Registers the vanilla aim assist categories and presets, in the order of the vanilla Minecraft BE client.
     *
     * The values are derived from analyzing the vanilla 'CameraAimAssistPresetsPacket'.
     */
    private static function registerVanillaDefaults() : void{
        self::registerCategory(new AimAssistCategoryDefinition(
            name: DefaultAimAssistPresetIds::CATEGORY_BUCKET,
            blocks: [
                "minecraft:cauldron" => 60,
                "minecraft:lava" => 60,
                "minecraft:water" => 60
            ],
            defaultBlockPriority: 30
        ));
        self::registerCategory(new AimAssistCategoryDefinition(
            name: DefaultAimAssistPresetIds::CATEGORY_EMPTY_HAND,
            blocks: [
                "minecraft:oak_log" => 60,
                "minecraft:cherry_log" => 60,
                "minecraft:birch_log" => 60,
                "minecraft:spruce_log" => 60,
                "minecraft:acacia_log" => 60,
                "minecraft:jungle_log" => 60,
                "minecraft:dark_oak_log" => 60,
                "minecraft:mangrove_log" => 60
            ],
            defaultBlockPriority: 30
        ));
        self::registerCategory(new AimAssistCategoryDefinition(
            name: DefaultAimAssistPresetIds::CATEGORY_DEFAULT,
            blocks: [
                "minecraft:lever" => 60,
                "minecraft:oak_button" => 60,
                "minecraft:birch_button" => 60,
                "minecraft:spruce_button" => 60,
                "minecraft:dark_oak_button" => 60
            ],
            defaultBlockPriority: 30
        ));

        self::registerPreset(new AimAssistPresetDefinition(
            name: DefaultAimAssistPresetIds::MINECRAFT_DEFAULT,
            exclusionBlocks: ["minecraft:bedrock"],
            exclusionEntities: ["minecraft:arrow"],
            liquidTargetingList: [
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
            ],
            itemSettings: ["minecraft:bucket" => DefaultAimAssistPresetIds::CATEGORY_BUCKET],
            defaultItemSettings: DefaultAimAssistPresetIds::CATEGORY_DEFAULT,
            defaultHandSettings: DefaultAimAssistPresetIds::CATEGORY_EMPTY_HAND
        ));
    }

    /**
     * Registers the aim assist entries of this plugin for developers.
     *
     * - ENTITY_ONLY : Supports for targeting only entity.
     */
    private static function registerDefaultDefaults() : void{
        self::registerCategory(new AimAssistCategoryDefinition(
            name: DefaultAimAssistPresetIds::CATEGORY_ENTITY_ONLY,
            defaultEntityPriority: 99,
            defaultBlockPriority: 0
        ));

        self::registerPreset(new AimAssistPresetDefinition(
            name: DefaultAimAssistPresetIds::ENTITY_ONLY,
            exclusionEntities: ["minecraft:arrow"],
            defaultItemSettings: DefaultAimAssistPresetIds::CATEGORY_ENTITY_ONLY,
            defaultHandSettings: DefaultAimAssistPresetIds::CATEGORY_ENTITY_ONLY
        ));
    }

    /**
     * Registers an aim assist category and sends the updated lists to all online players.
     *
     * @param AimAssistCategoryDefinition $category
     *
     * @throws \InvalidArgumentException If a category with that name is already registered.
     */
    public static function registerCategory(AimAssistCategoryDefinition $category) : void{
        self::checkInit();
        $name = $category->getName();
        if(isset(self::$categories[$name])){
            throw new \InvalidArgumentException("The aim assist category \"$name\" is already registered");
        }
        self::$categories[$name] = $category;
        self::sendIfReady();
    }

    /**
     * Replaces a registered aim assist category, keeping its position, and sends the updated lists to all online
     * players.
     *
     * @param AimAssistCategoryDefinition $category The new definition; the name selects the category to replace.
     *
     * @throws \InvalidArgumentException If no category is registered under that name, or it is a built-in one.
     */
    public static function replaceCategory(AimAssistCategoryDefinition $category) : void{
        self::checkInit();
        $name = $category->getName();
        if(!isset(self::$categories[$name])){
            throw new \InvalidArgumentException(
                "The aim assist category \"$name\" is not registered, use registerCategory()"
            );
        }
        if(in_array($name, self::BUILT_IN_CATEGORIES, true)){
            throw new \InvalidArgumentException("The built-in aim assist category \"$name\" cannot be replaced");
        }
        self::$categories[$name] = $category;
        self::sendIfReady();
    }

    /**
     * Removes an aim assist category and sends the updated lists to all online players.
     *
     * Categories after the removed one move up in the list, which changes the positions that
     * {@see \kim\present\cameraapi\command\CameraAimAssistPriority} resolves when it is applied.
     *
     * @param string $name Case-insensitive category name.
     *
     * @return bool Whether a category was removed.
     *
     * @throws \InvalidArgumentException If the category is a built-in one (see {@see DefaultAimAssistPresetIds}).
     * @throws \LogicException           If a registered preset still refers to the category.
     */
    public static function unregisterCategory(string $name) : bool{
        self::checkInit();
        $key = strtolower(trim($name));
        if(in_array($key, self::BUILT_IN_CATEGORIES, true)){
            throw new \InvalidArgumentException("The built-in aim assist category \"$key\" cannot be unregistered");
        }
        if(!isset(self::$categories[$key])){
            return false;
        }
        foreach(self::$presets as $preset){
            if(in_array($key, $preset->getReferencedCategories(), true)){
                throw new \LogicException(
                    "The aim assist category \"$key\" is still used by the preset \"{$preset->getName()}\""
                );
            }
        }
        unset(self::$categories[$key]);
        self::sendIfReady();
        return true;
    }

    /**
     * Returns a registered category.
     *
     * @param string $name Case-insensitive category name.
     *
     * @return AimAssistCategoryDefinition|null Null if no category is registered under that name.
     */
    public static function getCategory(string $name) : ?AimAssistCategoryDefinition{
        self::checkInit();
        return self::$categories[strtolower(trim($name))] ?? null;
    }

    /**
     * Whether a category with the given name is registered.
     *
     * @param string $name Case-insensitive category name.
     */
    public static function hasCategory(string $name) : bool{
        return self::getCategory($name) !== null;
    }

    /**
     * Returns all registered categories.
     *
     * @return array<string, AimAssistCategoryDefinition> Name => definition, in registration order.
     */
    public static function getCategories() : array{
        self::checkInit();
        return self::$categories;
    }

    /**
     * Registers an aim assist preset and sends the updated lists to all online players.
     *
     * A preset that refers to a category that is not registered yet is still registered, and a warning is logged.
     * Register the categories first.
     *
     * @param AimAssistPresetDefinition $preset
     *
     * @throws \InvalidArgumentException If a preset with that name is already registered.
     */
    public static function registerPreset(AimAssistPresetDefinition $preset) : void{
        self::checkInit();
        $name = $preset->getName();
        if(isset(self::$presets[$name])){
            throw new \InvalidArgumentException("The aim assist preset \"$name\" is already registered");
        }
        self::warnIfCategoryIsMissing($preset);
        self::$presets[$name] = $preset;
        self::sendIfReady();
    }

    /**
     * Replaces a registered aim assist preset, keeping its position, and sends the updated lists to all online
     * players.
     *
     * @param AimAssistPresetDefinition $preset The new definition; the name selects the preset to replace.
     *
     * @throws \InvalidArgumentException If no preset is registered under that name, or it is a built-in one.
     */
    public static function replacePreset(AimAssistPresetDefinition $preset) : void{
        self::checkInit();
        $name = $preset->getName();
        if(!isset(self::$presets[$name])){
            throw new \InvalidArgumentException(
                "The aim assist preset \"$name\" is not registered, use registerPreset()"
            );
        }
        if(in_array($name, self::BUILT_IN_PRESETS, true)){
            throw new \InvalidArgumentException("The built-in aim assist preset \"$name\" cannot be replaced");
        }
        self::warnIfCategoryIsMissing($preset);
        self::$presets[$name] = $preset;
        self::sendIfReady();
    }

    private static function warnIfCategoryIsMissing(AimAssistPresetDefinition $preset) : void{
        foreach($preset->getReferencedCategories() as $category){
            if(!isset(self::$categories[$category])){
                // Allowed: the category can still be registered afterwards
                \GlobalLogger::get()->warning(
                    "Aim assist preset \"{$preset->getName()}\" refers to category \"$category\", " .
                    "which is not registered yet. Register the categories first"
                );
            }
        }
    }

    /**
     * Removes an aim assist preset and sends the updated lists to all online players.
     *
     * Presets after the removed one move up in the list, which changes the positions that
     * {@see \kim\present\cameraapi\command\CameraAimAssistPriority} resolves when it is applied.
     *
     * Sessions whose current aim assist uses the removed preset get it cleared.
     *
     * @param string $name Case-insensitive preset name.
     *
     * @return bool Whether a preset was removed.
     *
     * @throws \InvalidArgumentException If the preset is a built-in one (see {@see DefaultAimAssistPresetIds}).
     */
    public static function unregisterPreset(string $name) : bool{
        self::checkInit();
        $key = strtolower(trim($name));
        if(in_array($key, self::BUILT_IN_PRESETS, true)){
            throw new \InvalidArgumentException("The built-in aim assist preset \"$key\" cannot be unregistered");
        }
        if(!isset(self::$presets[$key])){
            return false;
        }
        unset(self::$presets[$key]);
        self::sendIfReady();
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
    public static function getPreset(string $name) : ?AimAssistPresetDefinition{
        self::checkInit();
        return self::$presets[strtolower(trim($name))] ?? null;
    }

    /**
     * Whether a preset with the given name is registered.
     *
     * @param string $name Case-insensitive preset name.
     */
    public static function hasPreset(string $name) : bool{
        return self::getPreset($name) !== null;
    }

    /**
     * Returns all registered presets.
     *
     * @return array<string, AimAssistPresetDefinition> Name => definition, in registration order.
     */
    public static function getPresets() : array{
        self::checkInit();
        return self::$presets;
    }

    /**
     * Returns the position of the preset in the list sent to clients, or null if it is not registered.
     *
     * @internal Used to build packets; positions shift when a preset is unregistered.
     */
    public static function getPresetIndex(string $name) : ?int{
        self::checkInit();
        $index = array_search(strtolower(trim($name)), array_keys(self::$presets), true);
        return $index === false ? null : $index;
    }

    /**
     * Returns the position of the category in the list sent to clients, or null if it is not registered.
     *
     * @internal Used to build packets; positions shift when a category is unregistered.
     */
    public static function getCategoryIndex(string $name) : ?int{
        self::checkInit();
        $index = array_search(strtolower(trim($name)), array_keys(self::$categories), true);
        return $index === false ? null : $index;
    }

    /**
     * Sends the lists to all players, unless the built-in entries are still being registered.
     */
    private static function sendIfReady() : void{
        if(!self::$initializing){
            self::sendToAll();
        }
    }

    /**
     * Creates the packet that replaces the aim assist categories and presets of a client.
     *
     * @internal Used by the plugin to synchronize the clients.
     */
    public static function createCameraAimAssistPresetsPacket() : CameraAimAssistPresetsPacket{
        self::checkInit();
        return CameraAimAssistPresetsPacket::create(
            array_values(array_map(self::toProtocolCategory(...), self::$categories)),
            array_values(array_map(self::toProtocolPreset(...), self::$presets)),
            CameraAimAssistPresetsPacketOperation::SET
        );
    }

    private static function toProtocolCategory(AimAssistCategoryDefinition $category) : CameraAimAssistCategory{
        return new CameraAimAssistCategory($category->getName(), new CameraAimAssistCategoryPriorities(
            self::toProtocolPriorities($category->getEntities()),
            self::toProtocolPriorities($category->getBlocks()),
            self::toProtocolPriorities($category->getBlockTags()),
            self::toProtocolPriorities($category->getEntityTypeFamilies()),
            $category->getDefaultEntityPriority(),
            $category->getDefaultBlockPriority()
        ));
    }

    /**
     * @param array<string, int> $priorities
     *
     * @return list<CameraAimAssistCategoryPriority>
     */
    private static function toProtocolPriorities(array $priorities) : array{
        $result = [];
        foreach($priorities as $identifier => $priority){
            // PHP turns numeric string keys into integers
            $result[] = new CameraAimAssistCategoryPriority((string) $identifier, $priority);
        }
        return $result;
    }

    private static function toProtocolPreset(AimAssistPresetDefinition $preset) : CameraAimAssistPreset{
        $itemSettings = [];
        foreach($preset->getItemSettings() as $item => $category){
            $itemSettings[] = new CameraAimAssistPresetItemSettings((string) $item, $category);
        }
        return new CameraAimAssistPreset(
            $preset->getName(),
            new CameraAimAssistPresetExclusionDefinition(
                $preset->getExclusionBlocks(),
                $preset->getExclusionEntities(),
                $preset->getExclusionBlockTags(),
                $preset->getExclusionEntityTypeFamilies()
            ),
            $preset->getLiquidTargetingList(),
            $itemSettings,
            $preset->getDefaultItemSettings(),
            $preset->getDefaultHandSettings()
        );
    }

    /**
     * Sends the registered categories and presets to every online player that has a session. A player who has not
     * joined yet (no session) is skipped: the client is not ready for the packet before the game started, and the
     * plugin sends the lists when the player joins.
     *
     * @internal Called by the registry itself.
     */
    public static function sendToAll() : void{
        foreach(Server::getInstance()->getOnlinePlayers() as $player){
            // A player without a session has not joined yet and gets the list in the join handler of the plugin
            if(Camera::get($player) !== null){
                self::sendTo($player);
            }
        }
    }

    /**
     * Sends the registered categories and presets to a player.
     *
     * @param Player $player The player to send to.
     *
     * @internal Called by the plugin when a player joins.
     */
    public static function sendTo(Player $player) : void{
        $player->getNetworkSession()->sendDataPacket(self::createCameraAimAssistPresetsPacket());
    }
}
