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

use kim\present\cameraapi\session\CameraSession;
use kim\present\cameraapi\type\EaseType;
use kim\present\cameraapi\type\ProtocolConverter;
use kim\present\cameraapi\utils\CameraValueGuard;
use pocketmine\network\mcpe\protocol\types\camera\CameraFovInstruction;

/**
 * Changes the field of view of the camera, or resets it.
 *
 * Example: `$session->apply(CameraFov::set(40.0)->ease(EaseType::IN_OUT_SINE, 1.0))`
 */
final readonly class CameraFov implements CameraCommand{

    /** The lower bound of the field of view in degrees. It is exclusive: a value must be greater than this. */
    public const MIN_FOV = 0.0;
    /** The upper bound of the field of view in degrees. It is exclusive: a value must be less than this. */
    public const MAX_FOV = 180.0;

    private function __construct(
        private float $fov,
        private EaseType $easeType,
        private float $easeDuration,
        private bool $clear
    ){}

    /**
     * Creates a command that sets the field of view.
     *
     * @param float $fov Field of view in degrees, greater than 0 and less than 180.
     *
     * @return self A new command that sets the field of view.
     * @throws \InvalidArgumentException If the value is NaN, infinite or outside of the range.
     */
    public static function set(float $fov) : self{
        if(!is_finite($fov) || $fov <= self::MIN_FOV || $fov >= self::MAX_FOV){
            throw new \InvalidArgumentException(
                "Field of view must be greater than 0 and less than 180 degrees, got $fov"
            );
        }
        return new self($fov, EaseType::LINEAR, 0.0, false);
    }

    /**
     * Creates a command that resets the field of view to the default of the client.
     *
     * @return self A command that clears the FOV.
     */
    public static function clear() : self{
        return new self(70.0, EaseType::LINEAR, 0.0, true);
    }

    /**
     * Animates the change.
     *
     * @param EaseType $type     The easing type.
     * @param float    $duration Duration of the transition in seconds (0 or more).
     *
     * @return self A new command; this one is not changed.
     * @throws \InvalidArgumentException If the duration is negative, NaN or infinite.
     */
    public function ease(EaseType $type, float $duration) : self{
        return new self(
            $this->fov,
            $type,
            CameraValueGuard::nonNegative($duration, "Ease duration"),
            $this->clear
        );
    }

    /**
     * Returns the registry entries this command needs: none, because it names no preset.
     *
     * @return list<RegistryReference> An empty list.
     */
    public function getRequirements() : array{
        return [];
    }

    /**
     * @internal Use {@see CameraSession::apply()}.
     */
    public function applyTo(CameraSession $session) : void{
        $session->internals()->sendPacket(InstructionPackets::fov(new CameraFovInstruction(
            $this->fov,
            $this->easeDuration,
            ProtocolConverter::toEase($this->easeType),
            $this->clear
        )));
    }
}
