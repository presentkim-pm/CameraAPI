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

use kim\present\cameraapi\Camera;
use kim\present\cameraapi\command\CameraFov;
use kim\present\cameraapi\event\CameraTimelineStopEvent;
use kim\present\cameraapi\Main;
use kim\present\cameraapi\marker\CameraMarkerEntity;
use kim\present\cameraapi\marker\CameraMarkerRegistry;
use kim\present\cameraapi\session\CameraSessionManager;
use kim\present\cameraapi\timeline\CameraTimeline;
use kim\present\cameraapi\utils\PluginConfig;
use pocketmine\entity\Location;
use pocketmine\entity\Skin;
use pocketmine\event\EventPriority;
use pocketmine\event\HandlerListManager;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\event\RegisteredListener;
use pocketmine\network\mcpe\protocol\CameraAimAssistPresetsPacket;
use pocketmine\network\mcpe\protocol\CameraInstructionPacket;
use pocketmine\network\mcpe\protocol\CameraPresetsPacket;
use pocketmine\plugin\PluginBase;
use pocketmine\plugin\PluginManager;
use pocketmine\Server;
use pocketmine\timings\TimingsHandler;
use pocketmine\world\World;

/**
 * Covers what the plugin class does when a player joins or quits and when the plugin is disabled.
 */
final class MainLifecycleTest extends TimelineTestCase{

    protected function tearDown() : void{
        HandlerListManager::global()->unregisterAll();
        CameraMarkerRegistry::closeAll();
        CameraSessionManager::close();
        parent::tearDown();
    }

    /**
     * @param class-string $class
     */
    private function countSent(string $class) : int{
        return count(array_filter($this->sent, static fn($packet) : bool => $packet instanceof $class));
    }

    public function testJoinCreatesTheSessionAndSendsBothPresetLists() : void{
        self::assertNull(Camera::get($this->player));

        $this->main->onPlayerJoin(new PlayerJoinEvent($this->player, ""));

        self::assertNotNull(Camera::get($this->player));
        self::assertSame(1, $this->countSent(CameraPresetsPacket::class));
        self::assertSame(1, $this->countSent(CameraAimAssistPresetsPacket::class));
    }

    public function testEnablingLateGivesPlayersWhoAreAlreadyOnlineASessionAndBothPresetLists() : void{
        $server = Server::getInstance();
        (new \ReflectionProperty(Server::class, "pluginManager"))
            ->setValue($server, $this->createStub(PluginManager::class));
        (new \ReflectionProperty(PluginBase::class, "server"))->setValue($this->main, $server);
        (new \ReflectionProperty(Main::class, "pluginConfig"))
            ->setValue($this->main, PluginConfig::fromConfig(["enable-creator-cameras-experiment" => false]));
        $this->setOnlinePlayers([$this->player]);
        self::assertNull(Camera::get($this->player), "an online player without a join event has no session yet");

        (new \ReflectionMethod($this->main, "onEnable"))->invoke($this->main);

        self::assertNotNull(Camera::get($this->player));
        self::assertSame(1, $this->countSent(CameraPresetsPacket::class));
        self::assertSame(1, $this->countSent(CameraAimAssistPresetsPacket::class));
    }

    public function testJoinKeepsASessionThatAnotherPluginCreatedEarlier() : void{
        $session = CameraSessionManager::createSession($this->player);
        $session->apply(CameraFov::set(70.0));

        $this->main->onPlayerJoin(new PlayerJoinEvent($this->player, ""));

        self::assertSame($session, Camera::get($this->player));
        self::assertSame(70.0, $session->getFov());
    }

    public function testQuitEndsTheRunWithQuitAndForgetsTheSession() : void{
        $reasons = [];
        HandlerListManager::global()->getListFor(CameraTimelineStopEvent::class)->register(new RegisteredListener(
            function(CameraTimelineStopEvent $event) use (&$reasons) : void{
                $reasons[] = $event->getReason();
            },
            EventPriority::NORMAL,
            $this->main,
            false,
            new TimingsHandler("test")
        ));
        $this->main->onPlayerJoin(new PlayerJoinEvent($this->player, ""));
        $session = Camera::get($this->player);
        self::assertNotNull($session);
        $run = (new CameraTimeline())->wait(5.0)->step(CameraFov::set(60.0))->play($session);
        self::assertNotNull($run);

        $this->main->onPlayerQuit(new PlayerQuitEvent($this->player, "", ""));

        self::assertFalse($run->isRunning());
        self::assertSame([CameraTimelineStopEvent::REASON_QUIT], $reasons);
        self::assertNull(CameraSessionManager::getSession($this->player));
        $this->tick(120);
        self::assertSame(0, $this->countSent(CameraInstructionPacket::class), "no step runs after the player left");
    }

    public function testQuitWithoutASessionDoesNothing() : void{
        $this->main->onPlayerQuit(new PlayerQuitEvent($this->player, "", ""));
        self::assertNull(CameraSessionManager::getSession($this->player));
    }

    public function testDisableEndsRunsClosesMarkersAndResetsTheSessions() : void{
        $server = (new \ReflectionClass(Server::class))->newInstanceWithoutConstructor();
        $world = $this->createStub(World::class);
        $world->method("getServer")->willReturn($server);
        $world->method("isLoaded")->willReturn(true);
        CameraMarkerEntity::setSkin(new Skin("cameraapi:test", str_repeat("\x00", 64 * 64 * 4)));
        $marker = new CameraMarkerEntity(new Location(0.5, 64.0, 0.5, $world, 0.0, 0.0));

        $reasons = [];
        HandlerListManager::global()->getListFor(CameraTimelineStopEvent::class)->register(new RegisteredListener(
            function(CameraTimelineStopEvent $event) use (&$reasons) : void{
                $reasons[] = $event->getReason();
            },
            EventPriority::NORMAL,
            $this->main,
            false,
            new TimingsHandler("test")
        ));
        $session = CameraSessionManager::createSession($this->player);
        $session->apply(CameraFov::set(70.0));
        $run = (new CameraTimeline())->wait(5.0)->step(CameraFov::set(60.0))->play($session);
        self::assertNotNull($run);
        $this->sent = [];

        (new \ReflectionMethod($this->main, "onDisable"))->invoke($this->main);

        self::assertTrue($marker->isClosed());
        self::assertSame(0, CameraMarkerRegistry::count());
        self::assertFalse($run->isRunning());
        self::assertSame([CameraTimelineStopEvent::REASON_DISABLED], $reasons);
        self::assertNull($session->getFov(), "the session was reset, which clears the FOV");
        self::assertNull(CameraSessionManager::getSession($this->player), "the sessions are forgotten");
        self::assertSame(1, $this->countSent(CameraInstructionPacket::class), "the reset sends the FOV clear");
        $this->tick(120);
        self::assertSame(1, $this->countSent(CameraInstructionPacket::class));
    }
}
