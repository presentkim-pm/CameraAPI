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
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\types\camera\CameraProgressOption;
use pocketmine\network\mcpe\protocol\types\camera\CameraRotationOption;
use pocketmine\network\mcpe\protocol\types\camera\CameraSetInstruction;
use pocketmine\network\mcpe\protocol\types\camera\CameraSplineInstruction;

/**
 * Moves the camera along a smooth path.
 *
 * The `minecraft:free` camera preset is sent along with the spline, unless it is the active one already.
 *
 * @deprecated Reported to disconnect the client on Bedrock 1.26.0; not verified with a real client on 1.26.60.
 *             Do not use until further notice.
 */
final readonly class CameraSpline implements CameraCommand{

    /**
     * @param list<Vector3>                              $curve
     * @param list<array{float, float, EaseType}>        $progress [value, time, ease]
     * @param list<array{Vector3, float, EaseType}>      $rotations [rotation, time, ease]
     */
    private function __construct(
        private float $time,
        private EaseType $ease,
        private array $curve,
        private array $progress,
        private array $rotations
    ){}

    /**
     * Creates a spline command that takes 20 seconds, with a linear ease, that starts at the first point and ends at
     * the second. Add more points in between with {@see point()}.
     *
     * A path needs at least 2 points, otherwise the client crashes, so they are required here.
     *
     * @param Vector3 $first  The first point of the path.
     * @param Vector3 $second The second point of the path.
     *
     * @return self A new command that holds the two points.
     * @throws \InvalidArgumentException If a component is NaN or infinite.
     */
    public static function create(Vector3 $first, Vector3 $second) : self{
        return new self(20.0, EaseType::LINEAR, [
            CameraValueGuard::finiteVector($first, "Camera spline point"),
            CameraValueGuard::finiteVector($second, "Camera spline point")
        ], [], []);
    }

    /**
     * Sets how long the whole path takes.
     *
     * @param float $seconds Duration in seconds, greater than 0.
     *
     * @return self A new command; this one is not changed.
     * @throws \InvalidArgumentException If the value is NaN, infinite, zero or negative.
     */
    public function time(float $seconds) : self{
        return new self(
            CameraValueGuard::positive($seconds, "Camera spline duration"),
            $this->ease,
            $this->curve,
            $this->progress,
            $this->rotations
        );
    }

    /**
     * Sets the ease of the whole path.
     *
     * @param EaseType $type The ease that is used between all points.
     *
     * @return self A new command; this one is not changed.
     */
    public function ease(EaseType $type) : self{
        return new self($this->time, $type, $this->curve, $this->progress, $this->rotations);
    }

    /**
     * Adds a point to the end of the path.
     *
     * @param Vector3 $point The point to add, in world coordinates.
     *
     * @return self A new command; this one is not changed.
     * @throws \InvalidArgumentException If a component is NaN or infinite.
     */
    public function point(Vector3 $point) : self{
        return new self(
            $this->time,
            $this->ease,
            [...$this->curve, CameraValueGuard::finiteVector($point, "Camera spline point")],
            $this->progress,
            $this->rotations
        );
    }

    /**
     * Adds a rotation key frame.
     *
     * @param Vector3  $rotation The rotation.
     * @param float    $time     Time of the key frame in seconds (0 or more).
     * @param EaseType $ease     Ease towards the key frame.
     *
     * @return self A new command; this one is not changed.
     * @throws \InvalidArgumentException If the time is negative, or a value is NaN or infinite.
     */
    public function rotation(Vector3 $rotation, float $time, EaseType $ease = EaseType::LINEAR) : self{
        CameraValueGuard::nonNegative($time, "Rotation key frame time");
        CameraValueGuard::finiteVector($rotation, "Rotation key frame values");
        return new self($this->time, $this->ease, $this->curve, $this->progress, [
            ...$this->rotations,
            [$rotation, $time, $ease]
        ]);
    }

    /**
     * Adds a progress key frame.
     *
     * @param float    $value Progress along the path, 0 to 1.
     * @param float    $time  Time of the key frame in seconds (0 or more).
     * @param EaseType $ease  Ease towards the key frame.
     *
     * @return self A new command; this one is not changed.
     * @throws \InvalidArgumentException If a value is outside of its range.
     */
    public function progress(float $value, float $time, EaseType $ease) : self{
        CameraValueGuard::range($value, 0.0, 1.0, "Progress key frame value");
        CameraValueGuard::nonNegative($time, "Progress key frame time");
        return new self($this->time, $this->ease, $this->curve, [
            ...$this->progress,
            [$value, $time, $ease]
        ], $this->rotations);
    }

    /**
     * Returns the registry entries this command needs: the `minecraft:free` camera preset that a spline is sent with.
     *
     * @return list<RegistryReference> One reference to the `minecraft:free` camera preset.
     */
    public function getRequirements() : array{
        return [RegistryReference::cameraPreset(CameraPresetRegistry::PRESET_FREE)];
    }

    /**
     * @throws \InvalidArgumentException If the `minecraft:free` camera preset is not registered.
     *
     * @internal Use {@see CameraSession::apply()}.
     */
    public function applyTo(CameraSession $session) : void{
        $set = null;
        if($session->getCameraPreset() !== CameraPresetRegistry::PRESET_FREE){
            $set = new CameraSetInstruction(
                CameraPresetRegistry::getNetworkId(CameraPresetRegistry::PRESET_FREE)
                    ?? throw RegistryReference::cameraPreset(CameraPresetRegistry::PRESET_FREE)
                        ->createUnknownException(),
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

        $session->internals()->sendPacket(InstructionPackets::spline(new CameraSplineInstruction(
            $this->time,
            ProtocolConverter::toEase($this->ease),
            $this->curve,
            array_map(
                static fn(array $frame) : CameraProgressOption => new CameraProgressOption(
                    $frame[0],
                    $frame[1],
                    ProtocolConverter::toEase($frame[2])
                ),
                $this->progress
            ),
            array_map(
                static fn(array $frame) : CameraRotationOption => new CameraRotationOption(
                    $frame[0],
                    $frame[1],
                    ProtocolConverter::toEase($frame[2])
                ),
                $this->rotations
            ),
            "",
            false
        ), $set));
    }
}
