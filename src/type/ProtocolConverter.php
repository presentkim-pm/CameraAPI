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

namespace kim\present\cameraapi\type;

use pocketmine\network\mcpe\protocol\CameraShakePacket;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistActionType;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistTargetMode;
use pocketmine\network\mcpe\protocol\types\camera\CameraPreset;
use pocketmine\network\mcpe\protocol\types\camera\CameraSetInstructionEaseType;
use pocketmine\network\mcpe\protocol\types\ControlScheme as ProtocolControlScheme;
use pocketmine\network\mcpe\protocol\types\hud\HudElement as ProtocolHudElement;

/**
 * Converts the types of this plugin to the types of the Bedrock protocol and back.
 *
 * This is the only place where the public enums meet the protocol, so no protocol type has to appear in the API.
 *
 * @internal Not part of the API; may change in any release.
 */
final class ProtocolConverter{

    private function __construct(){}

    public static function toEase(EaseType $type) : CameraSetInstructionEaseType{
        // Both enums use the vanilla names as values
        return CameraSetInstructionEaseType::from($type->value);
    }

    public static function fromEase(CameraSetInstructionEaseType $type) : EaseType{
        return EaseType::from($type->value);
    }

    /**
     * @return int A CameraShakePacket::TYPE_* constant.
     */
    public static function toShake(ShakeType $type) : int{
        return match($type){
            ShakeType::POSITIONAL => CameraShakePacket::TYPE_POSITIONAL,
            ShakeType::ROTATIONAL => CameraShakePacket::TYPE_ROTATIONAL
        };
    }

    /**
     * @param int $type A CameraShakePacket::TYPE_* constant.
     *
     * @throws \InvalidArgumentException If the constant is unknown.
     */
    public static function fromShake(int $type) : ShakeType{
        return match($type){
            CameraShakePacket::TYPE_POSITIONAL => ShakeType::POSITIONAL,
            CameraShakePacket::TYPE_ROTATIONAL => ShakeType::ROTATIONAL,
            default => throw new \InvalidArgumentException("Unknown camera shake type: $type")
        };
    }

    public static function toControlScheme(ControlScheme $scheme) : ProtocolControlScheme{
        return match($scheme){
            ControlScheme::LOCKED_PLAYER_RELATIVE_STRAFE => ProtocolControlScheme::LOCKED_PLAYER_RELATIVE_STRAFE,
            ControlScheme::CAMERA_RELATIVE => ProtocolControlScheme::CAMERA_RELATIVE,
            ControlScheme::CAMERA_RELATIVE_STRAFE => ProtocolControlScheme::CAMERA_RELATIVE_STRAFE,
            ControlScheme::PLAYER_RELATIVE => ProtocolControlScheme::PLAYER_RELATIVE,
            ControlScheme::PLAYER_RELATIVE_STRAFE => ProtocolControlScheme::PLAYER_RELATIVE_STRAFE
        };
    }

    public static function fromControlScheme(ProtocolControlScheme $scheme) : ControlScheme{
        return match($scheme){
            ProtocolControlScheme::LOCKED_PLAYER_RELATIVE_STRAFE => ControlScheme::LOCKED_PLAYER_RELATIVE_STRAFE,
            ProtocolControlScheme::CAMERA_RELATIVE => ControlScheme::CAMERA_RELATIVE,
            ProtocolControlScheme::CAMERA_RELATIVE_STRAFE => ControlScheme::CAMERA_RELATIVE_STRAFE,
            ProtocolControlScheme::PLAYER_RELATIVE => ControlScheme::PLAYER_RELATIVE,
            ProtocolControlScheme::PLAYER_RELATIVE_STRAFE => ControlScheme::PLAYER_RELATIVE_STRAFE
        };
    }

    /**
     * @return int A CameraPreset::AUDIO_LISTENER_TYPE_* constant.
     */
    public static function toAudioListener(AudioListener $listener) : int{
        return match($listener){
            AudioListener::CAMERA => CameraPreset::AUDIO_LISTENER_TYPE_CAMERA,
            AudioListener::PLAYER => CameraPreset::AUDIO_LISTENER_TYPE_PLAYER
        };
    }

    /**
     * @param int $type A CameraPreset::AUDIO_LISTENER_TYPE_* constant.
     */
    public static function fromAudioListener(int $type) : AudioListener{
        return match($type){
            CameraPreset::AUDIO_LISTENER_TYPE_CAMERA => AudioListener::CAMERA,
            CameraPreset::AUDIO_LISTENER_TYPE_PLAYER => AudioListener::PLAYER,
            default => throw new \InvalidArgumentException("Invalid audio listener type: $type")
        };
    }

    public static function toHudElement(HudElement $element) : ProtocolHudElement{
        return match($element){
            HudElement::PAPER_DOLL => ProtocolHudElement::PAPER_DOLL,
            HudElement::ARMOR => ProtocolHudElement::ARMOR,
            HudElement::TOOLTIPS => ProtocolHudElement::TOOLTIPS,
            HudElement::TOUCH_CONTROLS => ProtocolHudElement::TOUCH_CONTROLS,
            HudElement::CROSSHAIR => ProtocolHudElement::CROSSHAIR,
            HudElement::HOTBAR => ProtocolHudElement::HOTBAR,
            HudElement::HEALTH => ProtocolHudElement::HEALTH,
            HudElement::XP => ProtocolHudElement::XP,
            HudElement::FOOD => ProtocolHudElement::FOOD,
            HudElement::AIR_BUBBLES => ProtocolHudElement::AIR_BUBBLES,
            HudElement::HORSE_HEALTH => ProtocolHudElement::HORSE_HEALTH,
            HudElement::STATUS_EFFECTS => ProtocolHudElement::STATUS_EFFECTS,
            HudElement::ITEM_TEXT => ProtocolHudElement::ITEM_TEXT
        };
    }

    public static function fromHudElement(ProtocolHudElement $element) : HudElement{
        return match($element){
            ProtocolHudElement::PAPER_DOLL => HudElement::PAPER_DOLL,
            ProtocolHudElement::ARMOR => HudElement::ARMOR,
            ProtocolHudElement::TOOLTIPS => HudElement::TOOLTIPS,
            ProtocolHudElement::TOUCH_CONTROLS => HudElement::TOUCH_CONTROLS,
            ProtocolHudElement::CROSSHAIR => HudElement::CROSSHAIR,
            ProtocolHudElement::HOTBAR => HudElement::HOTBAR,
            ProtocolHudElement::HEALTH => HudElement::HEALTH,
            ProtocolHudElement::XP => HudElement::XP,
            ProtocolHudElement::FOOD => HudElement::FOOD,
            ProtocolHudElement::AIR_BUBBLES => HudElement::AIR_BUBBLES,
            ProtocolHudElement::HORSE_HEALTH => HudElement::HORSE_HEALTH,
            ProtocolHudElement::STATUS_EFFECTS => HudElement::STATUS_EFFECTS,
            ProtocolHudElement::ITEM_TEXT => HudElement::ITEM_TEXT
        };
    }

    public static function toTargetMode(AimAssistTargetMode $mode) : CameraAimAssistTargetMode{
        return match($mode){
            AimAssistTargetMode::ANGLE => CameraAimAssistTargetMode::ANGLE,
            AimAssistTargetMode::DISTANCE => CameraAimAssistTargetMode::DISTANCE
        };
    }

    public static function fromTargetMode(CameraAimAssistTargetMode $mode) : AimAssistTargetMode{
        return match($mode){
            CameraAimAssistTargetMode::ANGLE => AimAssistTargetMode::ANGLE,
            CameraAimAssistTargetMode::DISTANCE => AimAssistTargetMode::DISTANCE
        };
    }

    public static function fromAimAssistAction(CameraAimAssistActionType $type) : AimAssistAction{
        return match($type){
            CameraAimAssistActionType::SET => AimAssistAction::SET,
            CameraAimAssistActionType::CLEAR => AimAssistAction::CLEAR
        };
    }
}
