<?php

declare(strict_types=1);

namespace kim\present\cameraapi\tests;

use kim\present\cameraapi\camera\preset\CameraPresetRegistry;
use kim\present\cameraapi\session\CameraSession;
use pocketmine\entity\Entity;
use pocketmine\entity\Location;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\NetworkSession;
use pocketmine\network\mcpe\protocol\types\camera\CameraSetInstructionEaseType;
use pocketmine\player\Player;
use pocketmine\world\World;

/**
 * Covers the camera builders: relative positions that are calculated when the instruction is built, and the value
 * validation of the setters.
 */
final class CameraBuilderTest extends PacketTestCase{

    private function placePlayer(Player $player, float $x, float $y, float $z, float $yaw = 0.0, float $pitch = 0.0) : void{
        $world = $this->createStub(World::class);
        $world->method("isLoaded")->willReturn(true);
        $location = new Location($x, $y, $z, $world, $yaw, $pitch);
        (new \ReflectionProperty(Entity::class, "location"))->setValue($player, $location);
    }

    public function testRelativePositionIsCalculatedWhenBuilt() : void{
        $this->placePlayer($this->player, 0.0, 64.0, 0.0);

        $builder = $this->session->set()
                                 ->preset(CameraPresetRegistry::PRESET_FREE)
                                 ->positionOffset(new Vector3(1, 2, 3))
                                 ->facingOffset(new Vector3(0, 1, 0));

        // The player moves after the builder was configured (for example before a delayed timeline step runs)
        $this->placePlayer($this->player, 10.0, 70.0, 20.0);
        $set = $builder->build();

        self::assertEquals(new Vector3(11, 72, 23), $set->getCameraPosition());
        self::assertEquals(new Vector3(10, 71, 20), $set->getFacingPosition());
    }

    public function testLocalPositionFollowsYaw() : void{
        // yaw 270 faces +X in PocketMine
        $this->placePlayer($this->player, 0.0, 64.0, 0.0, 270.0);

        $set = $this->session->set()
                             ->preset(CameraPresetRegistry::PRESET_FREE)
                             ->positionLocal(new Vector3(0, 0, 5))
                             ->build();

        $position = $set->getCameraPosition();
        self::assertNotNull($position);
        self::assertEqualsWithDelta(5.0, $position->x, 0.0001);
        self::assertEqualsWithDelta(64.0, $position->y, 0.0001);
        self::assertEqualsWithDelta(0.0, $position->z, 0.0001);
    }

    public function testRotationToDoesNotDependOnCallOrder() : void{
        $this->placePlayer($this->player, 0.0, 64.0, 0.0);

        $rotationFirst = $this->session->set()
                                       ->preset(CameraPresetRegistry::PRESET_FREE)
                                       ->rotationTo(new Vector3(0, 64, 10))
                                       ->position(new Vector3(0, 64, 0))
                                       ->build();
        $positionFirst = $this->session->set()
                                       ->preset(CameraPresetRegistry::PRESET_FREE)
                                       ->position(new Vector3(0, 64, 0))
                                       ->rotationTo(new Vector3(0, 64, 10))
                                       ->build();

        self::assertEquals($positionFirst->getRotation(), $rotationFirst->getRotation());
        self::assertEqualsWithDelta(0.0, $rotationFirst->getRotation()?->getYaw() ?? -1.0, 0.0001);
        self::assertEqualsWithDelta(0.0, $rotationFirst->getRotation()->getPitch(), 0.0001);
    }

    public function testRotationToUsesRelativePosition() : void{
        $this->placePlayer($this->player, 0.0, 64.0, 0.0);

        $set = $this->session->set()
                             ->preset(CameraPresetRegistry::PRESET_FREE)
                             ->rotationTo(new Vector3(0, 64, 10))
                             ->positionOffset(new Vector3(0, 0, 4))
                             ->build();

        self::assertEquals(new Vector3(0, 64, 4), $set->getCameraPosition());
        self::assertEqualsWithDelta(0.0, $set->getRotation()?->getYaw() ?? -1.0, 0.0001);
    }

    public function testRotationToWithoutPositionExplainsHowToFix() : void{
        $builder = $this->session->set()->preset(CameraPresetRegistry::PRESET_FREE)->rotationTo(new Vector3(0, 0, 0));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage("positionOffset()");
        $builder->build();
    }

    public function testRelativePositionOfOfflinePlayerThrows() : void{
        $session = new CameraSession(StubPlayer::create($this->createStub(NetworkSession::class)));
        $builder = $session->set()->preset(CameraPresetRegistry::PRESET_FREE)->positionOffset(new Vector3(0, 1, 0));
        // nothing else holds the stub player, so the session lost its player

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage("offline");
        $builder->build();
    }

    public function testUnknownPresetMessageListsRegisteredPresets() : void{
        try{
            $this->session->set()->preset("cameraapi_test:missing")->build();
            self::fail("Expected an InvalidArgumentException");
        }catch(\InvalidArgumentException $e){
            self::assertStringContainsString("cameraapi_test:missing", $e->getMessage());
            self::assertStringContainsString(CameraPresetRegistry::PRESET_FREE, $e->getMessage());
            self::assertStringContainsString("CameraPresetRegistry::register()", $e->getMessage());
        }
    }

    public function testRemoveIgnoreStartingValuesAndAliases() : void{
        $set = $this->session->set()
                             ->preset(CameraPresetRegistry::PRESET_FREE)
                             ->removeIgnoreStartingValues()
                             ->asDefault()
                             ->build();

        self::assertTrue($set->getDefault());
        self::assertTrue($set->isIgnoringStartingValuesComponent());
    }

    public function testFovValueAliasSetsTheFov() : void{
        self::assertSame(90.0, $this->session->fov()->value(90.0)->build()->getFieldOfView());
    }

    /**
     * @return array<string, array{\Closure(CameraSession): mixed}>
     */
    public static function invalidValues() : array{
        return [
            "negative fade in" => [static fn(CameraSession $s) => $s->fade()->in(-0.1)],
            "NaN fade stay" => [static fn(CameraSession $s) => $s->fade()->stay(NAN)],
            "infinite fade out" => [static fn(CameraSession $s) => $s->fade()->out(INF)],
            "color channel too high" => [static fn(CameraSession $s) => $s->fade()->colorRgb(256, 0, 0)],
            "negative color channel" => [static fn(CameraSession $s) => $s->fade()->colorRgb(0, -1, 0)],
            "zero fov" => [static fn(CameraSession $s) => $s->fov()->set(0.0)],
            "fov of 180" => [static fn(CameraSession $s) => $s->fov()->set(180.0)],
            "NaN fov" => [static fn(CameraSession $s) => $s->fov()->set(NAN)],
            "negative fov ease" => [static fn(CameraSession $s) => $s->fov()->ease(CameraSetInstructionEaseType::LINEAR, -1.0)],
            "NaN fov ease" => [static fn(CameraSession $s) => $s->fov()->ease(CameraSetInstructionEaseType::LINEAR, NAN)],
            "negative set ease" => [static fn(CameraSession $s) => $s->set()->ease(CameraSetInstructionEaseType::LINEAR, -2.0)],
            "infinite set ease" => [static fn(CameraSession $s) => $s->set()->ease(CameraSetInstructionEaseType::LINEAR, INF)],
            "zero spline time" => [static fn(CameraSession $s) => $s->spline()->time(0.0)],
            "negative rotation key frame time" => [static fn(CameraSession $s) => $s->spline()->addRotation(new Vector3(0, 0, 0), -1.0)],
            "progress value above 1" => [static fn(CameraSession $s) => $s->spline()->addProgress(1.5, 1.0, CameraSetInstructionEaseType::LINEAR)],
            "NaN progress time" => [static fn(CameraSession $s) => $s->spline()->addProgress(0.5, NAN, CameraSetInstructionEaseType::LINEAR)]
        ];
    }

    /**
     * @param \Closure(CameraSession): mixed $call
     */
    #[\PHPUnit\Framework\Attributes\DataProvider("invalidValues")]
    public function testInvalidValuesAreRejected(\Closure $call) : void{
        $this->expectException(\InvalidArgumentException::class);
        $call($this->session);
    }

    public function testValidBoundaryValuesAreAccepted() : void{
        $fade = $this->session->fade()->in(0.0)->stay(0.0)->out(0.0)->colorRgb(0, 255, 128)->build();
        self::assertSame(0.0, $fade->getTime()?->getFadeInTime());

        $fov = $this->session->fov()->set(179.0)->ease(CameraSetInstructionEaseType::LINEAR, 0.0)->build();
        self::assertSame(179.0, $fov->getFieldOfView());

        $spline = $this->session->spline()
                                ->time(2.0)
                                ->addPoint(new Vector3(0, 0, 0))
                                ->addPoint(new Vector3(1, 1, 1))
                                ->addProgress(1.0, 0.0, CameraSetInstructionEaseType::LINEAR)
                                ->build();
        self::assertCount(2, $spline->getCurve());
    }
}
