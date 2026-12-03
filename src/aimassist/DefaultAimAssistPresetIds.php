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

namespace kim\present\cameraapi\aimassist;

/**
 * Names of the aim assist presets and categories that the client has built in, and of the ones CameraAPI adds.
 *
 * They are registered by {@see AimAssistPresetRegistry} and {@see AimAssistCategoryRegistry} on start, so a plugin can
 * refer to them without registering anything.
 */
final class DefaultAimAssistPresetIds{

    /** The default aim assist preset of the client. */
    public const MINECRAFT_DEFAULT = "minecraft:aim_assist_default";
    /** Preset of CameraAPI that assists on entities only (uses {@see self::CATEGORY_ENTITY_ONLY}). */
    public const ENTITY_ONLY = "cameraapi:aim_assist_entity_only";

    /** Category of the client for buckets. */
    public const CATEGORY_BUCKET = "minecraft:bucket";
    /** Category of the client for an empty hand. */
    public const CATEGORY_EMPTY_HAND = "minecraft:empty_hand";
    /** Default category of the client. */
    public const CATEGORY_DEFAULT = "minecraft:default";

    /** Category of CameraAPI that assists on entities only. */
    public const CATEGORY_ENTITY_ONLY = "cameraapi:entity_only";
}
