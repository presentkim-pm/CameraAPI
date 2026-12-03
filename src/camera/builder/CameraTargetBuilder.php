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

namespace kim\present\cameraapi\camera\builder;

use kim\present\cameraapi\session\CameraSession;
use pocketmine\entity\Entity;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\CameraInstructionPacket;
use pocketmine\network\mcpe\protocol\types\camera\CameraTargetInstruction;

/**
 * Builder for constructing 'Camera Target' instructions.
 *
 * This builder allows you to make the camera track:
 * - A specific Entity (by object or ID)
 * - A coordinate offset from the target
 *
 * Example:
 * ```php
 * $session->target()
 *     ->entity($player)
 *     ->offset(new Vector3(0, 1.5, 0)) // Look at head
 *     ->send();
 * ```
 */
final class CameraTargetBuilder{

    private ?Vector3 $offset = null;
    private ?int $entityId = null;

    /**
     * @param CameraSession $session The session whose player receives the instruction. Use
     *                               {@see CameraSession::target()} to create a builder.
     */
    public function __construct(
        private readonly CameraSession $session
    ){}

    /**
     * Sets the offset from the target's center to look at.
     *
     * @param Vector3 $offset
     *
     * @return self
     */
    public function offset(Vector3 $offset) : self{
        $this->offset = $offset;
        return $this;
    }

    /**
     * Sets the target entity to track.
     *
     * Passing null clears the target; {@see self::send()} then sends a
     * "remove target" instruction instead.
     *
     * @param Entity|null $entity Target entity or null to clear.
     *
     * @return self
     */
    public function entity(?Entity $entity) : self{
        $this->entityId = $entity?->getId();
        return $this;
    }

    /**
     * Sets the target entity ID manually.
     *
     * Passing null clears the current target entity ID.
     *
     * @param int|null $id The runtime ID of the entity or null to clear.
     *
     * @return self
     */
    public function entityId(?int $id) : self{
        $this->entityId = $id;
        return $this;
    }

    /**
     * Builds the CameraTargetInstruction object without sending it.
     *
     * This is the instruction that {@see self::send()} puts into the packet. It can be used on its own to build
     * your own {@see CameraInstructionPacket}.
     *
     * @return CameraTargetInstruction|null Null when no target entity is set, which {@see self::send()} sends as a
     *                                      "remove target" instruction.
     */
    public function build() : ?CameraTargetInstruction{
        return $this->entityId === null ? null : new CameraTargetInstruction($this->offset, $this->entityId);
    }

    /**
     * Builds the instruction and sends it to the player of the session.
     *
     * @return CameraSession Returns the session for method chaining.
     */
    public function send() : CameraSession{
        $instruction = $this->build();
        $pk = CameraInstructionPacket::create(
            set: null,
            clear: null,
            fade: null,
            target: $instruction,
            removeTarget: $instruction === null ? true : null,
            fieldOfView: null,
            spline: null,
            attachToEntity: null,
            detachFromEntity: null
        );
        $this->session->sendPacket($pk);

        return $this->session;
    }
}
