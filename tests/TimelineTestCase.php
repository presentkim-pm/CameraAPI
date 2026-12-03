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

namespace kim\present\cameraapi\tests;

use kim\present\cameraapi\Main;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\plugin\PluginLogger;
use pocketmine\scheduler\TaskScheduler;

/**
 * Base class for tests that play timelines: provides an enabled plugin stub with a real scheduler that the test
 * advances by hand, and a logger that records what the plugin logs.
 */
abstract class TimelineTestCase extends PacketTestCase{

    protected Main $main;
    protected TaskScheduler $scheduler;
    /** @var string[] */
    protected array $logged = [];
    private int $currentTick = 0;

    protected function setUp() : void{
        parent::setUp();

        (new \ReflectionProperty(Player::class, "username"))->setValue($this->player, "Tester");
        $this->logged = [];
        $this->currentTick = 0;
        $this->scheduler = new TaskScheduler("test");

        $delegate = $this->createStub(\Logger::class);
        $delegate->method("log")->willReturnCallback(function(mixed $level, mixed $message) : void{
            $this->logged[] = (string) $message;
        });

        $this->main = (new \ReflectionClass(Main::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(PluginBase::class, "scheduler"))->setValue($this->main, $this->scheduler);
        (new \ReflectionProperty(PluginBase::class, "logger"))
            ->setValue($this->main, new PluginLogger($delegate, "CameraAPI"));
        (new \ReflectionProperty(PluginBase::class, "isEnabled"))->setValue($this->main, true);
        Main::setInstance($this->main);
    }

    protected function tearDown() : void{
        Main::reset();
        parent::tearDown();
    }

    /**
     * Advances the scheduler by the given number of ticks, running every task that becomes due on the way.
     */
    protected function tick(int $ticks = 1) : void{
        for($i = 0; $i < $ticks; ++$i){
            $this->scheduler->mainThreadHeartbeat(++$this->currentTick);
        }
    }

    protected function currentTick() : int{
        return $this->currentTick;
    }
}
