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
use pocketmine\entity\Entity;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\types\camera\CameraTargetInstruction;

/**
 * Makes the camera track an entity, or stops tracking.
 *
 * An offset only makes sense together with an entity, so it is only available on {@see CameraTarget::entity()}.
 */
final readonly class CameraTarget implements CameraCommand{

    private function __construct(
        private ?int $entityId,
        private ?Vector3 $offset
    ){}

    /**
     * Creates a command that makes the camera track an entity.
     *
     * @param Entity|int $entity The entity, or its runtime ID. The ID of an entity is read now.
     *
     * @return self A new command that tracks the entity.
     */
    public static function entity(Entity|int $entity) : self{
        return new self($entity instanceof Entity ? $entity->getId() : $entity, null);
    }

    /**
     * Creates a command that removes the current target.
     *
     * @return self A command that clears the target.
     */
    public static function clear() : self{
        return new self(null, null);
    }

    /**
     * Sets an offset from the position of the entity.
     *
     * @param Vector3 $offset The offset from the position of the entity, in blocks.
     *
     * @return self A new command; this one is not changed.
     * @throws \LogicException            If the command removes the target.
     * @throws \InvalidArgumentException If a component is NaN or infinite.
     */
    public function offset(Vector3 $offset) : self{
        if($this->entityId === null){
            throw new \LogicException("A target offset needs an entity, use CameraTarget::entity()");
        }
        return new self($this->entityId, CameraValueGuard::finiteVector($offset, "Camera target offset"));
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
            $this->entityId === null
                ? InstructionPackets::removeTarget()
                : InstructionPackets::target(new CameraTargetInstruction($this->offset, $this->entityId))
        );
    }
}
