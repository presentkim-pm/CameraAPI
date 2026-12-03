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
use kim\present\cameraapi\type\ControlScheme;
use kim\present\cameraapi\type\ProtocolConverter;
use pocketmine\network\mcpe\protocol\ClientboundControlSchemeSetPacket;

/**
 * Sets how the client maps movement input to the player and the camera.
 *
 * The camera relative and player relative schemes only have a visible effect with a matching camera preset, see
 * {@see ControlScheme}.
 */
final readonly class CameraControlScheme implements CameraCommand{

    private function __construct(private ControlScheme $scheme){}

    /**
     * Creates a command that sets a control scheme.
     *
     * @param ControlScheme $scheme The control scheme that the client switches to.
     *
     * @return self A new command that sets the control scheme.
     */
    public static function of(ControlScheme $scheme) : self{
        return new self($scheme);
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
        $session->internals()->sendPacket(
            ClientboundControlSchemeSetPacket::create(ProtocolConverter::toControlScheme($this->scheme))
        );
    }
}
