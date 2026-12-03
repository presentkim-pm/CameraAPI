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

use pocketmine\entity\Entity;
use pocketmine\entity\EntitySizeInfo;
use pocketmine\entity\Human;
use pocketmine\entity\NeverSavedWithChunkEntity;
use pocketmine\entity\Skin;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\item\VanillaItems;
use pocketmine\math\Vector3;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\network\mcpe\protocol\AddPlayerPacket;
use pocketmine\network\mcpe\protocol\PlayerListPacket;
use pocketmine\network\mcpe\protocol\types\AbilitiesData;
use pocketmine\network\mcpe\protocol\types\AbilitiesLayer;
use pocketmine\network\mcpe\protocol\types\command\CommandPermissions;
use pocketmine\network\mcpe\protocol\types\DeviceOS;
use pocketmine\network\mcpe\protocol\types\entity\EntityIds;
use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataProperties;
use pocketmine\network\mcpe\protocol\types\entity\PropertySyncData;
use pocketmine\network\mcpe\protocol\types\entity\StringMetadataProperty;
use pocketmine\network\mcpe\protocol\types\GameMode;
use pocketmine\network\mcpe\protocol\types\inventory\ItemStackWrapper;
use pocketmine\network\mcpe\protocol\types\PlayerListEntry;
use pocketmine\network\mcpe\protocol\types\PlayerPermissions;
use pocketmine\player\Player;
use pocketmine\world\ChunkLoader;
use pocketmine\world\format\Chunk;
use pocketmine\world\World;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

/**
 * Small helper entity used as an in-world marker for camera placement.
 *
 * This entity is sent to the client as a fake player (AddPlayerPacket) with a
 * configurable skin, so no custom resource pack is required. It is immobile,
 * does not save with chunks, and is damage-immune. Use {@see CameraMarker} to
 * control it; the plugin must call {@see self::setSkin()} before spawning any marker.
 *
 * @internal Created by {@see \kim\present\cameraapi\Camera::spawnMarker()}; use {@see CameraMarker} instead of
 * calling its methods.
 */
final class CameraMarkerEntity extends Entity implements NeverSavedWithChunkEntity, ChunkLoader{

    /** Height of the eyes above the feet, like a player. The camera of a marker and its lookAt() use it. */
    public const EYE_HEIGHT = 1.62;

    private static ?Skin $skin = null;

    /**
     * Sets the skin used for all camera marker entities (e.g. a transparent or minimal skin).
     * Must be called before spawning any marker (typically in plugin onEnable).
     *
     * @param Skin $skin The skin data to send to the client for marker display.
     */
    public static function setSkin(Skin $skin) : void{
        self::$skin = $skin;
    }

    private UuidInterface $uuid;

    /** The world in which this marker currently holds its chunk loader registration, if any. */
    private ?World $loaderWorld = null;
    private int $loaderChunkX = 0;
    private int $loaderChunkZ = 0;

    /**
     * Players allowed to see this marker, keyed by their UUID; null when everyone can see it.
     *
     * @var array<string, true>|null
     */
    private ?array $viewers = null;

    /** @var null|\Closure(CameraMarkerEntity, Player): void $onAttack Callback to player attack (left-click) */
    private ?\Closure $onAttack = null;

    /** @var null|\Closure(CameraMarkerEntity, Player): void $onClick Callback to player interact (right-click). */
    private ?\Closure $onClick = null;

    protected function initEntity(CompoundTag $nbt) : void{
        parent::initEntity($nbt);

        $this->uuid = Uuid::uuid3(Uuid::NIL, (string) $this->getId());

        $this->setCanSaveWithChunk(false);
        $this->setNoClientPredictions(true);
        $this->setNameTagVisible(true);
        $this->setNameTagAlwaysVisible(true);

        // Markers are map-maker tools that must stay where they were placed, so their chunk must not be unloaded
        // (which would close the entity). The chunk is released again when the marker closes.
        $this->syncChunkLoader();
        CameraMarkerRegistry::track($this);
    }

    protected function setPosition(Vector3 $pos) : bool{
        $moved = parent::setPosition($pos);
        if($moved){
            $this->syncChunkLoader();
        }
        return $moved;
    }

    protected function onDispose() : void{
        $this->releaseChunkLoader();
        CameraMarkerRegistry::untrack($this);
        // The callbacks close over the CameraMarker (and often over the code that spawned it), which holds this entity
        // again: dropping them here ends that cycle, so a closed marker is freed without waiting for the garbage
        // collector, and none of the callbacks can run after the marker is gone
        $this->onAttack = null;
        $this->onClick = null;
        $this->viewers = null;
        parent::onDispose();
    }

    /**
     * Keeps the chunk the marker is in loaded, and releases the chunk it was in before.
     */
    private function syncChunkLoader() : void{
        if($this->isClosed()){
            return;
        }

        $world = $this->getWorld();
        $chunkX = $this->location->getFloorX() >> Chunk::COORD_BIT_SIZE;
        $chunkZ = $this->location->getFloorZ() >> Chunk::COORD_BIT_SIZE;
        if($this->loaderWorld === $world && $this->loaderChunkX === $chunkX && $this->loaderChunkZ === $chunkZ){
            return;
        }

        // Register the new chunk first so the world never sees a moment without a loader
        $oldWorld = $this->loaderWorld;
        $oldChunkX = $this->loaderChunkX;
        $oldChunkZ = $this->loaderChunkZ;
        $world->registerChunkLoader($this, $chunkX, $chunkZ);
        $this->loaderWorld = $world;
        $this->loaderChunkX = $chunkX;
        $this->loaderChunkZ = $chunkZ;

        if($oldWorld !== null && $oldWorld->isLoaded()){
            $oldWorld->unregisterChunkLoader($this, $oldChunkX, $oldChunkZ);
        }
    }

    private function releaseChunkLoader() : void{
        $world = $this->loaderWorld;
        if($world === null){
            return;
        }

        $this->loaderWorld = null;
        if($world->isLoaded()){
            $world->unregisterChunkLoader($this, $this->loaderChunkX, $this->loaderChunkZ);
        }
    }

    protected function getInitialSizeInfo() : EntitySizeInfo{
        return new EntitySizeInfo(0.3, 0.3);
    }

    /**
     * Returns the position the client expects for this fake player: its eye-level, like
     * {@see Human::getOffsetPosition()}.
     *
     * The network type is a player, whose position the client reads as the eyes. Without this offset the marker sinks
     * about 1.62 blocks into the ground as soon as it is moved or rotated.
     *
     * @param Vector3 $vector3 The feet position.
     *
     * @return Vector3 The position to send in movement packets.
     */
    public function getOffsetPosition(Vector3 $vector3) : Vector3{
        return $vector3->add(0, 1.621, 0);
    }

    /**
     * Returns the eye height of a player instead of the one of the small hitbox, so the camera that
     * {@see CameraMarker::toCommand()} puts at the marker, {@see self::lookAt()} and the position the client draws the
     * fake player at agree.
     */
    public function getEyeHeight() : float{
        return self::EYE_HEIGHT;
    }

    protected function getInitialDragMultiplier() : float{
        return 0.0;
    }

    protected function getInitialGravity() : float{
        return 0.0;
    }

    public static function getNetworkTypeId() : string{
        return EntityIds::PLAYER;
    }

    /**
     * Sends the fake player (AddPlayer) spawn packets so the marker appears with the configured skin.
     *
     * @param Player $player The player who will see the marker.
     */
    protected function sendSpawnPacket(Player $player) : void{
        $skin = self::$skin ?? throw new \LogicException(
            "CameraMarkerEntity::setSkin() must be called before spawning markers. " .
            "Is the CameraAPI plugin enabled? Add `depend: [CameraAPI]` to your plugin.yml"
        );
        $networkSession = $player->getNetworkSession();
        $typeConverter = $networkSession->getTypeConverter();

        $networkSession->sendDataPacket(PlayerListPacket::create([
            PlayerListEntry::createAdditionEntry(
                $this->uuid,
                $this->id,
                $this->getNameTag(),
                $typeConverter->getSkinAdapter()->toSkinData($skin))
        ]));

        $networkSession->sendDataPacket(AddPlayerPacket::create(
            $this->uuid,
            $this->getNameTag(),
            $this->getId(),
            "",
            $this->location->asVector3(),
            $this->getMotion(),
            $this->location->pitch,
            $this->location->yaw,
            $this->location->yaw,
            ItemStackWrapper::legacy($typeConverter->coreItemStackToNet(VanillaItems::AIR())),
            GameMode::SURVIVAL,
            $this->getAllNetworkData(),
            new PropertySyncData([], []),
            new AbilitiesData(
                CommandPermissions::NORMAL,
                PlayerPermissions::VISITOR,
                $this->getId(),
                [
                    new AbilitiesLayer(
                        AbilitiesLayer::LAYER_BASE,
                        array_fill(0, AbilitiesLayer::NUMBER_OF_ABILITIES, false),
                        0.0,
                        0.0,
                        0.0
                    )
                ]
            ),
            [],
            null,
            "",
            DeviceOS::UNKNOWN
        ));

        $this->sendData([$player],
            [EntityMetadataProperties::NAMETAG => new StringMetadataProperty($this->getNameTag())]);
        $networkSession->sendDataPacket(PlayerListPacket::create([PlayerListEntry::createRemovalEntry($this->uuid)]));
    }

    /**
     * Restricts which players can see this marker.
     *
     * Players who are no longer allowed to see it get the marker despawned, and allowed players in range get it
     * spawned. Markers are visible to everyone by default.
     *
     * Players are remembered by their UUID, not by object, so a player who left holds nothing in memory and sees the
     * marker again after rejoining. Call this again with the current list to drop them.
     *
     * @param list<Player>|null $players The players that may see the marker; null to show it to everyone.
     */
    public function setViewers(?array $players) : void{
        $this->viewers = null;
        if($players !== null){
            $this->viewers = [];
            foreach($players as $player){
                $this->viewers[$player->getUniqueId()->toString()] = true;
            }
        }

        if($this->isClosed() || $this->isFlaggedForDespawn()){
            return;
        }
        foreach($this->hasSpawned as $player){
            if(!$this->canBeSeenBy($player)){
                $this->despawnFrom($player);
            }
        }
        // spawnTo() skips players that already see the marker or do not have its chunk
        foreach($this->getWorld()->getPlayers() as $player){
            $this->spawnTo($player);
        }
    }

    /**
     * Whether the given player is allowed to see this marker (see {@see self::setViewers()}).
     */
    public function canBeSeenBy(Player $player) : bool{
        return $this->viewers === null || isset($this->viewers[$player->getUniqueId()->toString()]);
    }

    public function spawnTo(Player $player) : void{
        if($this->canBeSeenBy($player)){
            parent::spawnTo($player);
        }
    }

    public function attack(EntityDamageEvent $source) : void{
        // Prevent taking damage / being destroyed by hits.
        $source->cancel();
        if($this->onAttack === null || !$source instanceof EntityDamageByEntityEvent){
            return;
        }

        // Mobs, projectiles and environmental damage have no player to report
        $damager = $source->getDamager();
        if($damager instanceof Player){
            ($this->onAttack)($this, $damager);
        }
    }

    /**
     * Invoked when a player interacts (right-clicks) this entity. Runs the registered onClick callback if set.
     *
     * @param Player  $player   The player who interacted.
     * @param Vector3 $clickPos The click position in world coordinates.
     *
     * @return bool True if the interaction was handled (callback was run).
     */
    public function onInteract(Player $player, Vector3 $clickPos) : bool{
        if($this->onClick === null){
            return false;
        }

        ($this->onClick)($this, $player);
        return true;
    }

    /**
     * Rotates the marker so that it visually looks at the given target (yaw and pitch).
     *
     * @param Vector3 $target World position to look at.
     *
     * @return self For chaining.
     */
    public function lookAt(Vector3 $target) : self{
        $xDist = $target->x - $this->location->x;
        $zDist = $target->z - $this->location->z;

        $horizontal = sqrt($xDist ** 2 + $zDist ** 2);
        $vertical = $target->y - ($this->location->y + $this->getEyeHeight());
        $pitch = -atan2($vertical, $horizontal) / M_PI * 180;

        $yaw = atan2($zDist, $xDist) / M_PI * 180 - 90;
        if($yaw < 0){
            $yaw += 360.0;
        }

        $this->setRotation($yaw, $pitch);

        return $this;
    }

    /**
     * Registers a callback when a player attacks (left-clicks) this marker.
     *
     * @param null|\Closure(CameraMarkerEntity, Player): void $onAttack Callback (entity, player); null to clear.
     */
    public function setOnAttack(?\Closure $onAttack) : void{
        $this->onAttack = $onAttack;
    }

    /**
     * Registers a callback when a player interacts (right-clicks) this marker.
     *
     * @param null|\Closure(CameraMarkerEntity, Player): void $onClick Callback (entity, player); null to clear.
     */
    public function setOnClick(?\Closure $onClick) : void{
        $this->onClick = $onClick;
    }
}

