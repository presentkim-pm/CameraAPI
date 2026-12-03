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

namespace kim\present\cameraapi\tests;

use kim\present\cameraapi\aimassist\AimAssistCategoryBuilder;
use kim\present\cameraapi\aimassist\AimAssistPresetBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The aim assist builders validate their values and produce the normalized definitions.
 */
final class AimAssistBuilderTest extends TestCase{

    public function testCategoryBuilderKeepsTheOrderOfTheEntities() : void{
        $category = AimAssistCategoryBuilder::create("MyPlugin:Bosses")
            ->entity("minecraft:wither", 90)
            ->entity("minecraft:ender_dragon", 80)
            ->block("minecraft:lever", 60)
            ->blockTag("wood", 5)
            ->entityTypeFamily("monster", 7)
            ->defaultEntityPriority(10)
            ->defaultBlockPriority(-1)
            ->entity("minecraft:wither", 95)
            ->build();

        self::assertSame("myplugin:bosses", $category->getName());
        self::assertSame(["minecraft:wither" => 95, "minecraft:ender_dragon" => 80], $category->getEntities());
        self::assertSame(["minecraft:lever" => 60], $category->getBlocks());
        self::assertSame(["wood" => 5], $category->getBlockTags());
        self::assertSame(["monster" => 7], $category->getEntityTypeFamilies());
        self::assertSame(10, $category->getDefaultEntityPriority());
        self::assertSame(-1, $category->getDefaultBlockPriority());
    }

    public function testPresetBuilderAddsToTheListsAndNormalizesCategoryNames() : void{
        $preset = AimAssistPresetBuilder::create("MyPlugin:Bosses")
            ->exclusionBlocks("minecraft:bedrock")
            ->exclusionBlocks("minecraft:barrier")
            ->exclusionEntities("minecraft:arrow")
            ->exclusionBlockTags("wood")
            ->exclusionEntityTypeFamilies("monster")
            ->liquidTargeting("minecraft:bucket")
            ->itemSetting("minecraft:bucket", "MyPlugin:Bucket")
            ->defaultItemSettings("MyPlugin:Items")
            ->defaultHandSettings("MyPlugin:HAND")
            ->build();

        self::assertSame("myplugin:bosses", $preset->getName());
        self::assertSame(["minecraft:bedrock", "minecraft:barrier"], $preset->getExclusionBlocks());
        self::assertSame(["minecraft:arrow"], $preset->getExclusionEntities());
        self::assertSame(["wood"], $preset->getExclusionBlockTags());
        self::assertSame(["monster"], $preset->getExclusionEntityTypeFamilies());
        self::assertSame(["minecraft:bucket"], $preset->getLiquidTargetingList());
        self::assertSame(["minecraft:bucket" => "myplugin:bucket"], $preset->getItemSettings());
        self::assertSame("myplugin:items", $preset->getDefaultItemSettings());
        self::assertSame("myplugin:hand", $preset->getDefaultHandSettings());
        self::assertSame(
            ["myplugin:bucket", "myplugin:items", "myplugin:hand"],
            $preset->getReferencedCategories()
        );
    }

    /**
     * @return array<string, array{\Closure() : mixed}>
     */
    public static function invalidBuilds() : array{
        return [
            "empty category name" => [static fn() => AimAssistCategoryBuilder::create(" ")->build()],
            "empty preset name" => [static fn() => AimAssistPresetBuilder::create("")->build()],
            "empty entity identifier" => [static fn() => AimAssistCategoryBuilder::create("a:b")->entity("", 1)],
            "empty block identifier" => [static fn() => AimAssistCategoryBuilder::create("a:b")->block(" ", 1)],
            "empty block tag" => [static fn() => AimAssistCategoryBuilder::create("a:b")->blockTag("", 1)],
            "empty entity type family" => [
                static fn() => AimAssistCategoryBuilder::create("a:b")->entityTypeFamily("", 1)
            ],
            "entity priority above 32 bits" => [
                static fn() => AimAssistCategoryBuilder::create("a:b")->entity("a:c", 2147483648)
            ],
            "block priority below 32 bits" => [
                static fn() => AimAssistCategoryBuilder::create("a:b")->block("a:c", -2147483649)
            ],
            "default entity priority above 32 bits" => [
                static fn() => AimAssistCategoryBuilder::create("a:b")->defaultEntityPriority(PHP_INT_MAX)
            ],
            "default block priority below 32 bits" => [
                static fn() => AimAssistCategoryBuilder::create("a:b")->defaultBlockPriority(PHP_INT_MIN)
            ],
            "empty excluded block" => [static fn() => AimAssistPresetBuilder::create("a:b")->exclusionBlocks("x", "")],
            "empty excluded entity" => [static fn() => AimAssistPresetBuilder::create("a:b")->exclusionEntities(" ")],
            "empty liquid item" => [static fn() => AimAssistPresetBuilder::create("a:b")->liquidTargeting("")],
            "empty item setting item" => [static fn() => AimAssistPresetBuilder::create("a:b")->itemSetting("", "a:c")],
            "empty item setting category" => [
                static fn() => AimAssistPresetBuilder::create("a:b")->itemSetting("a:item", " ")
            ],
            "empty default item category" => [
                static fn() => AimAssistPresetBuilder::create("a:b")->defaultItemSettings("")
            ],
            "empty default hand category" => [
                static fn() => AimAssistPresetBuilder::create("a:b")->defaultHandSettings("")
            ]
        ];
    }

    /**
     * @param \Closure() : mixed $build
     */
    #[DataProvider("invalidBuilds")]
    public function testInvalidValuesAreRejected(\Closure $build) : void{
        $this->expectException(\InvalidArgumentException::class);
        $build();
    }

    public function testThe32BitBoundariesAreAccepted() : void{
        $category = AimAssistCategoryBuilder::create("a:b")
            ->entity("a:max", 2147483647)
            ->entity("a:min", -2147483648)
            ->build();

        self::assertSame(["a:max" => 2147483647, "a:min" => -2147483648], $category->getEntities());
    }
}
