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
use pocketmine\event\Cancellable;
use pocketmine\event\CancellableTrait;
use pocketmine\event\player\PlayerEvent;
use pocketmine\player\Player;

/**
 * Called before {@see CameraTimeline::play()} starts a timeline for a player.
 *
 * Several plugins can share one camera session, so a plugin that runs its own cutscene can cancel this event to keep
 * another plugin's timeline from interrupting it. Cancelling leaves the currently running timeline untouched and the
 * new timeline is not played. The event is not called for the automatic restarts of a looping timeline.
 */
final class CameraTimelinePlayEvent extends PlayerEvent implements Cancellable{
    use CancellableTrait;

    public function __construct(
        Player $player,
        private readonly CameraSession $session,
        private readonly CameraTimeline $timeline,
        private readonly bool $replacingTimeline
    ){
        $this->player = $player;
    }

    /** The camera session the timeline is about to play on. */
    public function getSession() : CameraSession{
        return $this->session;
    }

    /** The timeline that is about to be played. */
    public function getTimeline() : CameraTimeline{
        return $this->timeline;
    }

    /** Whether a timeline is already running (or waiting for a signal) on the session and would be stopped. */
    public function isReplacingTimeline() : bool{
        return $this->replacingTimeline;
    }
}
