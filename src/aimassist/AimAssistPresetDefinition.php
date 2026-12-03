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

use kim\present\cameraapi\utils\CameraValueGuard;
use kim\present\cameraapi\utils\RegistryNames;

/**
 * An aim assist preset: what the aim assist targets and ignores, and which category applies to which item.
 *
 * An immutable value object that is registered in {@see AimAssistPresetRegistry::register()}. The name and the
 * category names are normalized to lowercase. Use {@see AimAssistPresetBuilder} to create one.
 *
 * The constructor checks the same rules as the builder, so a definition is valid however it was created.
 */
final readonly class AimAssistPresetDefinition{

    private string $name;
    /** @var array<string, string> */
    private array $itemSettings;
    private ?string $defaultItemSettings;
    private ?string $defaultHandSettings;

    /**
     * Use {@see AimAssistPresetBuilder}, which reports a wrong value at the call that passes it.
     *
     * @param string               $name                        Name of the preset, e.g. "myplugin:bosses"
     *                                                          (case-insensitive).
     * @param list<string>         $exclusionBlocks             Blocks that are never targeted.
     * @param list<string>         $exclusionEntities           Entities that are never targeted.
     * @param list<string>         $exclusionBlockTags          Block tags that are never targeted.
     * @param list<string>         $exclusionEntityTypeFamilies Entity type families that are never targeted.
     * @param list<string>         $liquidTargetingList         Items that may target liquids.
     * @param array<string, string> $itemSettings               Item identifier => category name.
     * @param string|null          $defaultItemSettings         Category of items that are not listed.
     * @param string|null          $defaultHandSettings         Category of the empty hand.
     *
     * @throws \InvalidArgumentException If the name, an identifier or a category name is empty.
     *
     * @internal Create definitions with {@see AimAssistPresetBuilder}.
     */
    public function __construct(
        string $name,
        private array $exclusionBlocks = [],
        private array $exclusionEntities = [],
        private array $exclusionBlockTags = [],
        private array $exclusionEntityTypeFamilies = [],
        private array $liquidTargetingList = [],
        array $itemSettings = [],
        ?string $defaultItemSettings = null,
        ?string $defaultHandSettings = null
    ){
        $this->name = RegistryNames::require($name, "aim assist preset");
        foreach(["block" => $exclusionBlocks, "entity" => $exclusionEntities, "block tag" => $exclusionBlockTags,
            "entity type family" => $exclusionEntityTypeFamilies, "item" => $liquidTargetingList] as $label => $list){
            foreach($list as $identifier){
                CameraValueGuard::identifier($identifier, "The $label identifier of an aim assist preset");
            }
        }
        $categories = [];
        foreach($itemSettings as $item => $category){
            // PHP turns numeric string keys into integers
            CameraValueGuard::identifier((string) $item, "The item identifier of an aim assist preset");
            $categories[$item] = RegistryNames::require($category, "aim assist preset category");
        }
        $this->itemSettings = $categories;
        $this->defaultItemSettings = $defaultItemSettings === null
            ? null
            : RegistryNames::require($defaultItemSettings, "aim assist preset category");
        $this->defaultHandSettings = $defaultHandSettings === null
            ? null
            : RegistryNames::require($defaultHandSettings, "aim assist preset category");
    }

    /**
     * Returns the normalized (lowercase) name of the preset.
     */
    public function getName() : string{
        return $this->name;
    }

    /**
     * Returns the blocks that are never targeted.
     *
     * @return list<string> The block identifiers.
     */
    public function getExclusionBlocks() : array{
        return $this->exclusionBlocks;
    }

    /**
     * Returns the entities that are never targeted.
     *
     * @return list<string> The entity identifiers.
     */
    public function getExclusionEntities() : array{
        return $this->exclusionEntities;
    }

    /**
     * Returns the block tags that are never targeted.
     *
     * @return list<string> The block tags.
     */
    public function getExclusionBlockTags() : array{
        return $this->exclusionBlockTags;
    }

    /**
     * Returns the entity type families that are never targeted.
     *
     * @return list<string> The entity type families.
     */
    public function getExclusionEntityTypeFamilies() : array{
        return $this->exclusionEntityTypeFamilies;
    }

    /**
     * Returns the items that may target liquids.
     *
     * @return list<string> The item identifiers.
     */
    public function getLiquidTargetingList() : array{
        return $this->liquidTargetingList;
    }

    /**
     * Returns the category of each item that has its own setting.
     *
     * @return array<string, string> Item identifier => (lowercase) category name.
     */
    public function getItemSettings() : array{
        return $this->itemSettings;
    }

    /**
     * Returns the (lowercase) name of the category of items that are not listed in the item settings.
     *
     * @return ?string The default item settings category, or null if it is not set.
     */
    public function getDefaultItemSettings() : ?string{
        return $this->defaultItemSettings;
    }

    /**
     * Returns the (lowercase) name of the category of the empty hand.
     *
     * @return ?string The default hand settings category, or null if it is not set.
     */
    public function getDefaultHandSettings() : ?string{
        return $this->defaultHandSettings;
    }

    /**
     * Returns the names of the categories this preset refers to.
     *
     * @return list<string> The category names, one for each item setting and for the two defaults that are set.
     */
    public function getReferencedCategories() : array{
        $names = array_values($this->itemSettings);
        foreach([$this->defaultItemSettings, $this->defaultHandSettings] as $name){
            if($name !== null){
                $names[] = $name;
            }
        }
        return $names;
    }
}
