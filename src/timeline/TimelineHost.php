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

namespace kim\present\cameraapi\timeline;

use kim\present\cameraapi\Main;

/**
 * Access to the CameraAPI plugin for timelines, with clear errors instead of a hidden singleton failure.
 *
 * @internal
 */
final class TimelineHost{

    private function __construct(){}

    /**
     * Returns the enabled CameraAPI plugin instance.
     *
     * @return Main
     * @throws \LogicException If the plugin has not been loaded or is disabled.
     */
    public static function plugin() : Main{
        try{
            $main = Main::getInstance();
        }catch(\ArgumentCountError $e){
            // SingletonTrait tries to construct the plugin itself when it was never loaded
            throw new \LogicException(self::message("it has not been loaded"), 0, $e);
        }
        if(!$main->isEnabled()){
            throw new \LogicException(self::message("it is disabled"));
        }
        return $main;
    }

    /**
     * Returns the plugin logger, or null when the plugin is not available.
     *
     * @return \Logger|null
     */
    public static function logger() : ?\Logger{
        try{
            return self::plugin()->getLogger();
        }catch(\LogicException){
            return null;
        }
    }

    private static function message(string $reason) : string{
        return "CameraAPI plugin is not enabled ($reason). Declare CameraAPI in the 'depend' list of your plugin.yml "
            . "and only use timelines while the plugin is enabled.";
    }
}
