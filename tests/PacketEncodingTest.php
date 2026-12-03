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

use kim\present\cameraapi\aimassist\AimAssistCategoryDefinition;
use kim\present\cameraapi\aimassist\AimAssistCategoryRegistry;
use kim\present\cameraapi\aimassist\AimAssistPresetRegistry;
use kim\present\cameraapi\camera\preset\CameraPresetBuilder;
use kim\present\cameraapi\camera\preset\CameraPresetRegistry;
use kim\present\cameraapi\camera\preset\PresetAimAssist;
use kim\present\cameraapi\command\CameraAimAssist;
use kim\present\cameraapi\command\CameraAimAssistPriority;
use kim\present\cameraapi\command\CameraAttach;
use kim\present\cameraapi\command\CameraClear;
use kim\present\cameraapi\command\CameraControlScheme;
use kim\present\cameraapi\command\CameraFade;
use kim\present\cameraapi\command\CameraFog;
use kim\present\cameraapi\command\CameraFov;
use kim\present\cameraapi\command\CameraHud;
use kim\present\cameraapi\command\CameraSet;
use kim\present\cameraapi\command\CameraShake;
use kim\present\cameraapi\command\CameraSpline;
use kim\present\cameraapi\command\CameraTarget;
use kim\present\cameraapi\RegistrySync;
use kim\present\cameraapi\type\AimAssistTargetMode;
use kim\present\cameraapi\type\AudioListener;
use kim\present\cameraapi\type\ControlScheme;
use kim\present\cameraapi\type\EaseType;
use kim\present\cameraapi\type\HudElement;
use kim\present\cameraapi\type\ShakeType;
use pocketmine\block\utils\DyeColor;
use pocketmine\color\Color;
use pocketmine\math\Vector2;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\CameraAimAssistActorPriorityPacket;
use pocketmine\network\mcpe\protocol\CameraAimAssistPacket;
use pocketmine\network\mcpe\protocol\CameraAimAssistPresetsPacket;
use pocketmine\network\mcpe\protocol\CameraInstructionPacket;
use pocketmine\network\mcpe\protocol\CameraPresetsPacket;
use pocketmine\network\mcpe\protocol\CameraShakePacket;
use pocketmine\network\mcpe\protocol\ClientboundControlSchemeSetPacket;
use pocketmine\network\mcpe\protocol\PlayerFogPacket;
use pocketmine\network\mcpe\protocol\SetHudPacket;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistActionType;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistTargetMode;
use pocketmine\network\mcpe\protocol\types\camera\CameraPreset;
use pocketmine\network\mcpe\protocol\types\camera\CameraSetInstructionEaseType;
use pocketmine\network\mcpe\protocol\types\ControlScheme as ProtocolControlScheme;
use pocketmine\network\mcpe\protocol\types\hud\HudElement as ProtocolHudElement;
use pocketmine\network\mcpe\protocol\types\hud\HudVisibility;

/**
 * Applies every kind of command and registers every kind of definition, and runs the resulting packets through the
 * protocol's real encoder and decoder, to prove that the plugin only produces valid Bedrock 1.26.60 packets.
 */
final class PacketEncodingTest extends PacketTestCase{

    private function sentInstruction() : CameraInstructionPacket{
        $pk = $this->assertRoundTrip($this->sentOne(CameraInstructionPacket::class));
        self::assertInstanceOf(CameraInstructionPacket::class, $pk);
        return $pk;
    }

    public function testCameraSet() : void{
        $this->session->apply(
            CameraSet::preset(CameraPresetRegistry::PRESET_FREE)
                ->ease(EaseType::IN_OUT_BACK, 1.5)
                ->position(new Vector3(1, 2, 3))
                ->rotation(10.0, 20.0)
                ->viewOffset(new Vector2(0.5, 0.25))
                ->entityOffset(new Vector3(0, 1, 0))
        );

        $set = $this->sentInstruction()->getSet();
        self::assertNotNull($set);
        self::assertSame(CameraPresetRegistry::getNetworkId(CameraPresetRegistry::PRESET_FREE), $set->getPreset());
        self::assertSame(CameraSetInstructionEaseType::IN_OUT_BACK, $set->getEase()?->getType());
        self::assertSame(1.5, $set->getEase()->getDuration());
        self::assertSame(2.0, $set->getCameraPosition()?->y);
        self::assertSame(20.0, $set->getRotation()?->getYaw());
        self::assertNotTrue($set->getDefault());
        self::assertSame(CameraPresetRegistry::PRESET_FREE, $this->session->getCameraPreset());
    }

    public function testCameraSetAsDefaultCarriesNoPose() : void{
        $this->session->apply(
            CameraSet::preset(CameraPresetRegistry::PRESET_FREE)->ease(EaseType::LINEAR, 1.0)->asDefault()
        );

        $set = $this->sentInstruction()->getSet();
        self::assertTrue($set?->getDefault());
        self::assertNull($set->getCameraPosition());
        self::assertNull($set->getRotation());
        self::assertNull($set->getFacingPosition());
        self::assertNull($set->getViewOffset());
        self::assertNull($set->getEntityOffset());
    }

    public function testCameraSetMinimal() : void{
        $this->session->apply(CameraSet::preset(CameraPresetRegistry::PRESET_FIRST_PERSON));
        $set = $this->sentInstruction()->getSet();
        self::assertNull($set?->getEase());
        self::assertNull($set->getCameraPosition());
    }

    public function testCameraFade() : void{
        $this->session->apply(CameraFade::create()->in(0.25)->stay(1.0)->out(0.75)->color(new Color(255, 0, 51)));

        $fade = $this->sentInstruction()->getFade();
        self::assertSame(0.25, $fade?->getTime()?->getFadeInTime());
        self::assertSame(1.0, $fade->getTime()->getStayTime());
        self::assertSame(0.75, $fade->getTime()->getFadeOutTime());
        self::assertEqualsWithDelta(1.0, $fade->getColor()?->getRed(), 0.0001);
        self::assertEqualsWithDelta(0.2, $fade->getColor()->getBlue(), 0.0001);
    }

    public function testCameraFadeIsPureBlackByDefault() : void{
        $this->session->apply(CameraFade::create());

        $fade = $this->sentInstruction()->getFade();
        self::assertSame(0.0, $fade?->getColor()?->getRed());
        self::assertSame(0.0, $fade->getColor()->getGreen());
        self::assertSame(0.0, $fade->getColor()->getBlue());
        self::assertSame(0.5, $fade->getTime()?->getFadeInTime());
        self::assertSame(0.5, $fade->getTime()->getStayTime());
        self::assertSame(0.5, $fade->getTime()->getFadeOutTime());
    }

    public function testCameraFadeWithDyeColor() : void{
        $this->session->apply(CameraFade::create()->color(DyeColor::WHITE()));
        self::assertNotNull($this->sentInstruction()->getFade());
    }

    public function testCameraFov() : void{
        $this->session->apply(CameraFov::set(90.0)->ease(EaseType::IN_CUBIC, 2.0));

        $fov = $this->sentInstruction()->getFieldOfView();
        self::assertSame(90.0, $fov?->getFieldOfView());
        self::assertSame(2.0, $fov->getEaseTime());
        self::assertSame(CameraSetInstructionEaseType::IN_CUBIC, $fov->getEaseType());
        self::assertFalse($fov->getClear());
        self::assertSame(90.0, $this->session->getFov());
    }

    public function testCameraFovClear() : void{
        $this->session->apply(CameraFov::clear());
        self::assertTrue($this->sentInstruction()->getFieldOfView()?->getClear());
        self::assertNull($this->session->getFov());
    }

    public function testCameraTarget() : void{
        $this->session->apply(CameraTarget::entity(1234)->offset(new Vector3(0, 1.5, 0)));

        $target = $this->sentInstruction()->getTarget();
        self::assertSame(1234, $target?->getActorUniqueId());
        self::assertSame(1.5, $target->getTargetCenterOffset()?->y);
        self::assertSame(1234, $this->session->getTargetEntityId());

        $this->sent = [];
        $this->session->apply(CameraTarget::clear());
        self::assertTrue($this->sentInstruction()->getRemoveTarget());
        self::assertNull($this->session->getTargetEntityId());
    }

    public function testCameraSpline() : void{
        $this->session->apply(
            CameraSpline::create(new Vector3(0, 0, 0), new Vector3(5, 5, 5))
                ->time(5.0)
                ->ease(EaseType::IN_OUT_SINE)
                ->point(new Vector3(10, 0, 10))
                ->rotation(new Vector3(10, 20, 0), 2.5, EaseType::OUT_QUAD)
                ->progress(0.5, 2.5, EaseType::LINEAR)
        );

        $packet = $this->sentInstruction();
        self::assertSame(
            CameraPresetRegistry::getNetworkId(CameraPresetRegistry::PRESET_FREE),
            $packet->getSet()?->getPreset(),
            "splines need the free preset"
        );
        $spline = $packet->getSpline();
        self::assertSame(5.0, $spline?->getTotalTime());
        self::assertSame(CameraSetInstructionEaseType::IN_OUT_SINE, $spline->getEaseType());
        self::assertCount(3, $spline->getCurve());
        self::assertCount(1, $spline->getRotationOptions());
        self::assertSame(CameraSetInstructionEaseType::OUT_QUAD, $spline->getRotationOptions()[0]->getEaseType());
        self::assertCount(1, $spline->getProgressKeyFrames());
        self::assertSame("", $spline->getSplineIdentifier());
        self::assertFalse($spline->isLoadFromJson());
    }

    public function testCameraSplineKeepsAFreeCameraThatIsAlreadySet() : void{
        $this->session->apply(CameraSet::preset(CameraPresetRegistry::PRESET_FREE)->position(new Vector3(1, 2, 3)));
        $this->sent = [];

        $this->session->apply(CameraSpline::create(new Vector3(0, 0, 0), new Vector3(5, 5, 5)));

        $packet = $this->sentInstruction();
        self::assertNull($packet->getSet());
        self::assertNotNull($packet->getSpline());
        self::assertSame(CameraPresetRegistry::PRESET_FREE, $this->session->getCameraPreset());
    }

    public function testSplineReplacesAnotherPreset() : void{
        $this->session->apply(CameraSet::preset(CameraPresetRegistry::PRESET_FOLLOW_ORBIT));
        $this->sent = [];

        $this->session->apply(CameraSpline::create(new Vector3(0, 0, 0), new Vector3(5, 5, 5)));

        self::assertNotNull($this->sentInstruction()->getSet());
        self::assertSame(CameraPresetRegistry::PRESET_FREE, $this->session->getCameraPreset());
    }

    public function testClearAttachAndDetach() : void{
        $this->session->apply(CameraAttach::entity(77), CameraAttach::clear(), CameraClear::create());

        $attach = $this->assertRoundTrip($this->sent[0]);
        self::assertInstanceOf(CameraInstructionPacket::class, $attach);
        self::assertSame(77, $attach->getAttachToEntity());
        $detach = $this->assertRoundTrip($this->sent[1]);
        self::assertInstanceOf(CameraInstructionPacket::class, $detach);
        self::assertTrue($detach->getDetachFromEntity());
        $clear = $this->assertRoundTrip($this->sent[2]);
        self::assertInstanceOf(CameraInstructionPacket::class, $clear);
        self::assertTrue($clear->getClear());
    }

    public function testReapplyEncodesEveryRememberedInstruction() : void{
        $this->entitiesInWorld = [5, 9];
        $this->session->apply(
            CameraSet::preset(CameraPresetRegistry::PRESET_FREE)->position(new Vector3(1, 2, 3)),
            CameraFov::set(60.0),
            CameraTarget::entity(5),
            CameraAttach::entity(9),
            CameraControlScheme::of(ControlScheme::CAMERA_RELATIVE)
        );
        $this->sent = [];

        $this->session->reapply();
        self::assertNotEmpty($this->sent);
        foreach($this->sent as $packet){
            $this->assertRoundTrip($packet);
        }
    }

    public function testShake() : void{
        $this->session->apply(
            CameraShake::start(0.5, 2.0, ShakeType::ROTATIONAL),
            CameraShake::stop(ShakeType::ROTATIONAL)
        );

        $add = $this->assertRoundTrip($this->sent[0]);
        self::assertInstanceOf(CameraShakePacket::class, $add);
        self::assertSame(CameraShakePacket::ACTION_ADD, $add->getShakeAction());
        self::assertSame(CameraShakePacket::TYPE_ROTATIONAL, $add->getShakeType());
        $stop = $this->assertRoundTrip($this->sent[1]);
        self::assertInstanceOf(CameraShakePacket::class, $stop);
        self::assertSame(CameraShakePacket::ACTION_STOP, $stop->getShakeAction());
    }

    public function testFog() : void{
        $this->session->apply(CameraFog::push("minecraft:fog_hell"), CameraFog::push("minecraft:fog_ocean", "mine"));

        $last = $this->assertRoundTrip($this->sent[1]);
        self::assertInstanceOf(PlayerFogPacket::class, $last);
        self::assertCount(2, $last->getFogLayers());
        self::assertSame(["minecraft:fog_hell", "mine"], array_map(
            static fn($layer) => $layer->getUserProvidedId(),
            $this->session->getFogStack()
        ));

        $this->session->apply(CameraFog::remove("mine"));
        self::assertCount(1, $this->session->getFogStack());
        $this->session->apply(CameraFog::clear());
        self::assertSame([], $this->session->getFogStack());
    }

    public function testHud() : void{
        $this->session->apply(CameraHud::elements(HudElement::HEALTH, HudElement::CROSSHAIR));

        self::assertCount(2, $this->sent);
        $hide = $this->assertRoundTrip($this->sent[0]);
        self::assertInstanceOf(SetHudPacket::class, $hide);
        self::assertSame(HudVisibility::HIDE, $hide->getVisibility());
        self::assertCount(count(ProtocolHudElement::cases()), $hide->getHudElements());
        $show = $this->assertRoundTrip($this->sent[1]);
        self::assertInstanceOf(SetHudPacket::class, $show);
        self::assertSame(HudVisibility::RESET, $show->getVisibility());
        self::assertEqualsCanonicalizing(
            [ProtocolHudElement::HEALTH, ProtocolHudElement::CROSSHAIR],
            $show->getHudElements()
        );
        self::assertNull($this->session->getHud(), "an element list has no preset name");
    }

    public function testHudElementsCoverTheProtocol() : void{
        self::assertCount(count(ProtocolHudElement::cases()), HudElement::cases());
    }

    public function testControlSchemes() : void{
        foreach(ControlScheme::cases() as $scheme){
            $this->sent = [];
            $this->session->apply(CameraControlScheme::of($scheme));

            $copy = $this->assertRoundTrip($this->sentOne(ClientboundControlSchemeSetPacket::class));
            self::assertInstanceOf(ClientboundControlSchemeSetPacket::class, $copy);
            self::assertSame(ProtocolControlScheme::{$scheme->name}, $copy->getScheme());
            self::assertSame($scheme, $this->session->getControlScheme());
        }
    }

    public function testCameraPresetsPacket() : void{
        CameraPresetRegistry::register(CameraPresetBuilder::create("cameraapi_test:everything")
            ->parent(CameraPresetRegistry::PRESET_FREE)
            ->position(new Vector3(1.0, 2.0, 3.0))
            ->pitch(4.0)
            ->yaw(5.0)
            ->snapToTarget(true)
            ->viewOffset(new Vector2(1, 2))
            ->entityOffset(new Vector3(1, 2, 3))
            ->radius(7.0)
            ->audioListener(AudioListener::PLAYER)
            ->playerEffects(true)
            ->aimAssist(new PresetAimAssist(
                AimAssistPresetRegistry::PRESET_ENTITY_ONLY,
                AimAssistTargetMode::DISTANCE,
                new Vector2(40.0, 20.0),
                8.0
            ))
            ->controlScheme(ControlScheme::PLAYER_RELATIVE)
            ->applyInheritedStartingRotation(true)
            ->startingRotation(new Vector2(15.0, 30.0))
            ->build());

        try{
            $packet = $this->assertRoundTrip(RegistrySync::createCameraPresetsPacket());
            self::assertInstanceOf(CameraPresetsPacket::class, $packet);
            $byName = [];
            foreach($packet->getPresets() as $preset){
                $byName[$preset->getName()] = $preset;
            }
            foreach([
                "minecraft:first_person",
                "minecraft:fixed_boom",
                "minecraft:follow_orbit",
                "minecraft:free",
                "minecraft:third_person",
                "minecraft:third_person_front"
            ] as $vanilla){
                self::assertArrayHasKey($vanilla, $byName);
            }

            $custom = $byName["cameraapi_test:everything"];
            self::assertSame(ProtocolControlScheme::PLAYER_RELATIVE, $custom->getControlScheme());
            self::assertSame(CameraPreset::AUDIO_LISTENER_TYPE_PLAYER, $custom->getAudioListenerType());
            self::assertSame(CameraAimAssistTargetMode::DISTANCE, $custom->getAimAssist()?->getTargetMode());
            self::assertTrue($custom->isApplyInheritedStartingRotation());
            self::assertSame(30.0, $custom->getStartingRotation()?->y);
            self::assertSame(7.0, $custom->getRadius());
        }finally{
            CameraPresetRegistry::unregister("cameraapi_test:everything");
        }
    }

    public function testAimAssistPresetsPacket() : void{
        $packet = $this->assertRoundTrip(RegistrySync::createAimAssistPresetsPacket());
        self::assertInstanceOf(CameraAimAssistPresetsPacket::class, $packet);
        self::assertNotEmpty($packet->getCategories());
        self::assertNotEmpty($packet->getPresets());
    }

    public function testAimAssist() : void{
        $this->session->apply(
            CameraAimAssist::preset(AimAssistPresetRegistry::PRESET_DEFAULT)
                ->viewAngle(40.0, 20.0)
                ->distance(8.0)
                ->targetMode(AimAssistTargetMode::DISTANCE)
                ->debug(),
            CameraAimAssist::clear()
        );

        $set = $this->assertRoundTrip($this->sent[0]);
        self::assertInstanceOf(CameraAimAssistPacket::class, $set);
        self::assertSame(CameraAimAssistActionType::SET, $set->getActionType());
        self::assertSame(CameraAimAssistTargetMode::DISTANCE, $set->getTargetMode());
        self::assertSame(8.0, $set->getDistance());
        $clear = $this->assertRoundTrip($this->sent[1]);
        self::assertInstanceOf(CameraAimAssistPacket::class, $clear);
        self::assertSame(CameraAimAssistActionType::CLEAR, $clear->getActionType());
    }

    public function testAimAssistActorPriority() : void{
        AimAssistCategoryRegistry::register(
            new AimAssistCategoryDefinition("cameraapi_test:animals", entities: ["minecraft:cow" => 60])
        );
        try{
            $this->session->apply(CameraAimAssistPriority::create()->withActor(
                AimAssistPresetRegistry::PRESET_DEFAULT,
                "cameraapi_test:animals",
                "minecraft:cow",
                80
            ));

            $packet = $this->assertRoundTrip($this->sentOne(CameraAimAssistActorPriorityPacket::class));
            self::assertInstanceOf(CameraAimAssistActorPriorityPacket::class, $packet);
            self::assertCount(1, $packet->getPriorityData());
            self::assertSame(80, $packet->getPriorityData()[0]->getPriority());
            self::assertSame(0, $packet->getPriorityData()[0]->getActorIndex());

            $this->expectException(\InvalidArgumentException::class);
            $this->session->apply(CameraAimAssistPriority::create()->withActor(
                AimAssistPresetRegistry::PRESET_DEFAULT,
                "cameraapi_test:animals",
                "minecraft:pig",
                80
            ));
        }finally{
            AimAssistCategoryRegistry::unregister("cameraapi_test:animals");
        }
    }
}
