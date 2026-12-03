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

    case PAPER_DOLL;
    case ARMOR;
    case TOOLTIPS;
    case TOUCH_CONTROLS;
    case CROSSHAIR;
    case HOTBAR;
    case HEALTH;
    case XP;
    case FOOD;
    case AIR_BUBBLES;
    case HORSE_HEALTH;
    case STATUS_EFFECTS;
    case ITEM_TEXT;

    /**
     * Returns the HUD element with the given name (case-insensitive), e.g. "crosshair" or "paper_doll".
     *
     * @param string $name Name of the case.
     *
     * @return self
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
