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

namespace kim\present\cameraapi\camera\builder;

use kim\present\cameraapi\session\CameraSession;
use pocketmine\network\mcpe\protocol\CameraInstructionPacket;
use pocketmine\network\mcpe\protocol\types\camera\CameraFovInstruction;
use pocketmine\network\mcpe\protocol\types\camera\CameraSetInstructionEaseType as EaseType;

/**
 * Builder for constructing 'Camera FOV' instructions.
 *
 * This builder allows you to:
 * - Set the Field of View value
 * - Apply easing animations for FOV changes
 * - Clear a previously set FOV (like `/camera fov_clear`)
 *
 * Example:
 * ```php
 * $session->fov()
 *     ->set(90.0)
 *     ->ease(CameraSetInstructionEaseType::IN_CUBIC, 1.0)
 *     ->send();
 * ```
 */
final class CameraFovBuilder{

    private float $fov = 70.0;
    private float $easeTime = 0.0;
    private EaseType $easeType = EaseType::LINEAR;
    private bool $clear = false;

    /**
     * @param CameraSession $session The session whose player receives the instruction. Use
     *                               {@see CameraSession::fov()} to create a builder.
     */
    public function __construct(
        private readonly CameraSession $session
    ){}

    /**
     * Sets the target Field of View.
     *
     * @param float $fov FOV in degrees, greater than 0 and less than 180.
     *
     * @return self
     *
     * @throws \InvalidArgumentException If the value is NaN, infinite or outside of the range.
     */
    public function set(float $fov) : self{
        if(!is_finite($fov) || $fov <= 0.0 || $fov >= 180.0){
            throw new \InvalidArgumentException(
                "Field of view must be greater than 0 and less than 180 degrees, got $fov"
            );
        }
        $this->fov = $fov;
        return $this;
    }

    /**
     * Alias of {@see self::set()}.
     *
     * @param float $fov FOV in degrees, greater than 0 and less than 180.
     *
     * @return self
     *
     * @throws \InvalidArgumentException If the value is NaN, infinite or outside of the range.
     */
    public function value(float $fov) : self{
        return $this->set($fov);
    }

    /**
     * Sets the easing animation for the FOV change.
     *
     * @param EaseType $type     The easing type.
     * @param float $duration Duration in seconds (0 or more).
     *
     * @return self
     *
     * @throws \InvalidArgumentException If the duration is negative, NaN or infinite.
     */
    public function ease(EaseType $type, float $duration) : self{
        $this->easeTime = CameraValueGuard::nonNegative($duration, "Ease duration");
        $this->easeType = $type;
        return $this;
    }

    /**
     * Makes this instruction clear the FOV set by previous instructions instead of setting a new one.
     * The ease set via {@see self::ease()} is used for the transition back.
     *
     * @param bool $clear
     *
     * @return self
     */
    public function clear(bool $clear = true) : self{
        $this->clear = $clear;
        return $this;
    }

    /**
     * Builds the CameraFovInstruction object without sending it.
     *
     * This is the instruction that {@see self::send()} puts into the packet. It can be used on its own to build
     * your own {@see CameraInstructionPacket}.
     *
     * @return CameraFovInstruction
     */
    public function build() : CameraFovInstruction{
        return new CameraFovInstruction($this->fov, $this->easeTime, $this->easeType, $this->clear);
    }

    /**
     * Builds the instruction and sends it to the player of the session.
     *
     * @return CameraSession Returns the session for method chaining.
     */
    public function send() : CameraSession{
        $instruction = $this->build();
        $pk = CameraInstructionPacket::create(
            set: null,
            clear: null,
            fade: null,
            target: null,
            removeTarget: null,
            fieldOfView: $instruction,
            spline: null,
            attachToEntity: null,
            detachFromEntity: null
        );
        $this->session->sendPacket($pk);

        return $this->session;
    }
}
