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

use kim\present\cameraapi\type\AimAssistTargetMode;
use kim\present\cameraapi\utils\CameraValueGuard;
use kim\present\cameraapi\utils\RegistryNames;
use pocketmine\math\Vector2;

/**
 * The aim assist settings of a camera preset, see {@see CameraPresetBuilder::aimAssist()}.
 *
 * Every value is optional; a value that is not set is inherited from the parent preset.
 */
final readonly class PresetAimAssist{

    private ?string $presetId;

    /**
     * Creates the aim assist settings. A value that is null is not set, so it is inherited from the parent preset.
     *
     * @param string|null           $presetId   Name of an aim assist preset registered in
     *                                          {@see \kim\present\cameraapi\aimassist\AimAssistPresetRegistry}
     *                                          (case-insensitive, stored in lowercase).
     * @param AimAssistTargetMode|null $targetMode How the target is chosen.
     * @param Vector2|null          $viewAngle  Horizontal and vertical view angle in degrees.
     * @param float|null            $distance   Distance in blocks.
     *
     * @throws \InvalidArgumentException If the name is empty, or the view angle or the distance is NaN or infinite.
     */
    public function __construct(
        ?string $presetId = null,
        private ?AimAssistTargetMode $targetMode = null,
        private ?Vector2 $viewAngle = null,
        private ?float $distance = null
    ){
        $this->presetId = $presetId === null ? null : RegistryNames::require($presetId, "aim assist preset");
        if($viewAngle !== null){
            CameraValueGuard::finite($viewAngle->x, "Camera preset aim assist view angle");
            CameraValueGuard::finite($viewAngle->y, "Camera preset aim assist view angle");
        }
        if($distance !== null){
            CameraValueGuard::finite($distance, "Camera preset aim assist distance");
        }
    }

    /**
     * The aim assist preset to use.
     *
     * @return ?string Identifier of the aim assist preset, or null if it is not set.
     */
    public function getPresetId() : ?string{
        return $this->presetId;
    }

    /**
     * How the aim assist chooses its target.
     *
     * @return ?AimAssistTargetMode How the target is chosen, or null if it is not set.
     */
    public function getTargetMode() : ?AimAssistTargetMode{
        return $this->targetMode;
    }

    /**
     * The view angle of the aim assist.
     *
     * @return ?Vector2 The horizontal and vertical view angle in degrees, or null if it is not set.
     */
    public function getViewAngle() : ?Vector2{
        return $this->viewAngle;
    }

    /**
     * The distance of the aim assist.
     *
     * @return ?float The distance in blocks, or null if it is not set.
     */
    public function getDistance() : ?float{
        return $this->distance;
    }
}
