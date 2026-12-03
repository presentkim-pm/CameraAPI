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

use kim\present\cameraapi\camera\preset\CameraPresetRegistry;
use kim\present\cameraapi\session\CameraSession;
use pocketmine\math\Vector2;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\CameraInstructionPacket;
use pocketmine\network\mcpe\protocol\types\camera\CameraSetInstruction;
use pocketmine\network\mcpe\protocol\types\camera\CameraSetInstructionEase;
use pocketmine\network\mcpe\protocol\types\camera\CameraSetInstructionEaseType;
use pocketmine\network\mcpe\protocol\types\camera\CameraSetInstructionRotation;

/**
 * Builder for constructing 'Camera Set' instructions.
 *
 * This builder allows you to configure:
 * - Camera Preset (e.g., 'minecraft:free')
 * - Position and Rotation
 * - Easing (transition animations)
 * - Facing specific coordinates
 * - Offsets (View/Entity)
 *
 * Example:
 * ```php
 * $session->set()
 *     ->preset("minecraft:free")
 *     ->position($pos)
 *     ->rotation(90, 0)
 *     ->ease(CameraSetInstructionEaseType::LINEAR, 2.0)
 *     ->send();
 * ```
 */
final class CameraSetBuilder{

    private ?string $preset = null;
    private ?CameraSetInstructionEase $ease = null;
    private ?Vector3 $cameraPosition = null;
    private ?RelativeOffset $cameraPositionOffset = null;
    private ?CameraSetInstructionRotation $rotation = null;
    private ?Vector3 $rotationTarget = null;
    private ?Vector3 $facingPosition = null;
    private ?RelativeOffset $facingPositionOffset = null;
    private ?Vector2 $viewOffset = null;
    private ?Vector3 $entityOffset = null;
    private ?bool $default = null;
    private bool $removeIgnoreStartingValues = false;

    /**
     * @param CameraSession $session The session whose player receives the instruction. Use
     *                               {@see CameraSession::set()} to create a builder.
     */
    public function __construct(
        private readonly CameraSession $session
    ){}

    /**
     * Sets the camera preset (e.g., "minecraft:free", "minecraft:first_person").
     *
     * @param string $preset The name of the preset.
     *
     * @return self
     */
    public function preset(string $preset) : self{
        $this->preset = $preset;
        return $this;
    }

    /**
     * Sets the easing animation for the camera movement.
     *
     * @param CameraSetInstructionEaseType $type     The easing type.
     * @param float $duration The duration of the transition in seconds (0 or more).
     *
     * @return self
     *
     * @throws \InvalidArgumentException If the duration is negative, NaN or infinite.
     */
    public function ease(CameraSetInstructionEaseType $type, float $duration) : self{
        $this->ease = new CameraSetInstructionEase($type, CameraValueGuard::nonNegative($duration, "Ease duration"));
        return $this;
    }

    /**
     * Sets the absolute position of the camera.
     *
     * @param Vector3 $position
     *
     * @return self
     */
    public function position(Vector3 $position) : self{
        $this->cameraPosition = $position;
        $this->cameraPositionOffset = null;
        return $this;
    }

    /**
     * Sets the camera position using a world-space offset from the player's current position.
     *
     * The offset is stored and added to the player's position when the instruction is built, so it also works in a
     * timeline step that runs later. {@see self::build()} / {@see self::send()} throw if the player is offline then.
     *
     * @param Vector3 $offset Offset in world coordinates (X/Z: east/west, Y: up/down).
     *
     * @return self
     */
    public function positionOffset(Vector3 $offset) : self{
        $this->cameraPosition = null;
        $this->cameraPositionOffset = RelativeOffset::world($offset);
        return $this;
    }

    /**
     * Sets the camera position using a local-space offset relative to the player's view.
     *
     * Local axes:
     * - X: right (+) / left (-)
     * - Y: up (+) / down (-)
     * - Z: forward (+) / backward (-)
     *
     * The offset is applied relative to the player's feet position. Only the player's yaw is used by default, so
     * "forward" stays horizontal; pass `$followPitch = true` to also tilt the Y/Z axes by the player's pitch
     * (e.g. to place the camera along the line of sight).
     *
     * Like {@see self::positionOffset()}, the offset is resolved against the player's pose when the instruction is
     * built, not when this method is called.
     *
     * @param Vector3 $offset      Local-space offset.
     * @param bool    $followPitch Whether the offset also follows the player's pitch.
     *
     * @return self
     */
    public function positionLocal(Vector3 $offset, bool $followPitch = false) : self{
        $this->cameraPosition = null;
        $this->cameraPositionOffset = RelativeOffset::local($offset, $followPitch);
        return $this;
    }

    /**
     * Makes the camera rotate to look at a target point.
     *
     * The pitch/yaw are calculated when the instruction is built, from the camera position configured by
     * {@see self::position()}, {@see self::positionOffset()} or {@see self::positionLocal()}. These can be called
     * before or after this method. A later {@see self::rotation()} call replaces this.
     *
     * @param Vector3 $target World position for the camera to look at.
     *
     * @return self
     */
    public function rotationTo(Vector3 $target) : self{
        $this->rotation = null;
        $this->rotationTarget = $target;
        return $this;
    }

    /**
     * Sets the rotation of the camera.
     *
     * @param float $pitch Pitch angle (vertical).
     * @param float $yaw   Yaw angle (horizontal).
     *
     * @return self
     */
    public function rotation(float $pitch, float $yaw) : self{
        $this->rotation = new CameraSetInstructionRotation($pitch, $yaw);
        $this->rotationTarget = null;
        return $this;
    }

    /**
     * Makes the camera face a specific position.
     *
     * @param Vector3 $position The target position to look at.
     *
     * @return self
     */
    public function facing(Vector3 $position) : self{
        $this->facingPosition = $position;
        $this->facingPositionOffset = null;
        return $this;
    }

    /**
     * Sets the facing target using a world-space offset from the player's current position.
     *
     * The offset is resolved when the instruction is built (see {@see self::positionOffset()}).
     *
     * @param Vector3 $offset Offset in world coordinates (X/Z: east/west, Y: up/down).
     *
     * @return self
     */
    public function facingOffset(Vector3 $offset) : self{
        $this->facingPosition = null;
        $this->facingPositionOffset = RelativeOffset::world($offset);
        return $this;
    }

    /**
     * Sets the facing target using a local-space offset relative to the player's view.
     *
     * Uses the same local axes and rotation rules as {@see positionLocal()}, and is resolved when the instruction is
     * built.
     *
     * @param Vector3 $offset      Local-space offset.
     * @param bool    $followPitch Whether the offset also follows the player's pitch.
     *
     * @return self
     */
    public function facingLocal(Vector3 $offset, bool $followPitch = false) : self{
        $this->facingPosition = null;
        $this->facingPositionOffset = RelativeOffset::local($offset, $followPitch);
        return $this;
    }

    /**
     * Sets the view offset relative to the screen center.
     *
     * @param Vector2 $offset
     *
     * @return self
     */
    public function viewOffset(Vector2 $offset) : self{
        $this->viewOffset = $offset;
        return $this;
    }

    /**
     * Sets the offset relative to the entity's position.
     *
     * @param Vector3 $offset
     *
     * @return self
     */
    public function entityOffset(Vector3 $offset) : self{
        $this->entityOffset = $offset;
        return $this;
    }

    /**
     * Marks this instruction as the default camera state.
     *
     * @param bool $value
     *
     * @return self
     */
    public function setDefault(bool $value = true) : self{
        $this->default = $value;
        return $this;
    }

    /**
     * Alias of {@see self::setDefault()}.
     *
     * @param bool $value
     *
     * @return self
     */
    public function asDefault(bool $value = true) : self{
        return $this->setDefault($value);
    }

    /**
     * Sets whether the client should discard the starting values (position, rotation, ...) of the preset.
     *
     * @param bool $remove True to remove the starting values; false (the default state) to keep them.
     *
     * @return self
     */
    public function removeIgnoreStartingValues(bool $remove = true) : self{
        $this->removeIgnoreStartingValues = $remove;
        return $this;
    }

    /**
     * Builds the CameraSetInstruction object.
     *
     * Relative positions ({@see self::positionOffset()}, {@see self::positionLocal()}, {@see self::facingOffset()},
     * {@see self::facingLocal()}) and {@see self::rotationTo()} are calculated here, from the player's current pose.
     *
     * @return CameraSetInstruction
     *
     * @throws \LogicException            If no preset has been set (the protocol requires one), a relative position is
     *                                    used while the player is offline, or rotationTo() has no camera position.
     * @throws \InvalidArgumentException  If the preset is not registered in {@see CameraPresetRegistry}.
     */
    public function build() : CameraSetInstruction{
        if($this->preset === null){
            throw new \LogicException("Camera preset must be set before building a 'set' instruction.");
        }
        $presetId = CameraPresetRegistry::getIdByName($this->preset)
            ?? throw new \InvalidArgumentException(CameraPresetRegistry::createUnknownPresetMessage($this->preset));

        $cameraPosition = $this->resolvePosition(
            $this->cameraPosition,
            $this->cameraPositionOffset,
            "positionOffset()/positionLocal()"
        );
        $facingPosition = $this->resolvePosition(
            $this->facingPosition,
            $this->facingPositionOffset,
            "facingOffset()/facingLocal()"
        );

        $rotation = $this->rotation;
        if($this->rotationTarget !== null){
            $rotation = $this->calculateRotation(
                $cameraPosition ?? throw new \LogicException(
                    "rotationTo() needs a camera position. Call position(), positionOffset() or positionLocal() " .
                    "on the same builder (in any order) to set where the camera is."
                ),
                $this->rotationTarget
            );
        }

        return new CameraSetInstruction(
            $presetId,
            $this->ease,
            $cameraPosition,
            $rotation,
            $facingPosition,
            $this->viewOffset,
            $this->entityOffset,
            $this->default,
            $this->removeIgnoreStartingValues
        );
    }

    /**
     * Returns the absolute position, or resolves the relative one against the player's current pose.
     *
     * @throws \LogicException If a relative position is used while the player is offline.
     */
    private function resolvePosition(?Vector3 $absolute, ?RelativeOffset $relative, string $methods) : ?Vector3{
        if($relative === null){
            return $absolute;
        }

        $player = $this->session->getPlayer();
        if($player === null || !$player->isConnected()){
            throw new \LogicException(
                "$methods needs an online player to calculate the position from, " .
                "but the player of this session is offline."
            );
        }
        return $relative->resolve($player);
    }

    /**
     * Calculates the pitch/yaw that makes the camera at $from look at $target.
     */
    private function calculateRotation(Vector3 $from, Vector3 $target) : CameraSetInstructionRotation{
        $xDist = $target->x - $from->x;
        $zDist = $target->z - $from->z;

        // Avoid division by zero when the target is directly above/below.
        $horizontal = sqrt($xDist ** 2 + $zDist ** 2);
        $vertical = $target->y - $from->y;
        $pitch = $horizontal > 0.0
            ? -atan2($vertical, $horizontal) / M_PI * 180
            : ($vertical > 0.0 ? -90.0 : 90.0);

        $yaw = atan2($zDist, $xDist) / M_PI * 180 - 90.0;
        if($yaw < 0.0){
            $yaw += 360.0;
        }

        // The instruction rotation is (pitch, yaw)
        return new CameraSetInstructionRotation($pitch, $yaw);
    }

    /**
     * Builds the instruction, calculating relative positions from the player's current pose, and sends it to the
     * player of the session.
     *
     * @return CameraSession Returns the session for method chaining.
     *
     * @throws \LogicException            See {@see self::build()}.
     * @throws \InvalidArgumentException  If the preset is not registered in {@see CameraPresetRegistry}.
     */
    public function send() : CameraSession{
        $player = $this->session->getPlayer();
        if($player === null || !$player->isConnected()){
            // Nothing can be sent to an offline player, like any other instruction of the session
            return $this->session;
        }
        $instruction = $this->build();
        $pk = CameraInstructionPacket::create(
            set: $instruction,
            clear: null,
            fade: null,
            target: null,
            removeTarget: null,
            fieldOfView: null,
            spline: null,
            attachToEntity: null,
            detachFromEntity: null
        );
        $this->session->sendPacket($pk);

        return $this->session;
    }
}
