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

use kim\present\cameraapi\type\AimAssistTargetMode;
use kim\present\cameraapi\type\AudioListener;
use kim\present\cameraapi\type\ControlScheme;
use kim\present\cameraapi\type\EaseType;
use kim\present\cameraapi\type\HudElement;
use kim\present\cameraapi\type\ProtocolConverter;
use kim\present\cameraapi\type\ShakeType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use pocketmine\network\mcpe\protocol\types\camera\CameraSetInstructionEaseType;

/**
 * The enums parse their names without caring about case, and a name that does not exist is reported together with
 * the names that do.
 */
final class EnumNameTest extends TestCase{

    /**
     * @return array<string, array{\Closure(string) : object, string, object, string}>
     */
    public static function provideEnums() : array{
        return [
            "ease type" => [EaseType::fromName(...), " IN_OUT_Sine ", EaseType::IN_OUT_SINE, "in_out_sine"],
            "shake type" => [ShakeType::fromName(...), "Rotational", ShakeType::ROTATIONAL, "rotational"],
            "control scheme" => [
                ControlScheme::fromName(...),
                "camera_relative",
                ControlScheme::CAMERA_RELATIVE,
                "player_relative_strafe"
            ],
            "audio listener" => [AudioListener::fromName(...), "Player", AudioListener::PLAYER, "camera"],
            "hud element" => [HudElement::fromName(...), "paper_doll", HudElement::PAPER_DOLL, "item_text"],
            "aim assist target mode" => [
                AimAssistTargetMode::fromName(...),
                "DISTANCE",
                AimAssistTargetMode::DISTANCE,
                "angle"
            ]
        ];
    }

    /**
     * @param \Closure(string) : object $parse
     */
    #[DataProvider("provideEnums")]
    public function testNamesAreCaseInsensitiveAndFailuresListTheValidNames(
        \Closure $parse,
        string $valid,
        object $expected,
        string $listed
    ) : void{
        self::assertSame($expected, $parse($valid));

        try{
            $parse("nope");
            self::fail("Expected an InvalidArgumentException");
        }catch(\InvalidArgumentException $e){
            self::assertStringContainsString("\"nope\"", $e->getMessage());
            self::assertStringContainsString("Available:", $e->getMessage());
            self::assertStringContainsString($listed, $e->getMessage());
        }
    }

    public function testEaseTypesAreExactlyTheOnesOfTheProtocol() : void{
        self::assertNull(EaseType::tryFrom("inverse_lerp"));
        // The protocol knows one more name that the vanilla list of the /camera command does not have
        self::assertCount(count(CameraSetInstructionEaseType::cases()) - 1, EaseType::cases());
        foreach(EaseType::cases() as $case){
            self::assertSame($case->value, ProtocolConverter::toEase($case)->value);
        }
    }
}
