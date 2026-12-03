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

use kim\present\cameraapi\aimassist\AimAssistCategoryRegistry;
use kim\present\cameraapi\aimassist\AimAssistPresetRegistry;
use kim\present\cameraapi\session\CameraSession;
use kim\present\cameraapi\session\CameraSessionInternals;
use kim\present\cameraapi\utils\RegistryNames;
use pocketmine\network\mcpe\protocol\CameraAimAssistActorPriorityPacket;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistActorPriorityData;

/**
 * Overrides the aim assist priority of individual actors.
 *
 * The positions of the preset, category and actor that the client needs are looked up when the command is applied.
 *
 * Example: `$session->apply(CameraAimAssistPriority::create()->withActor($preset, $category, "minecraft:zombie", 80))`
 */
final readonly class CameraAimAssistPriority implements CameraCommand{

    /**
     * @param list<array{string, string, string, int}> $entries [preset, category, actor, priority]
     */
    private function __construct(private array $entries){}

    /**
     * Creates a command without overrides, to add them with {@see withActor()}.
     *
     * Applied as it is, the command clears the overrides, like {@see clear()}.
     *
     * @return self A command without overrides.
     */
    public static function create() : self{
        return new self([]);
    }

    /**
     * Creates a command that clears the aim assist priority overrides of the player.
     *
     * @return self A command without overrides: applying it removes the overrides that were sent before.
     */
    public static function clear() : self{
        return new self([]);
    }

    /**
     * Adds a priority override for an actor of a category.
     *
     * @param string $preset   Name of a registered aim assist preset.
     * @param string $category Name of a registered aim assist category.
     * @param string $actor    Entity identifier listed in the entity priorities of the category.
     * @param int    $priority New priority of the actor.
     *
     * @return self A new command; this one is not changed.
     * @throws \InvalidArgumentException If the preset, the category or the actor is empty.
     */
    public function withActor(string $preset, string $category, string $actor, int $priority) : self{
        $preset = RegistryNames::require($preset, "aim assist priority preset");
        $category = RegistryNames::require($category, "aim assist priority category");
        if(trim($actor) === ""){
            throw new \InvalidArgumentException("The aim assist priority actor name must not be empty");
        }
        return new self([...$this->entries, [$preset, $category, $actor, $priority]]);
    }

    /**
     * Returns the registry entries this command needs: the aim assist presets and categories that the overrides name.
     *
     * @return list<RegistryReference> One reference per preset and per category of every override.
     */
    public function getRequirements() : array{
        $references = [];
        foreach($this->entries as [$preset, $category]){
            $references[] = RegistryReference::aimAssistPreset($preset);
            $references[] = RegistryReference::aimAssistCategory($category);
        }
        return $references;
    }

    /**
     * Returns this command without the overrides whose preset, category or actor is not registered any more.
     *
     * @return self A new command.
     *
     * @internal Called by {@see CameraSessionInternals::refreshAimAssistPriority()} after a registry changed.
     */
    public function retainRegistered() : self{
        return new self(array_values(array_filter(
            $this->entries,
            static fn(array $entry) : bool => self::resolve(...$entry) !== null
        )));
    }

    /**
     * Whether the command has no overrides.
     *
     * @internal Used by the session to tell whether there is anything to remember.
     */
    public function isEmpty() : bool{
        return $this->entries === [];
    }

    /**
     * Looks up the positions the client needs.
     *
     * @return CameraAimAssistActorPriorityData|null Null if the preset, the category or the actor is not registered.
     */
    private static function resolve(
        string $preset,
        string $category,
        string $actor,
        int $priority
    ) : ?CameraAimAssistActorPriorityData{
        $presetIndex = AimAssistPresetRegistry::getIndex($preset);
        $categoryIndex = AimAssistCategoryRegistry::getIndex($category);
        if($presetIndex === null || $categoryIndex === null){
            return null;
        }
        $actorIndex = array_search($actor, array_map(
            strval(...),
            array_keys(AimAssistCategoryRegistry::get($category)?->getEntities() ?? [])
        ), true);
        if($actorIndex === false){
            return null;
        }
        return new CameraAimAssistActorPriorityData($presetIndex, $categoryIndex, $actorIndex, $priority);
    }

    /**
     * Sends the overrides. The session remembers the command, sends it again with {@see CameraSession::reapply()},
     * and calculates the positions again when a preset or category is unregistered or replaced.
     *
     * @throws \InvalidArgumentException If the preset or the category is not registered, or the actor is not listed in
     *                                   the category.
     *
     * @internal Use {@see CameraSession::apply()}.
     */
    public function applyTo(CameraSession $session) : void{
        $data = [];
        foreach($this->entries as [$preset, $category, $actor, $priority]){
            $data[] = self::resolve($preset, $category, $actor, $priority)
                ?? throw self::createUnresolvedException($preset, $category, $actor);
        }
        $player = $session->getPlayer();
        if($player === null || !$player->isConnected()){
            return;
        }
        $session->internals()->sendPacket(CameraAimAssistActorPriorityPacket::create($data));
        $session->internals()->recordAimAssistPriority($this->entries === [] ? null : $this);
    }

    /**
     * Creates the exception that names what could not be found.
     */
    private static function createUnresolvedException(
        string $preset,
        string $category,
        string $actor
    ) : \InvalidArgumentException{
        $references = [RegistryReference::aimAssistPreset($preset), RegistryReference::aimAssistCategory($category)];
        foreach($references as $reference){
            if(!$reference->isRegistered()){
                return $reference->createUnknownException();
            }
        }
        return new \InvalidArgumentException("Actor $actor is not listed in aim assist category $category");
    }
}
