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
use kim\present\cameraapi\command\CameraAimAssist;
use kim\present\cameraapi\command\CameraAimAssistPriority;
use kim\present\cameraapi\command\CameraAttach;
use kim\present\cameraapi\command\CameraClear;
use kim\present\cameraapi\command\CameraCommand;
use kim\present\cameraapi\command\CameraFade;
use kim\present\cameraapi\command\CameraFog;
use kim\present\cameraapi\command\CameraFov;
use kim\present\cameraapi\command\CameraSet;
use kim\present\cameraapi\command\CameraShake;
use kim\present\cameraapi\command\CameraSpline;
use kim\present\cameraapi\command\CameraTarget;
use kim\present\cameraapi\command\DeferredCommand;
use kim\present\cameraapi\command\RegistryReference;
use kim\present\cameraapi\command\RegistryKind;
use kim\present\cameraapi\command\CameraHud;
use kim\present\cameraapi\session\CameraSession;
use kim\present\cameraapi\type\EaseType;
use kim\present\cameraapi\type\ShakeType;
use PHPUnit\Framework\Attributes\DataProvider;
use pocketmine\entity\Entity;
use pocketmine\entity\Location;
use pocketmine\math\Vector2;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\NetworkSession;
use pocketmine\network\mcpe\protocol\CameraInstructionPacket;
use pocketmine\network\mcpe\protocol\types\camera\CameraSetInstruction;
use pocketmine\player\Player;
use pocketmine\world\World;

/**
 * Commands are immutable values: invalid values are rejected when they are created, registry references when they are
 * applied, and relative positions are calculated from the player at that moment.
 */
final class CameraCommandTest extends PacketTestCase{

    private function placePlayer(
        Player $player,
        float $x,
        float $y,
        float $z,
        float $yaw = 0.0,
        float $pitch = 0.0
    ) : void{
        $world = $this->createStub(World::class);
        $world->method("isLoaded")->willReturn(true);
        $location = new Location($x, $y, $z, $world, $yaw, $pitch);
        (new \ReflectionProperty(Entity::class, "location"))->setValue($player, $location);
    }

    private function sentSet() : CameraSetInstruction{
        $pk = $this->sentOne(CameraInstructionPacket::class);
        self::assertInstanceOf(CameraInstructionPacket::class, $pk);
        $set = $pk->getSet();
        self::assertNotNull($set);
        return $set;
    }

    public function testRelativePositionIsCalculatedWhenApplied() : void{
        $this->placePlayer($this->player, 0.0, 64.0, 0.0);

        $command = CameraSet::preset(CameraPresetRegistry::PRESET_FREE)
            ->positionOffset(new Vector3(1, 2, 3))
            ->facingOffset(new Vector3(0, 1, 0));

        // The player moves after the command was created (for example before a delayed timeline step runs)
        $this->placePlayer($this->player, 10.0, 70.0, 20.0);
        $this->session->apply($command);

        $set = $this->sentSet();
        self::assertEquals(new Vector3(11, 72, 23), $set->getCameraPosition());
        self::assertEquals(new Vector3(10, 71, 20), $set->getFacingPosition());
    }

    public function testLocalPositionFollowsYaw() : void{
        // yaw 270 faces +X in PocketMine
        $this->placePlayer($this->player, 0.0, 64.0, 0.0, 270.0);

        $this->session->apply(
            CameraSet::preset(CameraPresetRegistry::PRESET_FREE)->positionLocal(new Vector3(0, 0, 5))
        );

        $position = $this->sentSet()->getCameraPosition();
        self::assertNotNull($position);
        self::assertEqualsWithDelta(5.0, $position->x, 0.0001);
        self::assertEqualsWithDelta(64.0, $position->y, 0.0001);
        self::assertEqualsWithDelta(0.0, $position->z, 0.0001);
    }

    public function testRotationToDoesNotDependOnCallOrder() : void{
        $rotationFirst = CameraSet::preset(CameraPresetRegistry::PRESET_FREE)
            ->rotationTo(new Vector3(0, 64, 10))
            ->position(new Vector3(0, 64, 0));
        $positionFirst = CameraSet::preset(CameraPresetRegistry::PRESET_FREE)
            ->position(new Vector3(0, 64, 0))
            ->rotationTo(new Vector3(0, 64, 10));

        $this->session->apply($rotationFirst);
        $first = $this->sentSet()->getRotation();
        $this->sent = [];
        $this->session->apply($positionFirst);
        $second = $this->sentSet()->getRotation();

        self::assertEquals($first, $second);
        self::assertEqualsWithDelta(0.0, $first?->getYaw() ?? -1.0, 0.0001);
        self::assertEqualsWithDelta(0.0, $first->getPitch(), 0.0001);
    }

    public function testRotationToUsesRelativePosition() : void{
        $this->placePlayer($this->player, 0.0, 64.0, 0.0);

        $this->session->apply(CameraSet::preset(CameraPresetRegistry::PRESET_FREE)
            ->rotationTo(new Vector3(0, 64, 10))
            ->positionOffset(new Vector3(0, 0, 4)));

        $set = $this->sentSet();
        self::assertEquals(new Vector3(0, 64, 4), $set->getCameraPosition());
        self::assertEqualsWithDelta(0.0, $set->getRotation()?->getYaw() ?? -1.0, 0.0001);
    }

    public function testRotationToWithoutPositionExplainsHowToFix() : void{
        $command = CameraSet::preset(CameraPresetRegistry::PRESET_FREE)->rotationTo(new Vector3(0, 0, 0));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage("positionOffset()");
        $this->session->apply($command);
    }

    public function testCommandsOfAnOfflinePlayerSendNothing() : void{
        $session = new CameraSession(StubPlayer::create($this->createStub(NetworkSession::class)));
        // nothing else holds the stub player, so the session lost its player

        $session->apply(
            CameraSet::preset(CameraPresetRegistry::PRESET_FREE)->positionOffset(new Vector3(0, 1, 0)),
            CameraFade::create(),
            CameraShake::start()
        );

        self::assertSame([], $this->sent);
    }

    public function testUnknownPresetMessageListsRegisteredPresets() : void{
        try{
            $this->session->apply(CameraSet::preset("cameraapi_test:missing"));
            self::fail("Expected an InvalidArgumentException");
        }catch(\InvalidArgumentException $e){
            self::assertStringContainsString("cameraapi_test:missing", $e->getMessage());
            self::assertStringContainsString(CameraPresetRegistry::PRESET_FREE, $e->getMessage());
        }
        self::assertSame([], $this->sent);
    }

    public function testCommandsAreImmutable() : void{
        $base = CameraSet::preset(CameraPresetRegistry::PRESET_FREE);
        $moved = $base->position(new Vector3(1, 2, 3));
        self::assertNotSame($base, $moved);

        $this->session->apply($base);
        self::assertNull($this->sentSet()->getCameraPosition(), "the original command is not changed by with methods");
        $this->sent = [];
        $this->session->apply($moved);
        self::assertEquals(new Vector3(1, 2, 3), $this->sentSet()->getCameraPosition());

        $fade = CameraFade::create();
        self::assertNotSame($fade, $fade->in(1.0));
    }

    public function testOneCommandCanBeAppliedToSeveralSessions() : void{
        $other = new CameraSession($this->player);
        $command = CameraSet::preset(CameraPresetRegistry::PRESET_FREE)->position(new Vector3(1, 2, 3));

        $this->session->apply($command);
        $other->apply($command);

        self::assertCount(2, $this->sent);
        self::assertSame("minecraft:free", $this->session->getCameraPreset());
        self::assertSame("minecraft:free", $other->getCameraPreset());
    }

    public function testRequirements() : void{
        $references = CameraSet::preset("Cameraapi_Test:Shot")->getRequirements();
        self::assertCount(1, $references);
        self::assertSame(RegistryKind::CAMERA_PRESET, $references[0]->getKind());
        self::assertSame("Cameraapi_Test:Shot", $references[0]->getName());
        self::assertFalse($references[0]->isRegistered());

        self::assertSame([], CameraFade::create()->getRequirements());
        self::assertSame(RegistryKind::HUD_PRESET, CameraHud::preset("clear")->getRequirements()[0]->getKind());
        self::assertTrue(CameraHud::preset("CLEAR")->getRequirements()[0]->isRegistered());
        self::assertSame(RegistryKind::AIM_ASSIST_PRESET, CameraAimAssist::preset("x:y")->getRequirements()[0]->getKind());
        self::assertSame([], CameraAimAssist::clear()->getRequirements());
        self::assertCount(2, CameraAimAssistPriority::create()->withActor("a:b", "c:d", "e", 1)->getRequirements());
    }

    public function testDeferredCommandAppliesTheCommandOfTheFactoryToTheSession() : void{
        $received = [];
        $command = DeferredCommand::of(function(CameraSession $session) use (&$received) : CameraCommand{
            $received[] = $session;
            return CameraSet::preset(CameraPresetRegistry::PRESET_FREE)->position(new Vector3(4, 5, 6));
        });
        self::assertSame([], $received, "the factory is not called when the command is created");

        $this->session->apply($command);
        self::assertSame([$this->session], $received);
        self::assertEquals(new Vector3(4, 5, 6), $this->sentSet()->getCameraPosition());
        self::assertSame("minecraft:free", $this->session->getCameraPreset());

        $other = new CameraSession($this->player);
        $other->apply($command);
        self::assertSame([$this->session, $other], $received);
    }

    public function testDeferredCommandReturnsTheGivenRequirements() : void{
        $none = DeferredCommand::of(static fn(CameraSession $session) : CameraCommand => CameraFade::create());
        self::assertSame([], $none->getRequirements());

        $first = RegistryReference::cameraPreset("cameraapi_test:a");
        $second = RegistryReference::hudPreset("clear");
        $command = DeferredCommand::of(
            static fn(CameraSession $session) : CameraCommand => CameraFade::create(),
            $first,
            $second
        );
        self::assertSame([$first, $second], $command->getRequirements());
    }

    public function testDeferredCommandChecksTheRegistryOfTheCreatedCommandWhenApplied() : void{
        $command = DeferredCommand::of(
            static fn(CameraSession $session) : CameraCommand => CameraSet::preset("cameraapi_test:deferred_gone")
        );
        $this->expectException(\InvalidArgumentException::class);
        $this->session->apply($command);
    }

    public function testDeferredCommandOfAnOfflinePlayerDoesNotCallTheFactory() : void{
        $session = new CameraSession(StubPlayer::create($this->createStub(NetworkSession::class)));
        $calls = 0;
        $session->apply(DeferredCommand::of(function(CameraSession $session) use (&$calls) : CameraCommand{
            ++$calls;
            return CameraClear::create();
        }));

        self::assertSame(0, $calls);
        self::assertSame([], $this->sent);
    }

    public function testRemoveIgnoreStartingValuesAndDefault() : void{
        $this->session->apply(
            CameraSet::preset(CameraPresetRegistry::PRESET_FREE)->removeIgnoreStartingValues()->asDefault()
        );

        $set = $this->sentSet();
        self::assertTrue($set->getDefault());
        self::assertTrue($set->isIgnoringStartingValuesComponent());
    }

    public function testTargetOffsetNeedsAnEntity() : void{
        $this->expectException(\LogicException::class);
        CameraTarget::clear()->offset(new Vector3(0, 1, 0));
    }

    /**
     * @return array<string, array{\Closure() : CameraCommand}>
     */
    public static function invalidValues() : array{
        return [
            "negative fade in" => [static fn() => CameraFade::create()->in(-0.1)],
            "NaN fade stay" => [static fn() => CameraFade::create()->stay(NAN)],
            "infinite fade out" => [static fn() => CameraFade::create()->out(INF)],
            "fade in above the maximum" => [static fn() => CameraFade::create()->in(10.5)],
            "color channel too high" => [static fn() => CameraFade::create()->rgb(256, 0, 0)],
            "negative color channel" => [static fn() => CameraFade::create()->rgb(0, -1, 0)],
            "zero fov" => [static fn() => CameraFov::set(0.0)],
            "fov of 180" => [static fn() => CameraFov::set(180.0)],
            "NaN fov" => [static fn() => CameraFov::set(NAN)],
            "negative fov ease" => [static fn() => CameraFov::set(70.0)->ease(EaseType::LINEAR, -1.0)],
            "NaN fov ease" => [static fn() => CameraFov::set(70.0)->ease(EaseType::LINEAR, NAN)],
            "negative set ease" => [static fn() => CameraSet::preset("a:b")->ease(EaseType::LINEAR, -2.0)],
            "infinite set ease" => [static fn() => CameraSet::preset("a:b")->ease(EaseType::LINEAR, INF)],
            "NaN set position" => [static fn() => CameraSet::preset("a:b")->position(new Vector3(NAN, 0, 0))],
            "infinite set rotation" => [static fn() => CameraSet::preset("a:b")->rotation(INF, 0.0)],
            "empty set preset" => [static fn() => CameraSet::preset(" ")],
            "NaN target offset" => [static fn() => CameraTarget::entity(1)->offset(new Vector3(0, NAN, 0))],
            "zero spline time" => [static fn() => CameraSpline::create()->time(0.0)],
            "negative rotation key frame time" => [
                static fn() => CameraSpline::create()->rotation(new Vector3(0, 0, 0), -1.0)
            ],
            "progress value above 1" => [static fn() => CameraSpline::create()->progress(1.5, 1.0, EaseType::LINEAR)],
            "NaN progress time" => [static fn() => CameraSpline::create()->progress(0.5, NAN, EaseType::LINEAR)],
            "negative shake intensity" => [static fn() => CameraShake::start(-0.5)],
            "NaN shake intensity" => [static fn() => CameraShake::start(NAN)],
            "infinite shake duration" => [static fn() => CameraShake::start(0.5, INF)],
            "negative shake duration" => [static fn() => CameraShake::start(0.5, -1.0)],
            "empty fog id" => [static fn() => CameraFog::push("")],
            "empty hud preset" => [static fn() => CameraHud::preset("")],
            "aim assist view angle below the minimum" => [static fn() => CameraAimAssist::clear()->viewAngle(5.0, 50.0)],
            "aim assist view angle above the maximum" => [static fn() => CameraAimAssist::clear()->viewAngle(50.0, 120.0)],
            "NaN aim assist view angle" => [static fn() => CameraAimAssist::clear()->viewAngle(NAN, 50.0)],
            "aim assist distance below the minimum" => [static fn() => CameraAimAssist::clear()->distance(0.5)],
            "aim assist distance above the maximum" => [static fn() => CameraAimAssist::clear()->distance(17.0)]
        ];
    }

    /**
     * @param \Closure() : CameraCommand $create
     */
    #[DataProvider("invalidValues")]
    public function testInvalidValuesAreRejectedWhenTheCommandIsCreated(\Closure $create) : void{
        $this->expectException(\InvalidArgumentException::class);
        $create();
    }

    public function testSplineWithoutEnoughPointsIsRejectedWhenApplied() : void{
        $command = CameraSpline::create()->point(new Vector3(0, 0, 0));

        $this->expectException(\InvalidArgumentException::class);
        $this->session->apply($command);
    }

    public function testFadeTimesAboveTheOfficialMaximumAreRejectedNotClamped() : void{
        $this->session->apply(CameraFade::create()->in(10.0)->stay(9.5)->out(0.0));

        $pk = $this->sentOne(CameraInstructionPacket::class);
        self::assertInstanceOf(CameraInstructionPacket::class, $pk);
        $time = $pk->getFade()?->getTime();
        self::assertSame(CameraFade::MAX_SECONDS, $time?->getFadeInTime());
        self::assertSame(9.5, $time->getStayTime());
        self::assertSame(0.0, $time->getFadeOutTime());
    }

    public function testValidBoundaryValuesAreAccepted() : void{
        $this->session->apply(
            CameraFade::create()->in(0.0)->stay(0.0)->out(0.0)->rgb(0, 255, 128),
            CameraFov::set(179.0)->ease(EaseType::LINEAR, 0.0),
            CameraSpline::create()
                ->time(2.0)
                ->point(new Vector3(0, 0, 0))
                ->point(new Vector3(1, 1, 1))
                ->progress(1.0, 0.0, EaseType::LINEAR),
            CameraShake::start(0.0, 0.0, ShakeType::ROTATIONAL),
            CameraShake::stop(ShakeType::ROTATIONAL),
            CameraAimAssist::clear()->viewAngle(10.0, 90.0)->distance(1.0)->distance(16.0)
        );
        self::assertCount(6, $this->sent);
    }

    public function testViewOffsetAndEntityOffsetAreSent() : void{
        $this->session->apply(
            CameraSet::preset(CameraPresetRegistry::PRESET_FREE)
                ->viewOffset(new Vector2(0.5, 0.25))
                ->entityOffset(new Vector3(0, 1, 0))
                ->ease(EaseType::IN_OUT_BACK, 1.5)
                ->rotation(10.0, 20.0)
        );

        $set = $this->sentSet();
        self::assertSame(0.25, $set->getViewOffset()?->y);
        self::assertEquals(1.0, $set->getEntityOffset()?->y);
        self::assertSame(1.5, $set->getEase()?->getDuration());
        self::assertSame(20.0, $set->getRotation()?->getYaw());
    }

    public function testAttachTakesAnEntityOrARuntimeId() : void{
        $this->session->apply(CameraAttach::entity(77));
        self::assertSame(77, $this->session->getAttachedEntityId());
    }
}
