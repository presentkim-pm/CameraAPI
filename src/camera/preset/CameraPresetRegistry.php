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
use pocketmine\math\Vector2;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\CameraPresetsPacket;
use pocketmine\network\mcpe\protocol\types\camera\CameraPreset;
use pocketmine\player\Player;
use pocketmine\Server;

/**
 * Registry for managing and synchronizing all camera presets.
 *
 * This manager handles the sequential ID allocation starting from 0.
 * These IDs are mapped to the order of registration and are strictly required
 * for the Minecraft client to correctly identify presets via network packets.
 *
 * Preset names are case-insensitive: they are normalized to lowercase when registered, and the normalized name is
 * the one stored in the registry and sent to the client in the presets packet.
 */
final class CameraPresetRegistry{

    /**
     * Init from {@see self::checkInit()}
     *
     * @var array<string, CameraPresetData> normalized name => data, in registration (= network ID) order
     */
    private static array $members;

    /** Whether vanilla presets have been registered (enables syncing on later registrations). */
    private static bool $initialized = false;

    public const PRESET_FIRST_PERSON = "minecraft:first_person";
    public const PRESET_FIXED_BOOM = "minecraft:fixed_boom";
    public const PRESET_FOLLOW_ORBIT = "minecraft:follow_orbit";
    public const PRESET_FREE = "minecraft:free";
    public const PRESET_THIRD_PERSON = "minecraft:third_person";
    public const PRESET_THIRD_PERSON_FRONT = "minecraft:third_person_front";

    /** Number of vanilla presets, which hold the fixed network IDs 0 to 5. */
    private const VANILLA_COUNT = 6;

    /**
     * Registers the built-in presets (and sends them to all online players) if that has not happened yet.
     *
     * Called when the plugin enables; any other access initializes the registry lazily as well.
     *
     * @throws \InvalidArgumentException
     */
    public static function init() : void{
        self::checkInit();
    }

    /**
     * @throws \InvalidArgumentException
     */
    private static function setup() : void{
        self::registerVanillaPresets();
        self::$initialized = true;
        self::sendToAll();
    }

    /**
     * Register vanilla camera presets.
     *
     * These presets are registered in a specific order to mirror the vanilla Minecraft BE client.
     *
     * The values (offsets, radius, etc.) are derived from analyzing vanilla 'CameraPresetsPacket'
     * to ensure strict protocol compatibility and behavior consistency.
     *
     * @throws \InvalidArgumentException
     */
    private static function registerVanillaPresets() : void{
        self::add(CameraPresetBuilder::createDirect(self::PRESET_FIRST_PERSON));
        self::add(CameraPresetBuilder::createDirect(
            name: self::PRESET_FIXED_BOOM,
            viewOffset: new Vector2(0, 0),
            entityOffset: new Vector3(0, 0, 0)
        ));
        self::add(CameraPresetBuilder::createDirect(
            name: self::PRESET_FOLLOW_ORBIT,
            viewOffset: new Vector2(0, 0),
            entityOffset: new Vector3(0, 0, 0),
            radius: 10
        ));
        self::add(CameraPresetBuilder::createDirect(
            name: self::PRESET_FREE,
            x: 0,
            y: 0,
            z: 0,
            pitch: 0,
            yaw: 0,
            audioListenerType: CameraPreset::AUDIO_LISTENER_TYPE_CAMERA
        ));
        self::add(CameraPresetBuilder::createDirect(self::PRESET_THIRD_PERSON));
        self::add(CameraPresetBuilder::createDirect(self::PRESET_THIRD_PERSON_FRONT));
    }

    /**
     * Lazy-inits the registry if necessary.
     *
     * @throws \InvalidArgumentException
     */
    private static function checkInit() : void{
        if(!isset(self::$members)){
            self::$members = [];
            self::setup();
        }
    }

    /**
     * Normalizes a preset name (the registry key): lowercase, without surrounding whitespace.
     *
     * @param string $name A preset name or parent name as given by the caller.
     *
     * @return string The normalized name.
     */
    private static function normalizeName(string $name) : string{
        return strtolower(trim($name));
    }

    /**
     * Adds a preset to the member list without sending anything.
     *
     * A parent that is not registered yet only logs a warning.
     *
     * @throws \InvalidArgumentException If the name is empty or already registered.
     */
    private static function add(CameraPreset $preset) : CameraPresetData{
        $name = self::normalizeName($preset->getName());
        if($name === ""){
            throw new \InvalidArgumentException("A camera preset needs a name (e.g. \"myplugin:topdown\")");
        }
        if(isset(self::$members[$name])){
            throw new \InvalidArgumentException("\"$name\" is already reserved");
        }

        $parent = self::normalizeName($preset->getParent());
        if($parent !== "" && !isset(self::$members[$parent])){
            // Allowed for compatibility, but the client cannot resolve the inheritance until the parent is sent
            \GlobalLogger::get()->warning(
                "The parent \"$parent\" of camera preset \"$name\" is not registered yet. " .
                "Register the parent first (registered presets: " . self::listNames() . ")"
            );
        }

        // The packet carries the preset object as is, so it must hold the same name that the registry uses as key
        if($name !== $preset->getName() || $parent !== $preset->getParent()){
            $preset = self::copyWithNames($preset, $name, $parent);
        }

        return self::$members[$name] = new CameraPresetData($name, $preset, count(self::$members));
    }

    /**
     * Returns a copy of the preset with the given name and parent.
     */
    private static function copyWithNames(CameraPreset $preset, string $name, string $parent) : CameraPreset{
        return new CameraPreset(
            $name,
            $parent,
            $preset->getXPosition(),
            $preset->getYPosition(),
            $preset->getZPosition(),
            $preset->getPitch(),
            $preset->getYaw(),
            $preset->getRotationSpeed(),
            $preset->getSnapToTarget(),
            $preset->getHorizontalRotationLimit(),
            $preset->getVerticalRotationLimit(),
            $preset->getContinueTargeting(),
            $preset->getBlockListeningRadius(),
            $preset->getViewOffset(),
            $preset->getEntityOffset(),
            $preset->getRadius(),
            $preset->getYawLimitMin(),
            $preset->getYawLimitMax(),
            $preset->getAudioListenerType(),
            $preset->getPlayerEffects(),
            $preset->getAimAssist(),
            $preset->getControlScheme(),
            $preset->isApplyInheritedStartingRotation(),
            $preset->getStartingRotation()
        );
    }

    /**
     * Registers a camera preset and generates a CameraPresetData object.
     *
     * This method assigns a unique sequential ID to the preset based on the current
     * registration count, ensuring compatibility with the client-side preset index.
     * The updated preset list is sent to all online players, so presets can also be
     * registered at runtime.
     *
     * The name (and the parent name) is normalized to lowercase, and the normalized name is what the client
     * receives. To register several presets at once, use {@see self::registerAll()}, which sends the list once.
     *
     * @param CameraPreset $preset The preset object, typically built via {@see CameraPresetBuilder}.
     *
     * @return CameraPresetData The immutable data record for the registered preset.
     * @throws \InvalidArgumentException If the name is empty or already registered. A parent that is not registered
     *                                   yet is not an error: a warning is logged and the client resolves the
     *                                   inheritance once the parent is sent, so register the parent first.
     */
    public static function register(CameraPreset $preset) : CameraPresetData{
        self::checkInit();

        $data = self::add($preset);
        if(self::$initialized){
            self::sendToAll();
        }
        return $data;
    }

    /**
     * Registers several camera presets in order and sends the preset list to all online players only once.
     *
     * A preset can use a preset that comes earlier in the same call as its parent; a parent that is registered nowhere
     * only logs a warning. Either all presets are registered or, if one is invalid, none of them.
     *
     * @param CameraPreset ...$presets The presets, typically built via {@see CameraPresetBuilder}.
     *
     * @return CameraPresetData[] The data records of the registered presets, in the given order.
     * @throws \InvalidArgumentException If a preset has no name, or the name is already registered (or repeated in the
     *                                   call). A parent that is not registered yet only logs a warning.
     */
    public static function registerAll(CameraPreset ...$presets) : array{
        self::checkInit();

        $before = self::$members;
        $registered = [];
        try{
            foreach($presets as $preset){
                $registered[] = self::add($preset);
            }
        }catch(\InvalidArgumentException $e){
            self::$members = $before;
            throw $e;
        }

        if(self::$initialized && count($registered) > 0){
            self::sendToAll();
        }
        return $registered;
    }

    /**
     * Removes a custom camera preset and sends the updated list to all online players.
     *
     * Network IDs are positions in the registration order, so the IDs of the presets registered after the removed one
     * shift down by one. Do not keep {@see CameraPresetData} objects (or their IDs) of those presets: look them up
     * again with {@see self::get()}.
     *
     * Sessions whose current camera `set` uses the removed preset get the camera cleared.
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
        $data = self::$members[$key] ?? null;
        if($data === null){
            return false;
        }
        if($data->getId() < self::VANILLA_COUNT){
            throw new \InvalidArgumentException("The vanilla camera preset \"$key\" cannot be unregistered");
        }
        foreach(self::$members as $other){
            if(self::normalizeName($other->getPreset()->getParent()) === $key){
                throw new \LogicException(
                    "Cannot unregister \"$key\" because \"{$other->getName()}\" uses it as its parent. " .
                    "Unregister \"{$other->getName()}\" first"
                );
            }
        }

        unset(self::$members[$key]);
        /** @var array<int, int|null> $idMap old ID => new ID */
        $idMap = [$data->getId() => null];
        $reindexed = [];
        foreach(array_values(self::$members) as $id => $member){
            $idMap[$member->getId()] = $id;
            $reindexed[$member->getName()] = new CameraPresetData($member->getName(), $member->getPreset(), $id);
        }
        self::$members = $reindexed;

        self::sendToAll();
        foreach(Server::getInstance()->getOnlinePlayers() as $player){
            Camera::get($player)?->remapCameraPreset($idMap);
        }
        return true;
    }

    /**
     * Retrieves a registered camera preset by its name.
     *
     * @param string $name The case-insensitive unique identifier (e.g., "minecraft:free").
     *
     * @return CameraPresetData|null The preset data object if found, or null otherwise.
     */
    public static function get(string $name) : ?CameraPresetData{
        self::checkInit();

        return self::$members[self::normalizeName($name)] ?? null;
    }

    /**
     * Retrieves the network-compatible ID associated with a preset name.
     *
     * @param string $name The unique identifier of the preset.
     *
     * @return int|null The sequential ID as an integer, or null if the preset is not registered.
     */
    public static function getIdByName(string $name) : ?int{
        return self::get($name)?->getId();
    }

    /**
     * Determines whether a camera preset is currently registered in the registry.
     *
     * @param string $name The case-insensitive unique identifier of the preset.
     *
     * @return bool True if registered, false otherwise.
     */
    public static function isRegistered(string $name) : bool{
        self::checkInit();
        return isset(self::$members[self::normalizeName($name)]);
    }

    /**
     * Returns an array of all currently registered camera preset data.
     *
     * @return CameraPresetData[] A list containing all registered presets.
     */
    public static function getAll() : array{
        self::checkInit();
        return array_values(self::$members);
    }

    /**
     * Creates the error message for a preset name that is not registered, listing the registered presets.
     *
     * @param string $name The name that was not found.
     *
     * @return string The message, with a hint on how to register custom presets.
     * @throws \InvalidArgumentException
     *
     * @internal Used by the camera builders.
     */
    public static function createUnknownPresetMessage(string $name) : string{
        self::checkInit();

        return "Unknown camera preset: \"$name\". Registered presets: " . self::listNames() .
            ". Register custom presets with CameraPresetRegistry::register()";
    }

    /**
     * Returns the registered preset names as a comma separated list.
     */
    private static function listNames() : string{
        return implode(", ", array_keys(self::$members));
    }

    /**
     * Aggregates all registered presets into a CameraPresetsPacket.
     *
     * This packet must be sent to the client to initialize the available camera
     * types before any specific camera commands or transitions can be executed.
     *
     * @return CameraPresetsPacket The packet containing all preset definitions.
     */
    public static function createCameraPresetsPacket() : CameraPresetsPacket{
        return CameraPresetsPacket::create(array_map(
            fn(CameraPresetData $data) : CameraPreset => $data->getPreset(),
            self::getAll()
        ));
    }

    /**
     * Broadcasts the full list of camera presets to all online players that have a session. A player who has not
     * joined yet (no session) is skipped: the client is not ready for the packet before the game started, and the
     * plugin sends the list when the player joins.
     */
    public static function sendToAll() : void{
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
     * This ensures the client-side registry matches the server-side definitions,
     * which is a prerequisite for using custom or vanilla camera presets.
     *
     * @param Player $player The recipient of the presets packet.
     */
    public static function sendTo(Player $player) : void{
        $player->getNetworkSession()->sendDataPacket(self::createCameraPresetsPacket());
    }

}
