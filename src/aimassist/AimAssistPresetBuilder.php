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
 * A fluent builder for {@see AimAssistPresetDefinition}.
 *
 * Every method validates its value and throws {@see \InvalidArgumentException} for an empty identifier. The
 * categories that the preset refers to should be registered in {@see AimAssistCategoryRegistry} before the preset.
 *
 * Example:
 * ```php
 * AimAssistPresetRegistry::register(
 *     AimAssistPresetBuilder::create("myplugin:bosses")
 *         ->exclusionEntities("minecraft:arrow")
 *         ->defaultItemSettings("myplugin:bosses")
 *         ->defaultHandSettings("myplugin:bosses")
 *         ->build()
 * );
 * ```
 */
final class AimAssistPresetBuilder{

    /** @var list<string> */
    private array $exclusionBlocks = [];
    /** @var list<string> */
    private array $exclusionEntities = [];
    /** @var list<string> */
    private array $exclusionBlockTags = [];
    /** @var list<string> */
    private array $exclusionEntityTypeFamilies = [];
    /** @var list<string> */
    private array $liquidTargetingList = [];
    /** @var array<string, string> */
    private array $itemSettings = [];
    private ?string $defaultItemSettings = null;
    private ?string $defaultHandSettings = null;

    private function __construct(private readonly string $name){}

    /**
     * Creates a new builder.
     *
     * @param string $name Name of the preset, e.g. "myplugin:bosses" (case-insensitive).
     *
     * @return self A new builder.
     * @throws \InvalidArgumentException If the name is empty.
     */
    public static function create(string $name) : self{
        return new self(RegistryNames::require($name, "aim assist preset"));
    }

    /**
     * Adds blocks that are never targeted.
     *
     * @param string ...$identifiers Block identifiers.
     *
     * @return self This builder.
     * @throws \InvalidArgumentException If an identifier is empty.
     */
    public function exclusionBlocks(string ...$identifiers) : self{
        $this->exclusionBlocks = [...$this->exclusionBlocks, ...self::identifiers($identifiers, "block")];
        return $this;
    }

    /**
     * Adds entities that are never targeted.
     *
     * @param string ...$identifiers Entity identifiers.
     *
     * @return self This builder.
     * @throws \InvalidArgumentException If an identifier is empty.
     */
    public function exclusionEntities(string ...$identifiers) : self{
        $this->exclusionEntities = [...$this->exclusionEntities, ...self::identifiers($identifiers, "entity")];
        return $this;
    }

    /**
     * Adds block tags that are never targeted.
     *
     * @param string ...$tags Block tags.
     *
     * @return self This builder.
     * @throws \InvalidArgumentException If a tag is empty.
     */
    public function exclusionBlockTags(string ...$tags) : self{
        $this->exclusionBlockTags = [...$this->exclusionBlockTags, ...self::identifiers($tags, "block tag")];
        return $this;
    }

    /**
     * Adds entity type families that are never targeted.
     *
     * @param string ...$families Entity type families.
     *
     * @return self This builder.
     * @throws \InvalidArgumentException If a family is empty.
     */
    public function exclusionEntityTypeFamilies(string ...$families) : self{
        $this->exclusionEntityTypeFamilies = [
            ...$this->exclusionEntityTypeFamilies,
            ...self::identifiers($families, "entity type family")
        ];
        return $this;
    }

    /**
     * Adds items that may target liquids.
     *
     * @param string ...$identifiers Item identifiers.
     *
     * @return self This builder.
     * @throws \InvalidArgumentException If an identifier is empty.
     */
    public function liquidTargeting(string ...$identifiers) : self{
        $this->liquidTargetingList = [...$this->liquidTargetingList, ...self::identifiers($identifiers, "item")];
        return $this;
    }

    /**
     * Sets the category of an item. Setting the same item again replaces its category.
     *
     * @param string $item     Item identifier.
     * @param string $category Name of an aim assist category.
     *
     * @return self This builder.
     * @throws \InvalidArgumentException If the item or the category is empty.
     */
    public function itemSetting(string $item, string $category) : self{
        $this->itemSettings[self::identifier($item, "item")] = self::identifier($category, "category");
        return $this;
    }

    /**
     * Sets the category of items that are not listed.
     *
     * @param string $category Name of an aim assist category.
     *
     * @return self This builder.
     * @throws \InvalidArgumentException If the category is empty.
     */
    public function defaultItemSettings(string $category) : self{
        $this->defaultItemSettings = self::identifier($category, "category");
        return $this;
    }

    /**
     * Sets the category of the empty hand.
     *
     * @param string $category Name of an aim assist category.
     *
     * @return self This builder.
     * @throws \InvalidArgumentException If the category is empty.
     */
    public function defaultHandSettings(string $category) : self{
        $this->defaultHandSettings = self::identifier($category, "category");
        return $this;
    }

    private static function identifier(string $identifier, string $label) : string{
        return CameraValueGuard::identifier($identifier, "The $label identifier of an aim assist preset");
    }

    /**
     * @param array<array-key, string> $identifiers
     *
     * @return list<string>
     * @throws \InvalidArgumentException If an identifier is empty.
     */
    private static function identifiers(array $identifiers, string $label) : array{
        return array_values(array_map(
            static fn(string $identifier) : string => self::identifier($identifier, $label),
            $identifiers
        ));
    }

    /**
     * Builds the definition without registering it.
     *
     * Pass the result to {@see AimAssistPresetRegistry::register()}.
     *
     * @return AimAssistPresetDefinition The immutable definition.
     * @throws \InvalidArgumentException If the name is empty.
     */
    public function build() : AimAssistPresetDefinition{
        return new AimAssistPresetDefinition(
            $this->name,
            $this->exclusionBlocks,
            $this->exclusionEntities,
            $this->exclusionBlockTags,
            $this->exclusionEntityTypeFamilies,
            $this->liquidTargetingList,
            $this->itemSettings,
            $this->defaultItemSettings,
            $this->defaultHandSettings
        );
    }
}
