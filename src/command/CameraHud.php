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

use kim\present\cameraapi\hud\HudPresetRegistry;
use kim\present\cameraapi\session\CameraSession;
use kim\present\cameraapi\type\HudElement;
use kim\present\cameraapi\type\ProtocolConverter;
use kim\present\cameraapi\utils\RegistryNames;
use pocketmine\network\mcpe\protocol\SetHudPacket;
use pocketmine\network\mcpe\protocol\types\hud\HudVisibility;

/**
 * Shows and hides HUD elements.
 *
 * All elements are hidden first, then the elements that are visible in the preset (or the given list) are shown
 * again. The result is remembered by the session and sent again by {@see CameraSession::reapply()}.
 */
final readonly class CameraHud implements CameraCommand{

    /**
     * @param string|null       $preset   Name of a preset of {@see HudPresetRegistry}.
     * @param list<HudElement>  $elements The visible elements when no preset is used.
     */
    private function __construct(
        private ?string $preset,
        private array $elements
    ){}

    /**
     * Creates a command that applies a HUD preset.
     *
     * @param string $preset Name of a preset in {@see HudPresetRegistry}, e.g. {@see HudPresetRegistry::PRESET_CLEAR}.
     *                       It is looked up when the command is applied.
     *
     * @return self A new command that applies the preset.
     * @throws \InvalidArgumentException If the name is empty.
     */
    public static function preset(string $preset) : self{
        return new self(RegistryNames::require($preset, "HUD preset"), []);
    }

    /**
     * Creates a command that shows only the given HUD elements.
     *
     * @param HudElement ...$visible The elements that are shown; every other element is hidden.
     *
     * @return self A new command that shows only these elements.
     */
    public static function elements(HudElement ...$visible) : self{
        return new self(null, array_values($visible));
    }

    /**
     * Creates a command that takes the HUD changes back and shows every HUD element again, like the vanilla
     * `/hud @s reset`. Like the other `clear()` commands it removes what the commands of its kind did.
     *
     * Unlike {@see CameraHud::preset()} it needs no registry entry, so it cannot fail. Afterwards
     * {@see CameraSession::getVisibleHudElements()} returns every element, not null.
     *
     * @return self A command that shows every HUD element again.
     */
    public static function clear() : self{
        return new self(null, HudElement::cases());
    }

    /**
     * Returns the registry entries this command needs: the HUD preset of {@see preset()}.
     *
     * @return list<RegistryReference> One reference, or an empty list for {@see elements()} and {@see clear()}.
     */
    public function getRequirements() : array{
        return $this->preset === null ? [] : [RegistryReference::hudPreset($this->preset)];
    }

    /**
     * @internal Use {@see CameraSession::apply()}.
     */
    public function applyTo(CameraSession $session) : void{
        $name = null;
        $visible = $this->elements;
        if($this->preset !== null){
            $preset = HudPresetRegistry::get($this->preset)
                ?? throw RegistryReference::hudPreset($this->preset)->createUnknownException();
            $name = $preset->getName();
            $visible = $preset->getVisibleElements();
        }

        $player = $session->getPlayer();
        if($player === null || !$player->isConnected()){
            return;
        }

        // Hide everything we know about, then show again only the visible elements
        $session->internals()->sendPacket(SetHudPacket::create(
            array_map(ProtocolConverter::toHudElement(...), HudElement::cases()),
            HudVisibility::HIDE
        ));
        if($visible !== []){
            $session->internals()->sendPacket(SetHudPacket::create(
                array_map(ProtocolConverter::toHudElement(...), $visible),
                HudVisibility::RESET
            ));
        }
        $session->internals()->recordHud($name, $visible);
    }
}
