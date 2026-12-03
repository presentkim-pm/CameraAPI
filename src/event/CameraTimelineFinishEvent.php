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

use kim\present\cameraapi\timeline\TimelineRun;
use pocketmine\event\player\PlayerEvent;
use pocketmine\player\Player;

/**
 * Called when a run has run all of its steps. It is not called for a run that was stopped, replaced or aborted by a
 * failing step (see {@see CameraTimelineStopEvent}), and not when a looping timeline restarts. A looping timeline
 * without any wait takes no time per lap, so it runs once and finishes.
 *
 * It is called right after the last step ran, when the run is not running anymore and the session has no current run.
 * A timeline set with {@see \kim\present\cameraapi\timeline\CameraTimeline::then()} is played after this event.
 * It cannot be cancelled.
 */
final class CameraTimelineFinishEvent extends PlayerEvent{

    /**
     * Creates the event. The session of the run calls this when the run finishes; plugins only listen.
     *
     * @param Player $player The player of the run.
     * @param TimelineRun $run The run that finished.
     */
    public function __construct(
        Player $player,
        private readonly TimelineRun $run
    ){
        $this->player = $player;
    }

    /**
     * The run that finished.
     *
     * @return TimelineRun The run that finished.
     */
    public function getRun() : TimelineRun{
        return $this->run;
    }
}
