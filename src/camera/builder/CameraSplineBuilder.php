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

use kim\present\cameraapi\camera\preset\VanillaCameraPresetIds;
use kim\present\cameraapi\session\CameraSession;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\CameraInstructionPacket;
use pocketmine\network\mcpe\protocol\types\camera\CameraProgressOption;
use pocketmine\network\mcpe\protocol\types\camera\CameraRotationOption;
use pocketmine\network\mcpe\protocol\types\camera\CameraSetInstruction;
use pocketmine\network\mcpe\protocol\types\camera\CameraSetInstructionEaseType;
use pocketmine\network\mcpe\protocol\types\camera\CameraSplineInstruction;

/**
 * Builder for constructing 'Camera Spline' instructions.
 *
 * This builder allows you to create cinematic camera paths:
 * - Define a series of points (Vector3)
 * - Set the total duration
 * - Apply rotation at specific times
 * - Control easing for movement
 *
 * Example:
 * ```php
 * $session->spline()
 *     ->time(5.0)
 *     ->addPoint($p1)->addPoint($p2)->addPoint($p3)
 *     ->ease(CameraSetInstructionEaseType::LINEAR)
 *     ->send();
 * ```
 *
 * Splines only play on the `minecraft:free` camera preset, which {@see self::send()} takes care of.
 *
 * Requires PocketMine-MP 5.42+ (BedrockProtocol 56+, Bedrock 1.26.10+).
 *
 * @deprecated Experimental. Client disconnects were reported on Bedrock 1.26.0 (PocketMine-MP 5.40/5.41), and it has
 *             not been verified against a real client on Bedrock 1.26.60. Note that the spline identifier /
 *             load-from-JSON fields are always sent empty: the client reads them as optional values and only the
 *             empty encoding is compatible.
 */
final class CameraSplineBuilder{

    private float $totalTime = 20.0;
    private CameraSetInstructionEaseType $easeType = CameraSetInstructionEaseType::LINEAR;

    /** @var list<Vector3> */
    private array $curve = [];

    /** @var list<CameraProgressOption> */
    private array $progressKeyFrames = [];

    /** @var list<CameraRotationOption> */
    private array $rotationOptions = [];

    /**
     * @param CameraSession $session The session whose player receives the instruction. Use
     *                               {@see CameraSession::spline()} to create a builder.
     */
    public function __construct(
        private readonly CameraSession $session
    ){}

    /**
     * Sets the total duration of the spline movement.
     *
     * @param float $seconds Total time in seconds (greater than 0).
     *
     * @return self
     *
     * @throws \InvalidArgumentException If the duration is zero, negative, NaN or infinite.
     */
    public function time(float $seconds) : self{
        $this->totalTime = CameraValueGuard::positive($seconds, "Camera spline duration");
        return $this;
    }

    /**
     * Sets the ease type of the spline instruction.
     *
     * @param CameraSetInstructionEaseType $type
     *
     * @return self
     */
    public function ease(CameraSetInstructionEaseType $type) : self{
        $this->easeType = $type;
        return $this;
    }

    /**
     * Adds a point to the spline curve.
     * The camera will pass through these points in order.
     *
     * @param Vector3 $point
     *
     * @return self
     */
    public function addPoint(Vector3 $point) : self{
        $this->curve[] = $point;
        return $this;
    }

    /**
     * Adds a specific rotation at a specific time in the movement.
     *
     * @param Vector3 $rotation Pitch/Yaw/Roll vector.
     * @param float   $time     Time in seconds from start (0 or more).
     * @param CameraSetInstructionEaseType $easeType Easing used to interpolate towards this key frame.
     *
     * @return self
     *
     * @throws \InvalidArgumentException If the time is negative, NaN or infinite, or the rotation is not finite.
     */
    public function addRotation(
        Vector3 $rotation,
        float $time,
        CameraSetInstructionEaseType $easeType = CameraSetInstructionEaseType::LINEAR
    ) : self{
        CameraValueGuard::nonNegative($time, "Rotation key frame time");
        if(!is_finite($rotation->x) || !is_finite($rotation->y) || !is_finite($rotation->z)){
            throw new \InvalidArgumentException("Rotation key frame values must be finite numbers");
        }
        $this->rotationOptions[] = new CameraRotationOption($rotation, $time, $easeType);
        return $this;
    }

    /**
     * Adds a progress keyframe (advanced usage).
     * Used to trigger events or callbacks on client side (if supported).
     *
     * @param float $value    Progress value (0.0 - 1.0).
     * @param float $time     Time in seconds (0 or more).
     * @param CameraSetInstructionEaseType $easeType Easing for this segment.
     *
     * @return self
     *
     * @throws \InvalidArgumentException If the value is outside of 0-1, or the time is negative, NaN or infinite.
     */
    public function addProgress(float $value, float $time, CameraSetInstructionEaseType $easeType) : self{
        CameraValueGuard::range($value, 0.0, 1.0, "Progress key frame value");
        CameraValueGuard::nonNegative($time, "Progress key frame time");
        $this->progressKeyFrames[] = new CameraProgressOption($value, $time, $easeType);
        return $this;
    }

    /**
     * Builds the CameraSplineInstruction object without sending it.
     *
     * This is the instruction that {@see self::send()} puts into the packet. It can be used on its own to build
     * your own {@see CameraInstructionPacket}.
     *
     * @return CameraSplineInstruction
     * @throws \InvalidArgumentException If the spline has fewer than 2 points or duration is <= 0.
     */
    public function build() : CameraSplineInstruction{
        if($this->totalTime <= 0){
            throw new \InvalidArgumentException("Camera spline duration must be greater than 0.");
        }
        if(count($this->curve) < 2){
            throw new \InvalidArgumentException("Camera spline must have at least 2 points to prevent client crashes.");
        }

        return new CameraSplineInstruction(
            $this->totalTime,
            $this->easeType,
            $this->curve,
            $this->progressKeyFrames,
            $this->rotationOptions,
            "",
            false
        );
    }

    /**
     * Builds the instruction and sends it to the player of the session.
     *
     * A spline only plays while the camera uses the `minecraft:free` preset, so the same packet also sets that
     * preset (without a position or rotation) unless the session's current camera already uses it, which keeps the
     * position of a free camera that was set up before.
     *
     * @return CameraSession Returns the session for method chaining.
     *
     * @throws \InvalidArgumentException If the spline has fewer than 2 points or duration is <= 0.
     *
     * @link https://www.minecraft.net/en-us/article/minecraft-26-0-bedrock-changelog
     */
    public function send() : CameraSession{
        $instruction = $this->build();
        $set = null;
        if($this->session->getCurrentSet()?->getPreset() !== VanillaCameraPresetIds::FREE){
            $set = new CameraSetInstruction(
                VanillaCameraPresetIds::FREE,
                null,
                null,
                null,
                null,
                null,
                null,
                null,
                false
            );
        }
        $pk = CameraInstructionPacket::create(
            set: $set,
            clear: null,
            fade: null,
            target: null,
            removeTarget: null,
            fieldOfView: null,
            spline: $instruction,
            attachToEntity: null,
            detachFromEntity: null
        );
        $this->session->sendPacket($pk);

        return $this->session;
    }
}
