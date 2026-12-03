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
 * Called when a running timeline is stopped before it finished on its own. It is called right after the session's
 * scheduled steps were cancelled, so stopping or resetting the session from a listener does not call it again.
 * It cannot be cancelled.
 */
final class CameraTimelineStopEvent extends PlayerEvent{

    /**
     * The timeline was stopped through {@see CameraSession::stop()}, which also happens on
     * {@see CameraSession::reset()}, when the player quits and when CameraAPI is disabled.
     */
    public const REASON_STOPPED = "stopped";
    /** Another timeline was played on the same session. */
    public const REASON_REPLACED = "replaced";
    /** A step threw an exception, so the timeline was aborted. */
    public const REASON_ERROR = "error";

    /**
     * @param self::REASON_* $reason
     */
    public function __construct(
        Player $player,
        private readonly CameraSession $session,
        private readonly ?CameraTimeline $timeline,
        private readonly string $reason
    ){
        $this->player = $player;
    }

    public function getSession() : CameraSession{
        return $this->session;
    }

    /** The stopped timeline, or null when it is not known. */
    public function getTimeline() : ?CameraTimeline{
        return $this->timeline;
    }

    /** One of the REASON_* constants. */
    public function getReason() : string{
        return $this->reason;
    }
}
