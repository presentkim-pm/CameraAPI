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

namespace kim\present\cameraapi\camera\preset;

use kim\present\cameraapi\camera\builder\CameraValueGuard;
use pocketmine\math\Vector2;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\types\camera\CameraPreset;
use pocketmine\network\mcpe\protocol\types\camera\CameraPresetAimAssist;
use pocketmine\network\mcpe\protocol\types\ControlScheme;

/**
 * A fluent builder for creating Minecraft CameraPreset instances.
 *
 * Provides a user-friendly way to configure complex camera properties without
 * dealing with the massive constructor of the final CameraPreset class.
 * All values are optional unless required by the specific camera type.
 */
class CameraPresetBuilder{

    private string $parent = "";
    private ?float $x = null, $y = null, $z = null;
    private ?float $pitch = null, $yaw = null;
    private ?float $rotationSpeed = null;
    private ?bool $snapToTarget = null;
    private ?Vector2 $horizontalRotationLimit = null, $verticalRotationLimit = null;
    private ?bool $continueTargeting = null;
    private ?float $blockListeningRadius = null;
    private ?Vector2 $viewOffset = null;
    private ?Vector3 $entityOffset = null;
    private ?float $radius = null;
    private ?float $yawLimitMin = null, $yawLimitMax = null;
    private ?int $audioListenerType = null;
    private ?bool $playerEffects = null;
    private ?CameraPresetAimAssist $aimAssist = null;
    private ?ControlScheme $controlScheme = null;
    private bool $applyInheritedStartingRotation = false;
    private ?Vector2 $startingRotation = null;

    /**
     * @param string $name The unique name of the preset (e.g., "myplugin:topdown"). {@see self::create()} is a
     *                     shorthand for this constructor.
     */
    public function __construct(private readonly string $name){}

    /**
     * Creates a new builder instance.
     *
     * @param string $name The unique name for the new preset (e.g., "myplugin:topdown").
     *
     * @return self
     */
    public static function create(string $name) : self{
        return new self($name);
    }

    /**
     * Inherits properties from an existing preset.
     *
     * @param string $parent The name of the parent preset to inherit from.
     *
     * @return self
     */
    public function setParent(string $parent) : self{
        $this->parent = $parent;
        return $this;
    }

    /**
     * Sets the position using a Vector3 object.
     * (A shorthand for setting x, y, and z components individually)
     *
     * @param Vector3 $pos
     *
     * @return self
     *
     * @throws \InvalidArgumentException If a component is NaN or infinite.
     */
    public function setPos(Vector3 $pos) : self{
        $this->x = CameraValueGuard::finite($pos->x, "Camera preset x");
        $this->y = CameraValueGuard::finite($pos->y, "Camera preset y");
        $this->z = CameraValueGuard::finite($pos->z, "Camera preset z");

        return $this;
    }

    /**
     * Sets the X coordinate of the camera relative to target/origin.
     *
     * @param float|null $x
     *
     * @return self
     *
     * @throws \InvalidArgumentException If the value is NaN or infinite.
     */
    public function setX(?float $x) : self{
        $this->x = $x === null ? null : CameraValueGuard::finite($x, "Camera preset x");
        return $this;
    }

    /**
     * Sets the Y coordinate of the camera relative to target/origin.
     *
     * @param float|null $y
     *
     * @return self
     *
     * @throws \InvalidArgumentException If the value is NaN or infinite.
     */
    public function setY(?float $y) : self{
        $this->y = $y === null ? null : CameraValueGuard::finite($y, "Camera preset y");
        return $this;
    }

    /**
     * Sets the Z coordinate of the camera relative to target/origin.
     *
     * @param float|null $z
     *
     * @return self
     *
     * @throws \InvalidArgumentException If the value is NaN or infinite.
     */
    public function setZ(?float $z) : self{
        $this->z = $z === null ? null : CameraValueGuard::finite($z, "Camera preset z");
        return $this;
    }

    /**
     * Sets the pitch (vertical rotation) of the camera.
     *
     * @param float|null $pitch
     *
     * @return self
     *
     * @throws \InvalidArgumentException If the value is NaN or infinite.
     */
    public function setPitch(?float $pitch) : self{
        $this->pitch = $pitch === null ? null : CameraValueGuard::finite($pitch, "Camera preset pitch");
        return $this;
    }

    /**
     * Sets the yaw (horizontal rotation) of the camera.
     *
     * @param float|null $yaw
     *
     * @return self
     *
     * @throws \InvalidArgumentException If the value is NaN or infinite.
     */
    public function setYaw(?float $yaw) : self{
        $this->yaw = $yaw === null ? null : CameraValueGuard::finite($yaw, "Camera preset yaw");
        return $this;
    }

    /**
     * Sets the rotation speed of the camera.
     *
     * @param float|null $rotationSpeed
     *
     * @return self
     *
     * @throws \InvalidArgumentException If the value is negative, NaN or infinite.
     */
    public function setRotationSpeed(?float $rotationSpeed) : self{
        $this->rotationSpeed = $rotationSpeed === null
            ? null
            : CameraValueGuard::nonNegative($rotationSpeed, "Camera preset rotation speed");
        return $this;
    }

    /**
     * Enables or disables snapping to the target entity.
     *
     * @param bool|null $snapToTarget
     *
     * @return self
     */
    public function setSnapToTarget(?bool $snapToTarget) : self{
        $this->snapToTarget = $snapToTarget;
        return $this;
    }

    /**
     * Sets the horizontal rotation limit.
     *
     * @param Vector2|null $horizontalRotationLimit (min, max)
     *
     * @return self
     *
     * @throws \InvalidArgumentException If a component is NaN or infinite.
     */
    public function setHorizontalRotationLimit(?Vector2 $horizontalRotationLimit) : self{
        if($horizontalRotationLimit !== null){
            self::guardVector($horizontalRotationLimit, "Camera preset horizontal rotation limit");
        }
        $this->horizontalRotationLimit = $horizontalRotationLimit;
        return $this;
    }

    /**
     * Sets the vertical rotation limit.
     *
     * @param Vector2|null $verticalRotationLimit (min, max)
     *
     * @return self
     *
     * @throws \InvalidArgumentException If a component is NaN or infinite.
     */
    public function setVerticalRotationLimit(?Vector2 $verticalRotationLimit) : self{
        if($verticalRotationLimit !== null){
            self::guardVector($verticalRotationLimit, "Camera preset vertical rotation limit");
        }
        $this->verticalRotationLimit = $verticalRotationLimit;
        return $this;
    }

    /**
     * Sets whether the camera should continue targeting the entity.
     *
     * @param bool|null $continueTargeting
     *
     * @return self
     */
    public function setContinueTargeting(?bool $continueTargeting) : self{
        $this->continueTargeting = $continueTargeting;
        return $this;
    }

    /**
     * Sets the radius for checking block collisions (listeners).
     *
     * @param float|null $blockListeningRadius
     *
     * @return self
     *
     * @throws \InvalidArgumentException If the value is negative, NaN or infinite.
     */
    public function setBlockListeningRadius(?float $blockListeningRadius) : self{
        $this->blockListeningRadius = $blockListeningRadius === null
            ? null
            : CameraValueGuard::nonNegative($blockListeningRadius, "Camera preset block listening radius");
        return $this;
    }

    /**
     * Sets the view offset from the center of the screen.
     *
     * @param Vector2|null $viewOffset
     *
     * @return self
     *
     * @throws \InvalidArgumentException If a component is NaN or infinite.
     */
    public function setViewOffset(?Vector2 $viewOffset) : self{
        if($viewOffset !== null){
            self::guardVector($viewOffset, "Camera preset view offset");
        }
        $this->viewOffset = $viewOffset;
        return $this;
    }

    /**
     * Sets the offset from the entity's position.
     *
     * @param Vector3|null $entityOffset
     *
     * @return self
     *
     * @throws \InvalidArgumentException If a component is NaN or infinite.
     */
    public function setEntityOffset(?Vector3 $entityOffset) : self{
        if($entityOffset !== null){
            self::guardVector($entityOffset, "Camera preset entity offset");
        }
        $this->entityOffset = $entityOffset;
        return $this;
    }

    /**
     * Sets the camera radius (distance from pivot).
     *
     * @param float|null $radius
     *
     * @return self
     *
     * @throws \InvalidArgumentException If the value is negative, NaN or infinite.
     */
    public function setRadius(?float $radius) : self{
        $this->radius = $radius === null ? null : CameraValueGuard::nonNegative($radius, "Camera preset radius");
        return $this;
    }

    /**
     * Sets the minimum yaw limit.
     *
     * @param float|null $yawLimitMin
     *
     * @return self
     *
     * @throws \InvalidArgumentException If the value is NaN or infinite.
     */
    public function setYawLimitMin(?float $yawLimitMin) : self{
        $this->yawLimitMin = $yawLimitMin === null
            ? null
            : CameraValueGuard::finite($yawLimitMin, "Camera preset yaw limit minimum");
        return $this;
    }

    /**
     * Sets the maximum yaw limit.
     *
     * @param float|null $yawLimitMax
     *
     * @return self
     *
     * @throws \InvalidArgumentException If the value is NaN or infinite.
     */
    public function setYawLimitMax(?float $yawLimitMax) : self{
        $this->yawLimitMax = $yawLimitMax === null
            ? null
            : CameraValueGuard::finite($yawLimitMax, "Camera preset yaw limit maximum");
        return $this;
    }

    /**
     * Sets the audio listener type (e.g., Player or Camera).
     *
     * Not set by default (null), so the preset inherits the value of its parent preset.
     *
     * @param int|null $audioListenerType {@see CameraPreset::AUDIO_LISTENER_TYPE_CAMERA} or
     *                                    {@see CameraPreset::AUDIO_LISTENER_TYPE_PLAYER}; null to inherit from the
     *                                    parent.
     *
     * @return self
     *
     * @throws \InvalidArgumentException If the value is not one of the CameraPreset audio listener constants.
     */
    public function setAudioListenerType(?int $audioListenerType) : self{
        if($audioListenerType !== null &&
            $audioListenerType !== CameraPreset::AUDIO_LISTENER_TYPE_CAMERA &&
            $audioListenerType !== CameraPreset::AUDIO_LISTENER_TYPE_PLAYER){
            throw new \InvalidArgumentException(
                "Camera preset audio listener type must be CameraPreset::AUDIO_LISTENER_TYPE_CAMERA (" .
                CameraPreset::AUDIO_LISTENER_TYPE_CAMERA . ") or AUDIO_LISTENER_TYPE_PLAYER (" .
                CameraPreset::AUDIO_LISTENER_TYPE_PLAYER . "), got $audioListenerType"
            );
        }
        $this->audioListenerType = $audioListenerType;
        return $this;
    }

    /**
     * Enables or disables player effects rendering.
     *
     * @param bool|null $playerEffects
     *
     * @return self
     */
    public function setPlayerEffects(?bool $playerEffects) : self{
        $this->playerEffects = $playerEffects;
        return $this;
    }

    /**
     * Sets the Aim Assist configuration.
     *
     * @param CameraPresetAimAssist|null $aimAssist
     *
     * @return self
     */
    public function setAimAssist(?CameraPresetAimAssist $aimAssist) : self{
        $this->aimAssist = $aimAssist;
        return $this;
    }

    /**
     * Sets the Control Scheme (input controls).
     *
     * @param ControlScheme|null $controlScheme
     *
     * @return self
     */
    public function setControlScheme(?ControlScheme $controlScheme) : self{
        $this->controlScheme = $controlScheme;
        return $this;
    }

    /**
     * Sets whether the starting rotation is inherited from the previous camera (Bedrock 1.26.60+).
     *
     * @param bool $applyInheritedStartingRotation
     *
     * @return self
     */
    public function setApplyInheritedStartingRotation(bool $applyInheritedStartingRotation) : self{
        $this->applyInheritedStartingRotation = $applyInheritedStartingRotation;
        return $this;
    }

    /**
     * Sets the starting rotation of the camera as (pitch, yaw) (Bedrock 1.26.60+).
     *
     * @param Vector2|null $startingRotation null to not set it.
     *
     * @return self
     *
     * @throws \InvalidArgumentException If a component is NaN or infinite.
     */
    public function setStartingRotation(?Vector2 $startingRotation) : self{
        if($startingRotation !== null){
            self::guardVector($startingRotation, "Camera preset starting rotation");
        }
        $this->startingRotation = $startingRotation;
        return $this;
    }

    /**
     * Requires the components of a vector to be finite numbers.
     *
     * @throws \InvalidArgumentException If a component is NaN or infinite.
     */
    private static function guardVector(Vector2|Vector3 $vector, string $label) : void{
        CameraValueGuard::finite($vector->x, $label);
        CameraValueGuard::finite($vector->y, $label);
        if($vector instanceof Vector3){
            CameraValueGuard::finite($vector->z, $label);
        }
    }

    /**
     * Builds the final CameraPreset object without registering it.
     *
     * Pass the result to {@see CameraPresetRegistry::register()} to make the preset usable by the cameras. The
     * registry checks that the parent is registered and normalizes the name.
     *
     * @return CameraPreset
     */
    public function build() : CameraPreset{
        return new CameraPreset(
            $this->name, $this->parent, $this->x, $this->y, $this->z,
            $this->pitch, $this->yaw, $this->rotationSpeed, $this->snapToTarget,
            $this->horizontalRotationLimit, $this->verticalRotationLimit,
            $this->continueTargeting, $this->blockListeningRadius,
            $this->viewOffset, $this->entityOffset, $this->radius,
            $this->yawLimitMin, $this->yawLimitMax, $this->audioListenerType,
            $this->playerEffects, $this->aimAssist, $this->controlScheme,
            $this->applyInheritedStartingRotation, $this->startingRotation
        );
    }

    /**
     * A static helper to create a CameraPreset using PHP's named arguments.
     *
     * Since the PMMP CameraPreset constructor lacks default values for its nullable parameters,
     * this method provides them as null by default, allowing you to skip unnecessary arguments.
     * The parameters have the same meaning as the setters of this builder.
     *
     * @param string $name   The unique name of the preset.
     * @param string $parent The name of the parent preset to inherit from, or an empty string for none.
     *
     * @return CameraPreset The preset, ready for {@see CameraPresetRegistry::register()}.
     */
    public static function createDirect(
        string $name,
        string $parent = "",
        ?float $x = null,
        ?float $y = null,
        ?float $z = null,
        ?float $pitch = null,
        ?float $yaw = null,
        ?float $rotationSpeed = null,
        ?bool $snapToTarget = null,
        ?Vector2 $horizontalRotationLimit = null,
        ?Vector2 $verticalRotationLimit = null,
        ?bool $continueTargeting = null,
        ?float $blockListeningRadius = null,
        ?Vector2 $viewOffset = null,
        ?Vector3 $entityOffset = null,
        ?float $radius = null,
        ?float $yawLimitMin = null,
        ?float $yawLimitMax = null,
        ?int $audioListenerType = null,
        ?bool $playerEffects = null,
        ?CameraPresetAimAssist $aimAssist = null,
        ?ControlScheme $controlScheme = null,
        bool $applyInheritedStartingRotation = false,
        ?Vector2 $startingRotation = null
    ) : CameraPreset{
        return new CameraPreset(
            $name,
            $parent,
            $x,
            $y,
            $z,
            $pitch,
            $yaw,
            $rotationSpeed,
            $snapToTarget,
            $horizontalRotationLimit,
            $verticalRotationLimit,
            $continueTargeting,
            $blockListeningRadius,
            $viewOffset,
            $entityOffset,
            $radius,
            $yawLimitMin,
            $yawLimitMax,
            $audioListenerType,
            $playerEffects,
            $aimAssist,
            $controlScheme,
            $applyInheritedStartingRotation,
            $startingRotation
        );
    }
}
