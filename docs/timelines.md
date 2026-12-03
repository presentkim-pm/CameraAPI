# Timelines

A `CameraTimeline` is a reusable definition of what happens to a player's camera over time. `play()` starts a
`TimelineRun` for one player, so the same timeline can run for any number of players at once and can be played again
after it ended.

```text
Camera::timeline() : CameraTimeline
```

## Building

| Method | Meaning |
|---|---|
| `step(CameraCommand ...$commands)` | Apply commands (in order, in the same tick). |
| `wait(float $seconds)` | Delay before the next step. 0 or more, rounded to the nearest tick (0.05 s). |
| `waitUntil(string $signal)` | Pause until the run gets that signal, see [Signals](#signals). |
| `call(\Closure(CameraSession) : mixed $action)` | Run your own code at this point. The return value is ignored. |
| `include(CameraTimeline $other)` | Write the steps of another timeline in place, waits included. |
| `then(CameraTimeline $next)` | Last call: finish this run normally, then play `$next` as a new run. |
| `loop(bool $loop = true)` | Restart after the last step, in the same run. |
| `setName(string)` / `getName() : ?string` | A name for log messages; `null` when none was set. |
| `play(Player\|CameraSession $player) : ?TimelineRun` | Start a run. `null` when the player is offline (checked first, so no event is called and no step runs) or `CameraTimelinePlayEvent` was cancelled. |

Fragments on this page assume `$timeline` is a `CameraTimeline` you got from `Camera::timeline()` (or built earlier in
the same method), `$session` a `CameraSession` and `$player` a `Player`. `call()` ignores what the closure returns, so a
short arrow function works even though it returns a value (the fragment needs `use kim\present\cameraapi\command\CameraFade;`
and `use kim\present\cameraapi\session\CameraSession;`):

```php
$timeline->call(fn(CameraSession $session) => $session->apply(CameraFade::create()->in(1.0)));
```

A closure that returns `void` is fine too. Use `step()` when all you do is apply commands; use
[`DeferredCommand`](commands.md#deferredcommand) when a command must be created again on every run or every lap.

Steps at the very beginning of a timeline run before `play()` returns, so the returned run may have ended already.
A wait at the end of a timeline is not waited for, except in a loop (the restart delay) and before `then()`. A loop whose
laps take no time (no `wait()` at all, or no steps) cannot restart in the same tick for ever: it runs one lap and finishes
(`CameraTimelineFinishEvent`). A loop with a `waitUntil()` takes the time of its signals: it runs one lap per signal.

If the player is not connected anymore at a scheduled step (without the session being closed first), the run ends with
`REASON_QUIT` and does nothing else.

### A complete example

```php
<?php

declare(strict_types=1);

namespace example;

use kim\present\cameraapi\Camera;
use kim\present\cameraapi\camera\preset\CameraPresetRegistry;
use kim\present\cameraapi\command\CameraClear;
use kim\present\cameraapi\command\CameraFade;
use kim\present\cameraapi\command\CameraSet;
use kim\present\cameraapi\command\CameraShake;
use kim\present\cameraapi\session\CameraSession;
use kim\present\cameraapi\timeline\CameraTimeline;
use kim\present\cameraapi\timeline\TimelineRun;
use kim\present\cameraapi\type\EaseType;
use pocketmine\math\Vector3;
use pocketmine\player\Player;

final class BossIntro{

    private CameraTimeline $timeline;

    public function __construct(Vector3 $bossPosition){
        $this->timeline = Camera::timeline()
            ->setName("boss_intro")
            ->step(CameraFade::create()->in(0.5)->stay(0.5)->out(0.5))
            ->wait(0.5)
            ->step(
                CameraSet::preset(CameraPresetRegistry::PRESET_FREE)
                    ->positionOffset(new Vector3(0, 6, 0)) // above the player
                    ->rotationTo($bossPosition)
            )
            ->wait(2.0)
            ->step(CameraShake::start(0.8, 1.5))
            ->call(static function(CameraSession $session) : void{
                $session->getPlayer()?->sendMessage("The boss awakens!");
            })
            ->wait(2.0)
            ->step(CameraClear::create());
    }

    public function play(Player $player) : ?TimelineRun{
        return $this->timeline->play($player);
    }
}
```

All presets used by `step()` are checked by `play()`: it throws `\InvalidArgumentException` listing every camera, aim
assist and HUD preset that is not registered, before anything is shown. `play()` throws `\LogicException` when CameraAPI
is not enabled.

The camera is **not** restored when a run ends or is stopped. Finish with `CameraClear` (and the commands that undo the
others), or call `$session->reset()`.

## Runs

`TimelineRun` objects are returned by `play()`. A session has at most one current run (`CameraSession::getRun()`).

| Method | Meaning |
|---|---|
| `stop()` | Stop the run: its scheduled steps are cancelled and `CameraTimelineStopEvent` is called (`REASON_STOPPED`). |
| `isRunning()` | Whether the run is still playing. |
| `getTimeline()`, `getSession()` | What is playing, and for whom. |
| `getWaitingSignal() : ?string` | The signal the run waits for. |
| `emitSignal(string $signal) : self` | Give a signal to this run. |

Playing another timeline on a session that already has a run **replaces** it (`REASON_REPLACED`), also from a `call()`
closure and also in the first tick of a step. If a listener of `CameraTimelineStopEvent` plays yet another timeline on
the session while it is being replaced, that run is replaced too, until none is left: a session never has two running
runs (a listener that keeps doing it makes `play()` throw `\LogicException` after 16 rounds). Joining timelines is done
with `include()` and `then()`, never with a nested `play()`.

## Signals

`waitUntil("name")` pauses the run when it gets there. A signal emitted earlier is remembered by that run and resumes it
as soon as it arrives. Remembered signals belong to the run: they are dropped when it ends, and a new run starts
without any. A loop keeps them when it restarts, so a signal that arrives during the trailing `wait()` of a lap is used
by the next lap. A signal is remembered once, however often it was emitted. A loop that only waits for signals (no
`wait()`, at least one `waitUntil()`) runs one lap per signal; the next lap starts on the tick after the last step.

```php
<?php

declare(strict_types=1);

namespace example;

use kim\present\cameraapi\Camera;
use kim\present\cameraapi\camera\preset\CameraPresetRegistry;
use kim\present\cameraapi\command\CameraClear;
use kim\present\cameraapi\command\CameraSet;
use kim\present\cameraapi\timeline\TimelineRun;
use pocketmine\math\Vector3;
use pocketmine\player\Player;

final class WaitForBoss{

    public static function start(Player $player) : ?TimelineRun{
        return Camera::timeline()
            ->step(
                CameraSet::preset(CameraPresetRegistry::PRESET_FREE)
                    ->positionOffset(new Vector3(0, 8, 0))
                    ->rotation(90.0, 0.0)
            )
            ->waitUntil("boss_spawned")
            ->step(CameraClear::create())
            ->play($player);
    }

    public static function onBossSpawned(Player $player) : void{
        Camera::of($player)->emitSignal("boss_spawned"); // or $run->emitSignal("boss_spawned")
    }
}
```

## Include, then and loop

`include($other)` writes the steps of `$other` at that point, as if you had typed them: its waits and signal waits count,
and what follows continues after its last wait. It reads `$other` when the timeline is **played**, so later changes of
`$other` count. The same timeline can be included several times. Its `loop()` and `then()` are ignored (a looping
timeline is included once). Including a timeline in itself, directly or through others, throws
`\InvalidArgumentException`.

`then($next)` ends the timeline: the run finishes normally (`CameraTimelineFinishEvent`), and `$next->play($session)`
starts a new run, so `CameraTimelinePlayEvent` is called for it and can be cancelled. Nothing can be added after `then()`
(`\LogicException`), and a looping timeline cannot use it. `play()` checks the presets of the whole chain. If playing
`$next` fails later (a preset was unregistered meanwhile), the error is only logged: nobody can catch it, because the
call that started the first run has returned long before.

A trailing `wait()` before `then()` is waited for, so this plays `$loop` three seconds after the last step of `$init`:

```php
<?php

declare(strict_types=1);

namespace example;

use kim\present\cameraapi\Camera;
use kim\present\cameraapi\camera\preset\CameraPresetRegistry;
use kim\present\cameraapi\command\CameraFade;
use kim\present\cameraapi\command\CameraSet;
use kim\present\cameraapi\timeline\CameraTimeline;
use kim\present\cameraapi\timeline\TimelineRun;
use pocketmine\math\Vector3;
use pocketmine\player\Player;

final class Lobby{

    private CameraTimeline $entry;

    public function __construct(Vector3 $stage){
        $fadeIn = Camera::timeline()->step(CameraFade::create()->in(0.0)->stay(0.5)->out(1.0));

        $orbit = Camera::timeline()
            ->loop()
            ->step(CameraSet::preset(CameraPresetRegistry::PRESET_FREE)->position($stage)->rotation(10.0, 0.0))
            ->wait(10.0);

        // fade in, hold for 3 seconds, then orbit until the run is stopped
        $this->entry = Camera::timeline()->include($fadeIn)->wait(3.0)->then($orbit);
    }

    public function play(Player $player) : ?TimelineRun{
        return $this->entry->play($player);
    }
}
```

## Errors while running

A step that throws (your `call()` closure, a preset that was unregistered meanwhile, a 17th `CameraFog::push()`, ...) does not crash the server tick: the error is
logged (`Camera timeline "name" for <player> was stopped because a step failed`) and only that run ends with
`CameraTimelineStopEvent::REASON_ERROR`. A `\Error` is not caught.

## JSON timelines

A timeline can be described in JSON and loaded at runtime, so builders can change cutscenes without PHP.

Put the file in your plugin's `resources/` folder (`resources/cutscenes/boss_intro.json`), so it ships inside the phar,
and copy it to the data folder on the first start with `saveResource()`. Server owners can then edit the copy in
`plugin_data/<YourPlugin>/cutscenes/`, and your update does not overwrite it (`saveResource()` does not replace an
existing file). Load the timeline in `onEnable()` so mistakes show at startup: `Camera::loadTimeline()` throws
`\InvalidArgumentException` for bad JSON.

```php
<?php

declare(strict_types=1);

namespace example;

use kim\present\cameraapi\Camera;
use kim\present\cameraapi\timeline\CameraTimeline;
use kim\present\cameraapi\timeline\TimelineRun;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;

final class Main extends PluginBase{

    private CameraTimeline $bossIntro;

    protected function onEnable() : void{
        $this->saveResource("cutscenes/boss_intro.json");
        $json = file_get_contents($this->getDataFolder() . "cutscenes/boss_intro.json");
        if($json === false){
            throw new \RuntimeException("Cannot read cutscenes/boss_intro.json");
        }
        $this->bossIntro = Camera::loadTimeline($json); // or CameraTimelineParser::fromJson() / fromArray()
    }

    public function playBossIntro(Player $player) : ?TimelineRun{
        return $this->bossIntro->play($player);
    }
}
```

The format. Put the JSON below into the file the code above loads, `resources/cutscenes/boss_intro.json`:

```json
{
  "loop": false,
  "steps": [
    { "type": "fade", "in": 0.5, "stay": 1.0, "out": 0.5, "color": [0, 0, 0] },
    { "type": "set", "preset": "minecraft:free", "position": [100, 60, 100], "rotation": [30, 90] },
    { "type": "fov", "set": 90.0, "ease": { "type": "in_out_sine", "duration": 1.0 } },
    { "type": "wait", "seconds": 2.0 },
    { "type": "shake", "intensity": 0.8, "duration": 1.5 },
    { "type": "wait", "seconds": 1.5 },
    { "type": "clear" }
  ]
}
```

| `type` | Fields |
|---|---|
| `wait` | `seconds` (default 0) |
| `waitUntil` | `signal` (required) |
| `set` | `preset` (required), `position` `[x, y, z]`, `facing` `[x, y, z]`, `rotation` `[pitch, yaw]` (pitch -90 to 90), `viewOffset` `[x, y]`, `entityOffset` `[x, y, z]`, `default` (bool), `ease`. `rotation` excludes `facing`, and `default: true` excludes every pose field. |
| `clear` | none |
| `fade` | `in`, `stay`, `out` (seconds, 0-10), `color` `[r, g, b]` (0-255) |
| `fov` | `set` (degrees) or `"clear": true`, one of them is required; `ease` |
| `shake` / `stopShake` | `intensity`, `duration`, `shakeType` (`"positional"` / `"rotational"`) |
| `fog` | `push`: list of `{ "fogId": "...", "userProvidedId": "..." }`; `remove`: list of IDs. Removals run first. |
| `controlScheme` | `scheme`: a `ControlScheme` name in any case |
| `target` | `entityId` (omit to remove the target), `offset` `[x, y, z]` |
| `attachToEntity` | `entityId` (or `runtimeId`) |
| `detachFromEntity` | none |
| `hud` | `preset` (required) |
| `aimAssist` | `preset` (omit or `"clear": true` to clear), `viewAngle` `[h, v]` (10-90), `distance` (1-16), `targetMode` (`"angle"`/`"distance"`), `debug` |

`ease` is `{ "type": "in_out_sine", "duration": 1.0 }`: the vanilla ease name (any case, the names of `EaseType`) or the
ordinal of the case (names are recommended).

Rules:

- The top level and every step must be objects. Field names and `type` are case-sensitive; enum-like values are not.
- A missing required field, a value of the wrong type or an out-of-range value throws `\InvalidArgumentException` whose
  message starts with the step: `steps[3] (set): ...`, counting from 0.
- Presets are **not** looked up while parsing, because they may be registered later. `play()` checks them.
- Fields that exclude each other in a `set` step (`rotation` and `facing`, `default: true` and a position, ...) throw
  `\InvalidArgumentException` with the step in the message, like a wrong value.
- A fog step with several operations sends one fog update per operation; the end state is the same. A `push` that
  would make the stack larger than 16 layers is only found when the step runs: the run ends with `REASON_ERROR`.
- Steps with an unknown `type` are skipped with a warning in the log.
- There is no `include` or `then` step: timelines have no names to refer to. Join them in code, or add your own step type.

### Custom step types

```text
CameraTimelineParser::registerStepType(string $type, \Closure(array<string, mixed>, CameraTimeline) : mixed $handler)
CameraTimelineParser::unregisterStepType(string $type) : bool
```

The handler gets all fields of the step object (including `type`) and the timeline to add to. It adds steps with the
timeline's methods (its return value is ignored, so `fn(array $data, CameraTimeline $timeline) => $timeline->wait(1.0)`
works). Built-in types and types that are registered already cannot be registered again (`\InvalidArgumentException`).

Exceptions of a handler:

- `\InvalidArgumentException` is the way to report bad data. The parser puts `steps[i] (type): ` in front of the message
  and throws it again, also for the exceptions that the timeline's own methods throw (`$timeline->wait(-1.0)`).
- Any other exception or error (a `\LogicException` from `then()` after `then()`, a `\TypeError`) is not changed: it
  leaves `fromArray()` / `fromJson()` / `Camera::loadTimeline()` as it is, and no timeline is returned.
- The handler runs while the data is parsed, not when the timeline plays. What it adds with `call()` runs at play time,
  where an exception ends the run with `REASON_ERROR`.

```php
<?php

declare(strict_types=1);

namespace example;

use kim\present\cameraapi\session\CameraSession;
use kim\present\cameraapi\timeline\CameraTimeline;
use kim\present\cameraapi\timeline\CameraTimelineParser;
use pocketmine\player\Player;

final class MessageSteps{

    public static function register() : void{
        CameraTimelineParser::registerStepType(
            "message",
            static function(array $data, CameraTimeline $timeline) : void{
                $text = $data["text"] ?? null;
                if(!is_string($text)){
                    throw new \InvalidArgumentException("'text' must be a string");
                }
                $timeline->call(static function(CameraSession $session) use ($text) : void{
                    $player = $session->getPlayer();
                    if($player instanceof Player){
                        $player->sendMessage($text);
                    }
                });
            }
        );
    }

    public static function unregister() : void{
        CameraTimelineParser::unregisterStepType("message");
    }
}
```

After that, `{ "type": "message", "text": "Welcome" }` works in JSON files. Call `unregister()` when your plugin
is disabled.
