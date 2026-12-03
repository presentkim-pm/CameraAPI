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
use kim\present\cameraapi\timeline\CameraTimeline;

/**
 * An instruction for the camera, HUD or controls of a player.
 *
 * A command is an immutable value object that is independent of any session: create it once and apply it to as many
 * sessions and timelines as you like with {@see CameraSession::apply()}.
 *
 * Errors are reported when they can be found, with two exception types:
 * - {@see \InvalidArgumentException} for a value that is wrong on its own (NaN, out of range, an empty name), thrown
 *   when the command is created. The only error left for the moment a command is applied is a registry entry that is
 *   not registered (a preset or category name), because the registries can change in between.
 * - {@see \LogicException} for a combination or an order that is not allowed (for example `rotationTo()` before a
 *   position, or a rotation together with a facing position in {@see CameraSet}), thrown by the method that makes the
 *   command invalid.
 *
 * Implementing this interface in a plugin is not supported: the interface may gain methods in any release. To
 * calculate a value when a timeline step runs, use {@see DeferredCommand}; to run several commands as one step, pass
 * them to {@see CameraTimeline::step()}.
 *
 * @see DeferredCommand
 * @see CameraTimeline::step()
 */
interface CameraCommand{

    /**
     * Returns the registry entries this command needs, so that they can be checked ahead of time (a timeline checks
     * them when it starts playing).
     *
     * @return list<RegistryReference> One reference per registry entry; empty if the command needs none.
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
