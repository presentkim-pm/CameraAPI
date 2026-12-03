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

use kim\present\cameraapi\command\CameraAimAssist;
use kim\present\cameraapi\command\CameraAttach;
use kim\present\cameraapi\command\CameraClear;
use kim\present\cameraapi\command\CameraControlScheme;
use kim\present\cameraapi\command\CameraFade;
use kim\present\cameraapi\command\CameraFog;
use kim\present\cameraapi\command\CameraFov;
use kim\present\cameraapi\command\CameraHud;
use kim\present\cameraapi\command\CameraSet;
use kim\present\cameraapi\command\CameraShake;
use kim\present\cameraapi\command\CameraTarget;
use kim\present\cameraapi\type\AimAssistTargetMode;
use kim\present\cameraapi\type\ControlScheme;
use kim\present\cameraapi\type\EaseType;
use kim\present\cameraapi\type\ShakeType;
use pocketmine\math\Vector2;
use pocketmine\math\Vector3;

/**
 * Utility for constructing {@see CameraTimeline} instances from array / JSON data.
 *
 * This allows you to describe cutscenes in data (e.g. JSON files) instead of PHP
 * code, which is especially useful when non-programmers need to tweak timings
 * or positions without touching code.
 *
 * All values are validated while parsing, and errors name the step they come from (e.g. "steps[3] (set): ...").
 * Every step becomes a command ({@see \kim\present\cameraapi\command\CameraCommand}), so value errors are found while
 * parsing. Presets are not looked up while parsing, because they may be registered later;
 * {@see CameraTimeline::play()} checks that every preset used by the timeline is registered.
 */
final class CameraTimelineParser{

    /** Step types that are built in and cannot be registered again. */
    private const BUILT_IN_TYPES = [
        "wait", "waitUntil", "shake", "stopShake", "clear", "set", "fade", "fov", "fog", "controlScheme", "target",
        "attachToEntity", "detachFromEntity", "hud", "aimAssist"
    ];

    /** @var array<string, \Closure(array<string, mixed>, CameraTimeline) : mixed> */
    private static array $stepTypes = [];

    /**
     * Registers a step type that can be used in timeline data, so a plugin can add its own steps (for example a
     * step that plays a sound) next to the built-in ones.
     *
     * The handler gets the step data (everything of the step object, including `type`) and the timeline to add to. It
     * adds steps with the methods of the timeline, and throws an \InvalidArgumentException for data that is invalid;
     * the message is then prefixed with the step like for the built-in types (`steps[2] (sound): ...`). Any other
     * exception (a \LogicException, a \Error) is not changed: it leaves {@see fromArray()} and {@see fromJson()} as
     * it is, and no timeline is returned. The handler runs while the data is parsed, not when the timeline plays.
     *
     * Example: `CameraTimelineParser::registerStepType("sound", fn(array $data, CameraTimeline $timeline) => ...)`
     *
     * @param string                                                   $type    The value of `type` in the step data.
     * @param \Closure(array<string, mixed>, CameraTimeline) : mixed $handler Adds the steps of one step object. Its
     *                                                                         return value is ignored, so an arrow
     *                                                                         function that returns the timeline works.
     *
     * @throws \InvalidArgumentException If the type is empty, built in, or registered already.
     */
    public static function registerStepType(string $type, \Closure $handler) : void{
        if($type === ""){
            throw new \InvalidArgumentException("A step type cannot be empty");
        }
        if(in_array($type, self::BUILT_IN_TYPES, true)){
            throw new \InvalidArgumentException("The step type \"$type\" is built in and cannot be replaced");
        }
        if(isset(self::$stepTypes[$type])){
            throw new \InvalidArgumentException("The step type \"$type\" is already registered");
        }
        self::$stepTypes[$type] = $handler;
    }

    /**
     * Removes a step type added with {@see registerStepType()}. Built-in types cannot be removed.
     *
     * @param string $type The step type.
     *
     * @return bool Whether the type was registered.
     */
    public static function unregisterStepType(string $type) : bool{
        $registered = isset(self::$stepTypes[$type]);
        unset(self::$stepTypes[$type]);
        return $registered;
    }

    /**
     * Builds a {@see CameraTimeline} from a JSON string.
     *
     * @param string $json A JSON object, see {@see fromArray()} for the schema.
     *
     * @return CameraTimeline The timeline; nothing is played yet.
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
     * Step types added with {@see registerStepType()} can be used as well. Unknown step types are skipped with a
     * warning in the log. There is no `include` or `then` step: timelines have no names to refer to, join them in code
     * with {@see CameraTimeline::include()} and {@see CameraTimeline::then()}.
     *
     * @param array<mixed> $data The decoded object: `loop` and `steps`.
     *
     * @return CameraTimeline The timeline; nothing is played yet.
     * @throws \InvalidArgumentException If a value is missing, has the wrong type or is out of range. The message
     *                                   starts with the step, e.g. "steps[3] (set): ...".
     */
    public static function fromArray(array $data) : CameraTimeline{
        $timeline = new CameraTimeline();

        $timeline->loop(self::flag($data, "loop"));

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
            "shake" => $timeline->step(CameraShake::start(
                self::nonNegativeOrNull($step, "intensity") ?? 0.5,
                self::nonNegativeOrNull($step, "duration") ?? 1.0,
                self::parseShakeType($step)
            )),
            "stopShake" => $timeline->step(CameraShake::stop(self::parseShakeType($step))),
            "clear" => $timeline->step(CameraClear::create()),
            "set" => $timeline->step(self::parseSet($step)),
            "fade" => $timeline->step(self::parseFade($step)),
            "fov" => $timeline->step(self::parseFov($step)),
            "fog" => $timeline->step(...self::parseFog($step)),
            "controlScheme" => $timeline->step(
                CameraControlScheme::of(ControlScheme::fromName(self::requireString($step, "scheme")))
            ),
            "target" => $timeline->step(self::parseTarget($step)),
            "attachToEntity" => $timeline->step(CameraAttach::entity(
                self::intOrNull($step, "entityId") ?? self::intOrNull($step, "runtimeId")
                    ?? throw new \InvalidArgumentException("'entityId' is required")
            )),
            "detachFromEntity" => $timeline->step(CameraAttach::clear()),
            "hud" => $timeline->step(CameraHud::preset(self::requireString($step, "preset"))),
            "aimAssist" => $timeline->step(self::parseAimAssist($step)),
            default => self::addCustomStep($timeline, $type, $step)
        };
    }

    /**
     * @param array<mixed> $step
     */
    private static function addCustomStep(CameraTimeline $timeline, string $type, array $step) : void{
        $handler = self::$stepTypes[$type] ?? null;
        if($handler === null){
            // Unknown step type: skipped for forwards-compatibility, but reported so typos are noticed.
            TimelineHost::logger()?->warning(
                "Ignoring timeline step with unknown type " . var_export($step["type"] ?? null, true) .
                ". Available: " . implode(", ", [...self::BUILT_IN_TYPES, ...array_keys(self::$stepTypes)])
            );
            return;
        }
        $data = [];
        foreach($step as $key => $value){
            $data[(string) $key] = $value;
        }
        $handler($data, $timeline);
    }

    /**
     * Parses a "set" step.
     *
     * Schema: preset, position, facing, rotation [pitch, yaw], viewOffset [x, y], entityOffset [x, y, z], default,
     * ease: { type, duration }. The pitch is -90 to 90; `rotation` excludes `facing`, and `default: true` excludes
     * every pose field.
     *
     * @param array<mixed> $step
     *
     * @throws \InvalidArgumentException If a value is invalid or the fields exclude each other.
     */
    private static function parseSet(array $step) : CameraSet{
        try{
            return self::buildSet($step);
        }catch(\LogicException $e){
            // Fields that exclude each other (rotation and facing, default and a position) are a mistake of the data
            throw new \InvalidArgumentException($e->getMessage(), 0, $e);
        }
    }

    /**
     * @param array<mixed> $step
     *
     * @throws \LogicException If the fields exclude each other.
     */
    private static function buildSet(array $step) : CameraSet{
        $command = CameraSet::preset(self::requireString($step, "preset"));

        $position = self::vector3($step, "position");
        if($position !== null){
            $command = $command->position($position);
        }
        $facing = self::vector3($step, "facing");
        if($facing !== null){
            $command = $command->facing($facing);
        }
        $rotation = self::floatList($step, "rotation", 2);
        if($rotation !== null){
            $command = $command->rotation($rotation[0], $rotation[1]);
        }
        $viewOffset = self::floatList($step, "viewOffset", 2);
        if($viewOffset !== null){
            $command = $command->viewOffset(new Vector2($viewOffset[0], $viewOffset[1]));
        }
        $entityOffset = self::vector3($step, "entityOffset");
        if($entityOffset !== null){
            $command = $command->entityOffset($entityOffset);
        }
        $default = self::boolOrNull($step, "default");
        if($default !== null){
            $command = $command->asDefault($default);
        }
        $ease = self::parseEase($step);
        if($ease !== null){
            $command = $command->ease($ease[0], $ease[1]);
        }
        return $command;
    }

    /**
     * Parses an "aimAssist" step.
     *
     * Schema:
     *  - preset: aim assist preset name; omit it (or set `clear: true`) to clear the active aim assist
     *  - viewAngle: [horizontal, vertical] in degrees, 10-90
     *  - distance: 1-16 blocks
     *  - targetMode: "angle" | "distance"
     *  - debug: bool
     *
     * @param array<mixed> $step
     */
    private static function parseAimAssist(array $step) : CameraAimAssist{
        $targetModeName = self::stringOrNull($step, "targetMode");
        $targetMode = $targetModeName === null ? null : AimAssistTargetMode::fromName($targetModeName);
        $preset = self::stringOrNull($step, "preset");
        $clear = self::flag($step, "clear") || $preset === null;
        $viewAngle = self::floatList($step, "viewAngle", 2);
        $distance = self::floatOrNull($step, "distance");
        $debug = self::flag($step, "debug");

        $command = $clear || $preset === null ? CameraAimAssist::clear() : CameraAimAssist::preset($preset);
        if($viewAngle !== null){
            $command = $command->viewAngle($viewAngle[0], $viewAngle[1]);
        }
        if($distance !== null){
            $command = $command->distance($distance);
        }
        if($targetMode !== null){
            $command = $command->targetMode($targetMode);
        }
        return $debug ? $command->debug() : $command;
    }

    /**
     * Parses a "fade" step.
     *
     * Schema: in, stay, out (seconds, 0-10), color: [r, g, b] (0-255)
     *
     * @param array<mixed> $step
     */
    private static function parseFade(array $step) : CameraFade{
        $command = CameraFade::create();
        $in = self::nonNegativeOrNull($step, "in");
        if($in !== null){
            $command = $command->in($in);
        }
        $stay = self::nonNegativeOrNull($step, "stay");
        if($stay !== null){
            $command = $command->stay($stay);
        }
        $out = self::nonNegativeOrNull($step, "out");
        if($out !== null){
            $command = $command->out($out);
        }
        $rgb = self::intList($step, "color", 3, 0, 255);
        return $rgb === null ? $command : $command->rgb($rgb[0], $rgb[1], $rgb[2]);
    }

    /**
     * Parses a "fov" step.
     *
     * Schema: set (degrees), clear (bool), ease: { type, duration }
     *
     * @param array<mixed> $step
     */
    private static function parseFov(array $step) : CameraFov{
        $set = self::floatOrNull($step, "set");
        $clear = self::flag($step, "clear");
        if(!$clear && $set === null){
            throw new \InvalidArgumentException("A fov step needs 'set' (degrees) or 'clear': true");
        }
        $ease = self::parseEase($step);

        $command = $clear || $set === null ? CameraFov::clear() : CameraFov::set($set);
        return $ease === null ? $command : $command->ease($ease[0], $ease[1]);
    }

    /**
     * Parses a "fog" step into one command for each removal, followed by one for each push.
     *
     * Schema:
     *  - push: array of { fogId: string, userProvidedId?: string } (userProvidedId defaults to fogId)
     *  - remove: array of userProvidedId strings
     *
     * @param array<mixed> $step
     *
     * @return list<CameraFog>
     */
    private static function parseFog(array $step) : array{
        $commands = [];
        foreach(self::list($step, "remove") as $i => $item){
            $commands[] = CameraFog::remove(self::scalarString($item, "remove[$i]"));
        }
        foreach(self::list($step, "push") as $i => $item){
            if(!is_array($item)){
                throw new \InvalidArgumentException("'push[$i]' must be an object, got " . get_debug_type($item));
            }
            $commands[] = CameraFog::push(
                self::requireString($item, "fogId"),
                self::stringOrNull($item, "userProvidedId")
            );
        }
        return $commands;
    }

    /**
     * Parses a "target" step.
     *
     * Schema: entityId (omit to clear the target), offset [x, y, z]
     *
     * @param array<mixed> $step
     */
    private static function parseTarget(array $step) : CameraTarget{
        $entityId = self::intOrNull($step, "entityId");
        $offset = self::vector3($step, "offset");
        if($entityId === null){
            return CameraTarget::clear();
        }
        $command = CameraTarget::entity($entityId);
        return $offset === null ? $command : $command->offset($offset);
    }

    /**
     * Parses the optional `ease` object `{ "type": int|string, "duration": float }` of a step.
     *
     * The type may be a vanilla name (e.g. "linear", "in_out_sine"; matching the names used by the `/camera` command,
     * case-insensitive) or the ordinal of the {@see EaseType} case (0 = linear, 1 = spring, ...).
     *
     * @param array<mixed> $step
     *
     * @return array{EaseType, float}|null [easeType, duration], or null without an `ease` object
     */
    private static function parseEase(array $step) : ?array{
        $ease = $step["ease"] ?? null;
        if($ease === null){
            return null;
        }
        if(!is_array($ease)){
            throw new \InvalidArgumentException("'ease' must be an object, got " . get_debug_type($ease));
        }

        $type = $ease["type"] ?? EaseType::LINEAR->value;
        if($type instanceof EaseType){
            $easeType = $type;
        }elseif(is_string($type) && !is_numeric($type)){
            $easeType = EaseType::tryFrom(strtolower($type))
                ?? throw new \InvalidArgumentException(self::invalidEase($type));
        }elseif(is_int($type) || is_float($type) || is_string($type)){
            try{
                $easeType = EaseType::fromOrdinal((int) $type);
            }catch(\InvalidArgumentException){
                throw new \InvalidArgumentException(self::invalidEase($type));
            }
        }else{
            throw new \InvalidArgumentException(self::invalidEase($type));
        }
        return [$easeType, self::nonNegativeOrNull($ease, "duration") ?? 0.0];
    }

    /**
     * Builds the message for an ease type that does not exist, listing the valid names and positions.
     */
    private static function invalidEase(mixed $type) : string{
        return "Invalid ease type: " . var_export($type, true) . ". Available: " .
            implode(", ", array_map(static fn(EaseType $case) : string => $case->value, EaseType::cases())) .
            " (or a position 0-" . (count(EaseType::cases()) - 1) . ")";
    }

    /**
     * Parses the optional `shakeType` field ("positional" / "rotational" or 0 / 1).
     *
     * @param array<mixed> $step
     */
    private static function parseShakeType(array $step) : ShakeType{
        $type = $step["shakeType"] ?? null;
        if(is_string($type)){
            $type = strtolower($type);
        }
        return match($type){
            null, "positional", 0 => ShakeType::POSITIONAL,
            "rotational", 1 => ShakeType::ROTATIONAL,
            default => throw new \InvalidArgumentException(
                "Invalid shake type: " . var_export($type, true) . ". Available: positional (0), rotational (1)"
            )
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
