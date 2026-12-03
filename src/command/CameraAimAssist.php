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

use kim\present\cameraapi\aimassist\AimAssistPresetRegistry;
use kim\present\cameraapi\session\CameraSession;
use kim\present\cameraapi\type\AimAssistTargetMode;
use kim\present\cameraapi\type\ProtocolConverter;
use kim\present\cameraapi\utils\RegistryNames;
use pocketmine\math\Vector2;
use pocketmine\network\mcpe\protocol\CameraAimAssistPacket;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistActionType;

/**
 * Activates an aim assist preset, or clears the active one.
 *
 * The state is remembered by the session, sent again by {@see CameraSession::reapply()} and cleared by
 * {@see CameraSession::reset()}.
 *
 * Example: `$session->apply(CameraAimAssist::preset("myplugin:bosses")->distance(8.0))`
 */
final readonly class CameraAimAssist implements CameraCommand{

    /** Smallest view angle in degrees. */
    public const MIN_VIEW_ANGLE = 10.0;
    /** Largest view angle in degrees. */
    public const MAX_VIEW_ANGLE = 90.0;
    /** Smallest distance in blocks. */
    public const MIN_DISTANCE = 1.0;
    /** Largest distance in blocks. */
    public const MAX_DISTANCE = 16.0;

    private function __construct(
        private ?string $preset,
        private Vector2 $viewAngle,
        private float $distance,
        private AimAssistTargetMode $targetMode,
        private bool $debug
    ){}

    /**
     * Creates a command that activates an aim assist preset.
     *
     * @param string $preset Name of a preset in {@see AimAssistPresetRegistry}, e.g.
     *                       {@see AimAssistPresetRegistry::PRESET_DEFAULT}. It is looked up when the command is
     *                       applied.
     *
     * @return self With a view angle of 90 by 90 degrees, a distance of 16 blocks and the target mode ANGLE.
     * @throws \InvalidArgumentException If the name is empty.
     */
    public static function preset(string $preset) : self{
        return new self(
            RegistryNames::require($preset, "aim assist preset"),
            new Vector2(90.0, 90.0),
            16.0,
            AimAssistTargetMode::ANGLE,
            false
        );
    }

    /**
     * Creates a command that clears the active aim assist.
     *
     * @return self A command that clears the aim assist.
     */
    public static function clear() : self{
        return new self(null, new Vector2(90.0, 90.0), 16.0, AimAssistTargetMode::ANGLE, false);
    }

    /**
     * Sets the view angle in which targets are searched.
     *
     * @param float $horizontal Degrees, {@see self::MIN_VIEW_ANGLE} to {@see self::MAX_VIEW_ANGLE}.
     * @param float $vertical   Degrees, {@see self::MIN_VIEW_ANGLE} to {@see self::MAX_VIEW_ANGLE}.
     *
     * @return self A new command; this one is not changed.
     * @throws \InvalidArgumentException If an angle is NaN or outside of the range.
     */
    public function viewAngle(float $horizontal, float $vertical) : self{
        foreach(["horizontal" => $horizontal, "vertical" => $vertical] as $axis => $angle){
            if(!is_finite($angle) || $angle < self::MIN_VIEW_ANGLE || $angle > self::MAX_VIEW_ANGLE){
                throw new \InvalidArgumentException(
                    "Aim assist $axis view angle must be between " . self::MIN_VIEW_ANGLE . " and " .
                    self::MAX_VIEW_ANGLE . ", got $angle"
                );
            }
        }
        return new self(
            $this->preset,
            new Vector2($horizontal, $vertical),
            $this->distance,
            $this->targetMode,
            $this->debug
        );
    }

    /**
     * Sets the distance in which targets are searched.
     *
     * @param float $distance Blocks, {@see self::MIN_DISTANCE} to {@see self::MAX_DISTANCE}.
     *
     * @return self A new command; this one is not changed.
     * @throws \InvalidArgumentException If the distance is NaN or outside of the range.
     */
    public function distance(float $distance) : self{
        if(!is_finite($distance) || $distance < self::MIN_DISTANCE || $distance > self::MAX_DISTANCE){
            throw new \InvalidArgumentException(
                "Aim assist distance must be between " . self::MIN_DISTANCE . " and " . self::MAX_DISTANCE .
                ", got $distance"
            );
        }
        return new self($this->preset, $this->viewAngle, $distance, $this->targetMode, $this->debug);
    }

    /**
     * Sets how the target is chosen.
     *
     * @param AimAssistTargetMode $mode Whether the target is chosen by the angle or by the distance.
     *
     * @return self A new command; this one is not changed.
     */
    public function targetMode(AimAssistTargetMode $mode) : self{
        return new self($this->preset, $this->viewAngle, $this->distance, $mode, $this->debug);
    }

    /**
     * Sets whether the client renders the debug view of the aim assist.
     *
     * @param bool $show True to show the debug overlay of the aim assist.
     *
     * @return self A new command; this one is not changed.
     */
    public function debug(bool $show = true) : self{
        return new self($this->preset, $this->viewAngle, $this->distance, $this->targetMode, $show);
    }

    /**
     * Returns the registry entries this command needs: the aim assist preset of {@see preset()}.
     *
     * @return list<RegistryReference> One reference, or an empty list for a command that clears the aim assist.
     */
    public function getRequirements() : array{
        return $this->preset === null ? [] : [RegistryReference::aimAssistPreset($this->preset)];
    }

    /**
     * @internal Use {@see CameraSession::apply()}.
     */
    public function applyTo(CameraSession $session) : void{
        $name = null;
        if($this->preset !== null){
            // Send the name as registered: the registry stores it in lowercase
            $name = AimAssistPresetRegistry::get($this->preset)?->getName()
                ?? throw RegistryReference::aimAssistPreset($this->preset)->createUnknownException();
        }
        $player = $session->getPlayer();
        if($player === null || !$player->isConnected()){
            return;
        }

        $session->internals()->sendPacket(CameraAimAssistPacket::create(
            $name ?? "",
            $this->viewAngle,
            $this->distance,
            ProtocolConverter::toTargetMode($this->targetMode),
            $name === null ? CameraAimAssistActionType::CLEAR : CameraAimAssistActionType::SET,
            $this->debug
        ));
    }
}
