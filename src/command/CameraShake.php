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
use kim\present\cameraapi\type\ProtocolConverter;
use kim\present\cameraapi\type\ShakeType;
use kim\present\cameraapi\utils\CameraValueGuard;
use pocketmine\network\mcpe\protocol\CameraShakePacket;

/**
 * Starts or stops a camera shake.
 */
final readonly class CameraShake implements CameraCommand{

    /** The largest intensity: the official `/camerashake` command accepts 0 to 4. */
    public const MAX_INTENSITY = 4.0;

    private function __construct(
        private float $intensity,
        private float $duration,
        private ShakeType $type,
        private bool $stop
    ){}

    /**
     * Creates a command that starts a shake.
     *
     * @param float     $intensity Intensity of the shake from 0 to {@see self::MAX_INTENSITY} (the range of the
     *                              official `/camerashake` command, whose default is 0.5).
     * @param float     $duration  Duration in seconds, finite and 0 or more.
     * @param ShakeType $type      Which kind of shake.
     *
     * @return self A new command that starts the shake.
     * @throws \InvalidArgumentException If the intensity is outside of 0 to 4, or the duration is negative, NaN or
     *                                   infinite.
     */
    public static function start(
        float $intensity = 0.5,
        float $duration = 1.0,
        ShakeType $type = ShakeType::POSITIONAL
    ) : self{
        return new self(
            CameraValueGuard::range($intensity, 0.0, self::MAX_INTENSITY, "Camera shake intensity"),
            CameraValueGuard::nonNegative($duration, "Camera shake duration"),
            $type,
            false
        );
    }

    /**
     * Creates a command that stops the active shake of a type.
     *
     * @param ShakeType $type Which kind of shake to stop.
     *
     * @return self A new command that stops the shake.
     */
    public static function stop(ShakeType $type = ShakeType::POSITIONAL) : self{
        return new self(0.0, 0.0, $type, true);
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
        $session->internals()->sendPacket(CameraShakePacket::create(
            $this->intensity,
            $this->duration,
            ProtocolConverter::toShake($this->type),
            $this->stop ? CameraShakePacket::ACTION_STOP : CameraShakePacket::ACTION_ADD
        ));
    }
}
