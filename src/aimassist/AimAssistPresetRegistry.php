<?php

declare(strict_types=1);

namespace kim\present\cameraapi\aimassist;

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

final class AimAssistPresetRegistry{

    /** @var array<string, CameraAimAssistCategory> */
    private static array $categories;

    /** @var array<string, CameraAimAssistPreset> */
    private static array $presets;

    /** Whether the built-in entries are being registered, so that they are sent once at the end. */
    private static bool $initializing = false;

    public static function init() : void{
        self::checkInit();
    }

    protected static function checkInit() : void{
        if(!isset(self::$categories, self::$presets)){
            self::$categories = [];
            self::$presets = [];
            self::setup();
        }
    }

    protected static function setup() : void{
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
     * Register vanilla aim assist presets.
     *
     * These presets are registered in a specific order to mirror the vanilla Minecraft BE client.
     *
     * The values are derived from analyzing vanilla 'CameraAimAssistPresetsPacket' to ensure strict protocol
     * compatibility and behavior consistency.
     */
    protected static function registerVanillaDefaults() : void{
        self::registerCategoryDirect(
            identifier: DefaultAimAssistPresetIds::CATEGORY_BUCKET,
            blocks: [
                new CameraAimAssistCategoryPriority('minecraft:cauldron', 60),
                new CameraAimAssistCategoryPriority('minecraft:lava', 60),
                new CameraAimAssistCategoryPriority('minecraft:water', 60),
            ],
            defaultBlockPriority: 30,
        );
        self::registerCategoryDirect(
            identifier: DefaultAimAssistPresetIds::CATEGORY_EMPTY_HAND,
            blocks: [
                new CameraAimAssistCategoryPriority('minecraft:oak_log', 60),
                new CameraAimAssistCategoryPriority('minecraft:cherry_log', 60),
                new CameraAimAssistCategoryPriority('minecraft:birch_log', 60),
                new CameraAimAssistCategoryPriority('minecraft:spruce_log', 60),
                new CameraAimAssistCategoryPriority('minecraft:acacia_log', 60),
                new CameraAimAssistCategoryPriority('minecraft:jungle_log', 60),
                new CameraAimAssistCategoryPriority('minecraft:dark_oak_log', 60),
                new CameraAimAssistCategoryPriority('minecraft:mangrove_log', 60),
            ],
            defaultBlockPriority: 30,
        );
        self::registerCategoryDirect(
            identifier: DefaultAimAssistPresetIds::CATEGORY_DEFAULT,
            blocks: [
                new CameraAimAssistCategoryPriority('minecraft:lever', 60),
                new CameraAimAssistCategoryPriority('minecraft:oak_button', 60),
                new CameraAimAssistCategoryPriority('minecraft:birch_button', 60),
                new CameraAimAssistCategoryPriority('minecraft:spruce_button', 60),
                new CameraAimAssistCategoryPriority('minecraft:dark_oak_button', 60),
            ],
            defaultBlockPriority: 30,
        );

        self::registerPresetDirect(
            identifier: DefaultAimAssistPresetIds::MINECRAFT_DEFAULT,
            exclusionBlocks: ['minecraft:bedrock'],
            exclusionEntities: ['minecraft:arrow'],
            liquidTargetingList: [
                'minecraft:bucket',
                'minecraft:oak_boat',
                'minecraft:birch_boat',
                'minecraft:spruce_boat',
                'minecraft:jungle_boat',
                'minecraft:acacia_boat',
                'minecraft:dark_oak_boat',
                'minecraft:mangrove_boat',
                'minecraft:cherry_boat',
                'minecraft:bamboo_raft',
                'minecraft:oak_chest_boat',
                'minecraft:birch_chest_boat',
                'minecraft:spruce_chest_boat',
                'minecraft:jungle_chest_boat',
                'minecraft:acacia_chest_boat',
                'minecraft:dark_oak_chest_boat',
                'minecraft:mangrove_chest_boat',
                'minecraft:cherry_chest_boat',
                'minecraft:bamboo_chest_raft',
            ],
            itemSettings: [
                new CameraAimAssistPresetItemSettings(
                    DefaultAimAssistPresetIds::CATEGORY_BUCKET,
                    DefaultAimAssistPresetIds::CATEGORY_BUCKET
                )
            ],
            defaultItemSettings: DefaultAimAssistPresetIds::CATEGORY_DEFAULT,
            defaultHandSettings: DefaultAimAssistPresetIds::CATEGORY_EMPTY_HAND,
        );
    }

    /**
     * Register default aim assist presets for Developers.
     *
     * - ENTITY_ONLY : Supports for targeting only entity.
     */
    protected static function registerDefaultDefaults() : void{
        self::registerCategoryDirect(
            identifier: DefaultAimAssistPresetIds::CATEGORY_ENTITY_ONLY,
            defaultEntityPriority: 99,
            defaultBlockPriority: 0,
        );

        self::registerPresetDirect(
            identifier: DefaultAimAssistPresetIds::ENTITY_ONLY,
            exclusionEntities: ['minecraft:arrow'],
            defaultItemSettings: DefaultAimAssistPresetIds::CATEGORY_ENTITY_ONLY,
            defaultHandSettings: DefaultAimAssistPresetIds::CATEGORY_ENTITY_ONLY,
        );
    }

    /**
     * Registers an aim assist category and sends the updated lists to all online players.
     *
     * Names are case-insensitive. Registering again under the same name overwrites the previous category
     * (including built-in ones) and keeps its position in the list.
     *
     * @param CameraAimAssistCategory $category
     */
    public static function registerCategory(CameraAimAssistCategory $category) : void{
        self::checkInit();
        self::$categories[\strtolower($category->getName())] = $category;
        self::sendIfReady();
    }

    /**
     * Removes an aim assist category and sends the updated lists to all online players.
     *
     * Categories after the removed one move up in the list, which changes the positions used by
     * {@see AimAssistActorPriorityBuilder}.
     *
     * @param string $name Case-insensitive category name.
     *
     * @return bool Whether a category was removed.
     *
     * @throws \LogicException If a registered preset still refers to the category.
     */
    public static function unregisterCategory(string $name) : bool{
        self::checkInit();
        $key = \strtolower($name);
        if(!isset(self::$categories[$key])){
            return false;
        }
        foreach(self::$presets as $preset){
            if(\in_array($key, self::getReferencedCategories($preset), true)){
                throw new \LogicException(
                    "Aim assist category $name is still used by preset " . $preset->getIdentifier()
                );
            }
        }
        unset(self::$categories[$key]);
        self::sendIfReady();
        return true;
    }

    /**
     * Whether a category with the given name is registered.
     *
     * @param string $name Case-insensitive category name.
     */
    public static function isCategoryRegistered(string $name) : bool{
        return self::getCategory($name) !== null;
    }

    /**
     * @param CameraAimAssistCategoryPriority[] $entities
     * @param CameraAimAssistCategoryPriority[] $blocks
     * @param CameraAimAssistCategoryPriority[] $blockTags
     * @param CameraAimAssistCategoryPriority[] $entityTypeFamilies
     */
    public static function registerCategoryDirect(
        string $identifier,
        array $entities = [],
        array $blocks = [],
        array $blockTags = [],
        array $entityTypeFamilies = [],
        ?int $defaultEntityPriority = null,
        ?int $defaultBlockPriority = null
    ) : void{
        self::registerCategory(new CameraAimAssistCategory(
            $identifier,
            new CameraAimAssistCategoryPriorities(
                $entities,
                $blocks,
                $blockTags,
                $entityTypeFamilies,
                $defaultEntityPriority,
                $defaultBlockPriority,
            )
        ));
    }

    public static function getCategory(string $name) : ?CameraAimAssistCategory{
        self::checkInit();
        return self::$categories[\strtolower($name)] ?? null;
    }

    /**
     * @return list<CameraAimAssistCategory>
     */
    public static function getCategories() : array{
        self::checkInit();
        return \array_values(self::$categories);
    }

    /**
     * Registers an aim assist preset and sends the updated lists to all online players.
     *
     * Identifiers are case-insensitive. Registering again under the same identifier overwrites the previous
     * preset (including built-in ones) and keeps its position in the list.
     *
     * @param CameraAimAssistPreset $preset
     *
     * @throws \InvalidArgumentException If the preset refers to a category that is not registered. Register the
     *                                   categories first.
     */
    public static function registerPreset(CameraAimAssistPreset $preset) : void{
        self::checkInit();
        foreach(self::getReferencedCategories($preset) as $category){
            if(!isset(self::$categories[$category])){
                throw new \InvalidArgumentException(
                    "Aim assist preset " . $preset->getIdentifier() . " refers to unregistered category $category"
                );
            }
        }
        self::$presets[\strtolower($preset->getIdentifier())] = $preset;
        self::sendIfReady();
    }

    /**
     * Removes an aim assist preset and sends the updated lists to all online players.
     *
     * Presets after the removed one move up in the list, which changes the positions used by
     * {@see AimAssistActorPriorityBuilder}. A client that still has the removed preset active keeps it until the
     * next aim assist instruction.
     *
     * @param string $identifier Case-insensitive preset identifier.
     *
     * @return bool Whether a preset was removed.
     */
    public static function unregisterPreset(string $identifier) : bool{
        self::checkInit();
        $key = \strtolower($identifier);
        if(!isset(self::$presets[$key])){
            return false;
        }
        unset(self::$presets[$key]);
        self::sendIfReady();
        return true;
    }

    /**
     * Whether a preset with the given identifier is registered.
     *
     * @param string $identifier Case-insensitive preset identifier.
     */
    public static function isPresetRegistered(string $identifier) : bool{
        return self::getPreset($identifier) !== null;
    }

    /**
     * Returns the lowercased names of the categories a preset refers to.
     *
     * @return list<string>
     */
    private static function getReferencedCategories(CameraAimAssistPreset $preset) : array{
        $names = [];
        foreach($preset->getItemSettings() as $settings){
            $names[] = \strtolower($settings->getCategoryName());
        }
        foreach([$preset->getDefaultItemSettings(), $preset->getDefaultHandSettings()] as $name){
            if($name !== null){
                $names[] = \strtolower($name);
            }
        }
        return $names;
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
     * @param string[]                            $exclusionBlocks
     * @param string[]                            $exclusionEntities
     * @param string[]                            $exclusionBlockTags
     * @param string[]                            $exclusionEntityTypeFamilies
     * @param string[]                            $liquidTargetingList
     * @param CameraAimAssistPresetItemSettings[] $itemSettings
     */
    public static function registerPresetDirect(
        string $identifier,
        array $exclusionBlocks = [],
        array $exclusionEntities = [],
        array $exclusionBlockTags = [],
        array $exclusionEntityTypeFamilies = [],
        array $liquidTargetingList = [],
        array $itemSettings = [],
        ?string $defaultItemSettings = null,
        ?string $defaultHandSettings = null
    ) : void{
        self::registerPreset(new CameraAimAssistPreset(
            $identifier,
            new CameraAimAssistPresetExclusionDefinition(
                $exclusionBlocks,
                $exclusionEntities,
                $exclusionBlockTags,
                $exclusionEntityTypeFamilies,
            ),
            $liquidTargetingList,
            $itemSettings,
            $defaultItemSettings,
            $defaultHandSettings,
        ));
    }

    public static function getPreset(string $identifier) : ?CameraAimAssistPreset{
        self::checkInit();
        return self::$presets[\strtolower($identifier)] ?? null;
    }

    /**
     * @return list<CameraAimAssistPreset>
     */
    public static function getPresets() : array{
        self::checkInit();
        return \array_values(self::$presets);
    }

    /**
     * Returns the position of the preset in the list sent to clients, or null if it is not registered.
     */
    public static function getPresetIndex(string $identifier) : ?int{
        self::checkInit();
        $index = \array_search(\strtolower($identifier), \array_keys(self::$presets), true);
        return $index === false ? null : $index;
    }

    /**
     * Returns the position of the category in the list sent to clients, or null if it is not registered.
     */
    public static function getCategoryIndex(string $name) : ?int{
        self::checkInit();
        $index = \array_search(\strtolower($name), \array_keys(self::$categories), true);
        return $index === false ? null : $index;
    }

    /**
     * @return list<CameraAimAssistCategory>
     */
    public static function toProtocolCategories() : array{
        return self::getCategories();
    }

    /**
     * @return list<CameraAimAssistPreset>
     */
    public static function toProtocolPresets() : array{
        return self::getPresets();
    }

    public static function createCameraAimAssistPresetsPacket() : CameraAimAssistPresetsPacket{
        return CameraAimAssistPresetsPacket::create(
            self::toProtocolCategories(),
            self::toProtocolPresets(),
            CameraAimAssistPresetsPacketOperation::SET
        );
    }

    public static function sendToAll() : void{
        foreach(Server::getInstance()->getOnlinePlayers() as $player){
            self::sendTo($player);
        }
    }

    public static function sendTo(Player $player) : void{
        $player->getNetworkSession()->sendDataPacket(self::createCameraAimAssistPresetsPacket());
    }
}

