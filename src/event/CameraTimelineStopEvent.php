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
use kim\present\cameraapi\timeline\TimelineRun;
use pocketmine\event\player\PlayerEvent;
use pocketmine\player\Player;

/**
 * Called when a running timeline ends before it finished on its own. It is called right after the scheduled steps of
 * the run were cancelled, so stopping or resetting the session from a listener does not call it again.
 * It cannot be cancelled.
 */
final class CameraTimelineStopEvent extends PlayerEvent{

    /** The run was stopped with {@see TimelineRun::stop()} or {@see CameraSession::stop()} (also by `reset()`). */
    public const REASON_STOPPED = "stopped";
    /** Another timeline was played on the same session. */
    public const REASON_REPLACED = "replaced";
    /** A step threw an exception, so the run was aborted. */
    public const REASON_ERROR = "error";
    /** The player left the server. */
    public const REASON_QUIT = "quit";
    /** CameraAPI was disabled. */
    public const REASON_DISABLED = "disabled";

    /**
     * Creates the event. A run calls this when it stops early; plugins only listen.
     *
     * @param Player         $player The player of the run.
     * @param TimelineRun    $run    The run that ended.
     * @param self::REASON_* $reason Why the run ended.
     */
    public function __construct(
        Player $player,
        private readonly TimelineRun $run,
        private readonly string $reason
    ){
        $this->player = $player;
    }

    /**
     * The run that ended. It is not running anymore.
     *
     * @return TimelineRun The run that was stopped.
     */
    public function getRun() : TimelineRun{
        return $this->run;
    }

    /**
     * One of the REASON_* constants.
     *
     * @return self::REASON_* The reason of the stop.
     */
    public function getReason() : string{
        return $this->reason;
    }
}
