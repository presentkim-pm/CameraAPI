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

use kim\present\cameraapi\camera\builder\CameraFadeBuilder;
use kim\present\cameraapi\camera\builder\CameraFogBuilder;
use kim\present\cameraapi\camera\builder\CameraFovBuilder;
use kim\present\cameraapi\camera\builder\CameraSetBuilder;
use kim\present\cameraapi\camera\builder\CameraTargetBuilder;
use kim\present\cameraapi\hud\HudPresetRegistry;
use kim\present\cameraapi\session\CameraSession;
use kim\present\cameraapi\utils\ControlSchemePackets;
use pocketmine\color\Color;
use pocketmine\math\Vector2;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\CameraShakePacket;
use pocketmine\network\mcpe\protocol\PacketDecodeException;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistTargetMode;
use pocketmine\network\mcpe\protocol\types\camera\CameraSetInstructionEaseType;

/**
 * Utility for constructing {@see CameraTimeline} instances from array / JSON data.
 *
 * This allows you to describe cutscenes in data (e.g. JSON files) instead of PHP
 * code, which is especially useful when non-programmers need to tweak timings
 * or positions without touching code.
 *
 * All values are validated while parsing, and errors name the step they come from (e.g. "steps[3] (set): ...").
 * Presets are not looked up while parsing, because they may be registered later; {@see CameraTimeline::play()}
 * checks that every preset used by the timeline is registered.
 */
final class CameraTimelineParser{

    /**
     * Builds a {@see CameraTimeline} from a JSON string.
     *
     * @param string $json A JSON object, see {@see fromArray()} for the schema.
     *
     * @return CameraTimeline
     * @throws \InvalidArgumentException If the JSON is malformed, is not an object or contains an invalid step.
     */
    public static function fromJson(string $json) : CameraTimeline{
        try{
            $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        }catch(\JsonException $e){
            throw new \InvalidArgumentException("Invalid JSON for CameraTimeline: " . $e->getMessage(), 0, $e);
        }
        if(!is_array($data) || ($data !== [] && array_is_list($data))){
            throw new \InvalidArgumentException(
                "Invalid JSON for CameraTimeline: the top level must be an object, got " . get_debug_type($data)
            );
        }

        return self::fromArray($data);
    }

    /**
     * Builds a {@see CameraTimeline} from an associative array.
     *
     * Expected schema (simplified):
     *
     *  [
     *      'loop' => bool,
     *      'steps' => [
     *          [
     *              'type'   => 'wait' | 'waitUntil' | 'shake' | 'stopShake' | 'clear' | 'set' | 'fade' | 'fov'
     *                          | 'fog' | 'controlScheme' | 'target' | 'attachToEntity' | 'detachFromEntity'
     *                          | 'hud' | 'aimAssist',
     *              // ... additional fields depending on type ...
     *          ],
     *          // ...
     *      ]
     *  ]
     *
     * Unknown step types are skipped with a warning in the log.
     *
     * @param array<mixed> $data
     *
     * @return CameraTimeline
     * @throws \InvalidArgumentException If a value is missing, has the wrong type or is out of range. The message
     *                                   starts with the step, e.g. "steps[3] (set): ...".
     */
    public static function fromArray(array $data) : CameraTimeline{
        $timeline = new CameraTimeline();

        $timeline->setLoop(self::flag($data, "loop"));

        $steps = $data["steps"] ?? [];
        if(!is_array($steps)){
            throw new \InvalidArgumentException("'steps' must be a list, got " . get_debug_type($steps));
        }

        foreach($steps as $index => $step){
            if(!is_array($step)){
                throw new \InvalidArgumentException("steps[$index]: must be an object, got " . get_debug_type($step));
            }

            $type = $step["type"] ?? "";
            $typeName = is_string($type) ? $type : "";
            try{
                self::addStep($timeline, $typeName, $step);
            }catch(\InvalidArgumentException $e){
                throw new \InvalidArgumentException("steps[$index] ($typeName): " . $e->getMessage(), 0, $e);
            }
        }

        return $timeline;
    }

    /**
     * @param array<mixed> $step
     */
    private static function addStep(CameraTimeline $timeline, string $type, array $step) : void{
        match($type){
            "wait" => $timeline->wait(self::float($step, "seconds", 0.0)),
            "waitUntil" => $timeline->waitUntil(self::requireString($step, "signal")),
            "shake" => $timeline->shake(
                self::nonNegativeOrNull($step, "intensity") ?? 0.5,
                self::nonNegativeOrNull($step, "duration") ?? 1.0,
                self::parseShakeType($step)
            ),
            "stopShake" => $timeline->stopShake(self::parseShakeType($step)),
            "clear" => $timeline->clear(),
            "set" => self::addSetStep($timeline, $step),
            "fade" => self::addFadeStep($timeline, $step),
            "fov" => self::addFovStep($timeline, $step),
            "fog" => self::addFogStep($timeline, $step),
            "controlScheme" => $timeline->controlScheme(
                ControlSchemePackets::get(self::requireString($step, "scheme"))
            ),
            "target" => self::addTargetStep($timeline, $step),
            "attachToEntity" => self::addAttachToEntityStep($timeline, $step),
            "detachFromEntity" => $timeline->detachFromEntity(),
            "hud" => self::addHudStep($timeline, $step),
            "aimAssist" => self::addAimAssistStep($timeline, $step),
            // Unknown step type: skipped for forwards-compatibility, but reported so typos are noticed.
            default => TimelineHost::logger()?->warning(
                "Ignoring timeline step with unknown type " . var_export($step["type"] ?? null, true)
            )
        };
    }

    /**
     * Adds a "set" step to the timeline.
     *
     * Schema: preset, position, facing, rotation [pitch, yaw], viewOffset [x, y], entityOffset [x, y, z], default,
     * ease: { type, duration }
     *
     * @param CameraTimeline $timeline
     * @param array<mixed>   $step
     */
    private static function addSetStep(CameraTimeline $timeline, array $step) : void{
        $preset = self::requireString($step, "preset");
        $ease = self::parseEase($step);
        $position = self::vector3($step, "position");
        $facing = self::vector3($step, "facing");
        $rotation = self::floatList($step, "rotation", 2);
        $viewOffset = self::floatList($step, "viewOffset", 2);
        $entityOffset = self::vector3($step, "entityOffset");
        $default = self::boolOrNull($step, "default");

        $timeline->requireCameraPreset($preset);
        $timeline->add(
            function(CameraSession $session) use (
                $preset, $ease, $position, $facing, $rotation, $viewOffset, $entityOffset, $default
            ) : void{
                $builder = new CameraSetBuilder($session);

                $builder->preset($preset);
                if($position !== null){
                    $builder->position($position);
                }
                if($facing !== null){
                    $builder->facing($facing);
                }
                if($rotation !== null){
                    $builder->rotation($rotation[0], $rotation[1]);
                }
                if($viewOffset !== null){
                    $builder->viewOffset(new Vector2($viewOffset[0], $viewOffset[1]));
                }
                if($entityOffset !== null){
                    $builder->entityOffset($entityOffset);
                }
                if($default !== null){
                    $builder->setDefault($default);
                }
                if($ease !== null){
                    $builder->ease($ease[0], $ease[1]);
                }

                $builder->send();
            }
        );
    }

    /**
     * Adds a "hud" step to the timeline.
     *
     * Schema: preset (name of a preset registered in {@see HudPresetRegistry}, e.g. "DEFAULT" or "CLEAR")
     *
     * @param CameraTimeline $timeline
     * @param array<mixed>   $step
     */
    private static function addHudStep(CameraTimeline $timeline, array $step) : void{
        $preset = self::requireString($step, "preset");

        $timeline->requireHudPreset($preset);
        $timeline->add(static function(CameraSession $session) use ($preset) : void{
            $session->hud($preset);
        });
    }

    /**
     * Adds an "aimAssist" step to the timeline.
     *
     * Schema:
     *  - preset: aim assist preset identifier; omit it (or set `clear: true`) to clear the active aim assist
     *  - viewAngle: [horizontal, vertical] in degrees
     *  - distance: 1-16 blocks
     *  - targetMode: "angle" | "distance"
     *  - debug: bool
     *
     * @param CameraTimeline $timeline
     * @param array<mixed>   $step
     */
    private static function addAimAssistStep(CameraTimeline $timeline, array $step) : void{
        $targetMode = null;
        $targetModeName = self::stringOrNull($step, "targetMode");
        if($targetModeName !== null){
            $targetMode = match(strtolower($targetModeName)){
                "angle" => CameraAimAssistTargetMode::ANGLE,
                "distance" => CameraAimAssistTargetMode::DISTANCE,
                default => throw new \InvalidArgumentException("Invalid aim assist target mode: '$targetModeName'")
            };
        }
        $preset = self::stringOrNull($step, "preset");
        $clear = self::flag($step, "clear") || $preset === null;
        $viewAngle = self::floatList($step, "viewAngle", 2);
        $distance = self::floatOrNull($step, "distance");
        $debug = self::flag($step, "debug");

        if(!$clear && $preset !== null){
            $timeline->requireAimAssistPreset($preset);
        }
        $timeline->add(
            static function(CameraSession $session) use ($preset, $clear, $targetMode, $viewAngle, $distance, $debug
            ) : void{
                $builder = $session->aimAssist();
                if($clear || $preset === null){
                    $builder->clear();
                }else{
                    $builder->preset($preset);
                }
                if($viewAngle !== null){
                    $builder->viewAngle($viewAngle[0], $viewAngle[1]);
                }
                if($distance !== null){
                    $builder->distance($distance);
                }
                if($targetMode !== null){
                    $builder->targetMode($targetMode);
                }
                if($debug){
                    $builder->debug();
                }
                $builder->send();
            }
        );
    }

    /**
     * Adds a "fade" step to the timeline.
     *
     * Schema: in, stay, out (seconds), color: [r, g, b] (0-255)
     *
     * @param CameraTimeline $timeline
     * @param array<mixed>   $step
     */
    private static function addFadeStep(CameraTimeline $timeline, array $step) : void{
        $in = self::nonNegativeOrNull($step, "in");
        $stay = self::nonNegativeOrNull($step, "stay");
        $out = self::nonNegativeOrNull($step, "out");
        $rgb = self::intList($step, "color", 3, 0, 255);

        $timeline->add(
            function(CameraSession $session) use ($in, $stay, $out, $rgb) : void{
                $builder = new CameraFadeBuilder($session);

                if($in !== null){
                    $builder->in($in);
                }
                if($stay !== null){
                    $builder->stay($stay);
                }
                if($out !== null){
                    $builder->out($out);
                }
                if($rgb !== null){
                    $builder->color(new Color($rgb[0], $rgb[1], $rgb[2]));
                }

                $builder->send();
            }
        );
    }

    /**
     * Adds a "fov" step to the timeline.
     *
     * Schema: set (degrees), clear (bool), ease: { type, duration }
     *
     * @param CameraTimeline $timeline
     * @param array<mixed>   $step
     */
    private static function addFovStep(CameraTimeline $timeline, array $step) : void{
        $set = self::floatOrNull($step, "set");
        $clear = self::flag($step, "clear");
        $ease = self::parseEase($step);

        $timeline->add(
            function(CameraSession $session) use ($set, $clear, $ease) : void{
                $builder = new CameraFovBuilder($session);

                if($set !== null){
                    $builder->set($set);
                }
                if($clear){
                    $builder->clear();
                }
                if($ease !== null){
                    $builder->ease($ease[0], $ease[1]);
                }

                $builder->send();
            }
        );
    }

    /**
     * Adds a "fog" step to the timeline.
     *
     * Schema:
     *  - push: array of { fogId: string, userProvidedId?: string } (userProvidedId defaults to fogId)
     *  - remove: array of userProvidedId strings
     *
     * @param CameraTimeline $timeline
     * @param array<mixed>   $step
     */
    private static function addFogStep(CameraTimeline $timeline, array $step) : void{
        $remove = [];
        foreach(self::list($step, "remove") as $i => $item){
            $remove[] = self::scalarString($item, "remove[$i]");
        }

        /** @var list<array{string, ?string}> $push [fogId, userProvidedId] */
        $push = [];
        foreach(self::list($step, "push") as $i => $item){
            if(!is_array($item)){
                throw new \InvalidArgumentException("'push[$i]' must be an object, got " . get_debug_type($item));
            }
            $push[] = [self::requireString($item, "fogId"), self::stringOrNull($item, "userProvidedId")];
        }

        $timeline->add(
            function(CameraSession $session) use ($push, $remove) : void{
                $builder = new CameraFogBuilder($session);

                foreach($remove as $userProvidedId){
                    $builder->remove($userProvidedId);
                }
                foreach($push as [$fogId, $userProvidedId]){
                    $builder->push($fogId, $userProvidedId);
                }

                $builder->send();
            }
        );
    }

    /**
     * Adds a "target" step to the timeline.
     *
     * Schema: entityId (omit to clear the target), offset [x, y, z]
     *
     * @param CameraTimeline $timeline
     * @param array<mixed>   $step
     */
    private static function addTargetStep(CameraTimeline $timeline, array $step) : void{
        $entityId = self::intOrNull($step, "entityId");
        $offset = self::vector3($step, "offset");

        $timeline->add(
            function(CameraSession $session) use ($entityId, $offset) : void{
                $builder = new CameraTargetBuilder($session);
                $builder->entityId($entityId);
                if($offset !== null){
                    $builder->offset($offset);
                }
                $builder->send();
            }
        );
    }

    /**
     * Adds an "attachToEntity" step to the timeline (by runtime ID).
     *
     * Schema: entityId (or its alias runtimeId)
     *
     * @param CameraTimeline $timeline
     * @param array<mixed>   $step
     */
    private static function addAttachToEntityStep(CameraTimeline $timeline, array $step) : void{
        $runtimeId = self::intOrNull($step, "entityId") ?? self::intOrNull($step, "runtimeId")
            ?? throw new \InvalidArgumentException("'entityId' is required");
        $timeline->attachToEntity($runtimeId);
    }

    /**
     * Parses the optional `ease` object `{ "type": int|string, "duration": float }` of a step.
     *
     * The type may be a vanilla name (e.g. "linear", "in_out_sine"; matching the names used by the `/camera` command,
     * case-insensitive) or the ordinal of the {@see CameraSetInstructionEaseType} case (0 = linear, 1 = spring, ...).
     *
     * @param array<mixed> $step
     *
     * @return array{CameraSetInstructionEaseType, float}|null [easeType, duration], or null without an `ease` object
     */
    private static function parseEase(array $step) : ?array{
        $ease = $step["ease"] ?? null;
        if($ease === null){
            return null;
        }
        if(!is_array($ease)){
            throw new \InvalidArgumentException("'ease' must be an object, got " . get_debug_type($ease));
        }

        $type = $ease["type"] ?? CameraSetInstructionEaseType::LINEAR;
        if($type instanceof CameraSetInstructionEaseType){
            $easeType = $type;
        }elseif(is_string($type) && !is_numeric($type)){
            $easeType = CameraSetInstructionEaseType::tryFrom(strtolower($type))
                ?? throw new \InvalidArgumentException("Invalid ease type: " . $type);
        }elseif(is_int($type) || is_float($type) || is_string($type)){
            try{
                $easeType = CameraSetInstructionEaseType::fromOrdinal((int) $type);
            }catch(PacketDecodeException){
                throw new \InvalidArgumentException("Invalid ease type: " . var_export($type, true));
            }
        }else{
            throw new \InvalidArgumentException("Invalid ease type: " . var_export($type, true));
        }
        return [$easeType, self::nonNegativeOrNull($ease, "duration") ?? 0.0];
    }

    /**
     * Parses the optional `shakeType` field ("positional" / "rotational" or 0 / 1).
     *
     * @param array<mixed> $step
     */
    private static function parseShakeType(array $step) : int{
        $type = $step["shakeType"] ?? null;
        if(is_string($type)){
            $type = strtolower($type);
        }
        return match($type){
            null, "positional", CameraShakePacket::TYPE_POSITIONAL => CameraShakePacket::TYPE_POSITIONAL,
            "rotational", CameraShakePacket::TYPE_ROTATIONAL => CameraShakePacket::TYPE_ROTATIONAL,
            default => throw new \InvalidArgumentException("Invalid shake type: " . var_export($type, true))
        };
    }

    // Typed readers for the untyped step data. A missing key (or null) gives the default, a value of the wrong
    // type or range throws an \InvalidArgumentException that names the key.

    /**
     * @param array<mixed> $data
     */
    private static function float(array $data, string $key, float $default) : float{
        return self::floatOrNull($data, $key) ?? $default;
    }

    /**
     * @param array<mixed> $data
     */
    private static function floatOrNull(array $data, string $key) : ?float{
        $value = $data[$key] ?? null;
        return $value === null ? null : self::toFloat($value, "'$key'");
    }

    /**
     * Reads a duration or amount that cannot be negative.
     *
     * @param array<mixed> $data
     */
    private static function nonNegativeOrNull(array $data, string $key) : ?float{
        $value = self::floatOrNull($data, $key);
        if($value !== null && $value < 0.0){
            throw new \InvalidArgumentException("'$key' must not be negative, got $value");
        }
        return $value;
    }

    private static function toFloat(mixed $value, string $label) : float{
        if(is_string($value) && is_numeric($value)){
            $value = (float) $value;
        }
        if((!is_int($value) && !is_float($value)) || !is_finite($value)){
            throw new \InvalidArgumentException("$label must be a finite number, got " . var_export($value, true));
        }
        return (float) $value;
    }

    /**
     * @param array<mixed> $data
     */
    private static function intOrNull(array $data, string $key) : ?int{
        $value = $data[$key] ?? null;
        if($value === null){
            return null;
        }
        return self::toInt($value, "'$key'");
    }

    private static function toInt(mixed $value, string $label) : int{
        if(is_string($value) && is_numeric($value)){
            $value = (float) $value;
        }
        if(is_float($value) && is_finite($value) && floor($value) === $value){
            $value = (int) $value;
        }
        if(!is_int($value)){
            throw new \InvalidArgumentException("$label must be an integer, got " . var_export($value, true));
        }
        return $value;
    }

    /**
     * @param array<mixed> $data
     */
    private static function stringOrNull(array $data, string $key) : ?string{
        $value = $data[$key] ?? null;
        return $value === null ? null : self::scalarString($value, "'$key'");
    }

    /**
     * @param array<mixed> $data
     */
    private static function requireString(array $data, string $key) : string{
        $value = self::stringOrNull($data, $key);
        if($value === null || $value === ""){
            throw new \InvalidArgumentException("'$key' is required");
        }
        return $value;
    }

    private static function scalarString(mixed $value, string $label) : string{
        if(is_string($value)){
            return $value;
        }
        if(is_int($value) || is_float($value)){
            return (string) $value;
        }
        throw new \InvalidArgumentException("$label must be a string, got " . get_debug_type($value));
    }

    /**
     * @param array<mixed> $data
     */
    private static function boolOrNull(array $data, string $key) : ?bool{
        $value = $data[$key] ?? null;
        if($value !== null && !is_bool($value)){
            throw new \InvalidArgumentException("'$key' must be true or false, got " . var_export($value, true));
        }
        return $value;
    }

    /**
     * @param array<mixed> $data
     */
    private static function flag(array $data, string $key) : bool{
        return self::boolOrNull($data, $key) ?? false;
    }

    /**
     * @param array<mixed> $data
     *
     * @return array<mixed>
     */
    private static function list(array $data, string $key) : array{
        $value = $data[$key] ?? [];
        if(!is_array($value)){
            throw new \InvalidArgumentException("'$key' must be a list, got " . get_debug_type($value));
        }
        return $value;
    }

    /**
     * @param array<mixed> $data
     *
     * @return list<float>|null The first $count numbers, or null when the key is missing.
     */
    private static function floatList(array $data, string $key, int $count) : ?array{
        $value = $data[$key] ?? null;
        if($value === null){
            return null;
        }
        if(!is_array($value) || count($value) < $count){
            throw new \InvalidArgumentException("'$key' must be a list of $count numbers");
        }

        $result = [];
        for($i = 0; $i < $count; ++$i){
            $result[] = self::toFloat($value[$i] ?? null, "'$key'[$i]");
        }
        return $result;
    }

    /**
     * @param array<mixed> $data
     *
     * @return list<int>|null The first $count integers between $min and $max, or null when the key is missing.
     */
    private static function intList(array $data, string $key, int $count, int $min, int $max) : ?array{
        $value = $data[$key] ?? null;
        if($value === null){
            return null;
        }
        if(!is_array($value) || count($value) < $count){
            throw new \InvalidArgumentException("'$key' must be a list of $count integers");
        }

        $result = [];
        for($i = 0; $i < $count; ++$i){
            $number = self::toInt($value[$i] ?? null, "'$key'[$i]");
            if($number < $min || $number > $max){
                throw new \InvalidArgumentException("'$key'[$i] must be between $min and $max, got $number");
            }
            $result[] = $number;
        }
        return $result;
    }

    /**
     * @param array<mixed> $data
     */
    private static function vector3(array $data, string $key) : ?Vector3{
        $values = self::floatList($data, $key, 3);
        return $values === null ? null : new Vector3($values[0], $values[1], $values[2]);
    }
}
