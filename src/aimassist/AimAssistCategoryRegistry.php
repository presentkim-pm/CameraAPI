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

use kim\present\cameraapi\utils\RegistryNames;

/**
 * Registry of the aim assist categories, which synchronizes them with the clients.
 *
 * The registry follows the same rules as {@see AimAssistPresetRegistry},
 * {@see \kim\present\cameraapi\camera\preset\CameraPresetRegistry} and
 * {@see \kim\present\cameraapi\hud\HudPresetRegistry}: {@see self::register()} rejects a name that is taken,
 * {@see self::replace()} needs a name that is registered, names are case-insensitive (normalized to lowercase), and
 * the built-in categories ({@see self::CATEGORY_BUCKET}, {@see self::CATEGORY_EMPTY_HAND},
 * {@see self::CATEGORY_DEFAULT} and {@see self::CATEGORY_ENTITY_ONLY}) can be neither replaced nor unregistered.
 *
 * Categories and presets are sent to the clients together, so a change of either list sends both.
 */
final class AimAssistCategoryRegistry{

    /** Category of the client for buckets. */
    public const CATEGORY_BUCKET = "minecraft:bucket";
    /** Category of the client for an empty hand. */
    public const CATEGORY_EMPTY_HAND = "minecraft:empty_hand";
    /** Default category of the client. */
    public const CATEGORY_DEFAULT = "minecraft:default";
    /** Category of CameraAPI that assists on entities only. */
    public const CATEGORY_ENTITY_ONLY = "cameraapi:entity_only";

    /** Built-in categories, which can be neither replaced nor unregistered */
    private const BUILT_IN = [
        self::CATEGORY_BUCKET,
        self::CATEGORY_EMPTY_HAND,
        self::CATEGORY_DEFAULT,
        self::CATEGORY_ENTITY_ONLY
    ];

    /** @var array<string, AimAssistCategoryDefinition> normalized name => definition, in registration order */
    private static array $members;

    /**
     * Registers the built-in categories if that has not happened yet.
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
     * Registers the vanilla aim assist categories, in the order of the vanilla Minecraft BE client.
     *
     * The values are derived from analyzing the vanilla 'CameraAimAssistPresetsPacket'.
     */
    private static function registerVanillaDefaults() : void{
        self::add(AimAssistCategoryBuilder::create(self::CATEGORY_BUCKET)
            ->block("minecraft:cauldron", 60)
            ->block("minecraft:lava", 60)
            ->block("minecraft:water", 60)
            ->defaultBlockPriority(30)
            ->build());
        $logs = [
            "minecraft:oak_log", "minecraft:cherry_log", "minecraft:birch_log", "minecraft:spruce_log",
            "minecraft:acacia_log", "minecraft:jungle_log", "minecraft:dark_oak_log", "minecraft:mangrove_log"
        ];
        $emptyHand = AimAssistCategoryBuilder::create(self::CATEGORY_EMPTY_HAND);
        foreach($logs as $log){
            $emptyHand->block($log, 60);
        }
        self::add($emptyHand->defaultBlockPriority(30)->build());
        self::add(AimAssistCategoryBuilder::create(self::CATEGORY_DEFAULT)
            ->block("minecraft:lever", 60)
            ->block("minecraft:oak_button", 60)
            ->block("minecraft:birch_button", 60)
            ->block("minecraft:spruce_button", 60)
            ->block("minecraft:dark_oak_button", 60)
            ->defaultBlockPriority(30)
            ->build());
    }

    /**
     * Registers the aim assist categories of this plugin for developers.
     *
     * - ENTITY_ONLY : Supports for targeting only entity.
     */
    private static function registerDefaultDefaults() : void{
        self::add(AimAssistCategoryBuilder::create(self::CATEGORY_ENTITY_ONLY)
            ->defaultEntityPriority(99)
            ->defaultBlockPriority(0)
            ->build());
    }

    /**
     * Adds a category to the member list without sending anything.
     *
     * @throws \InvalidArgumentException If the name is already registered.
     */
    private static function add(AimAssistCategoryDefinition $category) : void{
        $name = $category->getName();
        if(isset(self::$members[$name])){
            throw new \InvalidArgumentException("The aim assist category \"$name\" is already registered");
        }
        self::$members[$name] = $category;
    }

    /**
     * Registers an aim assist category and sends the updated lists to all online players.
     *
     * To register several categories at once, use {@see self::registerAll()}, which sends the lists once.
     *
     * @param AimAssistCategoryDefinition $category The category, typically built via {@see AimAssistCategoryBuilder}.
     *
     * @throws \InvalidArgumentException If a category with that name is already registered.
     */
    public static function register(AimAssistCategoryDefinition $category) : void{
        self::checkInit();
        self::add($category);
        AimAssistSync::sendToAll();
    }

    /**
     * Registers several aim assist categories in order and sends the lists to all online players only once.
     *
     * Either all categories are registered or, if one is invalid, none of them.
     *
     * @param AimAssistCategoryDefinition ...$categories The categories, typically built via
     *                                                   {@see AimAssistCategoryBuilder}.
     *
     * @throws \InvalidArgumentException If a name is already registered (or repeated in the call).
     */
    public static function registerAll(AimAssistCategoryDefinition ...$categories) : void{
        self::checkInit();

        $before = self::$members;
        try{
            foreach($categories as $category){
                self::add($category);
            }
        }catch(\InvalidArgumentException $e){
            self::$members = $before;
            throw $e;
        }

        if($categories !== []){
            AimAssistSync::sendToAll();
        }
    }

    /**
     * Replaces a registered aim assist category, keeping its position, and sends the updated lists to all online
     * players.
     *
     * @param AimAssistCategoryDefinition $category The new definition; the name selects the category to replace.
     *
     * @throws \InvalidArgumentException If no category is registered under that name, or it is a built-in one.
     */
    public static function replace(AimAssistCategoryDefinition $category) : void{
        self::checkInit();
        $name = $category->getName();
        if(!isset(self::$members[$name])){
            throw new \InvalidArgumentException("The aim assist category \"$name\" is not registered, use register()");
        }
        if(in_array($name, self::BUILT_IN, true)){
            throw new \InvalidArgumentException("The built-in aim assist category \"$name\" cannot be replaced");
        }
        self::$members[$name] = $category;
        AimAssistSync::sendToAll();
    }

    /**
     * Removes an aim assist category and sends the updated lists to all online players.
     *
     * Categories after the removed one move up in the list. The plugin keeps the sessions in sync: the
     * {@see \kim\present\cameraapi\command\CameraAimAssistPriority} that a session applied is calculated again.
     *
     * @param string $name Case-insensitive category name.
     *
     * @return bool Whether a category was removed.
     *
     * @throws \InvalidArgumentException If the category is a built-in one (see the `CATEGORY_` constants).
     * @throws \LogicException           If a registered preset still refers to the category.
     */
    public static function unregister(string $name) : bool{
        self::checkInit();
        $key = RegistryNames::normalize($name);
        if(in_array($key, self::BUILT_IN, true)){
            throw new \InvalidArgumentException("The built-in aim assist category \"$key\" cannot be unregistered");
        }
        if(!isset(self::$members[$key])){
            return false;
        }
        foreach(AimAssistPresetRegistry::getAll() as $preset){
            if(in_array($key, $preset->getReferencedCategories(), true)){
                throw new \LogicException(
                    "The aim assist category \"$key\" is still used by the preset \"{$preset->getName()}\""
                );
            }
        }
        unset(self::$members[$key]);
        AimAssistSync::sendToAll();
        return true;
    }

    /**
     * Returns a registered category.
     *
     * @param string $name Case-insensitive category name.
     *
     * @return AimAssistCategoryDefinition|null Null if no category is registered under that name.
     */
    public static function get(string $name) : ?AimAssistCategoryDefinition{
        self::checkInit();
        return self::$members[RegistryNames::normalize($name)] ?? null;
    }

    /**
     * Whether a category with the given name is registered.
     *
     * @param string $name Case-insensitive category name.
     */
    public static function has(string $name) : bool{
        return self::get($name) !== null;
    }

    /**
     * Returns all registered categories.
     *
     * @return array<string, AimAssistCategoryDefinition> Name => definition, in registration order.
     */
    public static function getAll() : array{
        self::checkInit();
        return self::$members;
    }

    /**
     * Returns the position of the category in the list sent to clients, or null if it is not registered.
     *
     * @internal Used to build packets; positions shift when a category is unregistered.
     */
    public static function getIndex(string $name) : ?int{
        self::checkInit();
        $index = array_search(RegistryNames::normalize($name), array_keys(self::$members), true);
        return $index === false ? null : $index;
    }
}
