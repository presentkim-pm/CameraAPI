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
use kim\present\cameraapi\camera\preset\CameraPresetRegistry;
use kim\present\cameraapi\event\CameraTimelineFinishEvent;
use kim\present\cameraapi\event\CameraTimelinePlayEvent;
use kim\present\cameraapi\event\CameraTimelineStopEvent;
use kim\present\cameraapi\session\CameraSession;
use kim\present\cameraapi\timeline\CameraTimeline;
use kim\present\cameraapi\timeline\CameraTimelineParser;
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
            $timeline->add($this->mark("a$i"));
            $expected[] = "a$i";
        }
        $timeline->wait(1.0);
        for($i = 0; $i < 30; ++$i){
            $timeline->add($this->mark("b$i"));
            $expected[] = "b$i";
        }
        $timeline->wait(1.0);
        $timeline->add($this->mark("end"));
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
            ->add($this->mark("late"));

        $timeline->play($this->session);
        $this->tick(15);
        self::assertSame([], $this->order, "0.7s + 0.1s must not be truncated to 15 ticks");
        $this->tick(1);
        self::assertSame(["late"], $this->order);
    }

    public function testLoopRestartsAfterTheLastStepOfTheSameTick() : void{
        $timeline = (new CameraTimeline())
            ->add($this->mark("start"))
            ->wait(1.0)
            ->add($this->mark("end1"))
            ->add($this->mark("end2"))
            ->setLoop();

        $timeline->play($this->session);
        $this->tick(20);
        self::assertSame(["start", "end1", "end2", "start"], $this->order);

        $this->tick(20);
        self::assertSame(["start", "end1", "end2", "start", "end1", "end2", "start"], $this->order);
        self::assertTrue($this->session->isTimelinePlaying());

        $this->session->stop();
        $this->tick(40);
        self::assertCount(7, $this->order);
    }

    public function testStopInsideAStepSkipsTheRestOfTheTickAndTheLoop() : void{
        $timeline = (new CameraTimeline())
            ->add($this->mark("start"))
            ->wait(1.0)
            ->add(function(CameraSession $session) : void{
                $this->order[] = "stop";
                $session->stop();
            })
            ->add($this->mark("after-stop"))
            ->setLoop();

        $timeline->play($this->session);
        $this->tick(60);
        self::assertSame(["start", "stop"], $this->order);
        self::assertFalse($this->session->isTimelinePlaying());
    }

    public function testPlayingAnotherTimelineFromALoopingStepReplacesTheLoop() : void{
        $other = (new CameraTimeline())->wait(1.0)->add($this->mark("other"));
        $timeline = (new CameraTimeline())
            ->wait(1.0)
            ->add(function(CameraSession $session) use ($other) : void{
                $this->order[] = "loop";
                $other->play($session);
            })
            ->setLoop();

        $timeline->play($this->session);
        $this->tick(60);
        self::assertSame(["loop", "other"], $this->order);
    }

    public function testStartingStepCanChainAnotherTimeline() : void{
        // The pattern of AfkMine: the first step plays an intro timeline, a later step switches to the main one
        $intro = (new CameraTimeline())->add($this->mark("intro"))->wait(1.0)->add($this->mark("intro-later"));
        $main = (new CameraTimeline())->add($this->mark("main"));
        (new CameraTimeline())
            ->add(function(CameraSession $session) use ($intro) : void{
                $intro->play($session);
            })
            ->add($this->mark("after-intro"))
            ->wait(3.0)
            ->add(function(CameraSession $session) use ($main) : void{
                $main->play($session);
            })
            ->play($this->session);

        $this->tick(100);
        self::assertSame(["intro", "after-intro", "intro-later", "main"], $this->order);
    }

    public function testStopInAStartingStepEndsTheTimeline() : void{
        (new CameraTimeline())
            ->add(function(CameraSession $session) : void{
                $session->stop();
            })
            ->add($this->mark("after-stop"))
            ->wait(1.0)
            ->add($this->mark("later"))
            ->play($this->session);

        $this->tick(40);
        self::assertSame([], $this->order);
    }

    public function testStopListenerCanResetTheSessionWithoutRecursion() : void{
        $reasons = [];
        $this->listen(CameraTimelineStopEvent::class, function(CameraTimelineStopEvent $event) use (&$reasons) : void{
            $reasons[] = $event->getReason();
            $event->getSession()->reset();
        });

        (new CameraTimeline())->wait(5.0)->add($this->mark("never"))->play($this->session);
        $this->session->stop();
        $this->tick(120);

        self::assertSame([CameraTimelineStopEvent::REASON_STOPPED], $reasons);
        self::assertSame([], $this->order);
    }

    public function testLoopWaitsForTrailingWait() : void{
        $timeline = (new CameraTimeline())
            ->add($this->mark("x"))
            ->wait(1.0)
            ->add($this->mark("y"))
            ->wait(0.5)
            ->setLoop();

        $timeline->play($this->session);
        $this->tick(29);
        self::assertSame(["x", "y"], $this->order);
        $this->tick(1);
        self::assertSame(["x", "y", "x"], $this->order);
    }

    public function testWaitUntilResumesRelativeToTheSignal() : void{
        $timeline = (new CameraTimeline())
            ->add($this->mark("a"))
            ->wait(0.5)
            ->add($this->mark("b"))
            ->waitUntil("go")
            ->wait(0.5)
            ->add($this->mark("c"));

        $timeline->play($this->session);
        self::assertNull($this->session->getWaitingSignal(), "the pause starts when the wait before it has elapsed");
        $this->tick(9);
        self::assertNull($this->session->getWaitingSignal());
        $this->tick(1);
        self::assertSame("go", $this->session->getWaitingSignal());
        $this->tick(100);
        self::assertSame(["a", "b"], $this->order);
        self::assertTrue($this->session->isTimelinePlaying());

        $this->session->emitSignal("other");
        self::assertSame("go", $this->session->getWaitingSignal());

        $this->session->emitSignal("go");
        self::assertNull($this->session->getWaitingSignal());
        $this->tick(9);
        self::assertSame(["a", "b"], $this->order);
        $this->tick(1);
        self::assertSame(["a", "b", "c"], $this->order);
    }

    public function testSignalEmittedBeforeTheWaitIsReachedDoesNotSkipEarlierSteps() : void{
        (new CameraTimeline())
            ->add($this->mark("a"))
            ->wait(3.0)
            ->add($this->mark("c"))
            ->wait(2.0)
            ->waitUntil("x")
            ->add($this->mark("b"))
            ->play($this->session);

        $this->tick(20);
        $this->session->emitSignal("x");
        $this->tick(79);
        self::assertSame(["a", "c"], $this->order);
        self::assertNull($this->session->getWaitingSignal());

        $this->tick(1);
        self::assertSame(["a", "c", "b"], $this->order, "the remembered signal resumes as soon as the wait is reached");
        self::assertFalse($this->session->isTimelinePlaying());
    }

    public function testSignalEmittedBeforePlayingIsDiscarded() : void{
        $this->session->emitSignal("x");
        (new CameraTimeline())->waitUntil("x")->add($this->mark("b"))->play($this->session);
        self::assertSame([], $this->order);
        self::assertSame("x", $this->session->getWaitingSignal());
    }

    public function testRememberedSignalIsDroppedWhenTheTimelineStops() : void{
        $timeline = (new CameraTimeline())->wait(1.0)->waitUntil("x")->add($this->mark("b"));
        $timeline->play($this->session);
        $this->session->emitSignal("x");
        $this->session->stop();

        $timeline->play($this->session);
        $this->tick(30);
        self::assertSame([], $this->order);
        self::assertSame("x", $this->session->getWaitingSignal());
    }

    public function testRememberedSignalIsDroppedWhenTheTimelineIsReplaced() : void{
        (new CameraTimeline())->wait(1.0)->waitUntil("x")->add($this->mark("old"))->play($this->session);
        $this->session->emitSignal("x");

        (new CameraTimeline())->wait(0.5)->waitUntil("x")->add($this->mark("new"))->play($this->session);
        $this->tick(30);
        self::assertSame([], $this->order);
        self::assertSame("x", $this->session->getWaitingSignal());
    }

    public function testSignalEmittedByTheFirstStepOfAResumedChunkIsRemembered() : void{
        (new CameraTimeline())
            ->waitUntil("a")
            ->add(fn(CameraSession $session) => $session->emitSignal("b"))
            ->waitUntil("b")
            ->add($this->mark("c"))
            ->play($this->session);

        $this->session->emitSignal("a");
        self::assertSame(["c"], $this->order);
        self::assertNull($this->session->getWaitingSignal());
    }

    public function testSignalWaitAfterAWaitKeepsTheDelayBeforeIt() : void{
        (new CameraTimeline())
            ->wait(1.0)
            ->add($this->mark("before"))
            ->waitUntil("x")
            ->add($this->mark("after"))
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
        $otherTimeline = (new CameraTimeline())->wait(0.5)->wait(0.5)->add($this->mark("other"));
        $otherTimeline->play($other);

        $timeline = (new CameraTimeline())
            ->wait(0.25)
            ->add(function(CameraSession $session) : void{
                throw new \RuntimeException("boom");
            })
            ->wait(0.25)
            ->add($this->mark("after"));
        $timeline->play($this->session);

        $this->tick(40);

        self::assertSame(["other"], $this->order);
        self::assertFalse($this->session->isTimelinePlaying());
        self::assertNotEmpty(array_filter($this->logged, static fn(string $m) => str_contains($m, "boom")));
    }

    public function testFailingImmediateStepDoesNotThrowFromPlay() : void{
        $timeline = (new CameraTimeline())
            ->add(function(CameraSession $session) : void{
                throw new \RuntimeException("immediate boom");
            })
            ->wait(0.5)
            ->add($this->mark("after"));

        $timeline->play($this->session);
        $this->tick(40);

        self::assertSame([], $this->order);
        self::assertFalse($this->session->isTimelinePlaying());
        self::assertNotEmpty(array_filter($this->logged, static fn(string $m) => str_contains($m, "immediate boom")));
    }

    public function testStopEventReportsErrorAndReplacement() : void{
        $reasons = [];
        $this->listen(CameraTimelineStopEvent::class, function(CameraTimelineStopEvent $event) use (&$reasons) : void{
            $reasons[] = $event->getReason();
        });

        $first = (new CameraTimeline())->wait(5.0)->add($this->mark("first"));
        $first->play($this->session);
        $second = (new CameraTimeline())->wait(5.0)->add($this->mark("second"));
        $second->play($this->session);
        self::assertSame([CameraTimelineStopEvent::REASON_REPLACED], $reasons);

        $third = (new CameraTimeline())->add(function(CameraSession $session) : void{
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

        (new CameraTimeline())->wait(5.0)->add($this->mark("first"))->play($this->session);
        $this->session->stop();
        self::assertSame([CameraTimelineStopEvent::REASON_STOPPED], $reasons);
        self::assertFalse($this->session->isTimelinePlaying());
    }

    public function testPlayEventCanCancelAndShowsReplacement() : void{
        $replacing = [];
        $this->listen(CameraTimelinePlayEvent::class, function(CameraTimelinePlayEvent $event) use (&$replacing) : void{
            $replacing[] = $event->isReplacingTimeline();
            if($event->getTimeline() === $this->cancelled){
                $event->cancel();
            }
        });

        $running = (new CameraTimeline())->wait(1.0)->add($this->mark("running"));
        $running->play($this->session);

        $this->cancelled = (new CameraTimeline())->add($this->mark("cancelled"));
        $this->cancelled->play($this->session);

        self::assertSame([false, true], $replacing);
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
            $finished[] = [$event->getTimeline(), $event->getSession(), $event->getPlayer(), $this->order];
        });
        $timeline = (new CameraTimeline())->add($this->mark("a"))->wait(0.5)->add($this->mark("b"));
        $timeline->play($this->session);
        $this->tick(9);
        self::assertSame([], $finished);
        self::assertTrue($this->session->isTimelinePlaying());

        $this->tick(1);
        self::assertCount(1, $finished);
        self::assertSame([$timeline, $this->session, $this->player, ["a", "b"]], $finished[0]);
        self::assertFalse($this->session->isTimelinePlaying());
        self::assertFalse(isset(self::playingMap()[$this->session]));
        self::assertSame([], (new \ReflectionProperty(CameraSession::class, "activeTasks"))->getValue($this->session));

        $this->tick(40);
        self::assertCount(1, $finished);
    }

    public function testTimelineWithoutDelayedStepsFinishesImmediately() : void{
        $finished = 0;
        $this->listen(CameraTimelineFinishEvent::class, function() use (&$finished) : void{
            ++$finished;
        });
        (new CameraTimeline())->add($this->mark("a"))->play($this->session);
        self::assertSame(1, $finished);
        self::assertFalse(isset(self::playingMap()[$this->session]));
    }

    public function testFinishEventIsNotCalledForStoppedFailedOrLoopingTimelines() : void{
        $finished = 0;
        $this->listen(CameraTimelineFinishEvent::class, function() use (&$finished) : void{
            ++$finished;
        });

        (new CameraTimeline())->wait(0.5)->add($this->mark("a"))->play($this->session);
        $this->session->stop();
        $this->tick(20);

        (new CameraTimeline())
            ->wait(0.25)
            ->add(function() : void{
                throw new \RuntimeException("boom");
            })
            ->play($this->session);
        $this->tick(20);

        (new CameraTimeline())->add($this->mark("loop"))->wait(0.5)->setLoop()->play($this->session);
        $this->tick(40);
        self::assertSame(0, $finished);
        self::assertTrue($this->session->isTimelinePlaying());
    }

    public function testHandOffFromTheLastStepIsNotAReplacement() : void{
        $reasons = [];
        $replacing = [];
        $finished = [];
        $this->listen(CameraTimelineStopEvent::class, function(CameraTimelineStopEvent $event) use (&$reasons) : void{
            $reasons[] = $event->getReason();
        });
        $this->listen(CameraTimelinePlayEvent::class, function(CameraTimelinePlayEvent $event) use (&$replacing) : void{
            $replacing[] = $event->isReplacingTimeline();
        });
        $this->listen(CameraTimelineFinishEvent::class, function(CameraTimelineFinishEvent $event) use (&$finished
        ) : void{
            $finished[] = $event->getTimeline();
        });

        $next = (new CameraTimeline())->add($this->mark("next"))->wait(0.5)->add($this->mark("next-end"));
        $first = (new CameraTimeline())->wait(0.5)->add(fn(CameraSession $session) => $next->play($session));
        $first->play($this->session);
        $this->tick(10);

        self::assertSame([false, false], $replacing);
        self::assertSame([], $reasons);
        self::assertSame(["next"], $this->order);
        self::assertSame([$first], $finished);
        self::assertTrue($this->session->isTimelinePlaying(), "the handed over timeline keeps running");
        self::assertSame($next, self::playingMap()[$this->session]);

        $this->tick(10);
        self::assertSame(["next", "next-end"], $this->order);
        self::assertSame([$first, $next], $finished);
        self::assertFalse(isset(self::playingMap()[$this->session]));
    }

    public function testPlayingAnotherTimelineBeforeTheLastStepStillReplaces() : void{
        $reasons = [];
        $this->listen(CameraTimelineStopEvent::class, function(CameraTimelineStopEvent $event) use (&$reasons) : void{
            $reasons[] = $event->getReason();
        });
        $next = (new CameraTimeline())->wait(1.0)->add($this->mark("next"));
        (new CameraTimeline())
            ->wait(0.5)
            ->add(fn(CameraSession $session) => $next->play($session))
            ->add($this->mark("last"))
            ->play($this->session);
        $this->tick(10);

        self::assertSame([CameraTimelineStopEvent::REASON_REPLACED], $reasons);
        self::assertSame([], $this->order);
    }

    /**
     * @return \WeakMap<CameraSession, CameraTimeline>
     */
    private static function playingMap() : \WeakMap{
        /** @var \WeakMap<CameraSession, CameraTimeline> $map */
        $map = (new \ReflectionMethod(CameraTimeline::class, "playing"))->invoke(null);
        return $map;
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
        self::assertFalse($this->session->isTimelinePlaying());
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
        (new CameraTimeline())->add($this->mark("x"))->play($this->session);
    }

    public function testPlayWithDisabledPluginThrowsLogicException() : void{
        (new \ReflectionProperty(PluginBase::class, "isEnabled"))->setValue($this->main, false);
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage("CameraAPI plugin is not enabled");
        (new CameraTimeline())->add($this->mark("x"))->play($this->session);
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
