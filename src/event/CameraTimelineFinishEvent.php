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

namespace kim\present\cameraapi\event;

use kim\present\cameraapi\session\CameraSession;
use kim\present\cameraapi\timeline\CameraTimeline;
use pocketmine\event\player\PlayerEvent;
use pocketmine\player\Player;

/**
 * Called when a timeline that does not loop has run all of its steps. It is not called for a timeline that was
 * stopped, replaced or aborted by a failing step (see {@see CameraTimelineStopEvent}) and not for a looping timeline.
 *
 * It is called right after the last step ran. If that last step played another timeline, that timeline is already
 * running, and the session is not reported as replacing one. It cannot be cancelled.
 */
final class CameraTimelineFinishEvent extends PlayerEvent{

    public function __construct(
        Player $player,
        private readonly CameraSession $session,
        private readonly CameraTimeline $timeline
    ){
        $this->player = $player;
    }

    public function getSession() : CameraSession{
        return $this->session;
    }

    /** The timeline that finished. */
    public function getTimeline() : CameraTimeline{
        return $this->timeline;
    }
}
