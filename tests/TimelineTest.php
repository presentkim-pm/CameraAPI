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
}
