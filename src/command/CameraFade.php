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
use kim\present\cameraapi\utils\CameraValueGuard;
use kim\present\cameraapi\utils\ColorUtils;
use pocketmine\block\utils\DyeColor;
use pocketmine\color\Color;
use pocketmine\network\mcpe\protocol\types\camera\CameraFadeInstruction;
use pocketmine\network\mcpe\protocol\types\camera\CameraFadeInstructionColor;
use pocketmine\network\mcpe\protocol\types\camera\CameraFadeInstructionTime;

/**
 * Fades the screen to a color and back.
 *
 * Every time defaults to 0.5 seconds and the color to black.
 *
 * Example: `$session->apply(CameraFade::create()->in(1.0)->stay(2.0)->out(1.0)->color(DyeColor::WHITE()))`
 */
final readonly class CameraFade implements CameraCommand{

    /** The longest time of a fade phase in seconds. */
    public const MAX_SECONDS = 10.0;

    private function __construct(
        private float $in,
        private float $stay,
        private float $out,
        private Color|DyeColor|null $color
    ){}

    /**
     * Creates a fade with the default times and color.
     *
     * The default is a fade to pure black (0, 0, 0): 0.5 seconds to fade in, 0.5 seconds to stay and 0.5 seconds to
     * fade out. The vanilla `/camera fade` command is said to use 1, 0.5 and 1 seconds (not verified against the
     * client), so pass the times explicitly to match it.
     *
     * @return self A command that starts a fade with default values.
     */
    public static function create() : self{
        return new self(0.5, 0.5, 0.5, null);
    }

    /**
     * Sets the time it takes to fade in.
     *
     * @param float $seconds Time in seconds, 0 to {@see self::MAX_SECONDS}.
     *
     * @return self A new command; this one is not changed.
     * @throws \InvalidArgumentException If the time is NaN or outside of the range.
     */
    public function in(float $seconds) : self{
        return new self(
            CameraValueGuard::range($seconds, 0.0, self::MAX_SECONDS, "Fade-in time"),
            $this->stay,
            $this->out,
            $this->color
        );
    }

    /**
     * Sets the time the screen stays fully faded.
     *
     * @param float $seconds Time in seconds, 0 to {@see self::MAX_SECONDS}.
     *
     * @return self A new command; this one is not changed.
     * @throws \InvalidArgumentException If the time is NaN or outside of the range.
     */
    public function stay(float $seconds) : self{
        return new self(
            $this->in,
            CameraValueGuard::range($seconds, 0.0, self::MAX_SECONDS, "Fade stay time"),
            $this->out,
            $this->color
        );
    }

    /**
     * Sets the time it takes to fade out.
     *
     * @param float $seconds Time in seconds, 0 to {@see self::MAX_SECONDS}.
     *
     * @return self A new command; this one is not changed.
     * @throws \InvalidArgumentException If the time is NaN or outside of the range.
     */
    public function out(float $seconds) : self{
        return new self(
            $this->in,
            $this->stay,
            CameraValueGuard::range($seconds, 0.0, self::MAX_SECONDS, "Fade-out time"),
            $this->color
        );
    }

    /**
     * Sets the fade color.
     *
     * @param Color|DyeColor $color The color of the fade; a {@see DyeColor} stands for its color value.
     *
     * @return self A new command; this one is not changed.
     */
    public function color(Color|DyeColor $color) : self{
        return new self($this->in, $this->stay, $this->out, $color);
    }

    /**
     * Sets the fade color from its channels.
     *
     * @param int $r Red, 0 to 255.
     * @param int $g Green, 0 to 255.
     * @param int $b Blue, 0 to 255.
     *
     * @return self A new command; this one is not changed.
     * @throws \InvalidArgumentException If a channel is outside of 0-255.
     */
    public function rgb(int $r, int $g, int $b) : self{
        return $this->color(new Color(
            CameraValueGuard::colorChannel($r, "Red"),
            CameraValueGuard::colorChannel($g, "Green"),
            CameraValueGuard::colorChannel($b, "Blue")
        ));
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
        $rgb = ColorUtils::normalizeRgb($this->color ?? new Color(0, 0, 0));
        $session->internals()->sendPacket(InstructionPackets::fade(new CameraFadeInstruction(
            new CameraFadeInstructionTime($this->in, $this->stay, $this->out),
            new CameraFadeInstructionColor($rgb[0], $rgb[1], $rgb[2])
        )));
    }
}
