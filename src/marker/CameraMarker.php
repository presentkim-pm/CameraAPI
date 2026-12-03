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

namespace kim\present\cameraapi\marker;

use kim\present\cameraapi\camera\preset\CameraPresetRegistry;
use kim\present\cameraapi\command\CameraSet;
use kim\present\cameraapi\type\EaseType;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataProperties;
use pocketmine\player\Player;

/**
 * Lightweight wrapper around the internal marker entity.
 *
 * This class exposes a small, convenient API for map creators to control
 * camera markers without dealing with low-level entity logic. Use {@see Camera::spawnMarker()}
 * to create a marker, then chain {@see self::setOnAttack()}, {@see self::setOnClick()},
 * and {@see self::toCommand()} as needed.
 */
final readonly class CameraMarker{

    /**
     * @param CameraMarkerEntity $entity The backing entity (fake player) used for this marker.
     *
     * @internal Use {@see \kim\present\cameraapi\Camera::spawnMarker()}.
     */
    public function __construct(
        private CameraMarkerEntity $entity
    ){}

    /**
     * Whether the marker is still in the world.
     *
     * A marker stops being alive after {@see self::remove()}, {@see CameraMarkerRegistry::closeAll()}, or when its
     * entity is closed by something else (for example its world being unloaded). The other methods of this class
     * throw a LogicException for a marker that is not alive.
     *
     * @return bool
     */
    public function isAlive() : bool{
        return !$this->entity->isClosed() && !$this->entity->isFlaggedForDespawn();
    }

    /**
     * @throws \LogicException If the marker is not alive.
     */
    private function assertAlive() : void{
        if(!$this->isAlive()){
            throw new \LogicException(
                "This camera marker has been removed or its entity was closed. " .
                "Check CameraMarker::isAlive() before using a marker that may be gone, or spawn a new one"
            );
        }
    }

    /**
     * Returns the underlying marker entity.
     *
     * @return CameraMarkerEntity
     *
     * @internal The entity class is not part of the API. Everything a plugin needs is on {@see CameraMarker}.
     */
    public function getEntity() : CameraMarkerEntity{
        return $this->entity;
    }

    /**
     * Teleports the marker to the specified position in its current world.
     *
     * @param Vector3 $pos Target coordinates (same world as the marker).
     *
     * @return self For chaining.
     *
     * @throws \LogicException If the marker is not alive (see {@see self::isAlive()}).
     */
    public function setPosition(Vector3 $pos) : self{
        $this->assertAlive();
        $this->entity->teleport($pos);
        return $this;
    }

    /**
     * Sets the name tag text shown above the marker.
     *
     * @param string $name Display name (e.g. "Camera #1").
     *
     * @return self For chaining.
     *
     * @throws \LogicException If the marker is not alive (see {@see self::isAlive()}).
     */
    public function setNameTag(string $name) : self{
        $this->assertAlive();
        $this->entity->setNameTag($name);
        return $this;
    }

    /**
     * Sets the interact button label shown when the player looks at the marker (e.g. "Test").
     *
     * @param string $buttonText Text shown on the interact hint.
     *
     * @return self For chaining.
     *
     * @throws \LogicException If the marker is not alive (see {@see self::isAlive()}).
     */
    public function setInteractButton(string $buttonText) : self{
        $this->assertAlive();
        $this->entity->getNetworkProperties()->setString(EntityMetadataProperties::INTERACTIVE_TAG, $buttonText);
        return $this;
    }

    /**
     * Rotates the marker so that it visually looks at a target point.
     *
     * @param Vector3 $target World position to look at.
     *
     * @return self For chaining.
     *
     * @throws \LogicException If the marker is not alive (see {@see self::isAlive()}).
     */
    public function lookAt(Vector3 $target) : self{
        $this->assertAlive();
        $this->entity->lookAt($target);
        return $this;
    }

    /**
     * Sets a callback invoked when a player attacks (left-clicks) the marker.
     *
     * @param null|\Closure(CameraMarker, Player): void $onAttack Callback (marker, player); null to clear.
     *
     * @return self For chaining.
     *
     * @throws \LogicException If the marker is not alive (see {@see self::isAlive()}).
     */
    public function setOnAttack(?\Closure $onAttack) : self{
        $this->assertAlive();
        $this->entity->setOnAttack($onAttack === null ? null : fn($_, Player $player) => $onAttack($this, $player));
        return $this;
    }

    /**
     * Sets a callback invoked when a player interacts (right-clicks) the marker.
     *
     * @param null|\Closure(CameraMarker, Player): void $onClick Callback (marker, player); null to clear.
     *
     * @return self For chaining.
     *
     * @throws \LogicException If the marker is not alive (see {@see self::isAlive()}).
     */
    public function setOnClick(?\Closure $onClick) : self{
        $this->assertAlive();
        $this->entity->setOnClick($onClick === null ? null : fn($_, Player $player) => $onClick($this, $player));
        return $this;
    }

    /**
     * Restricts which players can see the marker (e.g. only the administrators editing a cutscene).
     *
     * @param Player[]|null $players The players that may see the marker; null to show it to everyone again.
     *
     * @return self For chaining.
     *
     * @throws \LogicException If the marker is not alive (see {@see self::isAlive()}).
     */
    public function setViewers(?array $players) : self{
        $this->assertAlive();
        $this->entity->setViewers($players);
        return $this;
    }

    /**
     * Returns a command that puts the camera at this marker's pose.
     *
     * The camera is positioned at the marker's eye level (its location plus the eye height of the entity, which is
     * also the height {@see CameraMarkerEntity::lookAt()} aims from), using its current yaw / pitch and the vanilla
     * FREE preset. Optionally adds an ease (transition) so the camera moves smoothly to this pose.
     *
     * The pose is read when this method is called, the returned command does not follow the marker. Apply it with
     * {@see \kim\present\cameraapi\session\CameraSession::apply()} or add it to a timeline with
     * {@see \kim\present\cameraapi\timeline\CameraTimeline::step()}.
     *
     * @param EaseType|null $easeType     Easing type (e.g. {@see EaseType::LINEAR}); null to skip ease.
     * @param float|null    $easeDuration Duration of the transition in seconds; used only when $easeType is not null.
     *
     * @return CameraSet The command.
     *
     * @throws \LogicException If the marker is not alive (see {@see self::isAlive()}).
     */
    public function toCommand(?EaseType $easeType = null, ?float $easeDuration = null) : CameraSet{
        $this->assertAlive();

        $location = $this->entity->getLocation();

        $command = CameraSet::preset(CameraPresetRegistry::PRESET_FREE)
            ->position($this->entity->getEyePos())
            ->rotation($location->pitch, $location->yaw);

        if($easeType !== null && $easeDuration !== null && $easeDuration > 0.0){
            $command = $command->ease($easeType, $easeDuration);
        }

        return $command;
    }

    /**
     * Despawns the marker from the world and frees references.
     *
     * Does nothing if the marker is already gone.
     */
    public function remove() : void{
        if(!$this->isAlive()){
            return;
        }
        $this->entity->flagForDespawn();
    }
}

