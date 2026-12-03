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

use kim\present\cameraapi\camera\preset\CameraPresetRegistry;
use kim\present\cameraapi\session\CameraSession;
use kim\present\cameraapi\type\EaseType;
use kim\present\cameraapi\type\ProtocolConverter;
use kim\present\cameraapi\utils\CameraValueGuard;
use kim\present\cameraapi\utils\RegistryNames;
use pocketmine\math\Vector2;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\types\camera\CameraSetInstruction;
use pocketmine\network\mcpe\protocol\types\camera\CameraSetInstructionEase;
use pocketmine\network\mcpe\protocol\types\camera\CameraSetInstructionRotation;

/**
 * Positions and rotates the camera, using a camera preset.
 *
 * Start with {@see CameraSet::preset()} and refine the command with the other methods; each of them returns a new
 * command. Positions that are relative to the player ({@see positionOffset()}, {@see positionLocal()},
 * {@see facingOffset()}, {@see facingLocal()}) are calculated from the pose of the player when the command is
 * applied, so the same command also works in a delayed timeline step. A relative position is skipped (nothing is
 * sent) when the player is offline.
 *
 * Example:
 * ```php
 * $session->apply(
 *     CameraSet::preset(CameraPresetRegistry::PRESET_FREE)
 *         ->position(new Vector3(0, 70, 0))
 *         ->rotation(30.0, 90.0)
 *         ->ease(EaseType::IN_OUT_SINE, 2.0)
 * );
 * ```
 */
final readonly class CameraSet implements CameraCommand{

    /** The largest pitch in degrees: -MAX_PITCH (up) to MAX_PITCH (down) is accepted for a rotation. */
    public const MAX_PITCH = 90.0;

    /**
     * @param string                          $preset
     * @param Vector3|RelativeOffset|null     $position
     * @param Vector3|RelativeOffset|null     $facing
     * @param Vector2|Vector3|null            $rotation Vector2 is (pitch, yaw), Vector3 is the point to look at.
     */
    private function __construct(
        private string $preset,
        private Vector3|RelativeOffset|null $position,
        private Vector3|RelativeOffset|null $facing,
        private Vector2|Vector3|null $rotation,
        private ?EaseType $ease,
        private float $easeDuration,
        private ?Vector2 $viewOffset,
        private ?Vector3 $entityOffset,
        private ?bool $default,
        private bool $removeIgnoreStartingValues
    ){}

    /**
     * Creates a command that sets the camera to a camera preset.
     *
     * @param string $preset Name of a preset in {@see CameraPresetRegistry}, e.g.
     *                       {@see CameraPresetRegistry::PRESET_FREE}. It is looked up when the command is applied.
     *
     * @return self A new command for the preset.
     * @throws \InvalidArgumentException If the name is empty.
     */
    public static function preset(string $preset) : self{
        return new self(
            RegistryNames::require($preset, "camera preset"),
            null,
            null,
            null,
            null,
            0.0,
            null,
            null,
            null,
            false
        );
    }

    /**
     * Sets the absolute position of the camera.
     *
     * @param Vector3 $position World position.
     *
     * @return self A new command; this one is not changed.
     * @throws \InvalidArgumentException If a component is NaN or infinite.
     * @throws \LogicException           If the command is {@see asDefault()}.
     */
    public function position(Vector3 $position) : self{
        $this->assertNotDefault("position()");
        return new self(
            $this->preset,
            CameraValueGuard::finiteVector($position, "Camera position"),
            $this->facing,
            $this->rotation,
            $this->ease,
            $this->easeDuration,
            $this->viewOffset,
            $this->entityOffset,
            $this->default,
            $this->removeIgnoreStartingValues
        );
    }

    /**
     * Sets the camera position to a world-space offset from the player's position when the command is applied.
     *
     * @param Vector3 $offset Offset in world coordinates (X/Z: east/west, Y: up/down).
     *
     * @return self A new command; this one is not changed.
     * @throws \InvalidArgumentException If a component is NaN or infinite.
     * @throws \LogicException           If the command is {@see asDefault()}.
     */
    public function positionOffset(Vector3 $offset) : self{
        $this->assertNotDefault("positionOffset()");
        CameraValueGuard::finiteVector($offset, "Camera position offset");
        return new self(
            $this->preset,
            RelativeOffset::world($offset),
            $this->facing,
            $this->rotation,
            $this->ease,
            $this->easeDuration,
            $this->viewOffset,
            $this->entityOffset,
            $this->default,
            $this->removeIgnoreStartingValues
        );
    }

    /**
     * Sets the camera position to a local-space offset relative to the view of the player when the command is
     * applied.
     *
     * Local axes: X is right (+) / left (-), Y is up (+) / down (-), Z is forward (+) / backward (-). The offset is
     * applied relative to the feet of the player. Only the yaw of the player is used by default, so "forward" stays
     * horizontal; pass `$followPitch = true` to also tilt the Y/Z axes by the pitch.
     *
     * @param Vector3 $offset      Local-space offset.
     * @param bool    $followPitch Whether the offset also follows the pitch of the player.
     *
     * @return self A new command; this one is not changed.
     * @throws \InvalidArgumentException If a component is NaN or infinite.
     * @throws \LogicException           If the command is {@see asDefault()}.
     */
    public function positionLocal(Vector3 $offset, bool $followPitch = false) : self{
        $this->assertNotDefault("positionLocal()");
        CameraValueGuard::finiteVector($offset, "Camera position offset");
        return new self(
            $this->preset,
            RelativeOffset::local($offset, $followPitch),
            $this->facing,
            $this->rotation,
            $this->ease,
            $this->easeDuration,
            $this->viewOffset,
            $this->entityOffset,
            $this->default,
            $this->removeIgnoreStartingValues
        );
    }

    /**
     * Sets the rotation of the camera. A later {@see rotationTo()} replaces it, and the other way round.
     *
     * A rotation and a facing position exclude each other, while the position combines with either of them
     * (as in the vanilla command, where `rot` and `facing` are alternatives).
     *
     * @param float $pitch Pitch angle (vertical) in degrees, -90 (up) to 90 (down).
     * @param float $yaw   Yaw angle (horizontal) in degrees.
     *
     * @return self A new command; this one is not changed.
     * @throws \InvalidArgumentException If the pitch is outside of -90 to 90, or a value is NaN or infinite.
     * @throws \LogicException           If a facing position is set already ({@see facing()},
     *                                   {@see facingOffset()}, {@see facingLocal()}), or the command is
     *                                   {@see asDefault()}.
     */
    public function rotation(float $pitch, float $yaw) : self{
        CameraValueGuard::pitch($pitch, "Camera pitch");
        CameraValueGuard::finite($yaw, "Camera yaw");
        $this->assertNotDefault("rotation()");
        $this->assertNoFacing("rotation()");
        return new self(
            $this->preset,
            $this->position,
            $this->facing,
            new Vector2($pitch, $yaw),
            $this->ease,
            $this->easeDuration,
            $this->viewOffset,
            $this->entityOffset,
            $this->default,
            $this->removeIgnoreStartingValues
        );
    }

    /**
     * Makes the camera rotate to look at a point. A later {@see rotation()} replaces it, and the other way round.
     *
     * The pitch and yaw are calculated when the command is applied, from the camera position, so the position has to
     * be set first with {@see position()}, {@see positionOffset()} or {@see positionLocal()}. A rotation and a
     * facing position exclude each other, while the position combines with either of them (as in the vanilla
     * command, where `rot` and `facing` are alternatives).
     *
     * @param Vector3 $target World position for the camera to look at.
     *
     * @return self A new command; this one is not changed.
     * @throws \InvalidArgumentException If a component is NaN or infinite.
     * @throws \LogicException           If no camera position is set yet, a facing position is set already
     *                                   ({@see facing()}, {@see facingOffset()}, {@see facingLocal()}), or the
     *                                   command is {@see asDefault()}.
     */
    public function rotationTo(Vector3 $target) : self{
        $this->assertNotDefault("rotationTo()");
        CameraValueGuard::finiteVector($target, "Camera look-at target");
        if($this->position === null){
            throw new \LogicException(
                "rotationTo() needs a camera position that is set before it. Call position(), positionOffset() or " .
                "positionLocal() first to set where the camera is."
            );
        }
        $this->assertNoFacing("rotationTo()");
        return new self(
            $this->preset,
            $this->position,
            $this->facing,
            $target,
            $this->ease,
            $this->easeDuration,
            $this->viewOffset,
            $this->entityOffset,
            $this->default,
            $this->removeIgnoreStartingValues
        );
    }

    /**
     * Makes the camera face a specific position.
     *
     * A facing position and a rotation exclude each other, while the position combines with either of them
     * (as in the vanilla command, where `rot` and `facing` are alternatives).
     *
     * @param Vector3 $position The position to look at.
     *
     * @return self A new command; this one is not changed.
     * @throws \InvalidArgumentException If a component is NaN or infinite.
     * @throws \LogicException           If a rotation is set already ({@see rotation()}, {@see rotationTo()}), or the
     *                                   command is {@see asDefault()}.
     */
    public function facing(Vector3 $position) : self{
        $this->assertNotDefault("facing()");
        $this->assertNoRotation("facing()");
        return new self(
            $this->preset,
            $this->position,
            CameraValueGuard::finiteVector($position, "Camera facing position"),
            $this->rotation,
            $this->ease,
            $this->easeDuration,
            $this->viewOffset,
            $this->entityOffset,
            $this->default,
            $this->removeIgnoreStartingValues
        );
    }

    /**
     * Sets the facing position to a world-space offset from the player's position when the command is applied.
     *
     * @param Vector3 $offset Offset in world coordinates (X/Z: east/west, Y: up/down).
     *
     * @return self A new command; this one is not changed.
     * @throws \InvalidArgumentException If a component is NaN or infinite.
     * @throws \LogicException           If a rotation is set already ({@see rotation()}, {@see rotationTo()}), or the
     *                                   command is {@see asDefault()}.
     */
    public function facingOffset(Vector3 $offset) : self{
        $this->assertNotDefault("facingOffset()");
        CameraValueGuard::finiteVector($offset, "Camera facing offset");
        $this->assertNoRotation("facingOffset()");
        return new self(
            $this->preset,
            $this->position,
            RelativeOffset::world($offset),
            $this->rotation,
            $this->ease,
            $this->easeDuration,
            $this->viewOffset,
            $this->entityOffset,
            $this->default,
            $this->removeIgnoreStartingValues
        );
    }

    /**
     * Sets the facing position to a local-space offset relative to the view of the player when the command is
     * applied. Uses the same axes as {@see positionLocal()}.
     *
     * @param Vector3 $offset      Local-space offset.
     * @param bool    $followPitch Whether the offset also follows the pitch of the player.
     *
     * @return self A new command; this one is not changed.
     * @throws \InvalidArgumentException If a component is NaN or infinite.
     * @throws \LogicException           If a rotation is set already ({@see rotation()}, {@see rotationTo()}), or the
     *                                   command is {@see asDefault()}.
     */
    public function facingLocal(Vector3 $offset, bool $followPitch = false) : self{
        $this->assertNotDefault("facingLocal()");
        CameraValueGuard::finiteVector($offset, "Camera facing offset");
        $this->assertNoRotation("facingLocal()");
        return new self(
            $this->preset,
            $this->position,
            RelativeOffset::local($offset, $followPitch),
            $this->rotation,
            $this->ease,
            $this->easeDuration,
            $this->viewOffset,
            $this->entityOffset,
            $this->default,
            $this->removeIgnoreStartingValues
        );
    }

    /**
     * Sets the easing animation of the camera movement.
     *
     * @param EaseType $type     The easing type.
     * @param float    $duration Duration of the transition in seconds (0 or more).
     *
     * @return self A new command; this one is not changed.
     * @throws \InvalidArgumentException If the duration is negative, NaN or infinite.
     */
    public function ease(EaseType $type, float $duration) : self{
        CameraValueGuard::nonNegative($duration, "Ease duration");
        return new self(
            $this->preset,
            $this->position,
            $this->facing,
            $this->rotation,
            $type,
            $duration,
            $this->viewOffset,
            $this->entityOffset,
            $this->default,
            $this->removeIgnoreStartingValues
        );
    }

    /**
     * Sets the view offset relative to the screen center.
     *
     * @param Vector2 $offset The offset as (x, y), relative to the center of the screen.
     *
     * @return self A new command; this one is not changed.
     * @throws \InvalidArgumentException If a component is NaN or infinite.
     * @throws \LogicException           If the command is {@see asDefault()}.
     */
    public function viewOffset(Vector2 $offset) : self{
        $this->assertNotDefault("viewOffset()");
        return new self(
            $this->preset,
            $this->position,
            $this->facing,
            $this->rotation,
            $this->ease,
            $this->easeDuration,
            CameraValueGuard::finiteVector($offset, "Camera view offset"),
            $this->entityOffset,
            $this->default,
            $this->removeIgnoreStartingValues
        );
    }

    /**
     * Sets the offset relative to the entity's position.
     *
     * @param Vector3 $offset The offset in blocks from the position of the entity.
     *
     * @return self A new command; this one is not changed.
     * @throws \InvalidArgumentException If a component is NaN or infinite.
     * @throws \LogicException           If the command is {@see asDefault()}.
     */
    public function entityOffset(Vector3 $offset) : self{
        $this->assertNotDefault("entityOffset()");
        return new self(
            $this->preset,
            $this->position,
            $this->facing,
            $this->rotation,
            $this->ease,
            $this->easeDuration,
            $this->viewOffset,
            CameraValueGuard::finiteVector($offset, "Camera entity offset"),
            $this->default,
            $this->removeIgnoreStartingValues
        );
    }

    /**
     * Marks this instruction as the default camera state: the client goes back to the values of the preset, like the
     * vanilla `/camera ... set <preset> default`.
     *
     * A default instruction carries no pose, so it cannot be combined with a position, rotation, facing position, view
     * offset or entity offset, like the vanilla command. Pass `false` to take the mark back.
     *
     * @param bool $value True to mark the instruction as the default; false to take the mark back.
     *
     * @return self A new command; this one is not changed.
     * @throws \LogicException If a position, rotation, facing position, view offset or entity offset is set already.
     */
    public function asDefault(bool $value = true) : self{
        if($value){
            $this->assertNoPose();
        }
        return new self(
            $this->preset,
            $this->position,
            $this->facing,
            $this->rotation,
            $this->ease,
            $this->easeDuration,
            $this->viewOffset,
            $this->entityOffset,
            $value,
            $this->removeIgnoreStartingValues
        );
    }

    /**
     * Sets whether the client discards the starting values (position, rotation, ...) of the preset.
     *
     * @param bool $remove True to remove the starting values; false (the default) to keep them.
     *
     * @return self A new command; this one is not changed.
     */
    public function removeIgnoreStartingValues(bool $remove = true) : self{
        return new self(
            $this->preset,
            $this->position,
            $this->facing,
            $this->rotation,
            $this->ease,
            $this->easeDuration,
            $this->viewOffset,
            $this->entityOffset,
            $this->default,
            $remove
        );
    }

    /**
     * @throws \LogicException If the command is marked as the default.
     */
    private function assertNotDefault(string $method) : void{
        if($this->default === true){
            throw new \LogicException(
                "$method cannot be combined with asDefault(): a default instruction carries no position, rotation, " .
                "facing position, view offset or entity offset. Call asDefault(false) first to take the mark back"
            );
        }
    }

    /**
     * @throws \LogicException If a position, rotation, facing position, view offset or entity offset is set.
     */
    private function assertNoPose() : void{
        if(
            $this->position !== null || $this->rotation !== null || $this->facing !== null ||
            $this->viewOffset !== null || $this->entityOffset !== null
        ){
            throw new \LogicException(
                "asDefault() cannot be combined with a position, rotation, facing position, view offset or entity " .
                "offset: a default instruction carries none of them"
            );
        }
    }

    /**
     * @throws \LogicException If a facing position is set.
     */
    private function assertNoFacing(string $method) : void{
        if($this->facing !== null){
            throw new \LogicException(
                "$method cannot be combined with a facing position: the camera has either a rotation or a facing " .
                "position (the position may be combined with either)"
            );
        }
    }

    /**
     * @throws \LogicException If a rotation is set.
     */
    private function assertNoRotation(string $method) : void{
        if($this->rotation !== null){
            throw new \LogicException(
                "$method cannot be combined with a rotation: the camera has either a rotation or a facing " .
                "position (the position may be combined with either)"
            );
        }
    }

    /**
     * Returns the registry entries this command needs: the camera preset it is built with.
     *
     * @return list<RegistryReference> One reference to the camera preset.
     */
    public function getRequirements() : array{
        return [RegistryReference::cameraPreset($this->preset)];
    }

    /**
     * @throws \InvalidArgumentException If the preset is not registered.
     *
     * @internal Use {@see CameraSession::apply()}.
     */
    public function applyTo(CameraSession $session) : void{
        $player = $session->getPlayer();
        if($player === null || !$player->isConnected()){
            // Nothing can be sent to an offline player, like any other command
            return;
        }
        $presetId = CameraPresetRegistry::getNetworkId($this->preset)
            ?? throw RegistryReference::cameraPreset($this->preset)->createUnknownException();

        $cameraPosition = $this->position instanceof RelativeOffset
            ? $this->position->resolve($player)
            : $this->position;
        $facingPosition = $this->facing instanceof RelativeOffset ? $this->facing->resolve($player) : $this->facing;

        $rotation = null;
        if($this->rotation instanceof Vector3){
            // rotationTo() only exists on a command with a position, so the position is resolved here
            $rotation = $cameraPosition === null ? null : self::calculateRotation($cameraPosition, $this->rotation);
        }elseif($this->rotation instanceof Vector2){
            $rotation = new CameraSetInstructionRotation($this->rotation->x, $this->rotation->y);
        }

        $session->internals()->sendPacket(InstructionPackets::set(new CameraSetInstruction(
            $presetId,
            $this->ease === null
                ? null
                : new CameraSetInstructionEase(ProtocolConverter::toEase($this->ease), $this->easeDuration),
            $cameraPosition,
            $rotation,
            $facingPosition,
            $this->viewOffset,
            $this->entityOffset,
            $this->default,
            $this->removeIgnoreStartingValues
        )));
    }

    /**
     * Calculates the pitch/yaw that makes the camera at $from look at $target.
     */
    private static function calculateRotation(Vector3 $from, Vector3 $target) : CameraSetInstructionRotation{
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
}
