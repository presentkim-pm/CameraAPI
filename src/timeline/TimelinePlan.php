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

use kim\present\cameraapi\command\RegistryReference;
use kim\present\cameraapi\session\CameraSession;

/**
 * The flattened form of a {@see CameraTimeline}: its steps with the time they run at, with every included timeline
 * written in place. A {@see TimelineRun} plays one plan.
 *
 * @internal Not part of the API; may change in any release.
 */
final class TimelinePlan{

    /**
     * Steps as [offset in seconds within the current chunk, action]. An action that is a string is the name of a
     * signal to wait for ({@see CameraTimeline::waitUntil()}), a closure is a regular step. A chunk is the sequence
     * of steps between two signal waits.
     *
     * @var array<int, array{float, (\Closure(CameraSession) : mixed)|string}>
     */
    private array $queue = [];
    /** @var array<string, RegistryReference> */
    private array $requirements = [];
    /** @var array<int, true> ids of the timelines that are being written, to stop an include cycle */
    private array $writing = [];
    private bool $hasSignal = false;
    private float $lengthSeconds = 0.0;
    private float $cursorSeconds = 0.0;

    /**
     * @param float $seconds Delay in seconds, not negative.
     */
    public function wait(float $seconds) : void{
        $this->lengthSeconds += $seconds;
        $this->cursorSeconds += $seconds;
    }

    /**
     * @param \Closure(CameraSession) : mixed $action
     */
    public function action(\Closure $action) : void{
        $this->queue[] = [$this->cursorSeconds, $action];
    }

    public function signal(string $signalName) : void{
        $this->queue[] = [$this->cursorSeconds, $signalName];
        $this->hasSignal = true;
        $this->cursorSeconds = 0.0;
    }

    public function require(RegistryReference $reference) : void{
        $this->requirements[$reference->getKind()->name . ":" . strtolower($reference->getName())] = $reference;
    }

    /**
     * Marks a timeline as being written, so a timeline that includes itself is found.
     *
     * @throws \LogicException If the timeline is already being written.
     */
    public function enter(CameraTimeline $timeline) : void{
        $id = spl_object_id($timeline);
        if(isset($this->writing[$id])){
            throw new \LogicException("A timeline cannot include itself, directly or through other timelines");
        }
        $this->writing[$id] = true;
    }

    public function leave(CameraTimeline $timeline) : void{
        unset($this->writing[spl_object_id($timeline)]);
    }

    /**
     * @return array<int, array{float, (\Closure(CameraSession) : mixed)|string}>
     */
    public function getQueue() : array{
        return $this->queue;
    }

    /**
     * Returns the sum of all waits, which is the logical length of the timeline.
     */
    public function getLengthSeconds() : float{
        return $this->lengthSeconds;
    }

    /**
     * Whether a lap of the plan waits for a signal, so it takes time even without any wait.
     */
    public function hasSignalWait() : bool{
        return $this->hasSignal;
    }

    /**
     * Returns the time cursor of the last chunk, i.e. the time since the last signal wait.
     */
    public function getTailSeconds() : float{
        return $this->cursorSeconds;
    }

    /**
     * @return array<string, RegistryReference>
     */
    public function getRequirements() : array{
        return $this->requirements;
    }
}
