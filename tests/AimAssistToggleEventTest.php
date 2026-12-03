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

use kim\present\cameraapi\event\CameraAimAssistToggleEvent;
use kim\present\cameraapi\type\AimAssistAction;
use kim\present\cameraapi\type\ProtocolConverter;
use PHPUnit\Framework\TestCase;
use pocketmine\network\mcpe\NetworkSession;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistActionType;

/**
 * The aim assist toggle event reports an own type, converted from the protocol one.
 */
final class AimAssistToggleEventTest extends TestCase{

    public function testActionTypesAreConverted() : void{
        self::assertSame(AimAssistAction::SET, ProtocolConverter::fromAimAssistAction(CameraAimAssistActionType::SET));
        self::assertSame(
            AimAssistAction::CLEAR,
            ProtocolConverter::fromAimAssistAction(CameraAimAssistActionType::CLEAR)
        );
    }

    public function testEventExposesTheOwnType() : void{
        $player = StubPlayer::create($this->createStub(NetworkSession::class));
        $event = new CameraAimAssistToggleEvent($player, "preset", AimAssistAction::CLEAR, true);
        self::assertSame(AimAssistAction::CLEAR, $event->getActionType());
        self::assertSame("preset", $event->getPresetId());
        self::assertTrue($event->isAimAssistAllowed());
    }
}
