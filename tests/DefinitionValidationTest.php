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
use kim\present\cameraapi\aimassist\AimAssistCategoryDefinition;
use kim\present\cameraapi\aimassist\AimAssistPresetBuilder;
use kim\present\cameraapi\aimassist\AimAssistPresetDefinition;
use kim\present\cameraapi\camera\preset\CameraPresetBuilder;
use kim\present\cameraapi\camera\preset\CameraPresetDefinition;
use kim\present\cameraapi\camera\preset\PresetAimAssist;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use pocketmine\math\Vector2;
use pocketmine\math\Vector3;

/**
 * The public constructors of the definitions are `@internal`, but they check the same rules as the builders: no path
 * puts an invalid value into a registry.
 */
final class DefinitionValidationTest extends TestCase{

    /**
     * @return array<string, array{\Closure() : object}>
     */
    public static function invalidDefinitions() : array{
        return [
            "camera preset without a name" => [static fn() => new CameraPresetDefinition("  ")],
            "camera preset with NaN x" => [static fn() => new CameraPresetDefinition("a:b", "", NAN)],
            "camera preset with infinite z" => [static fn() => new CameraPresetDefinition("a:b", "", null, null, INF)],
            "camera preset with NaN pitch" => [static fn() => new CameraPresetDefinition("a:b", "", pitch: NAN)],
            "camera preset with pitch 9999" => [static fn() => new CameraPresetDefinition("a:b", "", pitch: 9999.0)],
            "camera preset with pitch below -90" => [
                static fn() => new CameraPresetDefinition("a:b", "", pitch: -90.5)
            ],
            "camera preset with infinite yaw" => [static fn() => new CameraPresetDefinition("a:b", "", yaw: INF)],
            "camera preset with negative rotation speed" => [
                static fn() => new CameraPresetDefinition("a:b", "", rotationSpeed: -1.0)
            ],
            "camera preset with negative radius" => [
                static fn() => new CameraPresetDefinition("a:b", "", radius: -0.5)
            ],
            "camera preset with NaN block listening radius" => [
                static fn() => new CameraPresetDefinition("a:b", "", blockListeningRadius: NAN)
            ],
            "camera preset with infinite yaw limit" => [
                static fn() => new CameraPresetDefinition("a:b", "", yawLimitMax: INF)
            ],
            "camera preset with NaN view offset" => [
                static fn() => new CameraPresetDefinition("a:b", "", viewOffset: new Vector2(NAN, 0))
            ],
            "camera preset with infinite entity offset" => [
                static fn() => new CameraPresetDefinition("a:b", "", entityOffset: new Vector3(0, INF, 0))
            ],
            "camera preset with NaN rotation limit" => [
                static fn() => new CameraPresetDefinition("a:b", "", horizontalRotationLimit: new Vector2(0, NAN))
            ],
            "camera preset with NaN starting rotation" => [
                static fn() => new CameraPresetDefinition("a:b", "", startingRotation: new Vector2(NAN, 0))
            ],
            "camera preset with itself as the parent" => [
                static fn() => new CameraPresetDefinition("a:b", " A:B ")
            ],
            "camera preset with a starting pitch over 90" => [
                static fn() => new CameraPresetDefinition("a:b", startingRotation: new Vector2(91, 0))
            ],
            "camera preset aim assist without a name" => [static fn() => new PresetAimAssist(" ")],
            "camera preset aim assist with NaN distance" => [
                static fn() => new PresetAimAssist("a:b", null, null, NAN)
            ],
            "aim assist preset without a name" => [static fn() => new AimAssistPresetDefinition("")],
            "aim assist preset with an empty entity" => [
                static fn() => new AimAssistPresetDefinition("a:b", exclusionEntities: [""])
            ],
            "aim assist preset with a blank block" => [
                static fn() => new AimAssistPresetDefinition("a:b", exclusionBlocks: ["minecraft:stone", " "])
            ],
            "aim assist preset with an empty liquid item" => [
                static fn() => new AimAssistPresetDefinition("a:b", liquidTargetingList: [""])
            ],
            "aim assist preset with an empty item setting" => [
                static fn() => new AimAssistPresetDefinition("a:b", itemSettings: ["" => "a:c"])
            ],
            "aim assist preset with an item setting without a category" => [
                static fn() => new AimAssistPresetDefinition("a:b", itemSettings: ["minecraft:stick" => " "])
            ],
            "aim assist preset with an empty default category" => [
                static fn() => new AimAssistPresetDefinition("a:b", defaultItemSettings: "")
            ],
            "aim assist preset with an empty hand category" => [
                static fn() => new AimAssistPresetDefinition("a:b", defaultHandSettings: " ")
            ],
            "aim assist category without a name" => [static fn() => new AimAssistCategoryDefinition(" ")],
            "aim assist category with an empty entity" => [
                static fn() => new AimAssistCategoryDefinition("a:b", [" " => 1])
            ],
            "aim assist category with an entity priority over 32 bits" => [
                static fn() => new AimAssistCategoryDefinition("a:b", ["minecraft:pig" => 2147483648])
            ],
            "aim assist category with an empty block" => [
                static fn() => new AimAssistCategoryDefinition("a:b", [], ["" => 1])
            ],
            "aim assist category with an empty block tag" => [
                static fn() => new AimAssistCategoryDefinition("a:b", [], [], ["" => 1])
            ],
            "aim assist category with an empty family" => [
                static fn() => new AimAssistCategoryDefinition("a:b", [], [], [], ["" => 1])
            ],
            "aim assist category with a default priority under 32 bits" => [
                static fn() => new AimAssistCategoryDefinition("a:b", defaultEntityPriority: -2147483649)
            ],
            "aim assist category with a default block priority over 32 bits" => [
                static fn() => new AimAssistCategoryDefinition("a:b", defaultBlockPriority: 2147483648)
            ]
        ];
    }

    /**
     * @param \Closure() : object $create
     */
    #[DataProvider("invalidDefinitions")]
    public function testTheConstructorRejectsWhatTheBuilderRejects(\Closure $create) : void{
        $this->expectException(\InvalidArgumentException::class);
        $create();
    }

    public function testBoundaryValuesAreAccepted() : void{
        $preset = new CameraPresetDefinition(
            " A:B ",
            " P:Q ",
            0.0,
            -1000.5,
            1000.5,
            -90.0,
            720.0,
            0.0,
            true,
            new Vector2(-45, 45),
            new Vector2(-30, 30),
            false,
            0.0,
            new Vector2(1, 1),
            new Vector3(0, 1, 0),
            0.0,
            -90.0,
            90.0
        );
        self::assertSame("a:b", $preset->getName());
        self::assertSame("p:q", $preset->getParent());
        self::assertSame(-90.0, $preset->getPitch());

        self::assertSame(90.0, (new CameraPresetDefinition("a:c", pitch: 90.0))->getPitch());
        self::assertSame("a:b", (new PresetAimAssist(" A:B "))->getPresetId());
        self::assertNull((new PresetAimAssist())->getPresetId());

        $category = new AimAssistCategoryDefinition("a:d", ["minecraft:pig" => -2147483648], [], [], [], 2147483647);
        self::assertSame(2147483647, $category->getDefaultEntityPriority());
    }

    public function testTheBuilderRejectsAStartingRotationPitchOutsideOfMinus90To90() : void{
        $this->expectException(\InvalidArgumentException::class);
        CameraPresetBuilder::create("a:b")->startingRotation(new Vector2(-90.5, 10));
    }

    public function testAStartingRotationPitchOfExactly90IsAccepted() : void{
        $preset = CameraPresetBuilder::create("a:b")->startingRotation(new Vector2(-90, 400))->build();
        self::assertSame(-90.0, $preset->getStartingRotation()?->x);
    }

    public function testTheBuildersRejectAnEmptyNameAtCreate() : void{
        foreach([CameraPresetBuilder::class, AimAssistPresetBuilder::class, AimAssistCategoryBuilder::class] as $class){
            try{
                $class::create(" ");
                self::fail("$class::create() accepted an empty name");
            }catch(\InvalidArgumentException){
                self::addToAssertionCount(1);
            }
        }
    }

    public function testTheBuilderRejectsAPitchOutsideOfMinus90To90() : void{
        $this->expectException(\InvalidArgumentException::class);
        CameraPresetBuilder::create("a:b")->pitch(91.0);
    }
}
