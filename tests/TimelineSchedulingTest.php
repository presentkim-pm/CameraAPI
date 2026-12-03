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

use kim\present\cameraapi\camera\preset\CameraPresetRegistry;
use kim\present\cameraapi\event\CameraTimelineFinishEvent;
use kim\present\cameraapi\event\CameraTimelinePlayEvent;
use kim\present\cameraapi\event\CameraTimelineStopEvent;
use kim\present\cameraapi\Main;
use kim\present\cameraapi\session\CameraSession;
use kim\present\cameraapi\timeline\CameraTimeline;
use kim\present\cameraapi\timeline\CameraTimelineParser;
use kim\present\cameraapi\timeline\TimelineRun;
use pocketmine\event\EventPriority;
use pocketmine\event\HandlerListManager;
use pocketmine\event\RegisteredListener;
use pocketmine\network\mcpe\NetworkSession;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\timings\TimingsHandler;

final class TimelineSchedulingTest extends TimelineTestCase{

    /** @var string[] */
    private array $order = [];
    private ?CameraTimeline $cancelled = null;

    protected function setUp() : void{
        parent::setUp();
        $this->order = [];
    }

    protected function tearDown() : void{
        HandlerListManager::global()->unregisterAll();
        parent::tearDown();
    }

    private function mark(string $name) : \Closure{
        return function(CameraSession $session) use ($name) : void{
            $this->order[] = $name;
        };
    }

    public function testStepsOfTheSameTickRunInOrder() : void{
        $timeline = new CameraTimeline();
        $expected = [];
        for($i = 0; $i < 30; ++$i){
            $timeline->call($this->mark("a$i"));
            $expected[] = "a$i";
        }
        $timeline->wait(1.0);
        for($i = 0; $i < 30; ++$i){
            $timeline->call($this->mark("b$i"));
            $expected[] = "b$i";
        }
        $timeline->wait(1.0);
        $timeline->call($this->mark("end"));
        $expected[] = "end";

        $timeline->play($this->session);
        $this->tick(19);
        self::assertCount(30, $this->order);
        $this->tick(1);
        $this->tick(20);

        self::assertSame($expected, $this->order);
    }

    public function testSecondsAreRoundedToTicks() : void{
        $timeline = (new CameraTimeline())
            ->wait(0.7)
            ->wait(0.1)
            ->call($this->mark("late"));

        $timeline->play($this->session);
        $this->tick(15);
        self::assertSame([], $this->order, "0.7s + 0.1s must not be truncated to 15 ticks");
        $this->tick(1);
        self::assertSame(["late"], $this->order);
    }

    public function testLoopRestartsAfterTheLastStepOfTheSameTick() : void{
        $timeline = (new CameraTimeline())
            ->call($this->mark("start"))
            ->wait(1.0)
            ->call($this->mark("end1"))
            ->call($this->mark("end2"))
            ->loop();

        $timeline->play($this->session);
        $this->tick(20);
        self::assertSame(["start", "end1", "end2", "start"], $this->order);

        $this->tick(20);
        self::assertSame(["start", "end1", "end2", "start", "end1", "end2", "start"], $this->order);
        self::assertNotNull($this->session->getRun());

        $this->session->stop();
        $this->tick(40);
        self::assertCount(7, $this->order);
    }

    public function testStopInsideAStepSkipsTheRestOfTheTickAndTheLoop() : void{
        $timeline = (new CameraTimeline())
            ->call($this->mark("start"))
            ->wait(1.0)
            ->call(function(CameraSession $session) : void{
                $this->order[] = "stop";
                $session->stop();
            })
            ->call($this->mark("after-stop"))
            ->loop();

        $timeline->play($this->session);
        $this->tick(60);
        self::assertSame(["start", "stop"], $this->order);
        self::assertNull($this->session->getRun());
    }

    public function testPlayingAnotherTimelineFromALoopingStepReplacesTheLoop() : void{
        $other = (new CameraTimeline())->wait(1.0)->call($this->mark("other"));
        $timeline = (new CameraTimeline())
            ->wait(1.0)
            ->call(function(CameraSession $session) use ($other) : void{
                $this->order[] = "loop";
                $other->play($session);
            })
            ->loop();

        $timeline->play($this->session);
        $this->tick(60);
        self::assertSame(["loop", "other"], $this->order);
    }

    public function testIncludeAndThenChainTimelines() : void{
        // The pattern of AfkMine: an intro that is part of the timeline, then a switch to the main timeline
        $intro = (new CameraTimeline())->call($this->mark("intro"))->wait(1.0)->call($this->mark("intro-later"));
        $main = (new CameraTimeline())->call($this->mark("main"));
        (new CameraTimeline())
            ->include($intro)
            ->call($this->mark("after-intro"))
            ->wait(3.0)
            ->then($main)
            ->play($this->session);

        $this->tick(19);
        self::assertSame(["intro"], $this->order);
        $this->tick(1);
        self::assertSame(["intro", "intro-later", "after-intro"], $this->order);
        $this->tick(59);
        self::assertSame(["intro", "intro-later", "after-intro"], $this->order);
        $this->tick(1);
        self::assertSame(["intro", "intro-later", "after-intro", "main"], $this->order);
    }

    public function testStopInAStartingStepEndsTheTimeline() : void{
        (new CameraTimeline())
            ->call(function(CameraSession $session) : void{
                $session->stop();
            })
            ->call($this->mark("after-stop"))
            ->wait(1.0)
            ->call($this->mark("later"))
            ->play($this->session);

        $this->tick(40);
        self::assertSame([], $this->order);
    }

    public function testStopListenerCanResetTheSessionWithoutRecursion() : void{
        $reasons = [];
        $this->listen(CameraTimelineStopEvent::class, function(CameraTimelineStopEvent $event) use (&$reasons) : void{
            $reasons[] = $event->getReason();
            $event->getRun()->getSession()->reset();
        });

        (new CameraTimeline())->wait(5.0)->call($this->mark("never"))->play($this->session);
        $this->session->stop();
        $this->tick(120);

        self::assertSame([CameraTimelineStopEvent::REASON_STOPPED], $reasons);
        self::assertSame([], $this->order);
    }

    public function testLoopWaitsForTrailingWait() : void{
        $timeline = (new CameraTimeline())
            ->call($this->mark("x"))
            ->wait(1.0)
            ->call($this->mark("y"))
            ->wait(0.5)
            ->loop();

        $timeline->play($this->session);
        $this->tick(29);
        self::assertSame(["x", "y"], $this->order);
        $this->tick(1);
        self::assertSame(["x", "y", "x"], $this->order);
    }

    public function testWaitUntilResumesRelativeToTheSignal() : void{
        $timeline = (new CameraTimeline())
            ->call($this->mark("a"))
            ->wait(0.5)
            ->call($this->mark("b"))
            ->waitUntil("go")
            ->wait(0.5)
            ->call($this->mark("c"));

        $timeline->play($this->session);
        self::assertNull(
            $this->session->getRun()?->getWaitingSignal(),
            "the pause starts when the wait before it has elapsed"
        );
        $this->tick(9);
        self::assertNull($this->session->getRun()?->getWaitingSignal());
        $this->tick(1);
        self::assertSame("go", $this->session->getRun()?->getWaitingSignal());
        $this->tick(100);
        self::assertSame(["a", "b"], $this->order);
        self::assertNotNull($this->session->getRun());

        $this->session->emitSignal("other");
        self::assertSame("go", $this->session->getRun()?->getWaitingSignal());

        $this->session->emitSignal("go");
        self::assertNull($this->session->getRun()?->getWaitingSignal());
        $this->tick(9);
        self::assertSame(["a", "b"], $this->order);
        $this->tick(1);
        self::assertSame(["a", "b", "c"], $this->order);
    }

    public function testSignalEmittedBeforeTheWaitIsReachedDoesNotSkipEarlierSteps() : void{
        (new CameraTimeline())
            ->call($this->mark("a"))
            ->wait(3.0)
            ->call($this->mark("c"))
            ->wait(2.0)
            ->waitUntil("x")
            ->call($this->mark("b"))
            ->play($this->session);

        $this->tick(20);
        $this->session->emitSignal("x");
        $this->tick(79);
        self::assertSame(["a", "c"], $this->order);
        self::assertNull($this->session->getRun()?->getWaitingSignal());

        $this->tick(1);
        self::assertSame(["a", "c", "b"], $this->order, "the remembered signal resumes as soon as the wait is reached");
        self::assertNull($this->session->getRun());
    }

    public function testSignalEmittedBeforePlayingIsDiscarded() : void{
        $this->session->emitSignal("x");
        (new CameraTimeline())->waitUntil("x")->call($this->mark("b"))->play($this->session);
        self::assertSame([], $this->order);
        self::assertSame("x", $this->session->getRun()?->getWaitingSignal());
    }

    public function testRememberedSignalIsDroppedWhenTheTimelineStops() : void{
        $timeline = (new CameraTimeline())->wait(1.0)->waitUntil("x")->call($this->mark("b"));
        $timeline->play($this->session);
        $this->session->emitSignal("x");
        $this->session->stop();

        $timeline->play($this->session);
        $this->tick(30);
        self::assertSame([], $this->order);
        self::assertSame("x", $this->session->getRun()?->getWaitingSignal());
    }

    public function testRememberedSignalIsDroppedWhenTheTimelineIsReplaced() : void{
        (new CameraTimeline())->wait(1.0)->waitUntil("x")->call($this->mark("old"))->play($this->session);
        $this->session->emitSignal("x");

        (new CameraTimeline())->wait(0.5)->waitUntil("x")->call($this->mark("new"))->play($this->session);
        $this->tick(30);
        self::assertSame([], $this->order);
        self::assertSame("x", $this->session->getRun()?->getWaitingSignal());
    }

    public function testSignalEmittedByTheFirstStepOfAResumedChunkIsRemembered() : void{
        (new CameraTimeline())
            ->waitUntil("a")
            ->call(function(CameraSession $session) : void{
                $session->emitSignal("b");
            })
            ->waitUntil("b")
            ->call($this->mark("c"))
            ->play($this->session);

        $this->session->emitSignal("a");
        self::assertSame(["c"], $this->order);
        self::assertNull($this->session->getRun()?->getWaitingSignal());
    }

    public function testSignalWaitAfterAWaitKeepsTheDelayBeforeIt() : void{
        (new CameraTimeline())
            ->wait(1.0)
            ->call($this->mark("before"))
            ->waitUntil("x")
            ->call($this->mark("after"))
            ->play($this->session);
        $this->session->emitSignal("x");
        $this->tick(19);
        self::assertSame([], $this->order);
        $this->tick(1);
        self::assertSame(["before", "after"], $this->order);
    }

    public function testFailingStepIsLoggedAndStopsOnlyThatSession() : void{
        $otherPlayer = StubPlayer::create($this->createStub(NetworkSession::class));
        (new \ReflectionProperty(Player::class, "username"))->setValue($otherPlayer, "Other");
        $other = new CameraSession($otherPlayer);
        $otherTimeline = (new CameraTimeline())->wait(0.5)->wait(0.5)->call($this->mark("other"));
        $otherTimeline->play($other);

        $timeline = (new CameraTimeline())
            ->wait(0.25)
            ->call(function(CameraSession $session) : void{
                throw new \RuntimeException("boom");
            })
            ->wait(0.25)
            ->call($this->mark("after"));
        $timeline->play($this->session);

        $this->tick(40);

        self::assertSame(["other"], $this->order);
        self::assertNull($this->session->getRun());
        self::assertNotEmpty(array_filter($this->logged, static fn(string $m) => str_contains($m, "boom")));
    }

    public function testFailingImmediateStepDoesNotThrowFromPlay() : void{
        $timeline = (new CameraTimeline())
            ->call(function(CameraSession $session) : void{
                throw new \RuntimeException("immediate boom");
            })
            ->wait(0.5)
            ->call($this->mark("after"));

        $timeline->play($this->session);
        $this->tick(40);

        self::assertSame([], $this->order);
        self::assertNull($this->session->getRun());
        self::assertNotEmpty(array_filter($this->logged, static fn(string $m) => str_contains($m, "immediate boom")));
    }

    public function testStopEventReportsErrorAndReplacement() : void{
        $reasons = [];
        $this->listen(CameraTimelineStopEvent::class, function(CameraTimelineStopEvent $event) use (&$reasons) : void{
            $reasons[] = $event->getReason();
        });

        $first = (new CameraTimeline())->wait(5.0)->call($this->mark("first"));
        $first->play($this->session);
        $second = (new CameraTimeline())->wait(5.0)->call($this->mark("second"));
        $second->play($this->session);
        self::assertSame([CameraTimelineStopEvent::REASON_REPLACED], $reasons);

        $third = (new CameraTimeline())->call(function(CameraSession $session) : void{
            throw new \RuntimeException("boom");
        });
        $third->play($this->session);
        // The third timeline replaces the second one, then fails on its first step
        self::assertSame([
            CameraTimelineStopEvent::REASON_REPLACED,
            CameraTimelineStopEvent::REASON_REPLACED,
            CameraTimelineStopEvent::REASON_ERROR
        ], $reasons);
    }

    public function testSessionStopCallsStopEventOnlyWhenATimelineRuns() : void{
        $reasons = [];
        $this->listen(CameraTimelineStopEvent::class, function(CameraTimelineStopEvent $event) use (&$reasons) : void{
            $reasons[] = $event->getReason();
        });

        $this->session->stop();
        self::assertSame([], $reasons);

        (new CameraTimeline())->wait(5.0)->call($this->mark("first"))->play($this->session);
        $this->session->stop();
        self::assertSame([CameraTimelineStopEvent::REASON_STOPPED], $reasons);
        self::assertNull($this->session->getRun());
    }

    public function testPlayEventCanCancelAndShowsReplacement() : void{
        $replacing = [];
        $this->listen(CameraTimelinePlayEvent::class, function(CameraTimelinePlayEvent $event) use (&$replacing) : void{
            $replacing[] = $event->getReplacedRun();
            if($event->getTimeline() === $this->cancelled){
                $event->cancel();
            }
        });

        $running = (new CameraTimeline())->wait(1.0)->call($this->mark("running"));
        $runningRun = $running->play($this->session);
        self::assertNotNull($runningRun);

        $this->cancelled = (new CameraTimeline())->call($this->mark("cancelled"));
        self::assertNull($this->cancelled->play($this->session), "a cancelled play returns no run");

        self::assertSame([null, $runningRun], $replacing);
        self::assertTrue($runningRun->isRunning(), "a cancelled play leaves the current run untouched");
        self::assertSame($runningRun, $this->session->getRun());
        $this->tick(20);
        self::assertSame(["running"], $this->order);
    }

    /**
     * @param class-string<\pocketmine\event\Event> $eventClass
     */
    public function testFinishedTimelineIsForgottenAndCallsFinishEvent() : void{
        $finished = [];
        $this->listen(CameraTimelineFinishEvent::class, function(CameraTimelineFinishEvent $event) use (&$finished
        ) : void{
            $finished[] = [$event->getRun(), $event->getPlayer(), $this->order, $event->getRun()->isRunning()];
        });
        $timeline = (new CameraTimeline())->call($this->mark("a"))->wait(0.5)->call($this->mark("b"));
        $run = $timeline->play($this->session);
        self::assertNotNull($run);
        $this->tick(9);
        self::assertSame([], $finished);
        self::assertSame($run, $this->session->getRun());

        $this->tick(1);
        self::assertCount(1, $finished);
        self::assertSame([$run, $this->player, ["a", "b"], false], $finished[0]);
        self::assertSame($timeline, $run->getTimeline());
        self::assertSame($this->session, $run->getSession());
        self::assertNull($this->session->getRun());
        self::assertSame([], (new \ReflectionProperty(TimelineRun::class, "tasks"))->getValue($run));

        $this->tick(40);
        self::assertCount(1, $finished);
    }

    public function testTimelineWithoutDelayedStepsFinishesImmediately() : void{
        $finished = 0;
        $this->listen(CameraTimelineFinishEvent::class, function() use (&$finished) : void{
            ++$finished;
        });
        $run = (new CameraTimeline())->call($this->mark("a"))->play($this->session);
        self::assertSame(1, $finished);
        self::assertNotNull($run);
        self::assertFalse($run->isRunning());
        self::assertNull($this->session->getRun());
    }

    public function testFinishEventIsNotCalledForStoppedFailedOrLoopingTimelines() : void{
        $finished = 0;
        $this->listen(CameraTimelineFinishEvent::class, function() use (&$finished) : void{
            ++$finished;
        });

        (new CameraTimeline())->wait(0.5)->call($this->mark("a"))->play($this->session);
        $this->session->stop();
        $this->tick(20);

        (new CameraTimeline())
            ->wait(0.25)
            ->call(function() : void{
                throw new \RuntimeException("boom");
            })
            ->play($this->session);
        $this->tick(20);

        (new CameraTimeline())->call($this->mark("loop"))->wait(0.5)->loop()->play($this->session);
        $this->tick(40);
        self::assertSame(0, $finished);
        self::assertNotNull($this->session->getRun());
    }

    public function testThenFinishesTheRunAndPlaysTheNextTimelineAsANewRun() : void{
        $reasons = [];
        $replaced = [];
        $finished = [];
        $this->listen(CameraTimelineStopEvent::class, function(CameraTimelineStopEvent $event) use (&$reasons) : void{
            $reasons[] = $event->getReason();
        });
        $this->listen(CameraTimelinePlayEvent::class, function(CameraTimelinePlayEvent $event) use (&$replaced) : void{
            $replaced[] = $event->getReplacedRun();
        });
        $this->listen(CameraTimelineFinishEvent::class, function(CameraTimelineFinishEvent $event) use (&$finished
        ) : void{
            $finished[] = $event->getRun()->getTimeline();
        });

        $next = (new CameraTimeline())->call($this->mark("next"))->wait(0.5)->call($this->mark("next-end"));
        $first = (new CameraTimeline())->wait(0.5)->call($this->mark("first"))->then($next);
        $firstRun = $first->play($this->session);
        self::assertNotNull($firstRun);
        $this->tick(10);

        self::assertSame([null, null], $replaced, "the first run is finished by then, not replaced");
        self::assertSame([], $reasons);
        self::assertSame(["first", "next"], $this->order);
        self::assertSame([$first], $finished);
        self::assertFalse($firstRun->isRunning());
        $nextRun = $this->session->getRun();
        self::assertNotNull($nextRun);
        self::assertNotSame($firstRun, $nextRun);
        self::assertSame($next, $nextRun->getTimeline());

        $this->tick(10);
        self::assertSame(["first", "next", "next-end"], $this->order);
        self::assertSame([$first, $next], $finished);
        self::assertNull($this->session->getRun());
    }

    public function testThenIsNotPlayedWhenTheRunIsStoppedOrFails() : void{
        $next = (new CameraTimeline())->call($this->mark("next"));
        $stopped = (new CameraTimeline())->wait(1.0)->call($this->mark("stopped"))->then($next)->play($this->session);
        self::assertNotNull($stopped);
        $stopped->stop();
        $this->tick(40);

        (new CameraTimeline())
            ->call(function() : void{
                throw new \RuntimeException("boom");
            })
            ->then($next)
            ->play($this->session);
        $this->tick(40);
        self::assertSame([], $this->order);
    }

    public function testThenPlayEventCanBeCancelled() : void{
        $this->listen(CameraTimelinePlayEvent::class, function(CameraTimelinePlayEvent $event) : void{
            if($event->getTimeline() === $this->cancelled){
                $event->cancel();
            }
        });
        $this->cancelled = (new CameraTimeline())->call($this->mark("next"));
        $run = (new CameraTimeline())->call($this->mark("first"))->then($this->cancelled)->play($this->session);
        self::assertNotNull($run);
        self::assertFalse($run->isRunning());
        self::assertNull($this->session->getRun());
        self::assertSame(["first"], $this->order);
    }

    public function testPlayingAnotherTimelineFromAStepAlwaysReplacesTheRun() : void{
        $reasons = [];
        $this->listen(CameraTimelineStopEvent::class, function(CameraTimelineStopEvent $event) use (&$reasons) : void{
            $reasons[] = $event->getReason();
        });
        $next = (new CameraTimeline())->wait(1.0)->call($this->mark("next"));
        $outer = (new CameraTimeline())
            ->call(function(CameraSession $session) use ($next) : void{
                $next->play($session);
            })
            ->call($this->mark("same-tick"))
            ->wait(0.5)
            ->call($this->mark("later"));
        $outerRun = $outer->play($this->session);
        self::assertNotNull($outerRun);
        self::assertFalse($outerRun->isRunning(), "also at tick 0 the nested play replaces the outer run");
        $this->tick(40);

        self::assertSame([CameraTimelineStopEvent::REASON_REPLACED], $reasons);
        self::assertSame(["next"], $this->order);
    }

    public function testPlayingAnotherTimelineFromTheLastStepReplacesTheRun() : void{
        $reasons = [];
        $finished = 0;
        $this->listen(CameraTimelineStopEvent::class, function(CameraTimelineStopEvent $event) use (&$reasons) : void{
            $reasons[] = $event->getReason();
        });
        $this->listen(CameraTimelineFinishEvent::class, function() use (&$finished) : void{
            ++$finished;
        });
        $next = (new CameraTimeline())->call($this->mark("next"))->wait(1.0)->call($this->mark("next-end"));
        (new CameraTimeline())
            ->wait(0.5)
            ->call(function(CameraSession $session) use ($next) : void{
                $next->play($session);
            })
            ->play($this->session);
        $this->tick(10);

        self::assertSame([CameraTimelineStopEvent::REASON_REPLACED], $reasons);
        self::assertSame(0, $finished);
        self::assertSame(["next"], $this->order);
    }

    private function listen(string $eventClass, \Closure $handler) : void{
        HandlerListManager::global()->getListFor($eventClass)->register(
            new RegisteredListener(
                $handler,
                EventPriority::NORMAL,
                $this->main,
                false,
                new TimingsHandler("test listener")
            )
        );
    }

    public function testPlayRejectsUnregisteredPresetsButParsingDoesNot() : void{
        $timeline = CameraTimelineParser::fromArray(["steps" => [
            ["type" => "set", "preset" => "cameraapi_test:missing"],
            ["type" => "aimAssist", "preset" => "cameraapi_test:missing_aim"],
            ["type" => "hud", "preset" => "cameraapi_test_missing_hud"],
        ]]);

        try{
            $timeline->play($this->session);
            self::fail("play() must reject unregistered presets");
        }catch(\InvalidArgumentException $e){
            self::assertStringContainsString("cameraapi_test:missing'", $e->getMessage());
            self::assertStringContainsString("cameraapi_test:missing_aim", $e->getMessage());
            self::assertStringContainsString("cameraapi_test_missing_hud", $e->getMessage());
        }
        self::assertSame([], $this->sent);
        self::assertNull($this->session->getRun());
    }

    public function testPlayAcceptsRegisteredPresets() : void{
        $timeline = CameraTimelineParser::fromArray(["steps" => [
            ["type" => "set", "preset" => CameraPresetRegistry::PRESET_FREE],
        ]]);
        $timeline->play($this->session);
        self::assertCount(1, $this->sent);
    }

    public function testPlayWithoutLoadedPluginThrowsLogicException() : void{
        Main::reset();
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage("CameraAPI plugin is not enabled");
        (new CameraTimeline())->call($this->mark("x"))->play($this->session);
    }

    public function testPlayWithDisabledPluginThrowsLogicException() : void{
        (new \ReflectionProperty(PluginBase::class, "isEnabled"))->setValue($this->main, false);
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage("CameraAPI plugin is not enabled");
        (new CameraTimeline())->call($this->mark("x"))->play($this->session);
    }

    public function testParserErrorsNameTheStep() : void{
        try{
            CameraTimelineParser::fromArray(["steps" => [
                ["type" => "clear"],
                ["type" => "wait", "seconds" => 1],
                ["type" => "fade", "color" => [0, 0, 300]],
            ]]);
            self::fail("expected an exception");
        }catch(\InvalidArgumentException $e){
            self::assertStringStartsWith("steps[2] (fade): ", $e->getMessage());
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidJsonProvider() : array{
        return [
            "malformed" => ['{"steps": ['],
            "scalar" => ["5"],
            "list" => ['[{"type": "clear"}]'],
            "negative wait" => ['{"steps": [{"type": "wait", "seconds": -1}]}'],
            "non numeric wait" => ['{"steps": [{"type": "wait", "seconds": "soon"}]}'],
            "step is not an object" => ['{"steps": ["clear"]}'],
            "negative fade time" => ['{"steps": [{"type": "fade", "in": -0.5}]}'],
            "negative ease duration" => [
                '{"steps": [{"type": "fov", "set": 60, "ease": {"type": "linear", "duration": -1}}]}'
            ],
            "negative shake duration" => ['{"steps": [{"type": "shake", "duration": -2}]}'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider("invalidJsonProvider")]
    public function testParserRejectsInvalidInput(string $json) : void{
        $this->expectException(\InvalidArgumentException::class);
        CameraTimelineParser::fromJson($json);
    }

    public function testParserRejectsNonFiniteWaits() : void{
        foreach([NAN, INF, -INF] as $seconds){
            try{
                CameraTimelineParser::fromArray(["steps" => [["type" => "wait", "seconds" => $seconds]]]);
                self::fail("expected an exception for " . $seconds);
            }catch(\InvalidArgumentException){
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testWaitRejectsInvalidSeconds() : void{
        $this->expectException(\InvalidArgumentException::class);
        (new CameraTimeline())->wait(-0.5);
    }
}
