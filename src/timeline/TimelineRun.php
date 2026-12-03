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

use kim\present\cameraapi\event\CameraTimelineFinishEvent;
use kim\present\cameraapi\event\CameraTimelineStopEvent;
use kim\present\cameraapi\session\CameraSession;
use pocketmine\scheduler\ClosureTask;
use pocketmine\scheduler\Task;
use pocketmine\scheduler\TaskHandler;
use pocketmine\scheduler\TaskScheduler;

/**
 * One playback of a {@see CameraTimeline} for one player, returned by {@see CameraTimeline::play()}.
 *
 * A run owns its scheduled steps and the signals it waits for, so runs never share state: playing the same timeline
 * for two players, or twice for one player, gives separate runs. A session has at most one current run
 * ({@see CameraSession::getRun()}); playing another timeline for it ends the current run with
 * {@see CameraTimelineStopEvent::REASON_REPLACED}.
 *
 * A run ends once, either by running all of its steps (it finishes, see
 * {@see \kim\present\cameraapi\event\CameraTimelineFinishEvent}) or by being stopped, replaced or failing (see
 * {@see CameraTimelineStopEvent}). After that {@see isRunning()} is false for good.
 */
final class TimelineRun{

    /** @var list<TaskHandler<covariant Task>> */
    private array $tasks = [];
    private bool $running = true;
    private bool $loop;
    private ?string $waitingSignal = null;
    /** @var array<int, array{float, (\Closure(CameraSession) : mixed)|string}> */
    private array $pausedQueue = [];
    /** @var array<string, true> Signals emitted while the run was not waiting for them */
    private array $latchedSignals = [];

    /**
     * @param CameraSession $session  The session the run plays on.
     * @param CameraTimeline $timeline The timeline that is played.
     * @param TimelinePlan   $plan     The steps of the timeline.
     *
     * @internal Runs are created by {@see CameraTimeline::play()}.
     */
    public function __construct(
        private readonly CameraSession $session,
        private readonly CameraTimeline $timeline,
        private readonly TimelinePlan $plan
    ){
        $this->loop = $timeline->isLoop();
    }

    /**
     * Returns the timeline this run plays.
     *
     * @return CameraTimeline The timeline of this run.
     */
    public function getTimeline() : CameraTimeline{
        return $this->timeline;
    }

    /**
     * Returns the session this run plays on.
     *
     * @return CameraSession The session this run belongs to.
     */
    public function getSession() : CameraSession{
        return $this->session;
    }

    /**
     * Whether the run has steps left to run or waits for a signal. It is false once the run finished, was stopped,
     * was replaced or failed.
     */
    public function isRunning() : bool{
        return $this->running;
    }

    /**
     * Returns the name of the signal the run is waiting for, or null if it is not waiting.
     *
     * @return ?string The name of the signal the run is waiting for, or null if it is not waiting for one.
     */
    public function getWaitingSignal() : ?string{
        return $this->waitingSignal;
    }

    /**
     * Stops the run: its scheduled steps are cancelled and {@see CameraTimelineStopEvent} is called with
     * {@see CameraTimelineStopEvent::REASON_STOPPED}. Does nothing if the run is not running anymore.
     *
     * The state the steps already applied to the camera is left as it is, use {@see CameraSession::reset()} or a
     * clearing command to undo it.
     */
    public function stop() : void{
        $this->end(CameraTimelineStopEvent::REASON_STOPPED);
    }

    /**
     * Emits a signal to this run. If the run is waiting for it ({@see CameraTimeline::waitUntil()}), it resumes
     * where it paused.
     *
     * Otherwise the signal is remembered, so a run that has not reached its wait yet resumes as soon as it gets there.
     * That includes a looping run that is in the trailing wait of a lap: its next lap uses the signal. Remembered
     * signals are dropped when the run ends, not when a loop restarts. A signal is remembered once, however often it
     * was emitted. Does nothing if the run is not running anymore.
     *
     * @param string $signalName The name of the signal.
     *
     * @return self For chaining.
     */
    public function emitSignal(string $signalName) : self{
        if(!$this->running){
            return $this;
        }
        if($this->waitingSignal !== $signalName){
            $this->latchedSignals[$signalName] = true;
            return $this;
        }

        $queue = $this->pausedQueue;
        $this->waitingSignal = null;
        $this->pausedQueue = [];
        $this->playFrom($queue);
        return $this;
    }

    /**
     * Ends the run without finishing it and calls {@see CameraTimelineStopEvent}.
     *
     * @param CameraTimelineStopEvent::REASON_* $reason Why the run ends.
     *
     * @return bool Whether the run was running, i.e. whether the event was called.
     *
     * @internal Called by {@see CameraTimeline}, {@see CameraSession} and the session manager.
     */
    public function end(string $reason) : bool{
        if(!$this->running){
            return false;
        }
        $this->running = false;
        $this->cancelTasks();
        $this->session->internals()->untrackRun($this);
        $player = $this->session->getPlayer();
        if($player !== null){
            (new CameraTimelineStopEvent($player, $this, $reason))->call();
        }
        return true;
    }

    /**
     * Runs the steps at the start of the timeline and schedules the others.
     *
     * @internal Called by {@see CameraTimeline::play()}.
     */
    public function begin() : void{
        $queue = $this->plan->getQueue();
        $this->playFrom($queue);
    }

    /**
     * Plays steps from the queue until a signal wait is encountered or the queue is exhausted. A signal wait pauses
     * the run when its offset is reached, not when the queue is started.
     *
     * Steps that share a tick are run by a single scheduled task in the order they were added, and a loop restart
     * runs after the last of them.
     *
     * @param array<int, array{float, (\Closure(CameraSession) : mixed)|string}> $queue
     */
    private function playFrom(array $queue) : void{
        $scheduler = TimelineHost::plugin()->getScheduler();
        /** @var array<int, list<\Closure(CameraSession) : mixed>> $groups tick => steps in order */
        $groups = [];
        $waitingSignal = null;
        $offset = 0.0;
        while(($item = array_shift($queue)) !== null){
            [$offset, $action] = $item;
            if(is_string($action)){
                $waitingSignal = $action;
                break;
            }
            $groups[CameraTimeline::toTicks($offset)][] = $action;
        }

        if($waitingSignal !== null){
            // The pause begins when the chunk reaches the signal, after the steps before it. A signal emitted earlier
            // is remembered by the run and resumes right away.
            $paused = $queue;
            $groups[CameraTimeline::toTicks($offset)][] = function() use ($waitingSignal, $paused) : void{
                $this->reachSignal($waitingSignal, $paused);
            };
        }
        ksort($groups);

        // Only the last chunk (everything after the final waitUntil(), or the whole timeline when there are no
        // signals) is still running at this point, so the restart must wait for that chunk's length only.
        $restartTick = null;
        $takesTime = $this->plan->getLengthSeconds() > 0.0 || $this->plan->hasSignalWait();
        if($waitingSignal === null && $this->loop && $takesTime){
            $restartTick = max(1, CameraTimeline::toTicks($this->plan->getTailSeconds()));
        }
        // The last group of the last chunk ends the run, unless it restarts
        $ends = $waitingSignal === null && $restartTick === null;

        // A wait at the end only matters when something follows: the run ends when it has elapsed, not at the last step
        $endTick = null;
        $next = $this->timeline->getNext();
        if($ends && $next !== null){
            $tailTick = CameraTimeline::toTicks($this->plan->getTailSeconds());
            if($tailTick > ($groups === [] ? 0 : array_key_last($groups))){
                $endTick = $tailTick;
                $ends = false;
            }
        }

        $immediate = $groups[0] ?? [];
        unset($groups[0]);
        $lastTick = $groups === [] ? null : array_key_last($groups);
        $completed = $this->runActions($immediate);
        if($ends && $groups === []){
            if($completed){
                $this->finish(null);
            }
            return;
        }
        if(!$completed){
            return;
        }
        foreach($groups as $tick => $actions){
            $restart = $tick === $restartTick;
            $this->schedule($scheduler, $tick, $actions, $restart, $ends && $tick === $lastTick);
            if($restart){
                $restartTick = null;
            }
        }
        if($restartTick !== null){
            $this->schedule($scheduler, $restartTick, [], true, false);
        }
        if($endTick !== null){
            $this->schedule($scheduler, $endTick, [], false, true);
        }
    }

    /**
     * @param array<int, array{float, (\Closure(CameraSession) : mixed)|string}> $remaining The queue after the wait.
     */
    private function reachSignal(string $signalName, array $remaining) : void{
        if(isset($this->latchedSignals[$signalName])){
            unset($this->latchedSignals[$signalName]);
            $this->playFrom($remaining);
            return;
        }
        $this->waitingSignal = $signalName;
        $this->pausedQueue = $remaining;
    }

    /**
     * Schedules one task that runs all the steps of a tick and then, when requested, restarts a looping timeline or
     * ends the run.
     *
     * @param list<\Closure(CameraSession) : mixed> $actions
     */
    private function schedule(TaskScheduler $scheduler, int $tick, array $actions, bool $restart, bool $ends) : void{
        /** @var TaskHandler<covariant Task>|null $handler */
        $handler = null;
        $task = function() use ($actions, $restart, $ends, &$handler) : void{
            try{
                $player = $this->session->getPlayer();
                if(!$this->running){
                    return;
                }
                if($player === null || !$player->isConnected()){
                    // The player left without the session closing the run, so no step can reach them anymore
                    $this->end(CameraTimelineStopEvent::REASON_QUIT);
                    return;
                }
                $completed = $this->runActions($actions);
                if($completed && $ends){
                    $this->finish($handler);
                }elseif($completed && $restart){
                    $this->playFrom($this->plan->getQueue());
                }
            }finally{
                // The handler holds this closure through its task, so drop the reference that points back at it
                $handler = null;
            }
        };
        $handler = $scheduler->scheduleDelayedTask(new ClosureTask($task), $tick);
        $this->tasks = array_values(array_filter(
            $this->tasks,
            static fn(TaskHandler $other) : bool => !$other->isCancelled()
        ));
        $this->tasks[] = $handler;
    }

    /**
     * Runs the steps in order. A failing step is logged and ends this run with
     * {@see CameraTimelineStopEvent::REASON_ERROR}.
     *
     * An {@see \Error} is a programming mistake and stays visible: the run is ended with the same reason, so it
     * does not stay as a run that never continues, and the error is thrown again.
     *
     * Stops early, without an error, when a step ended the run: by stopping it, or by playing another timeline.
     *
     * @param list<\Closure(CameraSession) : mixed> $actions
     *
     * @return bool Whether all steps ran and the run is still going.
     */
    private function runActions(array $actions) : bool{
        foreach($actions as $action){
            if(!$this->running){
                return false;
            }
            try{
                $action($this->session);
            }catch(\Exception $e){
                $logger = TimelineHost::logger();
                $name = $this->timeline->getName();
                $logger?->error(
                    "Camera timeline " . ($name === null ? "" : "\"$name\" ") . "for " .
                    ($this->session->getPlayer()?->getName() ?? "unknown player") .
                    " was stopped because a step failed: " . $e->getMessage()
                );
                $logger?->logException($e);
                $this->end(CameraTimelineStopEvent::REASON_ERROR);
                return false;
            }catch(\Error $e){
                $this->end(CameraTimelineStopEvent::REASON_ERROR);
                throw $e;
            }
        }
        return $this->running;
    }

    /**
     * Ends a run that ran its last step. {@see CameraTimelineFinishEvent} is called, then the timeline set with
     * {@see CameraTimeline::then()} is played as a new run.
     *
     * @param TaskHandler<covariant Task>|null $handler The task that ran the last step, if it was scheduled.
     */
    private function finish(?TaskHandler $handler) : void{
        if(!$this->running){
            return;
        }
        $this->running = false;
        $this->tasks = array_values(array_filter(
            $this->tasks,
            static fn(TaskHandler $task) : bool => $task !== $handler && !$task->isCancelled()
        ));
        $this->cancelTasks();
        $this->session->internals()->untrackRun($this);
        $player = $this->session->getPlayer();
        if($player === null){
            return;
        }
        // A looping run only gets here when a lap takes no time (no wait), so it would restart in the same tick for
        // ever. It runs that one lap and finishes instead.
        (new CameraTimelineFinishEvent($player, $this))->call();

        $next = $this->timeline->getNext();
        if($next === null){
            return;
        }
        try{
            $next->play($this->session);
        }catch(\Exception $e){
            $logger = TimelineHost::logger();
            $logger?->error(
                "Camera timeline for " . $player->getName() . " could not continue with the next timeline: " .
                $e->getMessage()
            );
            $logger?->logException($e);
        }
    }

    private function cancelTasks() : void{
        foreach($this->tasks as $task){
            if(!$task->isCancelled()){
                $task->cancel();
            }
        }
        $this->tasks = [];
        $this->waitingSignal = null;
        $this->pausedQueue = [];
        $this->latchedSignals = [];
    }
}
