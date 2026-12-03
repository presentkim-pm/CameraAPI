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

namespace kim\present\cameraapi\session;

use kim\present\cameraapi\utils\ControlSchemePackets;
use pocketmine\network\mcpe\protocol\ClientboundControlSchemeSetPacket;

final class ControlSchemeBuilder{

    /**
     * @param CameraSession $session The session the instructions are sent through.
     */
    public function __construct(
        private readonly CameraSession $session
    ){}

    /**
     * Sends the given control scheme packet and returns the session for chaining.
     */
    public function send(ClientboundControlSchemeSetPacket $packet) : CameraSession{
        return $this->session->sendPacket($packet);
    }

    /**
     * Sends a control scheme by name from {@see ControlSchemePackets} (case-insensitive).
     *
     * @throws \InvalidArgumentException
     */
    public function byName(string $schemeName) : CameraSession{
        $map = ControlSchemePackets::getAll();
        $upper = mb_strtoupper($schemeName);

        if(!isset($map[$upper])){
            throw new \InvalidArgumentException("Unknown control scheme: " . $schemeName);
        }

        return $this->send($map[$upper]);
    }

    /**
     * Move relative to the player and follow the facing, locked to the player.
     */
    public function lockedPlayerRelativeStrafe() : CameraSession{
        return $this->send(ControlSchemePackets::LOCKED_PLAYER_RELATIVE_STRAFE());
    }

    /**
     * Camera-relative movement.
     *
     * Note: This scheme typically requires an orbit/boom-style camera preset to have a visible effect on the client,
     * such as "minecraft:follow_orbit" or "minecraft:fixed_boom".
     */
    public function cameraRelative() : CameraSession{
        return $this->send(ControlSchemePackets::CAMERA_RELATIVE());
    }

    /**
     * Camera-relative movement with strafe.
     *
     * Note: This scheme typically requires an orbit/boom-style camera preset to have a visible effect on the client,
     * such as "minecraft:follow_orbit" or "minecraft:fixed_boom".
     */
    public function cameraRelativeStrafe() : CameraSession{
        return $this->send(ControlSchemePackets::CAMERA_RELATIVE_STRAFE());
    }

    /**
     * Player-relative movement.
     *
     * Note: This scheme typically requires "minecraft:fixed_boom" to have a visible effect on the client.
     */
    public function playerRelative() : CameraSession{
        return $this->send(ControlSchemePackets::PLAYER_RELATIVE());
    }

    /**
     * Player-relative movement with strafe.
     *
     * Note: This scheme typically requires "minecraft:fixed_boom" to have a visible effect on the client.
     */
    public function playerRelativeStrafe() : CameraSession{
        return $this->send(ControlSchemePackets::PLAYER_RELATIVE_STRAFE());
    }
}

