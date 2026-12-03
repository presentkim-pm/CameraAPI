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
use kim\present\cameraapi\timeline\TimelineRun;
use pocketmine\event\Cancellable;
use pocketmine\event\CancellableTrait;
use pocketmine\event\player\PlayerEvent;
use pocketmine\player\Player;

/**
 * Called before {@see CameraTimeline::play()} starts a timeline for a player, and before a timeline set with
 * {@see CameraTimeline::then()} is played.
 *
 * Several plugins can share one camera session, so a plugin that runs its own cutscene can cancel this event to keep
 * another plugin's timeline from interrupting it. Cancelling leaves the current run untouched and the new timeline is
 * not played ({@see CameraTimeline::play()} returns null). The event is not called for the automatic restarts of a
 * looping timeline, which stay in the same run.
 */
final class CameraTimelinePlayEvent extends PlayerEvent implements Cancellable{
    use CancellableTrait;

    /**
     * Creates the event. {@see CameraTimeline::play()} calls this; plugins only listen.
     *
     * @param Player $player The player the timeline is played for.
     * @param CameraSession $session The session of the player.
     * @param CameraTimeline $timeline The timeline that is about to play.
     * @param ?TimelineRun $replacedRun The run that the new one replaces, or null if the session has no run.
     */
    public function __construct(
        Player $player,
        private readonly CameraSession $session,
        private readonly CameraTimeline $timeline,
        private readonly ?TimelineRun $replacedRun
    ){
        $this->player = $player;
    }

    /**
     * The camera session the timeline is about to play on.
     *
     * @return CameraSession The session that plays the timeline.
     */
    public function getSession() : CameraSession{
        return $this->session;
    }

    /**
     * The timeline that is about to be played.
     *
     * @return CameraTimeline The timeline that is about to be played.
     */
    public function getTimeline() : CameraTimeline{
        return $this->timeline;
    }

    /**
     * The run that is going on in the session and will be ended as replaced, or null if there is none.
     *
     * @return ?TimelineRun The run that will be ended as replaced, or null if no run is going on.
     */
    public function getReplacedRun() : ?TimelineRun{
        return $this->replacedRun;
    }
}
