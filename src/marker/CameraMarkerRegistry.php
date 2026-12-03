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

namespace kim\present\cameraapi\marker;

/**
 * Keeps track of the camera marker entities that are currently alive.
 *
 * Marker entities add themselves when they are created and remove themselves when they close, so the registry never
 * holds a closed marker. It exists so the plugin can remove every marker when it is disabled
 * ({@see self::closeAll()}); otherwise the fake player entities would stay in the worlds until they unload.
 */
final class CameraMarkerRegistry{

    /** @var array<int, CameraMarkerEntity> entity ID => alive marker entity */
    private static array $entities = [];

    private function __construct(){}

    /**
     * Adds a marker entity to the registry.
     *
     * @param CameraMarkerEntity $entity The entity that was just created.
     *
     * @internal Called by {@see CameraMarkerEntity}.
     */
    public static function track(CameraMarkerEntity $entity) : void{
        self::$entities[$entity->getId()] = $entity;
    }

    /**
     * Removes a marker entity from the registry.
     *
     * @param CameraMarkerEntity $entity The entity that was closed.
     *
     * @internal Called by {@see CameraMarkerEntity}.
     */
    public static function untrack(CameraMarkerEntity $entity) : void{
        unset(self::$entities[$entity->getId()]);
    }

    /**
     * Returns the marker entities that are alive.
     *
     * @return list<CameraMarkerEntity>
     *
     * @internal The entity class is not part of the API; use {@see self::count()} to count the markers, and keep the
     *           {@see CameraMarker} that {@see \kim\present\cameraapi\Camera::spawnMarker()} returned to reach one.
     */
    public static function getAll() : array{
        return array_values(self::$entities);
    }

    /**
     * Returns the number of marker entities that are alive.
     *
     * @return int The number of living markers.
     */
    public static function count() : int{
        return count(self::$entities);
    }

    /**
     * Closes every marker entity (despawning it from all viewers and releasing the chunks it kept loaded).
     *
     * Call this when the plugin is disabled.
     *
     * @internal Called by the plugin when it is disabled.
     */
    public static function closeAll() : void{
        foreach(self::getAll() as $entity){
            $entity->close(); // removes itself with untrack()
        }
    }
}
