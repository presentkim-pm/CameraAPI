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

use kim\present\cameraapi\camera\preset\CameraPresetRegistry;
use kim\present\cameraapi\timeline\CameraTimeline;
use kim\present\cameraapi\timeline\CameraTimelineParser;
use kim\present\cameraapi\type\EaseType;
use pocketmine\network\mcpe\protocol\CameraAimAssistPacket;
use pocketmine\network\mcpe\protocol\CameraInstructionPacket;
use pocketmine\network\mcpe\protocol\CameraShakePacket;
use pocketmine\network\mcpe\protocol\ClientboundControlSchemeSetPacket;
use pocketmine\network\mcpe\protocol\PlayerFogPacket;
use pocketmine\network\mcpe\protocol\SetHudPacket;
use pocketmine\network\mcpe\protocol\types\camera\CameraSetInstructionEaseType;

final class TimelineTest extends TimelineTestCase{

    public function testJsonTimelinePlaysEncodablePackets() : void{
        $timeline = CameraTimelineParser::fromJson(json_encode([
            'steps' => [
                ['type' => 'set', 'preset' => CameraPresetRegistry::PRESET_FREE, 'position' => [1, 2, 3],
                    'rotation' => [0, 90], 'ease' => ['type' => 'in_out_sine', 'duration' => 1.0]],
                ['type' => 'fade', 'in' => 0.5, 'stay' => 0.5, 'out' => 0.5, 'color' => [255, 0, 0]],
                ['type' => 'fov', 'set' => 80.0, 'ease' => ['type' => 3, 'duration' => 2.0]],
                ['type' => 'fov', 'clear' => true],
                ['type' => 'fog', 'push' => [['fogId' => 'minecraft:fog_hell']]],
                ['type' => 'controlScheme', 'scheme' => 'player_relative'],
                ['type' => 'target', 'entityId' => 42, 'offset' => [0, 1, 0]],
                ['type' => 'attachToEntity', 'entityId' => 42],
                ['type' => 'detachFromEntity'],
                ['type' => 'shake', 'intensity' => 1.0, 'duration' => 2.0, 'shakeType' => 'rotational'],
                ['type' => 'stopShake', 'shakeType' => 'rotational'],
                ['type' => 'hud', 'preset' => 'clear'],
                ['type' => 'aimAssist', 'preset' => 'minecraft:aim_assist_default', 'targetMode' => 'distance'],
                ['type' => 'clear'],
            ],
        ], JSON_THROW_ON_ERROR));

        $timeline->play($this->session);

        self::assertNotEmpty($this->sent);
        $classes = [];
        foreach($this->sent as $packet){
            $this->assertRoundTrip($packet);
            $classes[$packet::class] = true;
        }
        foreach([CameraInstructionPacket::class, PlayerFogPacket::class, ClientboundControlSchemeSetPacket::class,
                    CameraShakePacket::class, SetHudPacket::class, CameraAimAssistPacket::class] as $expected){
            self::assertArrayHasKey($expected, $classes, "$expected was not sent");
        }

        $ease = $this->sent[0];
        self::assertInstanceOf(CameraInstructionPacket::class, $ease);
        self::assertSame(CameraSetInstructionEaseType::IN_OUT_SINE, $ease->getSet()?->getEase()?->getType());
    }

    public function testEaseTypeAcceptsNamesAndOrdinals() : void{
        foreach(['linear', 'LINEAR', 'in_out_bounce', 0, '2', EaseType::SPRING] as $type){
            $timeline = CameraTimelineParser::fromArray(['steps' => [
                ['type' => 'fov', 'set' => 70.0, 'ease' => ['type' => $type, 'duration' => 1.0]],
            ]]);
            $timeline->play($this->session);
        }
        self::assertCount(6, $this->sent);

        $ordinal = $this->sent[4];
        self::assertInstanceOf(CameraInstructionPacket::class, $ordinal);
        self::assertSame(CameraSetInstructionEaseType::IN_QUAD, $ordinal->getFieldOfView()?->getEaseType());
    }

    public function testInvalidEaseTypeIsRejected() : void{
        $this->expectException(\InvalidArgumentException::class);
        CameraTimelineParser::fromArray(['steps' => [
            ['type' => 'fov', 'set' => 70.0, 'ease' => ['type' => 'not_an_ease', 'duration' => 1.0]],
        ]]);
    }

    public function testInvalidEaseOrdinalIsRejected() : void{
        $this->expectException(\InvalidArgumentException::class);
        CameraTimelineParser::fromArray(['steps' => [
            ['type' => 'fov', 'set' => 70.0, 'ease' => ['type' => 999, 'duration' => 1.0]],
        ]]);
    }

    public function testInvalidEaseMessageListsTheValidNames() : void{
        try{
            CameraTimelineParser::fromArray(["steps" => [
                ["type" => "fov", "set" => 70.0, "ease" => ["type" => "not_an_ease", "duration" => 1.0]]
            ]]);
            self::fail("Expected an InvalidArgumentException");
        }catch(\InvalidArgumentException $e){
            self::assertStringContainsString("not_an_ease", $e->getMessage());
            self::assertStringContainsString("in_out_sine", $e->getMessage());
        }
    }

    public function testInvalidShakeTypeMessageListsTheValidNames() : void{
        try{
            CameraTimelineParser::fromArray(["steps" => [["type" => "shake", "shakeType" => "wobble"]]]);
            self::fail("Expected an InvalidArgumentException");
        }catch(\InvalidArgumentException $e){
            self::assertStringContainsString("wobble", $e->getMessage());
            self::assertStringContainsString("rotational", $e->getMessage());
        }
    }

    public function testFovStepNeedsSetOrClear() : void{
        try{
            CameraTimelineParser::fromArray(["steps" => [["type" => "fov", "ease" => ["duration" => 1.0]]]]);
            self::fail("Expected an InvalidArgumentException");
        }catch(\InvalidArgumentException $e){
            self::assertStringContainsString("fov", $e->getMessage());
            self::assertStringContainsString("'set'", $e->getMessage());
            self::assertStringContainsString("'clear'", $e->getMessage());
        }

        // Either one is enough
        CameraTimelineParser::fromArray(["steps" => [["type" => "fov", "set" => 70.0]]]);
        CameraTimelineParser::fromArray(["steps" => [["type" => "fov", "clear" => true]]]);
        $this->addToAssertionCount(1);
    }

    public function testUnknownStepTypeWarningListsTheKnownTypes() : void{
        CameraTimelineParser::fromArray(["steps" => [["type" => "teleport"]]]);

        $warnings = array_filter($this->logged, static fn(string $m) => str_contains($m, "teleport"));
        self::assertCount(1, $warnings);
        self::assertStringContainsString("waitUntil", reset($warnings));
    }

    protected function tearDown() : void{
        CameraTimelineParser::unregisterStepType("custom");
        CameraTimelineParser::unregisterStepType("other");
        parent::tearDown();
    }

    public function testRegisteredStepTypeAddsStepsToTheTimeline() : void{
        $received = [];
        CameraTimelineParser::registerStepType(
            "custom",
            function(array $data, CameraTimeline $timeline) use (&$received) : void{
                $received[] = $data;
                $timeline->call(function() use ($data) : void{
                    $this->logged[] = "custom:" . (string) $data["value"];
                });
            }
        );

        $timeline = CameraTimelineParser::fromArray(["steps" => [
            ["type" => "custom", "value" => 7],
            ["type" => "clear"]
        ]]);
        self::assertSame([["type" => "custom", "value" => 7]], $received);

        $timeline->play($this->session);
        self::assertContains("custom:7", $this->logged);
        self::assertCount(1, $this->sent);
    }

    public function testRegisteredStepTypeMayReturnAValue() : void{
        CameraTimelineParser::registerStepType(
            "custom",
            static fn(array $data, CameraTimeline $timeline) : CameraTimeline => $timeline->wait(1.0)
        );

        $timeline = CameraTimelineParser::fromArray(["steps" => [["type" => "custom"], ["type" => "clear"]]]);
        $timeline->play($this->session);

        self::assertCount(0, $this->sent, "the clear step comes after the wait of the custom step");
        $this->tick(20);
        self::assertCount(1, $this->sent);
    }

    public function testRegisteredStepTypeErrorsNameTheStep() : void{
        CameraTimelineParser::registerStepType("custom", static function(array $data, CameraTimeline $timeline) : void{
            throw new \InvalidArgumentException("bad value");
        });
        try{
            CameraTimelineParser::fromArray(["steps" => [["type" => "clear"], ["type" => "custom"]]]);
            self::fail("expected an exception");
        }catch(\InvalidArgumentException $e){
            self::assertSame("steps[1] (custom): bad value", $e->getMessage());
        }
    }

    public function testStepTypeRegistrationRules() : void{
        $handler = static function(array $data, CameraTimeline $timeline) : void{
        };
        foreach(["set", "wait", "waitUntil", "aimAssist", ""] as $type){
            try{
                CameraTimelineParser::registerStepType($type, $handler);
                self::fail("the step type '$type' must be rejected");
            }catch(\InvalidArgumentException){
                $this->addToAssertionCount(1);
            }
        }

        CameraTimelineParser::registerStepType("custom", $handler);
        try{
            CameraTimelineParser::registerStepType("custom", $handler);
            self::fail("a registered step type cannot be registered twice");
        }catch(\InvalidArgumentException){
            $this->addToAssertionCount(1);
        }
        self::assertTrue(CameraTimelineParser::unregisterStepType("custom"));
        self::assertFalse(CameraTimelineParser::unregisterStepType("custom"));
        self::assertFalse(CameraTimelineParser::unregisterStepType("set"));
        CameraTimelineParser::registerStepType("custom", $handler);
    }

    public function testUnknownStepTypeIsSkippedWithAWarning() : void{
        $timeline = CameraTimelineParser::fromArray(["steps" => [["type" => "does_not_exist"], ["type" => "clear"]]]);
        $timeline->play($this->session);
        self::assertCount(1, $this->sent);
        self::assertNotEmpty(array_filter($this->logged, static fn(string $m) => str_contains($m, "does_not_exist")));
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function invalidAimAssistProvider() : array{
        return [
            "view angle too small" => [["preset" => "p", "viewAngle" => [5, 30]]],
            "view angle too large" => [["preset" => "p", "viewAngle" => [30, 91]]],
            "distance too large" => [["preset" => "p", "distance" => 17]],
            "distance too small" => [["preset" => "p", "distance" => 0.5]],
        ];
    }

    /**
     * @param array<string, mixed> $step
     */
    #[\PHPUnit\Framework\Attributes\DataProvider("invalidAimAssistProvider")]
    public function testAimAssistRangesAreCheckedWhileParsing(array $step) : void{
        try{
            CameraTimelineParser::fromArray(["steps" => [["type" => "aimAssist"] + $step]]);
            self::fail("expected an exception");
        }catch(\InvalidArgumentException $e){
            self::assertStringStartsWith("steps[0] (aimAssist): ", $e->getMessage());
        }
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function invalidSetProvider() : array{
        return [
            "pitch above 90" => [["preset" => "minecraft:free", "rotation" => [120, 0]]],
            "pitch below -90" => [["preset" => "minecraft:free", "rotation" => [-91, 0]]],
            "default with a position" => [["preset" => "minecraft:free", "position" => [0, 1, 2], "default" => true]],
            "default with a rotation" => [["preset" => "minecraft:free", "rotation" => [0, 1], "default" => true]],
            "rotation with facing" => [["preset" => "minecraft:free", "rotation" => [0, 1], "facing" => [1, 2, 3]]]
        ];
    }

    /**
     * @param array<string, mixed> $step
     */
    #[\PHPUnit\Framework\Attributes\DataProvider("invalidSetProvider")]
    public function testSetStepsWithInvalidPosesAreRejectedAsInvalidArgument(array $step) : void{
        try{
            CameraTimelineParser::fromArray(["steps" => [["type" => "set"] + $step]]);
            self::fail("expected an exception");
        }catch(\InvalidArgumentException $e){
            self::assertStringStartsWith("steps[0] (set): ", $e->getMessage());
        }
    }

    public function testDefaultSetStepWithoutAPoseIsAccepted() : void{
        $timeline = CameraTimelineParser::fromArray(
            ["steps" => [["type" => "set", "preset" => "minecraft:free", "default" => true]]]
        );
        $timeline->play($this->session);
        $pk = $this->sentOne(CameraInstructionPacket::class);
        self::assertTrue($pk->getSet()?->getDefault());
    }

    public function testLoopFlagOfTheDataIsApplied() : void{
        self::assertTrue(CameraTimelineParser::fromArray(["loop" => true, "steps" => []])->isLoop());
        self::assertFalse(CameraTimelineParser::fromArray(["steps" => []])->isLoop());
    }
}
