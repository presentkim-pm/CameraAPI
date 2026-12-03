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

namespace kim\present\cameraapi\type;

/**
 * An element of the client HUD that can be shown or hidden.
 */
enum HudElement{

    /** The paper doll: the small figure of the player (also shown in third person). */

    case PAPER_DOLL;
    /** The armor points above the hotbar. */
    case ARMOR;
    /** The tooltips and text hints, for example the name of the held item on first use. */
    case TOOLTIPS;
    /** The on-screen buttons of the touch controls. */
    case TOUCH_CONTROLS;
    /** The crosshair in the center of the screen. */
    case CROSSHAIR;
    /** The hotbar. */
    case HOTBAR;
    /** The hearts. */
    case HEALTH;
    /** The experience bar and the level. */
    case XP;
    /** The hunger bar. */
    case FOOD;
    /** The air bubbles under water. */
    case AIR_BUBBLES;
    /** The health of the ridden horse. */
    case HORSE_HEALTH;
    /** The icons of the active status effects. */
    case STATUS_EFFECTS;
    /** The name of the held item that fades in above the hotbar. */
    case ITEM_TEXT;

    /**
     * Returns the HUD element with the given name (case-insensitive), e.g. "crosshair" or "paper_doll".
     *
     * @param string $name Name of the case.
     *
     * @return self The HUD element with that name.
     * @throws \InvalidArgumentException If no HUD element has that name.
     */
    public static function fromName(string $name) : self{
        $upper = strtoupper(trim($name));
        foreach(self::cases() as $case){
            if($case->name === $upper){
                return $case;
            }
        }
        throw new \InvalidArgumentException(
            "Invalid HUD element: \"$name\". Available: " .
            implode(", ", array_map(static fn(self $case) : string => strtolower($case->name), self::cases()))
        );
    }
}
