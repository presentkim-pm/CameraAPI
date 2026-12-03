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
use pocketmine\entity\Entity;

/**
 * Attaches the camera to an entity (e.g. POV spectator: see through the eyes of the entity) or detaches it.
 *
 * For the attachment to have a visible effect, the active camera preset must support entity attachment, such as
 * "minecraft:follow_orbit" or "minecraft:fixed_boom".
 */
final readonly class CameraAttach implements CameraCommand{

    private function __construct(private ?int $entityId){}

    /**
     * Creates a command that attaches the camera to an entity.
     *
     * @param Entity|int $entity The entity, or its runtime ID. The ID of an entity is read now.
     *
     * @return self A new command that attaches the camera to the entity.
     */
    public static function entity(Entity|int $entity) : self{
        return new self($entity instanceof Entity ? $entity->getId() : $entity);
    }

    /**
     * Creates a command that detaches the camera from the entity it is attached to.
     *
     * An attachment is only removed by this command: {@see CameraClear} does not detach the camera.
     *
     * @return self A command that detaches the camera from its entity.
     */
    public static function clear() : self{
        return new self(null);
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
            $this->entityId === null ? InstructionPackets::detach() : InstructionPackets::attach($this->entityId)
        );
    }
}
