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

namespace kim\present\cameraapi\camera\preset;

use kim\present\cameraapi\Camera;
use kim\present\cameraapi\type\AudioListener;
use kim\present\cameraapi\type\ProtocolConverter;
use pocketmine\math\Vector2;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\CameraPresetsPacket;
use pocketmine\network\mcpe\protocol\types\camera\CameraPreset;
use pocketmine\network\mcpe\protocol\types\camera\CameraPresetAimAssist;
use pocketmine\player\Player;
use pocketmine\Server;

/**
 * Registry of all camera presets, which synchronizes them with the clients.
 *
 * The registry follows the same rules as {@see \kim\present\cameraapi\aimassist\AimAssistPresetRegistry},
 * {@see \kim\present\cameraapi\aimassist\AimAssistCategoryRegistry} and
 * {@see \kim\present\cameraapi\hud\HudPresetRegistry}: {@see self::register()} rejects a name that is taken,
 * {@see self::replace()} needs a name that is registered, names are case-insensitive (normalized to lowercase), and
 * the built-in presets can be neither replaced nor unregistered.
 *
 * The client identifies a preset by its position in the list that is sent to it. That position is an internal detail
 * and not exposed: refer to presets by name.
 */
final class CameraPresetRegistry{

    public const PRESET_FIRST_PERSON = "minecraft:first_person";
    public const PRESET_FIXED_BOOM = "minecraft:fixed_boom";
    public const PRESET_FOLLOW_ORBIT = "minecraft:follow_orbit";
    public const PRESET_FREE = "minecraft:free";
    public const PRESET_THIRD_PERSON = "minecraft:third_person";
    public const PRESET_THIRD_PERSON_FRONT = "minecraft:third_person_front";

    /** Number of vanilla presets, which hold the fixed positions 0 to 5 in the list. */
    private const VANILLA_COUNT = 6;

    /**
     * Init from {@see self::checkInit()}
     *
     * @var array<string, CameraPresetDefinition> normalized name => definition, in registration (= list) order
     */
    private static array $members;

    /** Whether vanilla presets have been registered (enables syncing on later registrations). */
    private static bool $initialized = false;

    /**
     * Registers the built-in presets (and sends them to all online players) if that has not happened yet.
     *
     * Called when the plugin enables; any other access initializes the registry lazily as well.
     *
     * @internal Called by the plugin.
     */
    public static function init() : void{
        self::checkInit();
    }

    private static function setup() : void{
        self::registerVanillaPresets();
        self::$initialized = true;
        self::sendToAll();
    }

    /**
     * Registers the vanilla camera presets, in the order of the vanilla Minecraft BE client.
     *
     * The values (offsets, radius, etc.) are derived from analyzing the vanilla 'CameraPresetsPacket'.
     */
    private static function registerVanillaPresets() : void{
        self::add(CameraPresetBuilder::create(self::PRESET_FIRST_PERSON)->build());
        self::add(CameraPresetBuilder::create(self::PRESET_FIXED_BOOM)
            ->viewOffset(new Vector2(0, 0))
            ->entityOffset(new Vector3(0, 0, 0))
            ->build());
        self::add(CameraPresetBuilder::create(self::PRESET_FOLLOW_ORBIT)
            ->viewOffset(new Vector2(0, 0))
            ->entityOffset(new Vector3(0, 0, 0))
            ->radius(10)
            ->build());
        self::add(CameraPresetBuilder::create(self::PRESET_FREE)
            ->x(0)
            ->y(0)
            ->z(0)
            ->pitch(0)
            ->yaw(0)
            ->audioListener(AudioListener::CAMERA)
            ->build());
        self::add(CameraPresetBuilder::create(self::PRESET_THIRD_PERSON)->build());
        self::add(CameraPresetBuilder::create(self::PRESET_THIRD_PERSON_FRONT)->build());
    }

    private static function checkInit() : void{
        if(!isset(self::$members)){
            self::$members = [];
            self::setup();
        }
    }

    /**
     * Normalizes a preset name the way the registry keys are: lowercase, without surrounding whitespace.
     */
    private static function normalizeName(string $name) : string{
        return strtolower(trim($name));
    }

    /**
     * Adds a preset to the member list without sending anything.
     *
     * A parent that is not registered yet only logs a warning.
     *
     * @throws \InvalidArgumentException If the name is already registered.
     */
    private static function add(CameraPresetDefinition $definition) : void{
        $name = $definition->getName();
        if(isset(self::$members[$name])){
            throw new \InvalidArgumentException("The camera preset \"$name\" is already registered");
        }
        self::warnIfParentIsMissing($definition);
        self::$members[$name] = $definition;
    }

    private static function warnIfParentIsMissing(CameraPresetDefinition $definition) : void{
        $parent = $definition->getParent();
        if($parent !== "" && !isset(self::$members[$parent])){
            // Allowed, but the client cannot resolve the inheritance until the parent is sent
            \GlobalLogger::get()->warning(
                "The parent \"$parent\" of camera preset \"{$definition->getName()}\" is not registered yet. " .
                "Register the parent first (registered presets: " . implode(", ", array_keys(self::$members)) . ")"
            );
        }
    }

    /**
     * Registers a camera preset and sends the updated list to all online players, so presets can also be registered
     * at runtime.
     *
     * To register several presets at once, use {@see self::registerAll()}, which sends the list once.
     *
     * @param CameraPresetDefinition $definition The preset, typically built via {@see CameraPresetBuilder}.
     *
     * @throws \InvalidArgumentException If the name is already registered. A parent that is not registered yet is
     *                                   not an error: a warning is logged and the client resolves the inheritance
     *                                   once the parent is sent, so register the parent first.
     */
    public static function register(CameraPresetDefinition $definition) : void{
        self::checkInit();

        self::add($definition);
        self::sendToAll();
    }

    /**
     * Registers several camera presets in order and sends the preset list to all online players only once.
     *
     * A preset can use a preset that comes earlier in the same call as its parent. Either all presets are registered
     * or, if one is invalid, none of them.
     *
     * @param CameraPresetDefinition ...$definitions The presets, typically built via {@see CameraPresetBuilder}.
     *
     * @throws \InvalidArgumentException If a name is already registered (or repeated in the call).
     */
    public static function registerAll(CameraPresetDefinition ...$definitions) : void{
        self::checkInit();

        $before = self::$members;
        try{
            foreach($definitions as $definition){
                self::add($definition);
            }
        }catch(\InvalidArgumentException $e){
            self::$members = $before;
            throw $e;
        }

        if($definitions !== []){
            self::sendToAll();
        }
    }

    /**
     * Replaces the definition of a registered camera preset, keeping its position, and sends the updated list to all
     * online players.
     *
     * @param CameraPresetDefinition $definition The new definition; the name selects the preset to replace.
     *
     * @throws \InvalidArgumentException If no preset is registered under that name, or it is a vanilla preset, which
     *                                   cannot be replaced.
     */
    public static function replace(CameraPresetDefinition $definition) : void{
        self::checkInit();

        $name = $definition->getName();
        if(!isset(self::$members[$name])){
            throw new \InvalidArgumentException("The camera preset \"$name\" is not registered, use register()");
        }
        self::assertNotVanilla($name, "replaced");
        self::warnIfParentIsMissing($definition);
        self::$members[$name] = $definition;
        self::sendToAll();
    }

    /**
     * Removes a custom camera preset and sends the updated list to all online players.
     *
     * The presets registered after the removed one move up in the list that the clients use, which the plugin keeps
     * in sync: sessions whose camera `set` uses the removed preset get the camera cleared, and the others keep
     * pointing at the preset they used.
     *
     * @param string $name The case-insensitive name of the preset.
     *
     * @return bool True if the preset was removed, false if it was not registered.
     * @throws \InvalidArgumentException If the preset is a vanilla preset, which cannot be removed.
     * @throws \LogicException           If another registered preset uses it as its parent.
     */
    public static function unregister(string $name) : bool{
        self::checkInit();

        $key = self::normalizeName($name);
        if(!isset(self::$members[$key])){
            return false;
        }
        self::assertNotVanilla($key, "unregistered");
        foreach(self::$members as $other){
            if($other->getParent() === $key){
                throw new \LogicException(
                    "Cannot unregister \"$key\" because \"{$other->getName()}\" uses it as its parent. " .
                    "Unregister \"{$other->getName()}\" first"
                );
            }
        }

        /** @var array<int, int|null> $idMap old position => new position */
        $idMap = [];
        $newId = 0;
        foreach(array_keys(self::$members) as $oldId => $memberName){
            if($memberName === $key){
                $idMap[$oldId] = null;
            }else{
                $idMap[$oldId] = $newId++;
            }
        }
        unset(self::$members[$key]);

        self::sendToAll();
        foreach(Server::getInstance()->getOnlinePlayers() as $player){
            Camera::get($player)?->remapCameraPreset($idMap);
        }
        return true;
    }

    /**
     * @throws \InvalidArgumentException If the preset is one of the vanilla presets.
     */
    private static function assertNotVanilla(string $name, string $action) : void{
        $position = array_search($name, array_keys(self::$members), true);
        if($position !== false && $position < self::VANILLA_COUNT){
            throw new \InvalidArgumentException("The vanilla camera preset \"$name\" cannot be $action");
        }
    }

    /**
     * Returns a registered camera preset.
     *
     * @param string $name The case-insensitive name (e.g. "minecraft:free").
     *
     * @return CameraPresetDefinition|null The definition, or null if no preset is registered under that name.
     */
    public static function get(string $name) : ?CameraPresetDefinition{
        self::checkInit();

        return self::$members[self::normalizeName($name)] ?? null;
    }

    /**
     * Whether a camera preset is registered under the given name.
     *
     * @param string $name The case-insensitive name of the preset.
     *
     * @return bool
     */
    public static function has(string $name) : bool{
        self::checkInit();

        return isset(self::$members[self::normalizeName($name)]);
    }

    /**
     * Returns all registered camera presets.
     *
     * @return array<string, CameraPresetDefinition> Normalized name => definition, in registration order.
     */
    public static function getAll() : array{
        self::checkInit();

        return self::$members;
    }

    /**
     * Returns the position of a preset in the list sent to the clients, which the protocol uses to refer to it.
     *
     * Positions shift when a preset is unregistered, so never store the result.
     *
     * @param string $name The case-insensitive name of the preset.
     *
     * @return int|null The position, or null if the preset is not registered.
     *
     * @internal Used to build packets.
     */
    public static function getNetworkId(string $name) : ?int{
        self::checkInit();

        $position = array_search(self::normalizeName($name), array_keys(self::$members), true);
        return $position === false ? null : $position;
    }

    /**
     * Returns the name of the preset at a position of the list sent to the clients.
     *
     * @param int $networkId The position, see {@see self::getNetworkId()}.
     *
     * @return string|null The normalized name, or null if there is no preset at that position.
     *
     * @internal Used to read back packets.
     */
    public static function getNameByNetworkId(int $networkId) : ?string{
        self::checkInit();

        return array_keys(self::$members)[$networkId] ?? null;
    }

    /**
     * Aggregates all registered presets into a CameraPresetsPacket.
     *
     * @return CameraPresetsPacket The packet containing all preset definitions.
     *
     * @internal Used by the plugin to synchronize the clients.
     */
    public static function createCameraPresetsPacket() : CameraPresetsPacket{
        self::checkInit();

        return CameraPresetsPacket::create(array_values(array_map(
            self::toProtocol(...),
            self::$members
        )));
    }

    private static function toProtocol(CameraPresetDefinition $definition) : CameraPreset{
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

    /**
     * Broadcasts the full list of camera presets to all online players that have a session. A player who has not
     * joined yet (no session) is skipped: the client is not ready for the packet before the game started, and the
     * plugin sends the list when the player joins.
     *
     * Does nothing while the built-in presets are being registered.
     *
     * @internal Called by the registry itself.
     */
    public static function sendToAll() : void{
        if(!self::$initialized){
            return;
        }
        foreach(Server::getInstance()->getOnlinePlayers() as $player){
            // A player without a session has not joined yet and gets the list in the join handler of the plugin
            if(Camera::get($player) !== null){
                self::sendTo($player);
            }
        }
    }

    /**
     * Synchronizes the camera preset list with a specific player.
     *
     * @param Player $player The recipient of the presets packet.
     *
     * @internal Called by the plugin when a player joins.
     */
    public static function sendTo(Player $player) : void{
        $player->getNetworkSession()->sendDataPacket(self::createCameraPresetsPacket());
    }

}
