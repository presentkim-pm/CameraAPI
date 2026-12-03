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

namespace kim\present\cameraapi\utils;

/**
 * Typed view of the plugin's config.yml.
 *
 * @internal Not part of the API; may change in any release.
 */
final readonly class PluginConfig{

    /** Default of {@see self::$enableCreatorCamerasExperiment}. */
    private const DEFAULT_ENABLE_CREATOR_CAMERAS_EXPERIMENT = true;

    /** Default of {@see self::$reapplyOnRespawn}. */
    private const DEFAULT_REAPPLY_ON_RESPAWN = false;

    private function __construct(
        public bool $enableCreatorCamerasExperiment,
        public bool $reapplyOnRespawn
    ){}

    /**
     * Creates the config object from the contents of config.yml.
     *
     * Missing keys and values of the wrong type fall back to their defaults.
     *
     * @param array<array-key, mixed> $data Parsed config.yml.
     */
    public static function fromConfig(array $data) : self{
        $experiment = $data["enable-creator-cameras-experiment"] ?? null;
        $reapply = $data["reapply-on-respawn"] ?? null;
        return new self(
            is_bool($experiment) ? $experiment : self::DEFAULT_ENABLE_CREATOR_CAMERAS_EXPERIMENT,
            is_bool($reapply) ? $reapply : self::DEFAULT_REAPPLY_ON_RESPAWN
        );
    }
}
