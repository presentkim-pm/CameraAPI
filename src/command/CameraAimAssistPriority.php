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

use kim\present\cameraapi\aimassist\AimAssistRegistry;
use kim\present\cameraapi\session\CameraSession;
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
     * Creates a command without overrides.
     */
    public static function create() : self{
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
        foreach(["preset" => $preset, "category" => $category, "actor" => $actor] as $label => $value){
            if(trim($value) === ""){
                throw new \InvalidArgumentException("The aim assist priority $label name must not be empty");
            }
        }
        return new self([...$this->entries, [$preset, $category, $actor, $priority]]);
    }

    /**
     * @return list<RegistryReference>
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
     * @throws \InvalidArgumentException If the preset or the category is not registered, or the actor is not listed in
     *                                   the category.
     *
     * @internal Use {@see CameraSession::apply()}.
     */
    public function applyTo(CameraSession $session) : void{
        $data = [];
        foreach($this->entries as [$preset, $category, $actor, $priority]){
            $presetIndex = AimAssistRegistry::getPresetIndex($preset)
                ?? throw RegistryReference::aimAssistPreset($preset)->createUnknownException();
            $categoryIndex = AimAssistRegistry::getCategoryIndex($category)
                ?? throw RegistryReference::aimAssistCategory($category)->createUnknownException();

            $actorIndex = array_search($actor, array_map(
                strval(...),
                array_keys(AimAssistRegistry::getCategory($category)?->getEntities() ?? [])
            ), true);
            if($actorIndex === false){
                throw new \InvalidArgumentException("Actor $actor is not listed in aim assist category $category");
            }
            $data[] = new CameraAimAssistActorPriorityData($presetIndex, $categoryIndex, $actorIndex, $priority);
        }
        $session->sendPacket(CameraAimAssistActorPriorityPacket::create($data));
    }
}
