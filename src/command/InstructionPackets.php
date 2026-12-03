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

namespace kim\present\cameraapi\command;

use pocketmine\network\mcpe\protocol\CameraInstructionPacket;
use pocketmine\network\mcpe\protocol\types\camera\CameraFadeInstruction;
use pocketmine\network\mcpe\protocol\types\camera\CameraFovInstruction;
use pocketmine\network\mcpe\protocol\types\camera\CameraSetInstruction;
use pocketmine\network\mcpe\protocol\types\camera\CameraSplineInstruction;
use pocketmine\network\mcpe\protocol\types\camera\CameraTargetInstruction;

/**
 * Creates the {@see CameraInstructionPacket}s of the camera commands, each carrying a single instruction.
 *
 * @internal Not part of the API; may change in any release.
 */
final class InstructionPackets{

    private function __construct(){}

    public static function set(CameraSetInstruction $set) : CameraInstructionPacket{
        return self::create(set: $set);
    }

    public static function clear() : CameraInstructionPacket{
        return self::create(clear: true);
    }

    public static function fade(CameraFadeInstruction $fade) : CameraInstructionPacket{
        return self::create(fade: $fade);
    }

    public static function fov(CameraFovInstruction $fov) : CameraInstructionPacket{
        return self::create(fov: $fov);
    }

    public static function target(CameraTargetInstruction $target) : CameraInstructionPacket{
        return self::create(target: $target);
    }

    public static function removeTarget() : CameraInstructionPacket{
        return self::create(removeTarget: true);
    }

    public static function attach(int $runtimeId) : CameraInstructionPacket{
        return self::create(attach: $runtimeId);
    }

    public static function detach() : CameraInstructionPacket{
        return self::create(detach: true);
    }

    public static function spline(
        CameraSplineInstruction $spline,
        ?CameraSetInstruction $set
    ) : CameraInstructionPacket{
        return self::create(set: $set, spline: $spline);
    }

    private static function create(
        ?CameraSetInstruction $set = null,
        ?bool $clear = null,
        ?CameraFadeInstruction $fade = null,
        ?CameraTargetInstruction $target = null,
        ?bool $removeTarget = null,
        ?CameraFovInstruction $fov = null,
        ?CameraSplineInstruction $spline = null,
        ?int $attach = null,
        ?bool $detach = null
    ) : CameraInstructionPacket{
        return CameraInstructionPacket::create(
            set: $set,
            clear: $clear,
            fade: $fade,
            target: $target,
            removeTarget: $removeTarget,
            fieldOfView: $fov,
            spline: $spline,
            attachToEntity: $attach,
            detachFromEntity: $detach
        );
    }
}
