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

/**
 * An aim assist category: priorities of entities and blocks, referred to by aim assist presets.
 *
 * An immutable value object that is registered in {@see AimAssistCategoryRegistry::register()}. The name is
 * normalized to lowercase. Use {@see AimAssistCategoryBuilder} to create one.
 */
final readonly class AimAssistCategoryDefinition{

    private string $name;

    /**
     * Prefer {@see AimAssistCategoryBuilder}, which also validates the values.
     *
     * @param string                $name                  Name of the category, e.g. "myplugin:bosses"
     *                                                     (case-insensitive).
     * @param array<string, int>    $entities              Entity identifier => priority. The order matters: it is
     *                                                     the order that
     *                                                     {@see \kim\present\cameraapi\command\CameraAimAssistPriority}
     *                                                     refers to.
     * @param array<string, int>    $blocks                Block identifier => priority.
     * @param array<string, int>    $blockTags             Block tag => priority.
     * @param array<string, int>    $entityTypeFamilies    Entity type family => priority.
     * @param int|null              $defaultEntityPriority Priority of entities that are not listed.
     * @param int|null              $defaultBlockPriority  Priority of blocks that are not listed.
     *
     * @throws \InvalidArgumentException If the name is empty.
     */
    public function __construct(
        string $name,
        private array $entities = [],
        private array $blocks = [],
        private array $blockTags = [],
        private array $entityTypeFamilies = [],
        private ?int $defaultEntityPriority = null,
        private ?int $defaultBlockPriority = null
    ){
        $normalized = strtolower(trim($name));
        if($normalized === ""){
            throw new \InvalidArgumentException("An aim assist category needs a name");
        }
        $this->name = $normalized;
    }

    /**
     * Returns the normalized (lowercase) name of the category.
     */
    public function getName() : string{
        return $this->name;
    }

    /**
     * @return array<string, int> Entity identifier => priority, in the order that is sent to the client.
     */
    public function getEntities() : array{
        return $this->entities;
    }

    /**
     * @return array<string, int> Block identifier => priority.
     */
    public function getBlocks() : array{
        return $this->blocks;
    }

    /**
     * @return array<string, int> Block tag => priority.
     */
    public function getBlockTags() : array{
        return $this->blockTags;
    }

    /**
     * @return array<string, int> Entity type family => priority.
     */
    public function getEntityTypeFamilies() : array{
        return $this->entityTypeFamilies;
    }

    /**
     * Priority of entities that are not listed, or null for the default of the client.
     *
     * @return ?int The default priority of entities, or null if it is not set.
     */
    public function getDefaultEntityPriority() : ?int{
        return $this->defaultEntityPriority;
    }

    /**
     * Priority of blocks that are not listed, or null for the default of the client.
     *
     * @return ?int The default priority of blocks, or null if it is not set.
     */
    public function getDefaultBlockPriority() : ?int{
        return $this->defaultBlockPriority;
    }
}
