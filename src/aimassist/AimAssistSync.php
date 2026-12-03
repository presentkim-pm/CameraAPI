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

namespace kim\present\cameraapi\aimassist;

use kim\present\cameraapi\Camera;
use pocketmine\network\mcpe\protocol\CameraAimAssistPresetsPacket;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistCategory;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistCategoryPriorities;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistCategoryPriority;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistPreset;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistPresetExclusionDefinition;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistPresetItemSettings;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistPresetsPacketOperation;
use pocketmine\player\Player;
use pocketmine\Server;

/**
 * Sends the aim assist categories of {@see AimAssistCategoryRegistry} and the presets of
 * {@see AimAssistPresetRegistry} to the clients. The protocol carries both in one packet, so the two registries share
 * this class.
 *
 * @internal Not part of the API; may change in any release.
 */
final class AimAssistSync{

    private function __construct(){}

    /**
     * Registers the built-in categories and presets and sends the lists to the players who are online.
     *
     * Called when the plugin enables; any other access to the registries initializes them lazily as well.
     */
    public static function init() : void{
        AimAssistCategoryRegistry::init();
        AimAssistPresetRegistry::init();
        self::sendToAll();
    }

    /**
     * Creates the packet that replaces the aim assist categories and presets of a client.
     */
    public static function createPacket() : CameraAimAssistPresetsPacket{
        return CameraAimAssistPresetsPacket::create(
            array_values(array_map(self::toProtocolCategory(...), AimAssistCategoryRegistry::getAll())),
            array_values(array_map(self::toProtocolPreset(...), AimAssistPresetRegistry::getAll())),
            CameraAimAssistPresetsPacketOperation::SET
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

    /**
     * Sends the lists to every online player that has a session. A player who has not joined yet (no session) is
     * skipped: the client is not ready for the packet before the game started, and the plugin sends the lists when
     * the player joins.
     *
     * The positions that the lists give to presets, categories and actors may have changed, so the aim assist
     * priorities that the sessions applied are calculated again afterwards.
     */
    public static function sendToAll() : void{
        foreach(Server::getInstance()->getOnlinePlayers() as $player){
            // A player without a session has not joined yet and gets the list in the join handler of the plugin
            $session = Camera::get($player);
            if($session !== null){
                self::sendTo($player);
                $session->refreshAimAssistPriority();
            }
        }
    }

    /**
     * Sends the lists to a player.
     *
     * @param Player $player The player to send to.
     */
    public static function sendTo(Player $player) : void{
        $player->getNetworkSession()->sendDataPacket(self::createPacket());
    }
}
