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

use kim\present\cameraapi\aimassist\AimAssistCategoryDefinition;
use kim\present\cameraapi\aimassist\AimAssistCategoryRegistry;
use kim\present\cameraapi\aimassist\AimAssistPresetDefinition;
use kim\present\cameraapi\aimassist\AimAssistPresetRegistry;
use kim\present\cameraapi\camera\preset\CameraPresetDefinition;
use kim\present\cameraapi\camera\preset\CameraPresetRegistry;
use kim\present\cameraapi\type\ProtocolConverter;
use pocketmine\network\mcpe\protocol\CameraAimAssistPresetsPacket;
use pocketmine\network\mcpe\protocol\CameraPresetsPacket;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistCategory;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistCategoryPriorities;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistCategoryPriority;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistPreset;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistPresetExclusionDefinition;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistPresetItemSettings;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistPresetsPacketOperation;
use pocketmine\network\mcpe\protocol\types\camera\CameraPreset;
use pocketmine\network\mcpe\protocol\types\camera\CameraPresetAimAssist;
use pocketmine\player\Player;
use pocketmine\Server;

/**
 * The one place that sends the lists of the registries to the clients: the camera presets, and the aim assist
 * categories and presets (the protocol carries the last two in one packet).
 *
 * The registries call it when they change; the plugin calls it when it enables and when a player joins. A player
 * without a session has not joined yet, is skipped when the lists are broadcast and gets them in the join handler of
 * the plugin: the client is not ready for the packets before the game started. The HUD presets are not synchronized:
 * a preset is sent when it is applied.
 *
 * @internal Not part of the API; may change in any release.
 */
final class RegistrySync{

    private function __construct(){}

    /**
     * Registers the built-in entries of the registries (if that has not happened yet) and sends the lists to the
     * players who are online and have a session.
     *
     * Called when the plugin enables; any other access to a registry initializes it lazily as well.
     */
    public static function init() : void{
        AimAssistCategoryRegistry::getAll();
        AimAssistPresetRegistry::getAll();
        CameraPresetRegistry::getAll();
        self::sendCameraPresetsToAll();
        self::sendAimAssistToAll();
    }

    /**
     * Sends the camera presets, the aim assist categories and the aim assist presets to a player.
     *
     * @param Player $player The player to send to.
     */
    public static function sendTo(Player $player) : void{
        $networkSession = $player->getNetworkSession();
        $networkSession->sendDataPacket(self::createAimAssistPresetsPacket());
        $networkSession->sendDataPacket(self::createCameraPresetsPacket());
    }

    /**
     * Sends the list of camera presets to every online player that has a session.
     */
    public static function sendCameraPresetsToAll() : void{
        foreach(Server::getInstance()->getOnlinePlayers() as $player){
            if(Camera::get($player) !== null){
                $player->getNetworkSession()->sendDataPacket(self::createCameraPresetsPacket());
            }
        }
    }

    /**
     * Sends the lists of aim assist categories and presets to every online player that has a session.
     *
     * The positions that the lists give to presets, categories and actors may have changed, so the aim assist
     * priorities that the sessions applied are calculated again afterwards.
     */
    public static function sendAimAssistToAll() : void{
        foreach(Server::getInstance()->getOnlinePlayers() as $player){
            $session = Camera::get($player);
            if($session !== null){
                $player->getNetworkSession()->sendDataPacket(self::createAimAssistPresetsPacket());
                $session->internals()->refreshAimAssistPriority();
            }
        }
    }

    /**
     * Creates the packet that replaces the camera presets of a client.
     */
    public static function createCameraPresetsPacket() : CameraPresetsPacket{
        return CameraPresetsPacket::create(array_values(array_map(
            self::toProtocolCameraPreset(...),
            CameraPresetRegistry::getAll()
        )));
    }

    /**
     * Creates the packet that replaces the aim assist categories and presets of a client.
     */
    public static function createAimAssistPresetsPacket() : CameraAimAssistPresetsPacket{
        return CameraAimAssistPresetsPacket::create(
            array_values(array_map(self::toProtocolCategory(...), AimAssistCategoryRegistry::getAll())),
            array_values(array_map(self::toProtocolPreset(...), AimAssistPresetRegistry::getAll())),
            CameraAimAssistPresetsPacketOperation::SET
        );
    }

    private static function toProtocolCameraPreset(CameraPresetDefinition $definition) : CameraPreset{
        $aimAssist = $definition->getAimAssist();
        $audioListener = $definition->getAudioListener();
        $controlScheme = $definition->getControlScheme();
        $targetMode = $aimAssist?->getTargetMode();
        return new CameraPreset(
            $definition->getName(),
            $definition->getParent(),
            $definition->getX(),
            $definition->getY(),
            $definition->getZ(),
            $definition->getPitch(),
            $definition->getYaw(),
            $definition->getRotationSpeed(),
            $definition->getSnapToTarget(),
            $definition->getHorizontalRotationLimit(),
            $definition->getVerticalRotationLimit(),
            $definition->getContinueTargeting(),
            $definition->getBlockListeningRadius(),
            $definition->getViewOffset(),
            $definition->getEntityOffset(),
            $definition->getRadius(),
            $definition->getYawLimitMin(),
            $definition->getYawLimitMax(),
            $audioListener === null ? null : ProtocolConverter::toAudioListener($audioListener),
            $definition->getPlayerEffects(),
            $aimAssist === null ? null : new CameraPresetAimAssist(
                $aimAssist->getPresetId(),
                $targetMode === null ? null : ProtocolConverter::toTargetMode($targetMode),
                $aimAssist->getViewAngle(),
                $aimAssist->getDistance()
            ),
            $controlScheme === null ? null : ProtocolConverter::toControlScheme($controlScheme),
            $definition->isApplyInheritedStartingRotation(),
            $definition->getStartingRotation()
        );
    }

    private static function toProtocolCategory(AimAssistCategoryDefinition $category) : CameraAimAssistCategory{
        return new CameraAimAssistCategory($category->getName(), new CameraAimAssistCategoryPriorities(
            self::toProtocolPriorities($category->getEntities()),
            self::toProtocolPriorities($category->getBlocks()),
            self::toProtocolPriorities($category->getBlockTags()),
            self::toProtocolPriorities($category->getEntityTypeFamilies()),
            $category->getDefaultEntityPriority(),
            $category->getDefaultBlockPriority()
        ));
    }

    /**
     * @param array<string, int> $priorities
     *
     * @return list<CameraAimAssistCategoryPriority>
     */
    private static function toProtocolPriorities(array $priorities) : array{
        $result = [];
        foreach($priorities as $identifier => $priority){
            // PHP turns numeric string keys into integers
            $result[] = new CameraAimAssistCategoryPriority((string) $identifier, $priority);
        }
        return $result;
    }

    private static function toProtocolPreset(AimAssistPresetDefinition $preset) : CameraAimAssistPreset{
        $itemSettings = [];
        foreach($preset->getItemSettings() as $item => $category){
            $itemSettings[] = new CameraAimAssistPresetItemSettings((string) $item, $category);
        }
        return new CameraAimAssistPreset(
            $preset->getName(),
            new CameraAimAssistPresetExclusionDefinition(
                $preset->getExclusionBlocks(),
                $preset->getExclusionEntities(),
                $preset->getExclusionBlockTags(),
                $preset->getExclusionEntityTypeFamilies()
            ),
            $preset->getLiquidTargetingList(),
            $itemSettings,
            $preset->getDefaultItemSettings(),
            $preset->getDefaultHandSettings()
        );
    }
}
