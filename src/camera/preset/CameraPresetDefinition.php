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
 * The definition of a camera preset: an immutable value object that is registered in {@see CameraPresetRegistry}.
 *
 * Use {@see CameraPresetBuilder} to create one. Values that are null are not sent, so the preset inherits them from
 * its parent. The name and the parent name are normalized to lowercase.
 *
 * The constructor checks the same rules as the builder (finite numbers, non-negative speeds and radii, a pitch from
 * -90 to 90), so a definition is valid however it was created.
 */
final readonly class CameraPresetDefinition{

    private string $name;
    private string $parent;

    /**
     * Use {@see CameraPresetBuilder}, which reports a wrong value at the call that passes it.
     *
     * @param string $name The name of the preset, e.g. "myplugin:topdown" (case-insensitive).
     * @param string $parent The name of the parent preset to inherit from, or an empty string for none.
     * @param ?float $x X position of the camera, relative to the target.
     * @param ?float $y Y position of the camera, relative to the target.
     * @param ?float $z Z position of the camera, relative to the target.
     * @param ?float $pitch Vertical rotation of the camera.
     * @param ?float $yaw Horizontal rotation of the camera.
     * @param ?float $rotationSpeed Rotation speed of the camera.
     * @param ?bool $snapToTarget Whether the camera snaps to the target entity.
     * @param ?Vector2 $horizontalRotationLimit (min, max) horizontal rotation limit.
     * @param ?Vector2 $verticalRotationLimit (min, max) vertical rotation limit.
     * @param ?bool $continueTargeting Whether the camera keeps targeting the entity.
     * @param ?float $blockListeningRadius Radius for checking block collisions.
     * @param ?Vector2 $viewOffset Offset from the center of the screen.
     * @param ?Vector3 $entityOffset Offset from the position of the entity.
     * @param ?float $radius Distance of the camera from its pivot.
     * @param ?float $yawLimitMin Minimum yaw.
     * @param ?float $yawLimitMax Maximum yaw.
     * @param ?AudioListener $audioListener Where sounds are heard from.
     * @param ?bool $playerEffects Whether player effects are rendered.
     * @param ?PresetAimAssist $aimAssist Aim assist settings.
     * @param ?ControlScheme $controlScheme Control scheme.
     * @param bool $applyInheritedStartingRotation Whether the starting rotation is inherited from the previous camera
     *                                             (Bedrock 1.26.60+).
     * @param ?Vector2 $startingRotation Starting rotation as (pitch, yaw) (Bedrock 1.26.60+).
     *
     * @throws \InvalidArgumentException If the name is empty, the parent is the preset itself, a number is NaN or
     *                                   infinite, the pitch (also the one of the starting rotation) is outside of -90
     *                                   to 90, or the rotation speed, the radius or the block listening radius is
     *                                   negative.
     *
     * @internal Create definitions with {@see CameraPresetBuilder}.
     */
    public function __construct(
        string $name,
        string $parent = "",
        private ?float $x = null,
        private ?float $y = null,
        private ?float $z = null,
        private ?float $pitch = null,
        private ?float $yaw = null,
        private ?float $rotationSpeed = null,
        private ?bool $snapToTarget = null,
        private ?Vector2 $horizontalRotationLimit = null,
        private ?Vector2 $verticalRotationLimit = null,
        private ?bool $continueTargeting = null,
        private ?float $blockListeningRadius = null,
        private ?Vector2 $viewOffset = null,
        private ?Vector3 $entityOffset = null,
        private ?float $radius = null,
        private ?float $yawLimitMin = null,
        private ?float $yawLimitMax = null,
        private ?AudioListener $audioListener = null,
        private ?bool $playerEffects = null,
        private ?PresetAimAssist $aimAssist = null,
        private ?ControlScheme $controlScheme = null,
        private bool $applyInheritedStartingRotation = false,
        private ?Vector2 $startingRotation = null
    ){
        $this->name = RegistryNames::require($name, "camera preset");
        $this->parent = RegistryNames::normalize($parent);
        if($this->parent === $this->name){
            throw new \InvalidArgumentException("The camera preset \"{$this->name}\" cannot be its own parent");
        }

        foreach(["x" => $x, "y" => $y, "z" => $z, "yaw" => $yaw, "yaw limit minimum" => $yawLimitMin,
            "yaw limit maximum" => $yawLimitMax] as $label => $value){
            if($value !== null){
                CameraValueGuard::finite($value, "Camera preset $label");
            }
        }
        if($pitch !== null){
            CameraValueGuard::pitch($pitch, "Camera preset pitch");
        }
        foreach(["rotation speed" => $rotationSpeed, "block listening radius" => $blockListeningRadius,
            "radius" => $radius] as $label => $value){
            if($value !== null){
                CameraValueGuard::nonNegative($value, "Camera preset $label");
            }
        }
        if($startingRotation !== null){
            CameraValueGuard::pitch($startingRotation->x, "Camera preset starting rotation pitch");
        }
        foreach(["horizontal rotation limit" => $horizontalRotationLimit,
            "vertical rotation limit" => $verticalRotationLimit, "view offset" => $viewOffset,
            "entity offset" => $entityOffset, "starting rotation" => $startingRotation] as $label => $vector){
            if($vector !== null){
                CameraValueGuard::finiteVector($vector, "Camera preset $label");
            }
        }
    }

    /**
     * Returns the normalized (lowercase) name of the preset.
     */
    public function getName() : string{
        return $this->name;
    }

    /**
     * The name of the parent preset to inherit from, or an empty string for none.
     */
    public function getParent() : string{
        return $this->parent;
    }

    /**
     * X position of the camera, relative to the target.
     *
     * @return ?float The value, or null if it is not set (it is then inherited from the parent preset).
     */
    public function getX() : ?float{
        return $this->x;
    }

    /**
     * Y position of the camera, relative to the target.
     *
     * @return ?float The value, or null if it is not set (it is then inherited from the parent preset).
     */
    public function getY() : ?float{
        return $this->y;
    }

    /**
     * Z position of the camera, relative to the target.
     *
     * @return ?float The value, or null if it is not set (it is then inherited from the parent preset).
     */
    public function getZ() : ?float{
        return $this->z;
    }

    /**
     * Vertical rotation of the camera.
     *
     * @return ?float The value, or null if it is not set (it is then inherited from the parent preset).
     */
    public function getPitch() : ?float{
        return $this->pitch;
    }

    /**
     * Horizontal rotation of the camera.
     *
     * @return ?float The value, or null if it is not set (it is then inherited from the parent preset).
     */
    public function getYaw() : ?float{
        return $this->yaw;
    }

    /**
     * Rotation speed of the camera.
     *
     * @return ?float The value, or null if it is not set (it is then inherited from the parent preset).
     */
    public function getRotationSpeed() : ?float{
        return $this->rotationSpeed;
    }

    /**
     * Whether the camera snaps to the target entity.
     *
     * @return ?bool The value, or null if it is not set (it is then inherited from the parent preset).
     */
    public function getSnapToTarget() : ?bool{
        return $this->snapToTarget;
    }

    /**
     * (min, max) horizontal rotation limit.
     *
     * @return ?Vector2 The value, or null if it is not set (it is then inherited from the parent preset).
     */
    public function getHorizontalRotationLimit() : ?Vector2{
        return $this->horizontalRotationLimit;
    }

    /**
     * (min, max) vertical rotation limit.
     *
     * @return ?Vector2 The value, or null if it is not set (it is then inherited from the parent preset).
     */
    public function getVerticalRotationLimit() : ?Vector2{
        return $this->verticalRotationLimit;
    }

    /**
     * Whether the camera keeps targeting the entity.
     *
     * @return ?bool The value, or null if it is not set (it is then inherited from the parent preset).
     */
    public function getContinueTargeting() : ?bool{
        return $this->continueTargeting;
    }

    /**
     * Radius for checking block collisions.
     *
     * @return ?float The value, or null if it is not set (it is then inherited from the parent preset).
     */
    public function getBlockListeningRadius() : ?float{
        return $this->blockListeningRadius;
    }

    /**
     * Offset from the center of the screen.
     *
     * @return ?Vector2 The value, or null if it is not set (it is then inherited from the parent preset).
     */
    public function getViewOffset() : ?Vector2{
        return $this->viewOffset;
    }

    /**
     * Offset from the position of the entity.
     *
     * @return ?Vector3 The value, or null if it is not set (it is then inherited from the parent preset).
     */
    public function getEntityOffset() : ?Vector3{
        return $this->entityOffset;
    }

    /**
     * Distance of the camera from its pivot.
     *
     * @return ?float The value, or null if it is not set (it is then inherited from the parent preset).
     */
    public function getRadius() : ?float{
        return $this->radius;
    }

    /**
     * Minimum yaw.
     *
     * @return ?float The value, or null if it is not set (it is then inherited from the parent preset).
     */
    public function getYawLimitMin() : ?float{
        return $this->yawLimitMin;
    }

    /**
     * Maximum yaw.
     *
     * @return ?float The value, or null if it is not set (it is then inherited from the parent preset).
     */
    public function getYawLimitMax() : ?float{
        return $this->yawLimitMax;
    }

    /**
     * Where sounds are heard from.
     *
     * @return ?AudioListener The value, or null if it is not set (it is then inherited from the parent preset).
     */
    public function getAudioListener() : ?AudioListener{
        return $this->audioListener;
    }

    /**
     * Whether player effects are rendered.
     *
     * @return ?bool The value, or null if it is not set (it is then inherited from the parent preset).
     */
    public function getPlayerEffects() : ?bool{
        return $this->playerEffects;
    }

    /**
     * Aim assist settings.
     *
     * @return ?PresetAimAssist The value, or null if it is not set (it is then inherited from the parent preset).
     */
    public function getAimAssist() : ?PresetAimAssist{
        return $this->aimAssist;
    }

    /**
     * Control scheme.
     *
     * @return ?ControlScheme The value, or null if it is not set (it is then inherited from the parent preset).
     */
    public function getControlScheme() : ?ControlScheme{
        return $this->controlScheme;
    }

    /**
     * Whether the starting rotation is inherited from the previous camera (Bedrock 1.26.60+).
     */
    public function isApplyInheritedStartingRotation() : bool{
        return $this->applyInheritedStartingRotation;
    }

    /**
     * Starting rotation as (pitch, yaw) (Bedrock 1.26.60+).
     *
     * @return ?Vector2 The value, or null if it is not set (it is then inherited from the parent preset).
     */
    public function getStartingRotation() : ?Vector2{
        return $this->startingRotation;
    }
}
