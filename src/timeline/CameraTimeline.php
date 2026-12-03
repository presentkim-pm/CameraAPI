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

use kim\present\cameraapi\aimassist\AimAssistPresetRegistry;
use kim\present\cameraapi\Camera;
use kim\present\cameraapi\camera\builder\CameraFadeBuilder;
use kim\present\cameraapi\camera\builder\CameraFogBuilder;
use kim\present\cameraapi\camera\builder\CameraFovBuilder;
use kim\present\cameraapi\camera\builder\CameraSetBuilder;
use kim\present\cameraapi\camera\builder\CameraSplineBuilder;
use kim\present\cameraapi\camera\builder\CameraTargetBuilder;
use kim\present\cameraapi\camera\builder\CameraValueGuard;
use kim\present\cameraapi\camera\preset\CameraPresetRegistry;
use kim\present\cameraapi\event\CameraTimelineFinishEvent;
use kim\present\cameraapi\event\CameraTimelinePlayEvent;
use kim\present\cameraapi\event\CameraTimelineStopEvent;
use kim\present\cameraapi\hud\HudPresetRegistry;
use kim\present\cameraapi\session\CameraSession;
use pocketmine\entity\Entity;
use pocketmine\network\mcpe\protocol\CameraShakePacket;
use pocketmine\network\mcpe\protocol\ClientboundControlSchemeSetPacket;
use pocketmine\player\Player;
use pocketmine\scheduler\ClosureTask;
use pocketmine\scheduler\Task;
use pocketmine\scheduler\TaskHandler;
use pocketmine\scheduler\TaskScheduler;

/**
 * A reusable timeline for sequencing camera instructions.
 *
 * This class allows you to create complex camera scenes (cutscenes) by queuing
 * various instructions (set, fade, spline, wait, etc.) and playing them back
 * for a specific player.
 *
 * Example:
 * ```php
 * $timeline = new CameraTimeline();
 * $timeline
 *     ->fade(fn($b) => $b->in(0.5))
 *     ->wait(0.5)
 *     ->set(fn($b) => $b->preset("minecraft:free")->position($pos))
 *     ->wait(5.0)
 *     ->clear();
 *
 * $timeline->play($player);
 * ```
 */
final class CameraTimeline{

    private const TICKS_PER_SECOND = 20;

    /** @var \WeakMap<CameraSession, CameraTimeline>|null Timeline most recently started on each session */
    private static ?\WeakMap $playing = null;

    /**
     * Recorded steps as [offset in seconds within the current chunk, action]. An action that is a string is the name
     * of a signal to wait for ({@see waitUntil()}), a closure is a regular step.
     *
     * @var array<int, array{float, (\Closure(CameraSession): mixed)|string}>
     */
    private array $queue = [];
    /** @var array<string, string> lowercase name => name of camera presets that must be registered on play() */
    private array $requiredCameraPresets = [];
    /** @var array<string, string> lowercase name => name of aim assist presets that must be registered on play() */
    private array $requiredAimAssistPresets = [];
    /** @var array<string, string> lowercase name => name of HUD presets that must be registered on play() */
    private array $requiredHudPresets = [];
    /**
     * Total logical timeline length in seconds (sum of all explicit waits).
     *
     * This is used for loop timing when {@see setLoop()} is enabled.
     */
    private float $timelineLengthSeconds = 0.0;
    /**
     * Logical time cursor (in seconds) within the current "chunk" of the
     * timeline. A chunk is a sequence of actions between {@see waitUntil()}
     * signal boundaries.
     *
     * This value is used when recording actions into the internal queue so
     * that segments after a signal can be scheduled relative to the moment
     * the signal is emitted.
     */
    private float $chunkCursorSeconds = 0.0;
    private bool $loop = false;

    public function __construct(){}

    /**
     * Adds a delay before the next instruction executes.
     *
     * @param float $seconds Delay in seconds (not negative).
     *
     * @return self
     * @throws \InvalidArgumentException If the delay is negative, NaN or infinite.
     */
    public function wait(float $seconds) : self{
        if(!is_finite($seconds) || $seconds < 0.0){
            throw new \InvalidArgumentException("Wait seconds must be a finite number of 0 or more, got " . $seconds);
        }
        $this->timelineLengthSeconds += $seconds;
        $this->chunkCursorSeconds += $seconds;
        return $this;
    }

    /**
     * Pauses the timeline at this point until a specific signal is emitted for the session.
     *
     * The pause starts when the timeline reaches this point, i.e. after the waits before it have elapsed. A signal
     * that was emitted before that is remembered and resumes the timeline as soon as the point is reached. Remembered
     * signals are dropped when the timeline stops, is replaced or ends.
     *
     * Subsequent actions are scheduled relative to the moment the timeline resumes (i.e. the logical time is reset
     * for the next chunk).
     *
     * @param string $signalName The name of the signal to wait for.
     *
     * @return self
     */
    public function waitUntil(string $signalName) : self{
        $this->queue[] = [$this->chunkCursorSeconds, $signalName];
        $this->chunkCursorSeconds = 0.0;
        return $this;
    }

    /**
     * Adds a custom action to the timeline at the current time offset.
     *
     * @param \Closure(CameraSession): mixed $action Callback receiving the player's camera session
     *
     * @return self For chaining.
     */
    public function add(\Closure $action) : self{
        $this->queue[] = [$this->chunkCursorSeconds, $action];
        return $this;
    }

    /**
     * Enables or disables looping this timeline. When enabled, the full
     * sequence will automatically restart after it finishes, until the
     * underlying CameraSession is stopped.
     *
     * @param bool $loop
     *
     * @return self
     */
    public function setLoop(bool $loop = true) : self{
        $this->loop = $loop;
        return $this;
    }

    /**
     * Adds a 'Camera Set' instruction to the timeline.
     *
     * @param \Closure(CameraSetBuilder): mixed $setup Callback to configure the builder.
     *
     * @return self
     */
    public function set(\Closure $setup) : self{
        return $this->add(function(CameraSession $session) use ($setup){
            $builder = new CameraSetBuilder($session);
            $setup($builder);
            $builder->send();
        });
    }

    /**
     * Adds a 'Camera Fade' instruction to the timeline.
     *
     * @param \Closure(CameraFadeBuilder): mixed $setup Callback to configure the builder.
     *
     * @return self
     */
    public function fade(\Closure $setup) : self{
        return $this->add(function(CameraSession $session) use ($setup){
            $builder = new CameraFadeBuilder($session);
            $setup($builder);
            $builder->send();
        });
    }

    /**
     * Adds a 'Camera Target' instruction to the timeline.
     *
     * @param \Closure(CameraTargetBuilder): mixed $setup Callback to configure the builder.
     *
     * @return self
     */
    public function target(\Closure $setup) : self{
        return $this->add(function(CameraSession $session) use ($setup){
            $builder = new CameraTargetBuilder($session);
            $setup($builder);
            $builder->send();
        });
    }

    /**
     * Adds a 'Camera FOV' instruction to the timeline.
     *
     * @param \Closure(CameraFovBuilder): mixed $setup Callback to configure the builder.
     *
     * @return self
     */
    public function fov(\Closure $setup) : self{
        return $this->add(function(CameraSession $session) use ($setup){
            $builder = new CameraFovBuilder($session);
            $setup($builder);
            $builder->send();
        });
    }

    /**
     * Adds a 'Fog' instruction to the timeline.
     *
     * @param \Closure(CameraFogBuilder): mixed $setup Callback to configure the builder.
     *
     * @return self
     */
    public function fog(\Closure $setup) : self{
        return $this->add(function(CameraSession $session) use ($setup){
            $builder = new CameraFogBuilder($session);
            $setup($builder);
            $builder->send();
        });
    }

    /**
     * Adds a 'Camera Spline' instruction to the timeline.
     *
     * @param \Closure(CameraSplineBuilder): mixed $setup Callback to configure the builder.
     *
     * @return self
     */
    public function spline(\Closure $setup) : self{
        return $this->add(function(CameraSession $session) use ($setup){
            $builder = new CameraSplineBuilder($session);
            $setup($builder);
            $builder->send();
        });
    }

    /**
     * Adds a camera shake effect to the timeline.
     *
     * @param float $intensity Shake intensity, finite and 0 or more.
     * @param float $duration  Duration in seconds, finite and 0 or more.
     * @param int   $type      {@see CameraShakePacket::TYPE_POSITIONAL} or {@see CameraShakePacket::TYPE_ROTATIONAL}.
     *
     * @return self
     *
     * @throws \InvalidArgumentException If the intensity or duration is negative, NaN or infinite, or the type is
     *                                   unknown.
     */
    public function shake(float $intensity = 0.5, float $duration = 1.0, int $type = CameraShakePacket::TYPE_POSITIONAL
    ) : self{
        CameraValueGuard::nonNegative($intensity, "Camera shake intensity");
        CameraValueGuard::nonNegative($duration, "Camera shake duration");
        CameraValueGuard::shakeType($type);
        return $this->add(function(CameraSession $session) use ($intensity, $duration, $type){
            $session->shake($intensity, $duration, $type);
        });
    }

    /**
     * Adds a command to stop camera shake.
     *
     * @param int $type {@see CameraShakePacket::TYPE_POSITIONAL} or {@see CameraShakePacket::TYPE_ROTATIONAL}.
     *
     * @return self
     *
     * @throws \InvalidArgumentException If the type is unknown.
     */
    public function stopShake(int $type = CameraShakePacket::TYPE_POSITIONAL) : self{
        CameraValueGuard::shakeType($type);
        return $this->add(function(CameraSession $session) use ($type){
            $session->stopShake($type);
        });
    }

    /**
     * Adds a control scheme instruction to the timeline (sends the packet at this point).
     * Use packets from {@see ControlSchemePackets}.
     *
     * @param ClientboundControlSchemeSetPacket $packet Packet from ControlSchemePackets (e.g.
     *                                                  ControlSchemePackets::CAMERA_RELATIVE())
     *
     * @return self
     */
    public function controlScheme(ClientboundControlSchemeSetPacket $packet) : self{
        return $this->add(function(CameraSession $session) use ($packet) : void{
            $session->controlScheme()->send($packet);
        });
    }

    /**
     * Adds an instruction to attach the camera to the given entity or runtime ID at this point in the timeline (e.g.
     * POV spectator). When an entity is passed, it should still exist when this step runs; when an int is passed, it
     * is used as the runtime ID as-is.
     *
     * Note: For the attachment to have visible effect, the active camera preset must support entity attachment,
     * such as "minecraft:follow_orbit" or "minecraft:fixed_boom".
     *
     * @param Entity|int $entityOrRuntimeId The entity to attach to, or the entity runtime ID directly.
     *
     * @return self
     */
    public function attachToEntity(Entity|int $entityOrRuntimeId) : self{
        return $this->add(function(CameraSession $session) use ($entityOrRuntimeId) : void{
            $session->attachToEntity($entityOrRuntimeId);
        });
    }

    /**
     * Adds an instruction to detach the camera from the current entity at this point in the timeline.
     *
     * @return self
     */
    public function detachFromEntity() : self{
        return $this->add(function(CameraSession $session) : void{
            $session->detachFromEntity();
        });
    }

    /**
     * Adds a 'Clear' instruction to reset the camera.
     *
     * @return self
     */
    public function clear() : self{
        return $this->add(function(CameraSession $session){
            $session->clear();
        });
    }

    /**
     * Declares that this timeline needs a camera preset, which is checked by {@see play()}.
     *
     * The parser records the presets of its steps this way. It can also be used for presets that are only referenced
     * inside custom steps. Registration is not checked here, so presets may still be registered after the timeline
     * has been built.
     *
     * @param string $name Name of the preset (case-insensitive).
     *
     * @return self
     */
    public function requireCameraPreset(string $name) : self{
        $this->requiredCameraPresets[strtolower($name)] = $name;
        return $this;
    }

    /**
     * Declares that this timeline needs an aim assist preset, which is checked by {@see play()}.
     *
     * @param string $identifier Identifier of the preset (case-insensitive).
     *
     * @return self
     */
    public function requireAimAssistPreset(string $identifier) : self{
        $this->requiredAimAssistPresets[strtolower($identifier)] = $identifier;
        return $this;
    }

    /**
     * Declares that this timeline needs a HUD preset, which is checked by {@see play()}.
     *
     * @param string $name Name of the preset (case-insensitive).
     *
     * @return self
     */
    public function requireHudPreset(string $name) : self{
        $this->requiredHudPresets[strtolower($name)] = $name;
        return $this;
    }

    /**
     * Plays actions from the given queue until a waiting signal is encountered or the queue is exhausted. A waiting
     * signal pauses the timeline when its offset is reached, not when the queue is started.
     *
     * Actions that share a tick are run by a single scheduled task in the order they were added, and a loop restart
     * runs after the last of them.
     *
     * @param CameraSession                                                      $session
     * @param array<int, array{float, (\Closure(CameraSession): mixed)|string}> $remainingQueue
     *
     * @internal Called by {@see play()} and {@see CameraSession::emitSignal()}.
     */
    public function playFromQueue(CameraSession $session, array &$remainingQueue) : void{
        $scheduler = TimelineHost::plugin()->getScheduler();
        $generation = $session->getTimelineGeneration();

        /** @var array<int, list<\Closure(CameraSession): mixed>> $groups tick => actions in order */
        $groups = [];
        $waitingSignal = null;
        while(($item = array_shift($remainingQueue)) !== null){
            [$offset, $action] = $item;
            if(is_string($action)){
                $waitingSignal = $action;
                break;
            }
            $groups[self::toTicks($offset)][] = $action;
        }
        if($waitingSignal !== null){
            // The pause begins when the chunk reaches the signal, after the steps before it. A signal emitted earlier
            // is remembered by the session and resumes right away.
            $paused = $remainingQueue;
            $groups[self::toTicks($offset)][] = function(CameraSession $session) use ($waitingSignal, $paused) : void{
                $session->reachSignal($waitingSignal, $paused, $this);
            };
        }
        ksort($groups);

        // Only the last chunk (everything after the final waitUntil(), or the whole timeline when there are no
        // signals) is still running at this point, so the restart must wait for that chunk's length only.
        $restartTick = null;
        if($waitingSignal === null && $this->loop && $this->timelineLengthSeconds > 0.0){
            $restartTick = max(1, self::toTicks($this->chunkCursorSeconds));
        }
        // The last group of the last chunk ends the timeline, unless it restarts
        $ends = $waitingSignal === null && $restartTick === null;
        $lastTick = $groups === [] ? null : array_key_last($groups);

        $immediate = $groups[0] ?? [];
        unset($groups[0]);
        // Steps at the start may play another timeline right away, e.g. to chain timelines: as in 2.0, the rest of
        // this timeline keeps going then. Only stop() or a failing step ends it.
        $stopCount = $session->getStopCount();
        $immediateRunning = static fn() : bool => $session->getStopCount() === $stopCount;
        $endsNow = $ends && $groups === [];
        $completed = $this->runActions($session, $immediate, $immediateRunning, $endsNow);
        if($endsNow){
            $this->finish($session, null, $completed);
            return;
        }
        if(!$completed){
            return;
        }
        $generation = $session->getTimelineGeneration();

        foreach($groups as $tick => $actions){
            $restart = $tick === $restartTick;
            $this->schedule($scheduler, $session, $tick, $actions, $restart, $ends && $tick === $lastTick, $generation);
            if($restart){
                $restartTick = null;
            }
        }
        if($restartTick !== null){
            $this->schedule($scheduler, $session, $restartTick, [], true, false, $generation);
        }
    }

    /**
     * Plays the timeline for the specified player.
     * This schedules queued instructions in chunks using the server scheduler.
     *
     * The timeline that is currently playing for the session is stopped first. Steps that fail while the timeline is
     * running are logged and stop the timeline of that session only.
     *
     * @param Player|CameraSession $player
     *
     * @return void
     * @throws \LogicException            If the CameraAPI plugin is not enabled.
     * @throws \InvalidArgumentException  If a camera, aim assist or HUD preset used by the timeline is not registered.
     */
    public function play(Player|CameraSession $player) : void{
        TimelineHost::plugin();
        $this->assertPresetsRegistered();

        $session = $player instanceof CameraSession ? $player : Camera::of($player);
        $target = $session->getPlayer();
        if($target === null){
            return;
        }

        // A timeline whose last step plays the next one is ending, not being replaced
        $replacing = $session->isTimelinePlaying() && !$session->isTimelineFinishing();
        $event = new CameraTimelinePlayEvent($target, $session, $this, $replacing);
        $event->call();
        if($event->isCancelled()){
            return;
        }

        if($replacing){
            $session->cancelTimelineTasks();
            self::callStopEvent($session, self::playing()[$session] ?? null, CameraTimelineStopEvent::REASON_REPLACED);
        }
        $this->start($session);
    }

    private function start(CameraSession $session) : void{
        $session->cancelTimelineTasks();
        self::playing()[$session] = $this;

        $queueCopy = $this->queue;
        $this->playFromQueue($session, $queueCopy);
    }

    /**
     * Schedules one task that runs all the actions of a tick and then, when requested, restarts a looping timeline or
     * ends the timeline.
     *
     * @param list<\Closure(CameraSession): mixed> $actions
     */
    private function schedule(
        TaskScheduler $scheduler,
        CameraSession $session,
        int $tick,
        array $actions,
        bool $restart,
        bool $ends,
        int $generation
    ) : void{
        /** @var TaskHandler<covariant Task>|null $handler */
        $handler = null;
        $run = function() use ($session, $actions, $restart, $ends, $generation, &$handler) : void{
            $player = $session->getPlayer();
            if($player === null || !$player->isConnected()){
                return;
            }
            $running = static fn() : bool => $session->getTimelineGeneration() === $generation;
            $completed = $this->runActions($session, $actions, $running, $ends);
            if($ends){
                $this->finish($session, $handler, $completed);
            }elseif($completed && $restart){
                $this->start($session);
            }
        };
        $handler = $scheduler->scheduleDelayedTask(new ClosureTask($run), $tick);
        $session->addTimelineTask($handler);
    }

    /**
     * Cleans up after a timeline that has run its last step and calls {@see CameraTimelineFinishEvent} when it ran to
     * the end and does not loop.
     *
     * @param TaskHandler<covariant Task>|null $handler The task that ran the last step, if it was scheduled.
     * @param bool                             $completed Whether every step of the last group ran.
     */
    private function finish(CameraSession $session, ?TaskHandler $handler, bool $completed) : void{
        $session->releaseTimelineTask($handler);
        // A step that played another timeline has handed the session over to it
        if((self::playing()[$session] ?? null) === $this){
            unset(self::playing()[$session]);
        }
        $player = $session->getPlayer();
        if($completed && !$this->loop && $player !== null){
            (new CameraTimelineFinishEvent($player, $session, $this))->call();
        }
    }

    /**
     * Runs the actions in order. A failing action is logged and stops this session's timeline.
     *
     * Only exceptions are handled: an {@see \Error} is a programming mistake and should stay visible.
     *
     * Stops early, without an error, when an action stopped the run (or replaced it, for scheduled steps).
     *
     * @param list<\Closure(CameraSession): mixed> $actions
     * @param \Closure() : bool                     $running Whether the run is still going
     * @param bool                                  $ends    Whether these are the last steps of the timeline. Its
     *                                                       last step may then play another timeline without
     *                                                       replacing this one, and the result tells whether all
     *                                                       steps ran, even if that last step handed over.
     *
     * @return bool Whether all actions ran and the run is still going.
     */
    private function runActions(CameraSession $session, array $actions, \Closure $running, bool $ends = false) : bool{
        $stopCount = $session->getStopCount();
        $last = array_key_last($actions);
        foreach($actions as $index => $action){
            if(!$running()){
                return false;
            }
            if($ends && $index === $last){
                $session->setTimelineFinishing(true);
            }
            try{
                $action($session);
            }catch(\Exception $e){
                $logger = TimelineHost::logger();
                $logger?->error(
                    "Camera timeline for " . ($session->getPlayer()?->getName() ?? "unknown player") .
                    " was stopped because a step failed: " . $e->getMessage()
                );
                $logger?->logException($e);
                $session->cancelTimelineTasks();
                self::callStopEvent($session, $this, CameraTimelineStopEvent::REASON_ERROR);
                return false;
            }
        }
        return $ends ? $session->getStopCount() === $stopCount : $running();
    }

    /**
     * Calls {@see CameraTimelineStopEvent} with {@see CameraTimelineStopEvent::REASON_STOPPED} for a timeline that is
     * stopped through {@see CameraSession::stop()}.
     *
     * @internal Called by {@see CameraSession::stop()}.
     */
    public static function onSessionStopped(CameraSession $session) : void{
        self::callStopEvent($session, self::playing()[$session] ?? null, CameraTimelineStopEvent::REASON_STOPPED);
    }

    /**
     * @param CameraTimelineStopEvent::REASON_* $reason
     */
    private static function callStopEvent(CameraSession $session, ?CameraTimeline $timeline, string $reason) : void{
        $player = $session->getPlayer();
        if($player !== null){
            (new CameraTimelineStopEvent($player, $session, $timeline, $reason))->call();
        }
    }

    /**
     * @return \WeakMap<CameraSession, CameraTimeline>
     */
    private static function playing() : \WeakMap{
        return self::$playing ??= new \WeakMap();
    }

    private static function toTicks(float $seconds) : int{
        return (int) round($seconds * self::TICKS_PER_SECOND);
    }

    private function assertPresetsRegistered() : void{
        $problems = [];
        foreach($this->requiredCameraPresets as $name){
            if(!CameraPresetRegistry::isRegistered($name)){
                $registered = array_map(static fn($data) => $data->getName(), CameraPresetRegistry::getAll());
                $problems[] = "camera preset '$name' (registered: " . implode(", ", $registered) . ")";
            }
        }
        foreach($this->requiredAimAssistPresets as $identifier){
            if(AimAssistPresetRegistry::getPreset($identifier) === null){
                $registered = array_map(
                    static fn($preset) => $preset->getIdentifier(),
                    AimAssistPresetRegistry::getPresets()
                );
                $problems[] = "aim assist preset '$identifier' (registered: " . implode(", ", $registered) . ")";
            }
        }
        foreach($this->requiredHudPresets as $name){
            if(!HudPresetRegistry::isRegistered($name)){
                $problems[] = "HUD preset '$name' (registered: " .
                    implode(", ", array_keys(HudPresetRegistry::getAll())) . ")";
            }
        }
        if($problems !== []){
            throw new \InvalidArgumentException(
                "Timeline uses unregistered presets, register them before playing: " . implode("; ", $problems)
            );
        }
    }

}
