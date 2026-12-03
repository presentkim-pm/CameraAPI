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
 * Clears the camera preset and the target ({@see CameraSet}, {@see CameraSpline} and {@see CameraTarget}) and returns
 * the camera to the default view. The FOV, the attachment to an entity, fog and the HUD are not touched.
 *
 * Like the vanilla `/camera clear`, it leaves the field of view (use {@see CameraFov::clear()}) and the attachment to
 * an entity (use {@see CameraAttach::clear()}) as they are. The session keeps tracking both, so
 * {@see CameraSession::reapply()} and {@see CameraSession::reset()} still restore or take them back. Fog and the HUD
 * have their own commands ({@see CameraFog::clear()}, {@see CameraHud::clear()}).
 */
final readonly class CameraClear implements CameraCommand{

    private function __construct(){}

    /**
     * Creates the command.
     *
     * @return self A command that clears the camera.
     */
    public static function create() : self{
        return new self();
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
        $session->internals()->sendPacket(InstructionPackets::clear());
    }
}
