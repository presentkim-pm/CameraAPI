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

/**
 * An instruction for the camera, HUD or controls of a player.
 *
 * A command is an immutable value object that is independent of any session: create it once and apply it to as many
 * sessions and timelines as you like with {@see CameraSession::apply()}. Invalid values are rejected when the command
 * is created; names of registry entries (presets, categories) are only looked up when the command is applied.
 */
interface CameraCommand{

    /**
     * Returns the registry entries this command needs, so that they can be checked ahead of time (a timeline checks
     * them when it starts playing).
     *
     * @return list<RegistryReference>
     */
    public function getRequirements() : array;

    /**
     * Applies the command to a session: sends the packets and records the client state.
     *
     * Does nothing if the player of the session is offline.
     *
     * @param CameraSession $session
     *
     * @throws \InvalidArgumentException If a registry entry the command refers to is not registered.
     *
     * @internal Use {@see CameraSession::apply()}.
     */
    public function applyTo(CameraSession $session) : void;
}
