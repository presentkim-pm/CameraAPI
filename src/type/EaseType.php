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

    /** Constant speed. */
    case LINEAR = "linear";
    /** A spring: overshoots the end and settles. */
    case SPRING = "spring";
    /** Starts slowly and speeds up (quadratic curve). */
    case IN_QUAD = "in_quad";
    /** Starts fast and slows down (quadratic curve). */
    case OUT_QUAD = "out_quad";
    /** Slow at both ends, fast in the middle (quadratic curve). */
    case IN_OUT_QUAD = "in_out_quad";
    /** Starts slowly and speeds up (cubic curve). */
    case IN_CUBIC = "in_cubic";
    /** Starts fast and slows down (cubic curve). */
    case OUT_CUBIC = "out_cubic";
    /** Slow at both ends, fast in the middle (cubic curve). */
    case IN_OUT_CUBIC = "in_out_cubic";
    /** Starts slowly and speeds up (quartic curve). */
    case IN_QUART = "in_quart";
    /** Starts fast and slows down (quartic curve). */
    case OUT_QUART = "out_quart";
    /** Slow at both ends, fast in the middle (quartic curve). */
    case IN_OUT_QUART = "in_out_quart";
    /** Starts slowly and speeds up (quintic curve). */
    case IN_QUINT = "in_quint";
    /** Starts fast and slows down (quintic curve). */
    case OUT_QUINT = "out_quint";
    /** Slow at both ends, fast in the middle (quintic curve). */
    case IN_OUT_QUINT = "in_out_quint";
    /** Starts slowly and speeds up (sine curve). */
    case IN_SINE = "in_sine";
    /** Starts fast and slows down (sine curve). */
    case OUT_SINE = "out_sine";
    /** Slow at both ends, fast in the middle (sine curve). */
    case IN_OUT_SINE = "in_out_sine";
    /** Starts slowly and speeds up (exponential curve). */
    case IN_EXPO = "in_expo";
    /** Starts fast and slows down (exponential curve). */
    case OUT_EXPO = "out_expo";
    /** Slow at both ends, fast in the middle (exponential curve). */
    case IN_OUT_EXPO = "in_out_expo";
    /** Starts slowly and speeds up (circular curve). */
    case IN_CIRC = "in_circ";
    /** Starts fast and slows down (circular curve). */
    case OUT_CIRC = "out_circ";
    /** Slow at both ends, fast in the middle (circular curve). */
    case IN_OUT_CIRC = "in_out_circ";
    /** Starts slowly and speeds up (bouncing curve). */
    case IN_BOUNCE = "in_bounce";
    /** Starts fast and slows down (bouncing curve). */
    case OUT_BOUNCE = "out_bounce";
    /** Slow at both ends, fast in the middle (bouncing curve). */
    case IN_OUT_BOUNCE = "in_out_bounce";
    /** Starts slowly and speeds up (back (a small overshoot) curve). */
    case IN_BACK = "in_back";
    /** Starts fast and slows down (back (a small overshoot) curve). */
    case OUT_BACK = "out_back";
    /** Slow at both ends, fast in the middle (back (a small overshoot) curve). */
    case IN_OUT_BACK = "in_out_back";
    /** Starts slowly and speeds up (elastic (a swinging overshoot) curve). */
    case IN_ELASTIC = "in_elastic";
    /** Starts fast and slows down (elastic (a swinging overshoot) curve). */
    case OUT_ELASTIC = "out_elastic";
    /** Slow at both ends, fast in the middle (elastic (a swinging overshoot) curve). */
    case IN_OUT_ELASTIC = "in_out_elastic";

    /**
     * Returns the ease type with the given vanilla name (case-insensitive).
     *
     * @param string $name Vanilla name such as "in_out_sine".
     *
     * @return self The ease type with that name.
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
     * @return self The ease type at that position.
     * @throws \InvalidArgumentException If the position is out of range.
     */
    public static function fromOrdinal(int $ordinal) : self{
        return self::cases()[$ordinal] ?? throw new \InvalidArgumentException("Invalid ease type: $ordinal");
    }
}
