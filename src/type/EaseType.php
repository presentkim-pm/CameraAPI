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
 * Easing curve of a camera transition. The values are the names the vanilla `/camera` command uses.
 */
enum EaseType : string{

    case LINEAR = "linear";
    case SPRING = "spring";
    case IN_QUAD = "in_quad";
    case OUT_QUAD = "out_quad";
    case IN_OUT_QUAD = "in_out_quad";
    case IN_CUBIC = "in_cubic";
    case OUT_CUBIC = "out_cubic";
    case IN_OUT_CUBIC = "in_out_cubic";
    case IN_QUART = "in_quart";
    case OUT_QUART = "out_quart";
    case IN_OUT_QUART = "in_out_quart";
    case IN_QUINT = "in_quint";
    case OUT_QUINT = "out_quint";
    case IN_OUT_QUINT = "in_out_quint";
    case IN_SINE = "in_sine";
    case OUT_SINE = "out_sine";
    case IN_OUT_SINE = "in_out_sine";
    case IN_EXPO = "in_expo";
    case OUT_EXPO = "out_expo";
    case IN_OUT_EXPO = "in_out_expo";
    case IN_CIRC = "in_circ";
    case OUT_CIRC = "out_circ";
    case IN_OUT_CIRC = "in_out_circ";
    case IN_BOUNCE = "in_bounce";
    case OUT_BOUNCE = "out_bounce";
    case IN_OUT_BOUNCE = "in_out_bounce";
    case IN_BACK = "in_back";
    case OUT_BACK = "out_back";
    case IN_OUT_BACK = "in_out_back";
    case IN_ELASTIC = "in_elastic";
    case OUT_ELASTIC = "out_elastic";
    case IN_OUT_ELASTIC = "in_out_elastic";
    case INVERSE_LERP = "inverse_lerp";

    /**
     * Returns the ease type with the given vanilla name (case-insensitive).
     *
     * @param string $name Vanilla name such as "in_out_sine".
     *
     * @return self
     * @throws \InvalidArgumentException If no ease type has that name.
     */
    public static function fromName(string $name) : self{
        return self::tryFrom(strtolower(trim($name))) ?? throw new \InvalidArgumentException(
            "Invalid ease type: \"$name\". Available: " .
            implode(", ", array_map(static fn(self $case) : string => $case->value, self::cases()))
        );
    }

    /**
     * Returns the ease type at the given position of {@see self::cases()} (0 = linear, 1 = spring, ...).
     *
     * @param int $ordinal Position in the declaration order, which is the order of the vanilla client.
     *
     * @return self
     * @throws \InvalidArgumentException If the position is out of range.
     */
    public static function fromOrdinal(int $ordinal) : self{
        return self::cases()[$ordinal] ?? throw new \InvalidArgumentException("Invalid ease type: $ordinal");
    }
}
