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

use kim\present\cameraapi\type\AudioListener;
use kim\present\cameraapi\type\ControlScheme;
use kim\present\cameraapi\utils\CameraValueGuard;
use kim\present\cameraapi\utils\RegistryNames;
use pocketmine\math\Vector2;
use pocketmine\math\Vector3;

/**
 * A fluent builder for {@see CameraPresetDefinition}.
 *
 * All values are optional unless required by the specific camera type; a value that is not set is inherited from the
 * parent preset. Every method validates its value and throws {@see \InvalidArgumentException} for NaN, infinite and
 * out-of-range numbers.
 *
 * Example:
 * ```php
 * CameraPresetRegistry::register(
 *     CameraPresetBuilder::create("myplugin:topdown")
 *         ->parent(CameraPresetRegistry::PRESET_FREE)
 *         ->position(new Vector3(0, 10, 0))
 *         ->pitch(90.0)
 *         ->build()
 * );
 * ```
 */
final class CameraPresetBuilder{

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
    private ?AudioListener $audioListener = null;
    private ?bool $playerEffects = null;
    private ?PresetAimAssist $aimAssist = null;
    private ?ControlScheme $controlScheme = null;
    private bool $applyInheritedStartingRotation = false;
    private ?Vector2 $startingRotation = null;

    private function __construct(private readonly string $name){}

    /**
     * Creates a new builder instance.
     *
     * @param string $name The unique name for the new preset (e.g., "myplugin:topdown"); case-insensitive.
     *
     * @return self A new builder without any value set.
     * @throws \InvalidArgumentException If the name is empty.
     */
    public static function create(string $name) : self{
        return new self(RegistryNames::require($name, "camera preset"));
    }

    /**
     * Inherits properties from an existing preset.
     *
     * @param string $parent The name of the parent preset to inherit from.
     *
     * @return self This builder.
     */
    public function parent(string $parent) : self{
        $this->parent = $parent;
        return $this;
    }

    /**
     * Sets the position of the camera (a shorthand for {@see x()}, {@see y()} and {@see z()}).
     *
     * @param Vector3 $position The position; its three components replace x, y and z.
     *
     * @return self This builder.
     *
     * @throws \InvalidArgumentException If a component is NaN or infinite.
     */
    public function position(Vector3 $position) : self{
        $this->x = CameraValueGuard::finite($position->x, "Camera preset x");
        $this->y = CameraValueGuard::finite($position->y, "Camera preset y");
        $this->z = CameraValueGuard::finite($position->z, "Camera preset z");

        return $this;
    }

    /**
     * X coordinate of the camera relative to the target/origin.
     *
     * @param ?float $x The X coordinate, relative to the target or the origin. Null inherits it from the parent.
     *
     * @return self This builder.
     *
     * @throws \InvalidArgumentException If the value is NaN or infinite.
     */
    public function x(?float $x) : self{
        $this->x = $x === null ? null : CameraValueGuard::finite($x, "Camera preset x");
        return $this;
    }

    /**
     * Y coordinate of the camera relative to the target/origin.
     *
     * @param ?float $y The Y coordinate, relative to the target or the origin. Null inherits it from the parent.
     *
     * @return self This builder.
     *
     * @throws \InvalidArgumentException If the value is NaN or infinite.
     */
    public function y(?float $y) : self{
        $this->y = $y === null ? null : CameraValueGuard::finite($y, "Camera preset y");
        return $this;
    }

    /**
     * Z coordinate of the camera relative to the target/origin.
     *
     * @param ?float $z The Z coordinate, relative to the target or the origin. Null inherits it from the parent.
     *
     * @return self This builder.
     *
     * @throws \InvalidArgumentException If the value is NaN or infinite.
     */
    public function z(?float $z) : self{
        $this->z = $z === null ? null : CameraValueGuard::finite($z, "Camera preset z");
        return $this;
    }

    /**
     * Pitch (vertical rotation) of the camera.
     *
     * @param ?float $pitch Degrees from -90 (up) to 90 (down); null to inherit it.
     *
     * @return self This builder.
     *
     * @throws \InvalidArgumentException If the value is outside of -90 to 90, NaN or infinite.
     */
    public function pitch(?float $pitch) : self{
        $this->pitch = $pitch === null ? null : CameraValueGuard::pitch($pitch, "Camera preset pitch");
        return $this;
    }

    /**
     * Yaw (horizontal rotation) of the camera.
     *
     * @param ?float $yaw The yaw in degrees. Null inherits it from the parent.
     *
     * @return self This builder.
     *
     * @throws \InvalidArgumentException If the value is NaN or infinite.
     */
    public function yaw(?float $yaw) : self{
        $this->yaw = $yaw === null ? null : CameraValueGuard::finite($yaw, "Camera preset yaw");
        return $this;
    }

    /**
     * Rotation speed of the camera.
     *
     * @param ?float $rotationSpeed The speed, 0 or more. Null inherits it from the parent.
     *
     * @return self This builder.
     *
     * @throws \InvalidArgumentException If the value is negative, NaN or infinite.
     */
    public function rotationSpeed(?float $rotationSpeed) : self{
        $this->rotationSpeed = $rotationSpeed === null
            ? null
            : CameraValueGuard::nonNegative($rotationSpeed, "Camera preset rotation speed");
        return $this;
    }

    /**
     * Whether the camera snaps to the target entity.
     *
     * @param ?bool $snapToTarget True to snap the camera to the target entity. Null inherits it from the parent.
     *
     * @return self This builder.
     */
    public function snapToTarget(?bool $snapToTarget) : self{
        $this->snapToTarget = $snapToTarget;
        return $this;
    }

    /**
     * Horizontal rotation limit as (min, max).
     *
     * @param ?Vector2 $horizontalRotationLimit The (min, max) limit in degrees. Null inherits it from the parent.
     *
     * @return self This builder.
     *
     * @throws \InvalidArgumentException If a component is NaN or infinite.
     */
    public function horizontalRotationLimit(?Vector2 $horizontalRotationLimit) : self{
        if($horizontalRotationLimit !== null){
            self::guardVector($horizontalRotationLimit, "Camera preset horizontal rotation limit");
        }
        $this->horizontalRotationLimit = $horizontalRotationLimit;
        return $this;
    }

    /**
     * Vertical rotation limit as (min, max).
     *
     * @param ?Vector2 $verticalRotationLimit The (min, max) limit in degrees. Null inherits it from the parent.
     *
     * @return self This builder.
     *
     * @throws \InvalidArgumentException If a component is NaN or infinite.
     */
    public function verticalRotationLimit(?Vector2 $verticalRotationLimit) : self{
        if($verticalRotationLimit !== null){
            self::guardVector($verticalRotationLimit, "Camera preset vertical rotation limit");
        }
        $this->verticalRotationLimit = $verticalRotationLimit;
        return $this;
    }

    /**
     * Whether the camera keeps targeting the entity.
     *
     * @param ?bool $continueTargeting True to keep targeting the entity. Null inherits it from the parent.
     *
     * @return self This builder.
     */
    public function continueTargeting(?bool $continueTargeting) : self{
        $this->continueTargeting = $continueTargeting;
        return $this;
    }

    /**
     * Radius for checking block collisions (listeners).
     *
     * @param ?float $blockListeningRadius The radius in blocks, 0 or more. Null inherits it from the parent.
     *
     * @return self This builder.
     *
     * @throws \InvalidArgumentException If the value is negative, NaN or infinite.
     */
    public function blockListeningRadius(?float $blockListeningRadius) : self{
        $this->blockListeningRadius = $blockListeningRadius === null
            ? null
            : CameraValueGuard::nonNegative($blockListeningRadius, "Camera preset block listening radius");
        return $this;
    }

    /**
     * View offset from the center of the screen.
     *
     * @param ?Vector2 $viewOffset The offset as (x, y). Null inherits it from the parent.
     *
     * @return self This builder.
     *
     * @throws \InvalidArgumentException If a component is NaN or infinite.
     */
    public function viewOffset(?Vector2 $viewOffset) : self{
        if($viewOffset !== null){
            self::guardVector($viewOffset, "Camera preset view offset");
        }
        $this->viewOffset = $viewOffset;
        return $this;
    }

    /**
     * Offset from the entity's position.
     *
     * @param ?Vector3 $entityOffset The offset in blocks. Null inherits it from the parent.
     *
     * @return self This builder.
     *
     * @throws \InvalidArgumentException If a component is NaN or infinite.
     */
    public function entityOffset(?Vector3 $entityOffset) : self{
        if($entityOffset !== null){
            self::guardVector($entityOffset, "Camera preset entity offset");
        }
        $this->entityOffset = $entityOffset;
        return $this;
    }

    /**
     * Camera radius (distance from the pivot).
     *
     * @param ?float $radius The radius in blocks, 0 or more. Null inherits it from the parent.
     *
     * @return self This builder.
     *
     * @throws \InvalidArgumentException If the value is negative, NaN or infinite.
     */
    public function radius(?float $radius) : self{
        $this->radius = $radius === null ? null : CameraValueGuard::nonNegative($radius, "Camera preset radius");
        return $this;
    }

    /**
     * Minimum yaw limit.
     *
     * @param ?float $yawLimitMin The minimum yaw in degrees. Null inherits it from the parent.
     *
     * @return self This builder.
     *
     * @throws \InvalidArgumentException If the value is NaN or infinite.
     */
    public function yawLimitMin(?float $yawLimitMin) : self{
        $this->yawLimitMin = $yawLimitMin === null
            ? null
            : CameraValueGuard::finite($yawLimitMin, "Camera preset yaw limit minimum");
        return $this;
    }

    /**
     * Maximum yaw limit.
     *
     * @param ?float $yawLimitMax The maximum yaw in degrees. Null inherits it from the parent.
     *
     * @return self This builder.
     *
     * @throws \InvalidArgumentException If the value is NaN or infinite.
     */
    public function yawLimitMax(?float $yawLimitMax) : self{
        $this->yawLimitMax = $yawLimitMax === null
            ? null
            : CameraValueGuard::finite($yawLimitMax, "Camera preset yaw limit maximum");
        return $this;
    }

    /**
     * Where sounds are heard from. Not set by default (null), so the preset inherits the value of its parent.
     *
     * @param ?AudioListener $audioListener Where sounds are heard from, the camera or the player. Null inherits it from
     *                                      the parent.
     *
     * @return self This builder.
     */
    public function audioListener(?AudioListener $audioListener) : self{
        $this->audioListener = $audioListener;
        return $this;
    }

    /**
     * Whether player effects are rendered.
     *
     * @param ?bool $playerEffects True to render player effects. Null inherits it from the parent.
     *
     * @return self This builder.
     */
    public function playerEffects(?bool $playerEffects) : self{
        $this->playerEffects = $playerEffects;
        return $this;
    }

    /**
     * Aim assist settings of the preset.
     *
     * @param ?PresetAimAssist $aimAssist The aim assist settings. Null inherits it from the parent.
     *
     * @return self This builder.
     */
    public function aimAssist(?PresetAimAssist $aimAssist) : self{
        $this->aimAssist = $aimAssist;
        return $this;
    }

    /**
     * Control scheme (input controls) of the preset.
     *
     * @param ?ControlScheme $controlScheme The control scheme. Null inherits it from the parent.
     *
     * @return self This builder.
     */
    public function controlScheme(?ControlScheme $controlScheme) : self{
        $this->controlScheme = $controlScheme;
        return $this;
    }

    /**
     * Whether the starting rotation is inherited from the previous camera (Bedrock 1.26.60+).
     *
     * @param bool $applyInheritedStartingRotation True to take the starting rotation over from the previous camera.
     *
     * @return self This builder.
     */
    public function applyInheritedStartingRotation(bool $applyInheritedStartingRotation) : self{
        $this->applyInheritedStartingRotation = $applyInheritedStartingRotation;
        return $this;
    }

    /**
     * Starting rotation as (pitch, yaw) (Bedrock 1.26.60+); null to not set it.
     *
     * @param ?Vector2 $startingRotation The rotation as (pitch, yaw) in degrees. Null inherits it from the parent.
     *
     * @return self This builder.
     *
     * @throws \InvalidArgumentException If a component is NaN or infinite, or the pitch is outside of -90 to 90.
     */
    public function startingRotation(?Vector2 $startingRotation) : self{
        if($startingRotation !== null){
            self::guardVector($startingRotation, "Camera preset starting rotation");
            CameraValueGuard::pitch($startingRotation->x, "Camera preset starting rotation pitch");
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
     * Builds the definition without registering it.
     *
     * Pass the result to {@see CameraPresetRegistry::register()} to make the preset usable by the cameras. The
     * registry checks that the parent is registered.
     *
     * @return CameraPresetDefinition The immutable definition, ready for {@see CameraPresetRegistry::register()}.
     * @throws \InvalidArgumentException If the parent is the preset itself, or a value of the starting rotation is
     *                                   out of range.
     */
    public function build() : CameraPresetDefinition{
        return new CameraPresetDefinition(
            $this->name,
            $this->parent,
            $this->x,
            $this->y,
            $this->z,
            $this->pitch,
            $this->yaw,
            $this->rotationSpeed,
            $this->snapToTarget,
            $this->horizontalRotationLimit,
            $this->verticalRotationLimit,
            $this->continueTargeting,
            $this->blockListeningRadius,
            $this->viewOffset,
            $this->entityOffset,
            $this->radius,
            $this->yawLimitMin,
            $this->yawLimitMax,
            $this->audioListener,
            $this->playerEffects,
            $this->aimAssist,
            $this->controlScheme,
            $this->applyInheritedStartingRotation,
            $this->startingRotation
        );
    }
}
