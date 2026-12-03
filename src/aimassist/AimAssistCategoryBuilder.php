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
 * A fluent builder for {@see AimAssistCategoryDefinition}.
 *
 * Every method validates its value and throws {@see \InvalidArgumentException} for an empty identifier and for a
 * priority that does not fit the protocol. The order in which entities are added is the order that
 * {@see \kim\present\cameraapi\command\CameraAimAssistPriority} refers to.
 *
 * Example:
 * ```php
 * AimAssistCategoryRegistry::register(
 *     AimAssistCategoryBuilder::create("myplugin:bosses")
 *         ->entity("minecraft:wither", 90)
 *         ->entity("minecraft:ender_dragon", 80)
 *         ->defaultEntityPriority(10)
 *         ->build()
 * );
 * ```
 */
final class AimAssistCategoryBuilder{

    /** @var array<string, int> */
    private array $entities = [];
    /** @var array<string, int> */
    private array $blocks = [];
    /** @var array<string, int> */
    private array $blockTags = [];
    /** @var array<string, int> */
    private array $entityTypeFamilies = [];
    private ?int $defaultEntityPriority = null;
    private ?int $defaultBlockPriority = null;

    private function __construct(private readonly string $name){}

    /**
     * Creates a new builder.
     *
     * @param string $name Name of the category, e.g. "myplugin:bosses" (case-insensitive).
     *
     * @return self A new builder.
     * @throws \InvalidArgumentException If the name is empty.
     */
    public static function create(string $name) : self{
        return new self(RegistryNames::require($name, "aim assist category"));
    }

    /**
     * Sets the priority of an entity. Adding the same entity again replaces its priority and keeps its position.
     *
     * @param string $identifier Entity identifier, e.g. "minecraft:zombie".
     * @param int    $priority   Priority of the entity.
     *
     * @return self This builder.
     * @throws \InvalidArgumentException If the identifier is empty or the priority does not fit the protocol.
     */
    public function entity(string $identifier, int $priority) : self{
        $this->entities[self::identifier($identifier, "entity")] =
            CameraValueGuard::int32($priority, "Entity priority");
        return $this;
    }

    /**
     * Sets the priority of a block. Adding the same block again replaces its priority.
     *
     * @param string $identifier Block identifier, e.g. "minecraft:lever".
     * @param int    $priority   Priority of the block.
     *
     * @return self This builder.
     * @throws \InvalidArgumentException If the identifier is empty or the priority does not fit the protocol.
     */
    public function block(string $identifier, int $priority) : self{
        $this->blocks[self::identifier($identifier, "block")] = CameraValueGuard::int32($priority, "Block priority");
        return $this;
    }

    /**
     * Sets the priority of a block tag. Adding the same tag again replaces its priority.
     *
     * @param string $tag      Block tag.
     * @param int    $priority Priority of the blocks with the tag.
     *
     * @return self This builder.
     * @throws \InvalidArgumentException If the tag is empty or the priority does not fit the protocol.
     */
    public function blockTag(string $tag, int $priority) : self{
        $this->blockTags[self::identifier($tag, "block tag")] =
            CameraValueGuard::int32($priority, "Block tag priority");
        return $this;
    }

    /**
     * Sets the priority of an entity type family. Adding the same family again replaces its priority.
     *
     * @param string $family   Entity type family, e.g. "monster".
     * @param int    $priority Priority of the entities of the family.
     *
     * @return self This builder.
     * @throws \InvalidArgumentException If the family is empty or the priority does not fit the protocol.
     */
    public function entityTypeFamily(string $family, int $priority) : self{
        $this->entityTypeFamilies[self::identifier($family, "entity type family")] =
            CameraValueGuard::int32($priority, "Entity type family priority");
        return $this;
    }

    /**
     * Sets the priority of entities that are not listed.
     *
     * @param int $priority Priority of entities that are not listed.
     *
     * @return self This builder.
     * @throws \InvalidArgumentException If the priority does not fit the protocol.
     */
    public function defaultEntityPriority(int $priority) : self{
        $this->defaultEntityPriority = CameraValueGuard::int32($priority, "Default entity priority");
        return $this;
    }

    /**
     * Sets the priority of blocks that are not listed.
     *
     * @param int $priority Priority of blocks that are not listed.
     *
     * @return self This builder.
     * @throws \InvalidArgumentException If the priority does not fit the protocol.
     */
    public function defaultBlockPriority(int $priority) : self{
        $this->defaultBlockPriority = CameraValueGuard::int32($priority, "Default block priority");
        return $this;
    }

    private static function identifier(string $identifier, string $label) : string{
        return CameraValueGuard::identifier($identifier, "The $label identifier of an aim assist category");
    }

    /**
     * Builds the definition without registering it.
     *
     * Pass the result to {@see AimAssistCategoryRegistry::register()}.
     *
     * @return AimAssistCategoryDefinition The immutable definition.
     * @throws \InvalidArgumentException If the name is empty.
     */
    public function build() : AimAssistCategoryDefinition{
        return new AimAssistCategoryDefinition(
            $this->name,
            $this->entities,
            $this->blocks,
            $this->blockTags,
            $this->entityTypeFamilies,
            $this->defaultEntityPriority,
            $this->defaultBlockPriority
        );
    }
}
