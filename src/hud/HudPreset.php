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

namespace kim\present\cameraapi\hud;

use kim\present\cameraapi\type\HudElement;

/**
 * A named set of visible HUD elements, registered in {@see HudPresetRegistry}.
 *
 * An immutable value object. Applying a preset hides every HUD element first and then shows the elements of the
 * preset. The name is normalized to lowercase.
 */
final readonly class HudPreset{

    private string $name;
    /** @var list<HudElement> */
    private array $visibleElements;

    /**
     * @param string     $name           Name of the preset (case-insensitive).
     * @param HudElement ...$visible The elements that are shown; every other element is hidden.
     *
     * @throws \InvalidArgumentException If the name is empty.
     */
    private function __construct(string $name, HudElement ...$visible){
        $normalized = strtolower(trim($name));
        if($normalized === ""){
            throw new \InvalidArgumentException("A HUD preset needs a name");
        }
        $this->name = $normalized;
        // Keep the declaration order of the enum and drop duplicates
        $this->visibleElements = array_values(array_filter(
            HudElement::cases(),
            static fn(HudElement $element) : bool => in_array($element, $visible, true)
        ));
    }

    /**
     * Creates a preset that shows only the given elements.
     *
     * @param string     $name       Name of the preset (case-insensitive).
     * @param HudElement ...$visible The elements that are shown; every other element is hidden.
     *
     * @return self
     * @throws \InvalidArgumentException If the name is empty.
     */
    public static function create(string $name, HudElement ...$visible) : self{
        return new self($name, ...$visible);
    }

    /**
     * Creates a preset that shows every element except the given ones.
     *
     * @param string     $name    Name of the preset (case-insensitive).
     * @param HudElement ...$hidden The elements that are hidden.
     *
     * @return self
     * @throws \InvalidArgumentException If the name is empty.
     */
    public static function createHiding(string $name, HudElement ...$hidden) : self{
        return new self($name, ...array_filter(
            HudElement::cases(),
            static fn(HudElement $element) : bool => !in_array($element, $hidden, true)
        ));
    }

    /**
     * Returns the normalized (lowercase) name of the preset.
     */
    public function getName() : string{
        return $this->name;
    }

    /**
     * Returns the elements this preset shows, in the order of {@see HudElement::cases()}.
     *
     * @return list<HudElement>
     */
    public function getVisibleElements() : array{
        return $this->visibleElements;
    }

    /**
     * Whether this preset shows the given element.
     *
     * @param HudElement $element The element to check.
     *
     * @return bool True if the element is shown.
     */
    public function isVisible(HudElement $element) : bool{
        return in_array($element, $this->visibleElements, true);
    }
}
