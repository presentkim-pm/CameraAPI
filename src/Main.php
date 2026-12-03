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

namespace kim\present\cameraapi;

use kim\present\cameraapi\aimassist\AimAssistSync;
use kim\present\cameraapi\camera\preset\CameraPresetRegistry;
use kim\present\cameraapi\event\CameraAimAssistToggleEvent;
use kim\present\cameraapi\marker\CameraMarkerEntity;
use kim\present\cameraapi\marker\CameraMarkerRegistry;
use kim\present\cameraapi\session\CameraSessionManager;
use kim\present\cameraapi\type\ProtocolConverter;
use kim\present\cameraapi\utils\PluginConfig;
use kim\present\register\resourcepack\ExperimentFlags;
use pocketmine\entity\Skin;
use pocketmine\event\entity\EntityTeleportEvent;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\event\player\PlayerRespawnEvent;
use pocketmine\event\server\DataPacketReceiveEvent;
use pocketmine\network\mcpe\protocol\ClientCameraAimAssistPacket;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\scheduler\ClosureTask;
use pocketmine\utils\SingletonTrait;

/**
 * The plugin class of CameraAPI: loads the config and the resources, creates the camera sessions and syncs the presets.
 *
 * Plugins use {@see Camera} and the registries instead of this class. {@see SingletonTrait::getInstance()} and the
 * other methods of the trait are only for CameraAPI itself and its tests.
 *
 * @internal
 */
final class Main extends PluginBase implements Listener{
    use SingletonTrait;

    private PluginConfig $pluginConfig;

    /**
     * @throws \RuntimeException If a bundled resource cannot be read.
     */
    protected function onLoad() : void{
        self::setInstance($this);

        $this->saveDefaultConfig();
        $this->pluginConfig = PluginConfig::fromConfig($this->getConfig()->getAll());

        CameraMarkerEntity::setSkin(new Skin(
            skinId: "cameraapi:camera_marker",
            skinData: $this->readResource("camera_marker.skindata"),
            geometryName: "geometry.camera_marker",
            geometryData: $this->readResource("camera_marker.geo.json")
        ));
    }

    /**
     * Reads a file bundled in the resources folder.
     *
     * @throws \RuntimeException If the file cannot be read.
     */
    private function readResource(string $name) : string{
        $path = $this->getResourceFolder() . $name;
        $contents = @file_get_contents($path);
        if($contents === false){
            throw new \RuntimeException("Cannot read the bundled resource $path");
        }
        return $contents;
    }

    protected function onEnable() : void{
        $this->getServer()->getPluginManager()->registerEvents($this, $this);
        // Camera presets and attach-to-entity need the creator cameras experiment on the client
        if($this->pluginConfig->enableCreatorCamerasExperiment){
            ExperimentFlags::enable($this, ExperimentFlags::CREATOR_CAMERAS);
        }
        AimAssistSync::init();
        CameraPresetRegistry::init();
        CameraSessionManager::init();

        // Players who are already online (e.g. the plugin was enabled after startup) never fire PlayerJoinEvent.
        // The registries only broadcast to players with a session, so they get the presets here.
        foreach($this->getServer()->getOnlinePlayers() as $player){
            CameraSessionManager::createSession($player);
            AimAssistSync::sendTo($player);
            CameraPresetRegistry::sendTo($player);
        }
    }

    protected function onDisable() : void{
        CameraMarkerRegistry::closeAll();
        CameraSessionManager::close();
    }

    /**
     * Creates the session and syncs the aim assist and camera presets before other plugins handle the join.
     *
     * PlayerJoinEvent is called from Player::doFirstSpawn(), after the client answered the spawn notification
     * (StartGamePacket and the other pre-spawn packets were sent long before). PlayerLoginEvent is called from
     * Server::addOnlinePlayer(), before StartGamePacket is sent, so it is too early for these packets.
     * LOWEST makes this the first join handler: camera commands that other plugins send from a NORMAL (or
     * higher) join handler arrive after the presets they refer to, and use the session created here.
     *
     * @priority LOWEST
     *
     * @internal Event handler of the plugin.
     */
    public function onPlayerJoin(PlayerJoinEvent $event) : void{
        $player = $event->getPlayer();
        CameraSessionManager::createSession($player); // keeps a session that already exists
        AimAssistSync::sendTo($player);
        CameraPresetRegistry::sendTo($player);
    }

    /**
     * @priority MONITOR
     *
     * @internal Event handler of the plugin.
     */
    public function onPlayerQuit(PlayerQuitEvent $event) : void{
        CameraSessionManager::removeSession($event->getPlayer());
    }

    /**
     * Sends the camera state again after a respawn, if `reapply-on-respawn` is on in the config.
     *
     * @priority MONITOR
     *
     * @internal Event handler of the plugin.
     */
    public function onPlayerRespawn(PlayerRespawnEvent $event) : void{
        $this->scheduleReapply($event->getPlayer());
    }

    /**
     * Sends the camera state again after a player moved to another world, if `reapply-on-respawn` is on in the
     * config.
     *
     * @priority MONITOR
     *
     * @internal Event handler of the plugin.
     */
    public function onEntityTeleport(EntityTeleportEvent $event) : void{
        $entity = $event->getEntity();
        if($entity instanceof Player && $event->getFrom()->getWorld() !== $event->getTo()->getWorld()){
            $this->scheduleReapply($entity);
        }
    }

    /**
     * Reapplies the session of a player on the next tick, when the respawn or teleport is done.
     */
    private function scheduleReapply(Player $player) : void{
        if(!$this->pluginConfig->reapplyOnRespawn){
            return;
        }
        $this->getScheduler()->scheduleDelayedTask(new ClosureTask(static function() use ($player) : void{
            if($player->isConnected()){
                Camera::get($player)?->reapply();
            }
        }), 1);
    }

    /**
     * @priority MONITOR
     *
     * @internal Event handler of the plugin.
     */
    public function onDataPacketReceive(DataPacketReceiveEvent $event) : void{
        $packet = $event->getPacket();
        if(!$packet instanceof ClientCameraAimAssistPacket){
            return;
        }

        $player = $event->getOrigin()->getPlayer();
        if($player === null){
            return;
        }

        Camera::of($player)->recordClientAimAssistAllowed($packet->getAllowAimAssist());
        (new CameraAimAssistToggleEvent(
            $player,
            $packet->getPresetId(),
            ProtocolConverter::fromAimAssistAction($packet->getActionType()),
            $packet->getAllowAimAssist()
        ))->call();
    }

}
