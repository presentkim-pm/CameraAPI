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

use kim\present\cameraapi\camera\preset\CameraPresetBuilder;
use kim\present\cameraapi\camera\preset\CameraPresetRegistry;
use kim\present\cameraapi\command\CameraClear;
use kim\present\cameraapi\command\CameraCommand;
use kim\present\cameraapi\command\CameraSet;
use kim\present\cameraapi\command\DeferredCommand;
use kim\present\cameraapi\command\RegistryReference;
use kim\present\cameraapi\event\CameraTimelineFinishEvent;
use kim\present\cameraapi\event\CameraTimelinePlayEvent;
use kim\present\cameraapi\event\CameraTimelineStopEvent;
use kim\present\cameraapi\session\CameraSession;
use kim\present\cameraapi\session\CameraSessionManager;
use kim\present\cameraapi\timeline\CameraTimeline;
use pocketmine\event\EventPriority;
use pocketmine\event\HandlerListManager;
use pocketmine\event\RegisteredListener;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\NetworkSession;
use pocketmine\network\mcpe\protocol\CameraInstructionPacket;
use pocketmine\timings\TimingsHandler;

/**
 * Covers the run model of timelines: runs own their steps and signals, include() writes steps in place, then()
 * continues with a new run, and a nested play() always replaces the run.
 */
final class TimelineRunTest extends TimelineTestCase{

    /** @var string[] */
    private array $order = [];

    protected function setUp() : void{
        parent::setUp();
        $this->order = [];
    }

    protected function tearDown() : void{
        HandlerListManager::global()->unregisterAll();
        CameraSessionManager::close();
        parent::tearDown();
    }

    private function mark(string $name) : \Closure{
        return function(CameraSession $session) use ($name) : void{
            $this->order[] = $name;
        };
    }

    /**
     * @param class-string<\pocketmine\event\Event> $eventClass
     */
    private function listen(string $eventClass, \Closure $handler) : void{
        HandlerListManager::global()->getListFor($eventClass)->register(
            new RegisteredListener($handler, EventPriority::NORMAL, $this->main, false, new TimingsHandler("test"))
        );
    }

    public function testPlayReturnsARunThatKnowsItsTimelineAndSession() : void{
        $timeline = (new CameraTimeline())->setName("demo")->wait(1.0)->call($this->mark("a"));
        $run = $timeline->play($this->session);

        self::assertNotNull($run);
        self::assertSame($timeline, $run->getTimeline());
        self::assertSame($this->session, $run->getSession());
        self::assertSame($run, $this->session->getRun());
        self::assertTrue($run->isRunning());
        self::assertSame("demo", $timeline->getName());

        $this->tick(20);
        self::assertFalse($run->isRunning());
        self::assertNull($this->session->getRun());
    }

    public function testRunStopCallsTheStopEventOnce() : void{
        $events = [];
        $this->listen(CameraTimelineStopEvent::class, function(CameraTimelineStopEvent $event) use (&$events) : void{
            $events[] = [$event->getRun(), $event->getReason(), $event->getRun()->isRunning()];
        });
        $run = (new CameraTimeline())->wait(5.0)->call($this->mark("never"))->play($this->session);
        self::assertNotNull($run);

        $run->stop();
        $run->stop();
        $this->session->stop();
        $this->tick(120);

        self::assertSame([[$run, CameraTimelineStopEvent::REASON_STOPPED, false]], $events);
        self::assertSame([], $this->order);
        self::assertNull($this->session->getRun());
    }

    public function testStoppingAnOldRunDoesNotTouchTheCurrentRun() : void{
        $old = (new CameraTimeline())->wait(1.0)->call($this->mark("old"))->play($this->session);
        $current = (new CameraTimeline())->wait(1.0)->call($this->mark("current"))->play($this->session);
        self::assertNotNull($old);
        self::assertNotNull($current);
        self::assertFalse($old->isRunning());

        $old->stop();
        $old->emitSignal("x");
        self::assertSame($current, $this->session->getRun());
        $this->tick(20);
        self::assertSame(["current"], $this->order);
    }

    public function testSignalsBelongToTheRun() : void{
        $timeline = (new CameraTimeline())->waitUntil("go")->call($this->mark("resumed"));
        $otherPlayer = StubPlayer::create($this->createStub(NetworkSession::class));
        $other = new CameraSession($otherPlayer);

        $first = $timeline->play($this->session);
        $second = $timeline->play($other);
        self::assertNotNull($first);
        self::assertNotNull($second);

        $this->session->emitSignal("go");
        self::assertSame(["resumed"], $this->order);
        self::assertFalse($first->isRunning());
        self::assertTrue($second->isRunning(), "the signal of another session does not resume this run");
        self::assertSame("go", $second->getWaitingSignal());

        $second->emitSignal("go");
        self::assertSame(["resumed", "resumed"], $this->order);
    }

    public function testRememberedSignalDoesNotLeakIntoTheNextRun() : void{
        $timeline = (new CameraTimeline())->wait(1.0)->waitUntil("x")->call($this->mark("b"));
        $first = $timeline->play($this->session);
        self::assertNotNull($first);
        $first->emitSignal("x");
        $first->stop();

        $second = $timeline->play($this->session);
        self::assertNotNull($second);
        $this->tick(30);
        self::assertSame([], $this->order);
        self::assertSame("x", $second->getWaitingSignal());
    }

    public function testSignalWithoutARunIsDiscarded() : void{
        $this->session->emitSignal("x");
        $run = (new CameraTimeline())->waitUntil("x")->call($this->mark("b"))->play($this->session);
        self::assertNotNull($run);
        self::assertSame("x", $run->getWaitingSignal());
        self::assertSame([], $this->order);
    }

    public function testLoopRestartsInTheSameRunWithoutAPlayEvent() : void{
        $played = 0;
        $this->listen(CameraTimelinePlayEvent::class, function() use (&$played) : void{
            ++$played;
        });
        $run = (new CameraTimeline())->call($this->mark("x"))->wait(0.5)->loop()->play($this->session);
        self::assertNotNull($run);
        $this->tick(40);

        self::assertSame(["x", "x", "x", "x", "x"], $this->order);
        self::assertSame(1, $played);
        self::assertSame($run, $this->session->getRun());
    }

    public function testIncludeWritesTheStepsInPlaceWithTheirWaits() : void{
        $part = (new CameraTimeline())->call($this->mark("p1"))->wait(1.0)->call($this->mark("p2"));
        $timeline = (new CameraTimeline())
            ->call($this->mark("x"))
            ->wait(0.5)
            ->include($part)
            ->call($this->mark("y"))
            ->wait(0.5)
            ->call($this->mark("z"));

        $timeline->play($this->session);
        self::assertSame(["x"], $this->order);
        $this->tick(9);
        self::assertSame(["x"], $this->order);
        $this->tick(1);
        self::assertSame(["x", "p1"], $this->order);
        $this->tick(19);
        self::assertSame(["x", "p1"], $this->order);
        $this->tick(1);
        self::assertSame(["x", "p1", "p2", "y"], $this->order, "what follows the include continues after its waits");
        $this->tick(9);
        self::assertSame(["x", "p1", "p2", "y"], $this->order);
        $this->tick(1);
        self::assertSame(["x", "p1", "p2", "y", "z"], $this->order);
    }

    public function testIncludedTrailingWaitDelaysTheFollowingSteps() : void{
        $part = (new CameraTimeline())->call($this->mark("p"))->wait(1.0);
        (new CameraTimeline())->include($part)->call($this->mark("after"))->play($this->session);
        $this->tick(19);
        self::assertSame(["p"], $this->order);
        $this->tick(1);
        self::assertSame(["p", "after"], $this->order);
    }

    public function testIncludedSignalWaitsBelongToTheRun() : void{
        $intro = (new CameraTimeline())->call($this->mark("intro"))->waitUntil("i")->call($this->mark("intro-end"));
        $run = (new CameraTimeline())
            ->include($intro)
            ->wait(1.0)
            ->waitUntil("o")
            ->call($this->mark("outer-end"))
            ->play($this->session);
        self::assertNotNull($run);
        self::assertSame("i", $run->getWaitingSignal());

        $run->emitSignal("o");
        $run->emitSignal("i");
        $this->tick(20);
        self::assertSame(["intro", "intro-end", "outer-end"], $this->order, "the early signal is remembered");
    }

    public function testIncludeIgnoresLoopAndThenOfTheIncludedTimeline() : void{
        $finished = 0;
        $this->listen(CameraTimelineFinishEvent::class, function() use (&$finished) : void{
            ++$finished;
        });
        $next = (new CameraTimeline())->call($this->mark("next"));
        $intro = (new CameraTimeline())->call($this->mark("intro"))->wait(0.5)->call($this->mark("intro-end"))->loop();
        $introWithThen = (new CameraTimeline())->call($this->mark("intro2"))->then($next);

        (new CameraTimeline())
            ->include($intro)
            ->include($introWithThen)
            ->wait(1.0)
            ->call($this->mark("main"))
            ->play($this->session);
        $this->tick(100);

        self::assertSame(["intro", "intro-end", "intro2", "main"], $this->order);
        self::assertSame(1, $finished);
        self::assertNull($this->session->getRun());
        self::assertTrue($intro->isLoop());
    }

    public function testIncludeReadsTheIncludedTimelineWhenPlayed() : void{
        $part = (new CameraTimeline())->call($this->mark("p1"));
        $timeline = (new CameraTimeline())->include($part);
        $part->call($this->mark("p2"));
        $timeline->play($this->session);
        self::assertSame(["p1", "p2"], $this->order);
    }

    public function testIncludeRejectsItselfAndCycles() : void{
        $a = new CameraTimeline();
        $b = (new CameraTimeline())->include($a);
        $c = (new CameraTimeline())->include($b);

        foreach([[$a, $a], [$a, $b], [$a, $c]] as [$timeline, $included]){
            try{
                $timeline->include($included);
                self::fail("a cycle must be rejected");
            }catch(\InvalidArgumentException){
                $this->addToAssertionCount(1);
            }
        }
        // Including the same timeline twice is no cycle
        $twice = (new CameraTimeline())->include($a)->include($a);
        $twice->play($this->session);
        self::assertSame([], $this->order);
    }

    public function testThenEndsTheTimelineDefinition() : void{
        $next = new CameraTimeline();
        $timeline = (new CameraTimeline())->call($this->mark("a"))->then($next);

        foreach([
            fn() => $timeline->wait(1.0),
            fn() => $timeline->waitUntil("x"),
            fn() => $timeline->call($this->mark("b")),
            fn() => $timeline->step(CameraClear::create()),
            fn() => $timeline->include(new CameraTimeline()),
            fn() => $timeline->then(new CameraTimeline()),
            fn() => $timeline->loop()
        ] as $change){
            try{
                $change();
                self::fail("nothing can be added after then()");
            }catch(\LogicException){
                $this->addToAssertionCount(1);
            }
        }
        $timeline->loop(false);

        $this->expectException(\LogicException::class);
        (new CameraTimeline())->loop()->then($next);
    }

    public function testThenPlaysTheNextTimelineAfterTheTrailingWait() : void{
        $third = (new CameraTimeline())->call($this->mark("third"));
        $second = (new CameraTimeline())->call($this->mark("second"))->wait(0.5)->then($third);
        $first = (new CameraTimeline())->call($this->mark("first"))->wait(1.0)->then($second);
        $run = $first->play($this->session);
        self::assertNotNull($run);

        $this->tick(19);
        self::assertSame(["first"], $this->order);
        self::assertTrue($run->isRunning());
        $this->tick(1);
        self::assertSame(["first", "second"], $this->order);
        self::assertFalse($run->isRunning());
        $this->tick(9);
        self::assertSame(["first", "second"], $this->order);
        $this->tick(1);
        self::assertSame(["first", "second", "third"], $this->order);
        self::assertNull($this->session->getRun());
    }

    public function testThenChainMayLoopBack() : void{
        $a = new CameraTimeline();
        $b = (new CameraTimeline())->call($this->mark("b"))->wait(0.5)->then($a);
        $a->call($this->mark("a"))->wait(0.5)->then($b);
        $a->play($this->session);
        $this->tick(30);
        self::assertSame(["a", "b", "a", "b"], $this->order);
    }

    public function testStopStopsTheChainAndTheEventNamesTheRunOfTheCurrentTimeline() : void{
        $runs = [];
        $this->listen(CameraTimelineStopEvent::class, function(CameraTimelineStopEvent $event) use (&$runs) : void{
            $runs[] = $event->getRun()->getTimeline();
        });
        $next = (new CameraTimeline())->wait(1.0)->call($this->mark("next"));
        $first = (new CameraTimeline())->call($this->mark("first"))->then($next);
        $first->play($this->session);
        $this->session->stop();
        $this->tick(40);

        self::assertSame([$next], $runs);
        self::assertSame(["first"], $this->order);
    }

    public function testPlayRejectsUnregisteredPresetsOfIncludedAndFollowingTimelines() : void{
        $missing = (new CameraTimeline())->step(CameraSet::preset("cameraapi_test:missing_included"));
        $following = (new CameraTimeline())->step(CameraSet::preset("cameraapi_test:missing_next"));
        $ok = CameraSet::preset(CameraPresetRegistry::PRESET_FREE);

        $running = (new CameraTimeline())->wait(5.0)->call($this->mark("running"))->play($this->session);
        self::assertNotNull($running);

        $timeline = (new CameraTimeline())
            ->step($ok)
            ->include($missing)
            ->then($following);
        try{
            $timeline->play($this->session);
            self::fail("play() must check included and following timelines");
        }catch(\InvalidArgumentException $e){
            self::assertStringContainsString("cameraapi_test:missing_included", $e->getMessage());
            self::assertStringContainsString("cameraapi_test:missing_next", $e->getMessage());
        }
        self::assertSame([], $this->sent);
        self::assertSame($running, $this->session->getRun(), "the current run is not replaced by a rejected play");
        self::assertTrue($running->isRunning());
    }

    public function testRequirementsAreCheckedAgainWhenTheNextTimelinePlays() : void{
        $name = "cameraapi_test:late_preset";
        CameraPresetRegistry::register(CameraPresetBuilder::create($name)->build());
        $next = (new CameraTimeline())->step(CameraSet::preset($name));
        $run = (new CameraTimeline())->wait(0.5)->call($this->mark("first"))->then($next)->play($this->session);
        self::assertNotNull($run);
        CameraPresetRegistry::unregister($name);

        $this->tick(20);
        self::assertSame(["first"], $this->order);
        self::assertNull($this->session->getRun());
        self::assertNotEmpty(array_filter($this->logged, static fn(string $m) => str_contains($m, $name)));
    }

    public function testPlayReturnsNullForAnOfflinePlayer() : void{
        $offline = new CameraSession(StubPlayer::create($this->createStub(NetworkSession::class)));
        self::assertNull((new CameraTimeline())->call($this->mark("x"))->play($offline));
        self::assertSame([], $this->order);
    }

    public function testPlayReturnsNullForADisconnectedPlayerBeforeAnyEvent() : void{
        $events = 0;
        $this->listen(CameraTimelinePlayEvent::class, function() use (&$events) : void{
            ++$events;
        });
        $player = SwitchableStubPlayer::create($this->createStub(NetworkSession::class), false);
        $session = new CameraSession($player);

        self::assertNull((new CameraTimeline())->call($this->mark("x"))->play($session));
        self::assertSame(0, $events);
        self::assertSame([], $this->order);
        self::assertNull($session->getRun());

        $player->setConnected(true);
        self::assertNotNull((new CameraTimeline())->call($this->mark("y"))->play($session));
        self::assertSame(1, $events);
        self::assertSame(["y"], $this->order);
    }

    public function testQuitAndDisableEndTheRunWithTheirOwnReason() : void{
        $reasons = [];
        $this->listen(CameraTimelineStopEvent::class, function(CameraTimelineStopEvent $event) use (&$reasons) : void{
            $reasons[] = $event->getReason();
        });
        $timeline = (new CameraTimeline())->wait(5.0)->call($this->mark("never"));

        $session = CameraSessionManager::createSession($this->player);
        $run = $timeline->play($session);
        self::assertNotNull($run);
        CameraSessionManager::removeSession($this->player);
        self::assertFalse($run->isRunning());
        self::assertSame([CameraTimelineStopEvent::REASON_QUIT], $reasons);

        $session = CameraSessionManager::createSession($this->player);
        $run = $timeline->play($session);
        self::assertNotNull($run);
        CameraSessionManager::close();
        self::assertFalse($run->isRunning());
        self::assertSame([CameraTimelineStopEvent::REASON_QUIT, CameraTimelineStopEvent::REASON_DISABLED], $reasons);

        $this->tick(120);
        self::assertSame([], $this->order);
    }

    public function testStopReasonsForReplacementAndErrorAreReportedOnTheRun() : void{
        $events = [];
        $this->listen(CameraTimelineStopEvent::class, function(CameraTimelineStopEvent $event) use (&$events) : void{
            $events[] = [$event->getRun()->getTimeline(), $event->getReason()];
        });
        $first = (new CameraTimeline())->wait(5.0)->call($this->mark("first"));
        $failing = (new CameraTimeline())->call(function() : void{
            throw new \RuntimeException("boom");
        });
        $first->play($this->session);
        $failing->play($this->session);

        self::assertSame([
            [$first, CameraTimelineStopEvent::REASON_REPLACED],
            [$failing, CameraTimelineStopEvent::REASON_ERROR]
        ], $events);
        self::assertNull($this->session->getRun());
    }

    public function testAnErrorInAScheduledStepEndsTheRunWithAnErrorAndIsThrownAgain() : void{
        $reasons = [];
        $this->listen(CameraTimelineStopEvent::class, function(CameraTimelineStopEvent $event) use (&$reasons) : void{
            $reasons[] = $event->getReason();
        });
        $run = (new CameraTimeline())
            ->wait(1.0)
            ->call(static function() : void{
                throw new \TypeError("programming mistake");
            })
            ->play($this->session);
        self::assertNotNull($run);

        try{
            $this->tick(20);
            self::fail("the error was swallowed");
        }catch(\TypeError $e){
            self::assertSame("programming mistake", $e->getMessage());
        }
        self::assertFalse($run->isRunning());
        self::assertNull($this->session->getRun());
        self::assertSame([CameraTimelineStopEvent::REASON_ERROR], $reasons);
    }

    public function testAnErrorInTheFirstStepEndsTheRunBeforePlayThrowsIt() : void{
        $reasons = [];
        $this->listen(CameraTimelineStopEvent::class, function(CameraTimelineStopEvent $event) use (&$reasons) : void{
            $reasons[] = $event->getReason();
        });
        $timeline = (new CameraTimeline())->call(static function() : void{
            throw new \TypeError("first step");
        });
        try{
            $timeline->play($this->session);
            self::fail("the error was swallowed");
        }catch(\TypeError){
            self::assertNull($this->session->getRun());
            self::assertSame([CameraTimelineStopEvent::REASON_ERROR], $reasons);
        }
    }

    public function testAFinishedRunLeavesNoCycleBehindItsTasks() : void{
        $run = (new CameraTimeline())->wait(1.0)->call($this->mark("a"))->play($this->session);
        self::assertNotNull($run);
        /** @var list<object> $tasks */
        $tasks = (new \ReflectionProperty($run, "tasks"))->getValue($run);
        $handlers = array_map(static fn(object $handler) : \WeakReference => \WeakReference::create($handler), $tasks);
        unset($tasks);

        $this->tick(30);
        self::assertFalse($run->isRunning());
        foreach($handlers as $handler){
            self::assertNull($handler->get(), "a task handler is kept alive by its own closure");
        }
    }

    // The cases the second review found with the 2.x nested play(), now written with the run model

    public function testLoopingIntroIsIncludedOnceAndTheMainTimelineFollows() : void{
        $intro = (new CameraTimeline())->call($this->mark("intro"))->wait(1.0)->loop();
        $main = (new CameraTimeline())->call($this->mark("main"));
        (new CameraTimeline())->include($intro)->wait(2.0)->then($main)->play($this->session);
        $this->tick(100);
        self::assertSame(["intro", "main"], $this->order);
    }

    public function testNestedPlayFromAStepReplacesTheOuterRunAtAnyTick() : void{
        foreach([0.0, 0.05, 1.0] as $delay){
            $this->order = [];
            $intro = (new CameraTimeline())->call($this->mark("intro"));
            (new CameraTimeline())
                ->wait($delay)
                ->call(function(CameraSession $session) use ($intro) : void{
                    $intro->play($session);
                })
                ->wait(1.0)
                ->call($this->mark("outer-later"))
                ->play($this->session);
            $this->tick(80);
            self::assertSame(["intro"], $this->order, "delay $delay");
        }
    }

    public function testFailingNestedPlayEndsTheOuterRunToo() : void{
        $reasons = [];
        $this->listen(CameraTimelineStopEvent::class, function(CameraTimelineStopEvent $event) use (&$reasons) : void{
            $reasons[] = $event->getReason();
        });
        $intro = (new CameraTimeline())->call(function() : void{
            throw new \RuntimeException("boom");
        });
        $outer = (new CameraTimeline())
            ->call(function(CameraSession $session) use ($intro) : void{
                $intro->play($session);
            })
            ->wait(1.0)
            ->call($this->mark("outer-after-error"))
            ->play($this->session);
        $this->tick(40);

        self::assertSame([], $this->order);
        self::assertNotNull($outer);
        self::assertFalse($outer->isRunning());
        self::assertNull($this->session->getRun());
        self::assertSame(
            [CameraTimelineStopEvent::REASON_REPLACED, CameraTimelineStopEvent::REASON_ERROR],
            $reasons
        );
    }

    public function testRejectedPlayInAStepEndsOnlyTheOuterRunWithAnError() : void{
        // A rejected play() throws before anything is replaced, so only the outer run ends, with an error
        $next = (new CameraTimeline())->step(CameraSet::preset("cameraapi_test:gone"));
        $outer = (new CameraTimeline())
            ->call(function(CameraSession $session) use ($next) : void{
                $next->play($session);
            })
            ->play($this->session);
        self::assertNotNull($outer);
        self::assertFalse($outer->isRunning());
        self::assertNotEmpty(array_filter($this->logged, static fn(string $m) => str_contains($m, "gone")));
    }

    public function testTrailingWaitBeforeThenDelaysTheFinishEventAndTheNextRun() : void{
        $this->listen(CameraTimelineFinishEvent::class, function(CameraTimelineFinishEvent $event) : void{
            $this->order[] = "finish";
            self::assertFalse($event->getRun()->isRunning());
            self::assertNull($this->session->getRun());
        });
        $this->listen(CameraTimelinePlayEvent::class, function() : void{
            $this->order[] = "play-event";
        });
        $second = (new CameraTimeline())
            ->call($this->mark("second-start"))
            ->wait(0.5)
            ->call($this->mark("second-end"));
        $first = (new CameraTimeline())->call($this->mark("first"))->wait(1.0)->then($second);

        $run = $first->play($this->session);
        self::assertNotNull($run);
        self::assertSame(["play-event", "first"], $this->order);

        // The last step ran at tick 0, the trailing wait ends at tick 20: neither the event nor the next run before
        $this->tick(19);
        self::assertSame(["play-event", "first"], $this->order);
        self::assertTrue($run->isRunning());

        // At tick 20 the run finishes, then the next run starts in the same tick with its own play event
        $this->tick(1);
        self::assertSame(["play-event", "first", "finish", "play-event", "second-start"], $this->order);
        self::assertFalse($run->isRunning());
        self::assertNotSame($run, $this->session->getRun());

        // The wait of the next timeline counts from its own start, not from the start of the first run
        $this->tick(9);
        self::assertCount(5, $this->order);
        $this->tick(1);
        self::assertSame("second-end", $this->order[5]);
        self::assertNull($this->session->getRun());
    }

    public function testTrailingWaitBeforeThenIsNotWaitedForWhenTheRunIsStopped() : void{
        $finished = 0;
        $this->listen(CameraTimelineFinishEvent::class, function() use (&$finished) : void{
            ++$finished;
        });
        $second = (new CameraTimeline())->call($this->mark("second"));
        $run = (new CameraTimeline())->call($this->mark("first"))->wait(1.0)->then($second)->play($this->session);
        self::assertNotNull($run);

        $this->tick(10);
        $run->stop();
        $this->tick(40);
        self::assertSame(["first"], $this->order);
        self::assertSame(0, $finished);
    }

    public function testEmptyLoopingTimelineFinishesAtOnceWithoutScheduling() : void{
        $finished = [];
        $this->listen(CameraTimelineFinishEvent::class, function(CameraTimelineFinishEvent $event) use (&$finished){
            $finished[] = $event->getRun();
        });

        $timeline = (new CameraTimeline())->loop();
        $run = $timeline->play($this->session);

        self::assertNotNull($run);
        self::assertFalse($run->isRunning());
        self::assertNull($this->session->getRun());
        self::assertSame([$run], $finished);
        self::assertSame([], (new \ReflectionProperty($run, "tasks"))->getValue($run));

        $this->tick(100);
        self::assertSame([$run], $finished);
        self::assertSame([], $this->logged);

        // The same timeline can be played again
        self::assertNotNull($timeline->play($this->session));
    }

    public function testLoopWithoutAnyWaitRunsOneLapAndFinishes() : void{
        $run = (new CameraTimeline())->call($this->mark("lap"))->loop()->play($this->session);

        self::assertNotNull($run);
        self::assertSame(["lap"], $this->order);
        self::assertFalse($run->isRunning());
        $this->tick(100);
        self::assertSame(["lap"], $this->order);
    }

    public function testEmptyLoopingTimelineIncludedInsideAnotherOneAddsNothing() : void{
        $empty = (new CameraTimeline())->loop();
        $run = (new CameraTimeline())
            ->call($this->mark("a"))
            ->include($empty)
            ->wait(0.5)
            ->call($this->mark("b"))
            ->play($this->session);

        self::assertNotNull($run);
        $this->tick(10);
        self::assertSame(["a", "b"], $this->order);
        self::assertFalse($run->isRunning());
    }

    public function testCallIgnoresTheReturnValueOfTheClosure() : void{
        $run = (new CameraTimeline())
            ->call(fn(CameraSession $session) => $session->apply(CameraClear::create()))
            ->wait(0.5)
            ->call(fn(CameraSession $session) => 42)
            ->call($this->mark("after"))
            ->play($this->session);

        self::assertNotNull($run);
        self::assertCount(1, $this->sent);
        $this->tick(10);
        self::assertSame(["after"], $this->order);
        self::assertSame([], $this->logged);
        self::assertFalse($run->isRunning());
    }

    public function testDeferredCommandIsCreatedAgainOnEveryLap() : void{
        $calls = 0;
        $timeline = (new CameraTimeline())
            ->step(DeferredCommand::of(function(CameraSession $session) use (&$calls) : CameraCommand{
                return CameraSet::preset(CameraPresetRegistry::PRESET_FREE)->position(new Vector3(++$calls, 0, 0));
            }))
            ->wait(0.5)
            ->loop();

        $timeline->play($this->session);
        $this->tick(20);

        self::assertSame(3, $calls);
        $xs = [];
        foreach($this->sent as $packet){
            self::assertInstanceOf(CameraInstructionPacket::class, $packet);
            $xs[] = $packet->getSet()?->getCameraPosition()?->x;
        }
        self::assertEquals([1.0, 2.0, 3.0], $xs);
        $this->session->stop();
    }

    public function testDeferredCommandRequirementsAreCheckedWhenPlaying() : void{
        $timeline = (new CameraTimeline())->step(DeferredCommand::of(
            static fn(CameraSession $session) : CameraCommand => CameraClear::create(),
            RegistryReference::cameraPreset("cameraapi_test:deferred_missing")
        ));

        try{
            $timeline->play($this->session);
            self::fail("Expected an InvalidArgumentException");
        }catch(\InvalidArgumentException $e){
            self::assertStringContainsString("cameraapi_test:deferred_missing", $e->getMessage());
        }
        self::assertSame([], $this->sent);
        self::assertNull($this->session->getRun());
    }

    public function testDeferredCommandFactoryFailureEndsTheRunWithAnError() : void{
        $run = (new CameraTimeline())
            ->step(DeferredCommand::of(static function(CameraSession $session) : CameraCommand{
                throw new \RuntimeException("no luck");
            }))
            ->call($this->mark("after"))
            ->play($this->session);

        self::assertNotNull($run);
        self::assertFalse($run->isRunning());
        self::assertSame([], $this->order);
        self::assertNotEmpty(array_filter($this->logged, static fn(string $m) => str_contains($m, "no luck")));
    }

    /**
     * Asserts that of all the given runs only $expected still runs, and that it is the run of the session.
     *
     * @param list<\kim\present\cameraapi\timeline\TimelineRun> $runs
     */
    private function assertOnlyRunning(array $runs, ?\kim\present\cameraapi\timeline\TimelineRun $expected) : void{
        $running = array_values(array_filter($runs, static fn($run) : bool => $run->isRunning()));
        self::assertSame($expected === null ? [] : [$expected], $running);
        self::assertSame($expected, $this->session->getRun());
    }

    public function testReplacedListenerPlayingAnotherTimelineLeavesOneRun() : void{
        $runs = [];
        $b = (new CameraTimeline())->call($this->mark("b0"))->wait(1.0)->call($this->mark("b1"));
        $first = true;
        $this->listen(CameraTimelineStopEvent::class, function($event) use ($b, &$first, &$runs) : void{
            if($first && $event->getReason() === CameraTimelineStopEvent::REASON_REPLACED){
                $first = false;
                $runs[] = $b->play($event->getRun()->getSession());
            }
        });
        $runs[] = (new CameraTimeline())->wait(5.0)->call($this->mark("a"))->play($this->session);
        $c = (new CameraTimeline())->wait(0.5)->call($this->mark("c"))->play($this->session);
        $runs[] = $c;

        self::assertCount(3, $runs);
        $this->assertOnlyRunning($runs, $c);
        $this->tick(40);
        self::assertSame(["b0", "c"], $this->order);
        self::assertNull($this->session->getRun());
    }

    public function testStoppedListenerPlayingAnotherTimelineLeavesOneRun() : void{
        $runs = [];
        $b = (new CameraTimeline())->call($this->mark("b0"))->wait(1.0)->call($this->mark("b1"));
        $this->listen(CameraTimelineStopEvent::class, function(CameraTimelineStopEvent $event) use ($b, &$runs){
            $stopped = $event->getReason() === CameraTimelineStopEvent::REASON_STOPPED;
            if($stopped && $event->getRun()->getTimeline() !== $b){
                $runs[] = $b->play($event->getRun()->getSession());
            }
        });
        $a = (new CameraTimeline())->wait(5.0)->call($this->mark("a"))->play($this->session);
        self::assertNotNull($a);
        $runs[] = $a;
        $a->stop();

        self::assertCount(2, $runs);
        $this->assertOnlyRunning($runs, $runs[1]);
        $this->session->stop();
        $this->assertOnlyRunning($runs, null);
        $this->tick(40);
        self::assertSame(["b0"], $this->order);
    }

    public function testFinishListenerPlayingAnotherTimelineLeavesOneRun() : void{
        $runs = [];
        $a = null;
        $b = (new CameraTimeline())->call($this->mark("b0"))->wait(1.0)->call($this->mark("b1"));
        $next = (new CameraTimeline())->call($this->mark("n0"))->wait(1.0)->call($this->mark("n1"));
        $this->listen(CameraTimelineFinishEvent::class, function($event) use ($b, &$a, &$runs){
            if($event->getRun()->getTimeline() === $a){
                $runs[] = $b->play($event->getRun()->getSession());
            }
        });
        $a = (new CameraTimeline())->call($this->mark("a"))->then($next);
        $first = $a->play($this->session);
        self::assertNotNull($first);
        $runs[] = $first;

        // The timeline of then() replaces the one the listener played
        self::assertCount(2, $runs);
        $running = $this->session->getRun();
        self::assertNotNull($running);
        self::assertSame($next, $running->getTimeline());
        $runs[] = $running;
        $this->assertOnlyRunning($runs, $running);
        $this->tick(40);
        self::assertSame(["a", "b0", "n0", "n1"], $this->order);
    }

    public function testPlayListenerPlayingAnotherTimelineLeavesOneRun() : void{
        $runs = [];
        $b = (new CameraTimeline())->call($this->mark("b0"))->wait(1.0)->call($this->mark("b1"));
        $first = true;
        $this->listen(CameraTimelinePlayEvent::class, function($event) use ($b, &$first, &$runs){
            if($first){
                $first = false;
                $runs[] = $b->play($event->getSession());
            }
        });
        $a = (new CameraTimeline())->call($this->mark("a0"))->wait(1.0)->call($this->mark("a1"))->play($this->session);
        self::assertNotNull($a);
        $runs[] = $a;

        self::assertCount(2, $runs);
        $this->assertOnlyRunning($runs, $a);
        $this->tick(40);
        self::assertSame(["b0", "a0", "a1"], $this->order);
    }

    public function testReplacedListenersThatNeverStopPlayingAreRejected() : void{
        $runs = [];
        $b = (new CameraTimeline())->wait(1.0)->call($this->mark("b"));
        $this->listen(CameraTimelineStopEvent::class, function(CameraTimelineStopEvent $event) use ($b, &$runs){
            if($event->getReason() === CameraTimelineStopEvent::REASON_REPLACED){
                $runs[] = $b->play($event->getRun()->getSession());
            }
        });
        (new CameraTimeline())->wait(5.0)->call($this->mark("a"))->play($this->session);

        $this->expectException(\LogicException::class);
        try{
            (new CameraTimeline())->wait(1.0)->play($this->session);
        }finally{
            // Whatever the listeners left behind is a single run
            self::assertLessThanOrEqual(1, count(array_filter($runs, static fn($run) : bool => $run?->isRunning())));
        }
    }

    public function testLoopWithOnlySignalWaitsRunsOneLapPerSignal() : void{
        $run = (new CameraTimeline())->call($this->mark("lap"))->waitUntil("go")->loop()->play($this->session);
        self::assertNotNull($run);
        self::assertSame(["lap"], $this->order);
        self::assertSame("go", $run->getWaitingSignal());

        $run->emitSignal("go");
        $this->tick(1);
        self::assertSame(["lap", "lap"], $this->order);
        self::assertTrue($run->isRunning());
        self::assertSame("go", $run->getWaitingSignal());

        $run->emitSignal("go");
        $this->tick(1);
        self::assertSame(["lap", "lap", "lap"], $this->order);
        $this->tick(40);
        self::assertSame(["lap", "lap", "lap"], $this->order);
        $run->stop();
    }

    public function testLoopKeepsASignalThatArrivedDuringTheTailOfALap() : void{
        $run = (new CameraTimeline())->waitUntil("go")->call($this->mark("x"))->wait(1.0)->loop()->play($this->session);
        self::assertNotNull($run);
        $run->emitSignal("go");
        self::assertSame(["x"], $this->order);

        $this->tick(10);
        $run->emitSignal("go");
        $this->tick(10);
        self::assertSame(["x", "x"], $this->order, "The next lap uses the signal of the tail");
        $this->tick(40);
        self::assertSame(["x", "x"], $this->order);
        self::assertSame("go", $run->getWaitingSignal());
        $run->stop();
        self::assertNull($run->getWaitingSignal());
    }

    public function testRunEndsWithQuitWhenThePlayerIsGoneAtTheNextStep() : void{
        $reasons = [];
        $this->listen(CameraTimelineStopEvent::class, function(CameraTimelineStopEvent $event) use (&$reasons) : void{
            $reasons[] = $event->getReason();
        });
        $player = SwitchableStubPlayer::create($this->createStub(NetworkSession::class));
        $session = new CameraSession($player);
        $run = (new CameraTimeline())->wait(1.0)->call($this->mark("never"))->play($session);
        self::assertNotNull($run);

        $player->setConnected(false);
        $this->tick(40);
        self::assertFalse($run->isRunning());
        self::assertNull($session->getRun());
        self::assertSame([CameraTimelineStopEvent::REASON_QUIT], $reasons);
        self::assertSame([], $this->order);
    }
}
