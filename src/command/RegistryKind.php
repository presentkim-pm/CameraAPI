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

/**
 * The registry an entry of a {@see RegistryReference} lives in.
 */
enum RegistryKind{

    /** A camera preset, see {@see \kim\present\cameraapi\camera\preset\CameraPresetRegistry}. */

    case CAMERA_PRESET;
    /** An aim assist preset, see {@see \kim\present\cameraapi\aimassist\AimAssistPresetRegistry}. */
    case AIM_ASSIST_PRESET;
    /** An aim assist category, see {@see \kim\present\cameraapi\aimassist\AimAssistCategoryRegistry}. */
    case AIM_ASSIST_CATEGORY;
    /** A HUD preset, see {@see \kim\present\cameraapi\hud\HudPresetRegistry}. */
    case HUD_PRESET;
}
