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

namespace kim\present\cameraapi\command;

use kim\present\cameraapi\session\CameraSession;

/**
 * A command that is created when it is applied, so its values can depend on the moment and on the session.
 *
 * Other commands are fixed when they are built: a timeline step with a random offset would use the same offset every
 * time it runs. A deferred command calls its factory on each application instead, for example on every lap of a
 * looping timeline.
 *
 * The registry entries the created command needs cannot be known ahead of time, so name them in `$requirements` to
 * have a timeline check them when it starts playing. Entries that are not named are still checked when the created
 * command is applied.
 *
 * Example:
 * ```php
 * $timeline = Camera::timeline()
 *     ->step(DeferredCommand::of(
 *         fn(CameraSession $session) => CameraSet::preset(CameraPresetRegistry::PRESET_FREE)
 *             ->position($base->add(mt_rand(-3, 3), 0, mt_rand(-3, 3))),
 *         RegistryReference::cameraPreset(CameraPresetRegistry::PRESET_FREE)
 *     ))
 *     ->wait(2.0)
 *     ->loop();
 * ```
 */
final readonly class DeferredCommand implements CameraCommand{

    /**
     * A factory of another PHP file can return anything, so the result is checked when the command is applied.
     *
     * @var \Closure(CameraSession) : mixed
     */
    private \Closure $factory;

    /** @var list<RegistryReference> */
    private array $requirements;

    /**
     * @param \Closure(CameraSession) : CameraCommand $factory
     * @param list<RegistryReference>                 $requirements
     */
    private function __construct(\Closure $factory, array $requirements){
        $this->factory = $factory;
        $this->requirements = $requirements;
    }

    /**
     * Creates a command that asks the factory for the command to apply each time it is applied.
     *
     * @param \Closure(CameraSession) : CameraCommand $factory         Receives the session the command is applied to
     *                                                                 and returns the command to apply to it. An
     *                                                                 exception it throws is passed on to the caller
     *                                                                 of {@see CameraSession::apply()}.
     * @param RegistryReference                       ...$requirements The registry entries the created commands need.
     *
     * @return self A command that creates the real command each time it is applied.
     * @throws \LogicException When the command is applied, if the factory does not return a {@see CameraCommand}.
     */
    public static function of(\Closure $factory, RegistryReference ...$requirements) : self{
        return new self($factory, array_values($requirements));
    }

    /**
     * Returns the entries named in {@see of()}.
     *
     * @return list<RegistryReference> The references that were passed to {@see of()}.
     */
    public function getRequirements() : array{
        return $this->requirements;
    }

    /**
     * @throws \LogicException If the factory returns something else than a {@see CameraCommand}.
     *
     * @internal Use {@see CameraSession::apply()}.
     */
    public function applyTo(CameraSession $session) : void{
        if($session->getPlayer() === null){
            return;
        }
        $command = ($this->factory)($session);
        if(!$command instanceof CameraCommand){
            throw new \LogicException(
                "The factory of a DeferredCommand must return a CameraCommand, got " .
                (is_object($command) ? $command::class : get_debug_type($command))
            );
        }
        $command->applyTo($session);
    }
}
