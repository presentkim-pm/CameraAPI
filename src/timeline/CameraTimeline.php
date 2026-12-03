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

use kim\present\cameraapi\Camera;
use kim\present\cameraapi\command\CameraCommand;
use kim\present\cameraapi\command\DeferredCommand;
use kim\present\cameraapi\event\CameraTimelinePlayEvent;
use kim\present\cameraapi\event\CameraTimelineStopEvent;
use kim\present\cameraapi\session\CameraSession;
use pocketmine\player\Player;

/**
 * A reusable definition of a camera scene (cutscene): commands, waits and signal waits in order.
 *
 * Create one with {@see Camera::timeline()}, the entry point used by the documentation; `new CameraTimeline()` is the
 * same and stays available.
 *
 * A timeline does not play by itself. {@see play()} starts a {@see TimelineRun} for a player, so one timeline can run
 * for any number of players at the same time, and be played again after it ended.
 *
 * Example:
 * ```php
 * $timeline = Camera::timeline()
 *     ->setName("intro")
 *     ->step(CameraFade::create()->in(0.5))
 *     ->wait(0.5)
 *     ->step(CameraSet::preset(CameraPresetRegistry::PRESET_FREE)->position($pos))
 *     ->wait(5.0)
 *     ->step(CameraClear::create());
 *
 * $run = $timeline->play($player);
 * ```
 *
 * Timelines are joined with {@see include()} (the steps of another timeline in this one) and {@see then()} (another
 * timeline after this one). Playing a timeline from a step of another one ({@see call()}) replaces the running one.
 */
final class CameraTimeline{

    private const TICKS_PER_SECOND = 20;
    /** How many runs one play() ends before it gives up, see {@see play()}. */
    private const MAX_REPLACED_RUNS = 16;

    /**
     * What this timeline does, in order. Each entry writes itself into a {@see TimelinePlan}.
     *
     * @var list<\Closure(TimelinePlan) : void>
     */
    private array $parts = [];
    /** @var list<CameraTimeline> */
    private array $includes = [];
    private ?CameraTimeline $next = null;
    private ?string $name = null;
    private bool $loop = false;

    /** Creates an empty timeline. {@see \kim\present\cameraapi\Camera::timeline()} does the same. */
    public function __construct(){}

    /**
     * Sets a name for this timeline, used in log messages.
     *
     * @param string $name The name.
     *
     * @return self For chaining.
     */
    public function setName(string $name) : self{
        $this->name = $name;
        return $this;
    }

    /**
     * Returns the name given with {@see setName()}, or null.
     *
     * @return ?string The name of the timeline, or null if it has none.
     */
    public function getName() : ?string{
        return $this->name;
    }

    /**
     * Adds a delay before the next step runs.
     *
     * A wait at the end of a timeline is not run, unless the timeline loops ({@see loop()}) or continues with
     * {@see then()}: the run then ends only after it.
     *
     * @param float $seconds Delay in seconds, 0 or more. Rounded to the nearest tick (0.05 seconds).
     *
     * @return self For chaining.
     * @throws \InvalidArgumentException If the delay is negative, NaN or infinite.
     * @throws \LogicException           If {@see then()} was already called.
     */
    public function wait(float $seconds) : self{
        if(!is_finite($seconds) || $seconds < 0.0){
            throw new \InvalidArgumentException("Wait seconds must be a finite number of 0 or more, got " . $seconds);
        }
        $this->assertOpen();
        $this->parts[] = static function(TimelinePlan $plan) use ($seconds) : void{
            $plan->wait($seconds);
        };
        return $this;
    }

    /**
     * Pauses the timeline at this point until a specific signal is emitted ({@see TimelineRun::emitSignal()} or
     * {@see CameraSession::emitSignal()}).
     *
     * The pause starts when the timeline reaches this point, i.e. after the waits before it have elapsed. A signal
     * that was emitted before that is remembered by the run and resumes it as soon as the point is reached. Remembered
     * signals belong to the run: they are dropped when it ends, and a new run starts without any.
     *
     * Subsequent steps are scheduled relative to the moment the timeline resumes (the logical time is reset for the
     * next chunk).
     *
     * @param string $signalName The name of the signal to wait for.
     *
     * @return self For chaining.
     * @throws \LogicException If {@see then()} was already called.
     */
    public function waitUntil(string $signalName) : self{
        $this->assertOpen();
        $this->parts[] = static function(TimelinePlan $plan) use ($signalName) : void{
            $plan->signal($signalName);
        };
        return $this;
    }

    /**
     * Adds a step that runs your own code at the current time offset.
     *
     * An exception thrown by the closure is logged and ends the run with
     * {@see CameraTimelineStopEvent::REASON_ERROR}. Playing another timeline from the closure replaces this run, and
     * the steps of this run that come after are not run.
     *
     * @param \Closure(CameraSession) : mixed $action Callback receiving the camera session of the player. Its return
     *                                                value is ignored, so an arrow function such as
     *                                                `fn(CameraSession $s) => $s->apply(...)` works.
     *
     * For a command whose values must be calculated when the step runs (a random offset on every lap of a loop), use
     * {@see step()} with a {@see DeferredCommand} instead of building the command in this closure.
     *
     * @see DeferredCommand
     *
     * @return self For chaining.
     * @throws \LogicException If {@see then()} was already called.
     */
    public function call(\Closure $action) : self{
        $this->assertOpen();
        $this->parts[] = static function(TimelinePlan $plan) use ($action) : void{
            $plan->action($action);
        };
        return $this;
    }

    /**
     * Adds a step that applies commands to the session at the current time offset.
     *
     * The commands are applied in the given order, within the same tick. The registry entries they need (see
     * {@see CameraCommand::getRequirements()}) are checked by {@see play()}, so they may still be registered after
     * the timeline has been built.
     *
     * A command is built once, when the timeline is built. For values that must be calculated each time the step runs,
     * pass a {@see DeferredCommand}.
     *
     * @see DeferredCommand
     *
     * @param CameraCommand ...$commands The commands to apply.
     *
     * @return self For chaining.
     * @throws \LogicException If {@see then()} was already called.
     */
    public function step(CameraCommand ...$commands) : self{
        $this->assertOpen();
        $this->parts[] = static function(TimelinePlan $plan) use ($commands) : void{
            foreach($commands as $command){
                foreach($command->getRequirements() as $requirement){
                    $plan->require($requirement);
                }
            }
            $plan->action(static function(CameraSession $session) use ($commands) : void{
                $session->apply(...$commands);
            });
        };
        return $this;
    }

    /**
     * Adds the steps of another timeline at this position, as if they had been written here: its waits and signal
     * waits count, and what follows continues after its last wait.
     *
     * The other timeline is read when this timeline is played, so changes made to it later are included. Its
     * {@see loop()} flag and its {@see then()} timeline are ignored, a looping timeline is included once.
     *
     * @param CameraTimeline $timeline The timeline to include.
     *
     * @return self For chaining.
     * @throws \InvalidArgumentException If the timeline is this timeline, or includes this timeline.
     * @throws \LogicException           If {@see then()} was already called.
     */
    public function include(CameraTimeline $timeline) : self{
        $this->assertOpen();
        if($timeline === $this || $timeline->includesTimeline($this)){
            throw new \InvalidArgumentException(
                "A timeline cannot include itself, directly or through other timelines"
            );
        }
        $this->includes[] = $timeline;
        $this->parts[] = static function(TimelinePlan $plan) use ($timeline) : void{
            $plan->enter($timeline);
            foreach($timeline->parts as $part){
                $part($plan);
            }
            $plan->leave($timeline);
        };
        return $this;
    }

    /**
     * Plays another timeline when this one has run all of its steps.
     *
     * This ends the timeline: the run finishes normally ({@see \kim\present\cameraapi\event\CameraTimelineFinishEvent}
     * is called, the run is not replaced), then the other timeline is played as a new run through {@see play()}, so
     * {@see CameraTimelinePlayEvent} is called for it and a listener can cancel it. It is not played when the run is
     * stopped or fails. No step can be added after this call.
     *
     * The presets of the whole chain were checked when the first timeline was played. If playing the next timeline
     * fails anyway (a preset was unregistered in the meantime, or a listener threw), nothing is thrown to the code
     * that ended the run: the failure is only written to the server log, and the session has no run afterwards. A
     * listener that cancels {@see CameraTimelinePlayEvent} ends the chain silently.
     *
     * Use it to continue with a different timeline, for example `$intro->then($main)`.
     *
     * @param CameraTimeline $timeline The timeline to play next.
     *
     * @return self For chaining.
     * @throws \LogicException If this timeline loops (it never ends), or {@see then()} was already called.
     */
    public function then(CameraTimeline $timeline) : self{
        $this->assertOpen();
        if($this->loop){
            throw new \LogicException("A looping timeline never ends, so it cannot continue with then()");
        }
        $this->next = $timeline;
        return $this;
    }

    /**
     * Enables or disables looping this timeline. When enabled, the sequence restarts after its last step, in the same
     * run, until the run is stopped.
     *
     * A lap that takes time (a {@see wait()}) restarts after its trailing wait. A lap that only waits for signals
     * ({@see waitUntil()}) takes as long as the signal needs: it restarts on the tick after its last step, so the
     * timeline runs one lap per signal. A lap with neither takes no time, it would restart in the same tick for
     * ever, so it runs once and finishes.
     *
     * Signals that arrive while the run is not waiting for them are remembered, and a restart keeps them: a signal
     * emitted during the trailing wait of a lap is used by the next lap. They are dropped when the run ends.
     *
     * @param bool $loop Whether to loop.
     *
     * @return self For chaining.
     * @throws \LogicException If {@see then()} was already called, because a looping timeline never ends.
     */
    public function loop(bool $loop = true) : self{
        if($loop && $this->next !== null){
            throw new \LogicException("A timeline that continues with then() cannot loop");
        }
        $this->loop = $loop;
        return $this;
    }

    /**
     * Whether this timeline restarts when it reaches its end.
     */
    public function isLoop() : bool{
        return $this->loop;
    }

    /**
     * Plays the timeline for a player and returns the run, which can be stopped or asked whether it still runs.
     *
     * Steps at the start of the timeline run before this method returns, so the run may have ended already. The run
     * that is currently playing for the session is replaced ({@see CameraTimelineStopEvent::REASON_REPLACED}). If a
     * listener of that stop event plays yet another timeline on the session, that run is replaced as well, so the
     * session never has more than one running run.
     * Steps that fail while the timeline is running are logged and end that run only.
     *
     * @param Player|CameraSession $player The player, or the session of the player.
     *
     * @return TimelineRun|null The run, or null when {@see CameraTimelinePlayEvent} was cancelled or the player is
     *                          offline or disconnected. No event is called for a player who is gone.
     * @throws \LogicException            If the CameraAPI plugin is not enabled, or listeners of
     *                                    {@see CameraTimelineStopEvent} keep playing timelines on the session.
     * @throws \InvalidArgumentException  If a camera, aim assist or HUD preset used by the timeline, by a timeline
     *                                    included in it or by a timeline that follows it with {@see then()} is not
     *                                    registered. Nothing has been played then.
     */
    public function play(Player|CameraSession $player) : ?TimelineRun{
        TimelineHost::plugin();
        $plan = $this->plan();
        $session = $player instanceof CameraSession ? $player : Camera::of($player);
        $target = $session->getPlayer();
        if($target === null || !$target->isConnected()){
            // Nothing can be sent to this player, so no event is called and no run is created
            return null;
        }

        $event = new CameraTimelinePlayEvent($target, $session, $this, $session->getRun());
        $event->call();
        if($event->isCancelled()){
            return null;
        }

        // A stop listener may play another timeline on the session, which would then be a second run. So the old runs
        // are ended until none is left, and only then is the new run tracked: the session has one running run.
        for($replaced = 0; ($old = $session->getRun()) !== null; ++$replaced){
            if($replaced >= self::MAX_REPLACED_RUNS){
                throw new \LogicException(
                    "Listeners of CameraTimelineStopEvent keep playing timelines on the session, " .
                    "the run cannot be replaced"
                );
            }
            $old->end(CameraTimelineStopEvent::REASON_REPLACED);
        }

        $run = new TimelineRun($session, $this, $plan);
        $session->internals()->trackRun($run);
        $run->begin();
        return $run;
    }

    /**
     * Writes the timeline into a plan and checks that every registry entry it needs is registered, for this timeline
     * and the ones that follow it.
     *
     * @throws \InvalidArgumentException If a preset is not registered.
     */
    private function plan() : TimelinePlan{
        $first = $this->write();
        $problems = [];
        $visited = [spl_object_id($this) => true];
        $plan = $first;
        $timeline = $this;
        while(true){
            foreach($plan->getRequirements() as $requirement){
                if(!$requirement->isRegistered()){
                    $problems[] = $requirement->describe();
                }
            }
            $timeline = $timeline->next;
            if($timeline === null || isset($visited[spl_object_id($timeline)])){
                break;
            }
            $visited[spl_object_id($timeline)] = true;
            $plan = $timeline->write();
        }
        if($problems !== []){
            throw new \InvalidArgumentException(
                "Timeline uses unregistered presets, register them before playing: " . implode("; ", $problems)
            );
        }
        return $first;
    }

    private function write() : TimelinePlan{
        $plan = new TimelinePlan();
        $plan->enter($this);
        foreach($this->parts as $part){
            $part($plan);
        }
        $plan->leave($this);
        return $plan;
    }

    private function includesTimeline(CameraTimeline $other) : bool{
        foreach($this->includes as $included){
            if($included === $other || $included->includesTimeline($other)){
                return true;
            }
        }
        return false;
    }

    /**
     * @throws \LogicException If {@see then()} was already called.
     */
    private function assertOpen() : void{
        if($this->next !== null){
            throw new \LogicException("then() must be the last call on a timeline, nothing can be added after it");
        }
    }

    /**
     * Returns the timeline that is played after this one, see {@see then()}.
     *
     * @internal Used by {@see TimelineRun}.
     */
    public function getNext() : ?CameraTimeline{
        return $this->next;
    }

    /**
     * @internal Used by {@see TimelineRun}.
     */
    public static function toTicks(float $seconds) : int{
        return (int) round($seconds * self::TICKS_PER_SECOND);
    }
}
