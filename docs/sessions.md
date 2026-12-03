# Sessions

A `CameraSession` is the camera state of one player and the only way to change it. All plugins share the session of a
player. CameraAPI creates it when the player joins and forgets it when they quit.

## Getting a session

| Method | Result |
|---|---|
| `Camera::of(Player $player) : CameraSession` | The session of the player. Creates one when needed. For a player who is offline and has no session it returns a detached session that sends nothing and is not stored, so it cannot leak. |
| `Camera::get(Player $player) : ?CameraSession` | The existing session, or `null` (the player has not joined yet or has quit). Use it for clean-up code. |
| `Camera::timeline() : CameraTimeline` | A new empty timeline, see [timelines.md](timelines.md). |
| `Camera::loadTimeline(string $json) : CameraTimeline` | A timeline from JSON, see [timelines.md](timelines.md#json-timelines). |
| `Camera::spawnMarker(Location, ?string, ?array) : CameraMarker` | A camera marker, see [markers.md](markers.md). |

`Camera::of()` is cheap, so call it where you need it instead of storing sessions. The constructor of `CameraSession`
and `CameraSessionManager` are `@internal`.

## Applying commands

```php
CameraSession::apply(CameraCommand ...$commands) : self
```

This is the only send path. The 2.x builder methods (`set()`, `fade()`, `fov()`, ...) do not exist anymore. Commands are
applied in order; an unknown registry entry throws `\InvalidArgumentException`, and the commands before it have been
applied already. See [commands.md](commands.md).

## Clearing and resetting

| Method | What it does |
|---|---|
| `clear()` | Applies `CameraClear`: removes the camera set and target. FOV, attach, HUD, fog, aim assist and the control scheme stay. |
| `stop()` | Stops the current timeline run (`getRun()?->stop()`). The camera stays as the run left it. Does nothing without a run. |
| `reset()` | `stop()`, then puts back everything that this session changed: camera, FOV, attach, aim assist, control scheme (to `LOCKED_PLAYER_RELATIVE_STRAFE`), fog and HUD. Only changed state is touched, so a fresh session sends nothing. |
| `reapply()` | Sends the remembered state to the client again, for example after a respawn or dimension change when the client may have lost it. Eases are dropped, so the state applies at once. Only the last `CameraSet` is remembered, and a spline (and the set before it) is not sent again. |
| `emitSignal(string $name)` | Gives a signal to the current run (see [timelines.md](timelines.md#signals)). Dropped without a run. |

CameraAPI calls `reset()` for all sessions when it is disabled, so players are not left with a frozen camera. An
example that ends cleanly:

```php
<?php

declare(strict_types=1);

namespace example;

use kim\present\cameraapi\Camera;
use kim\present\cameraapi\camera\preset\CameraPresetRegistry;
use kim\present\cameraapi\command\CameraFov;
use kim\present\cameraapi\command\CameraSet;
use kim\present\cameraapi\command\CameraHud;
use kim\present\cameraapi\hud\HudPresetRegistry;
use pocketmine\math\Vector3;
use pocketmine\player\Player;

final class Spotlight{

    public static function begin(Player $player, Vector3 $position) : void{
        Camera::of($player)->apply(
            CameraSet::preset(CameraPresetRegistry::PRESET_FREE)->position($position)->rotation(20.0, 0.0),
            CameraFov::set(50.0),
            CameraHud::preset(HudPresetRegistry::PRESET_CLEAR)
        );
    }

    public static function end(Player $player) : void{
        // Camera, FOV and HUD are all back to normal
        Camera::of($player)->reset();
    }
}
```

## Reading the state

The session remembers what it sent and exposes it with CameraAPI's own types only:

| Method | Returns |
|---|---|
| `getCameraPreset()` | `?string`: name of the current camera preset, `null` after `clear()` |
| `getFov()` | `?float` |
| `getTargetEntityId()` | `?int`: runtime ID of the tracked entity |
| `getAttachedEntityId()` | `?int` |
| `getHud()` | `?string`: name of the applied HUD preset (`null` when the HUD was set with `CameraHud::elements()`) |
| `getVisibleHudElements()` | `?list<HudElement>`: `null` if the HUD was never changed through this session |
| `getControlScheme()` | `?ControlScheme` |
| `getAimAssistPreset()` | `?string` |
| `getFogStack()` | `list<FogLayer>`, bottom layer first (`FogLayer::getFogId()`, `getUserProvidedId()`) |
| `getRun()` | `?TimelineRun`: the run that is playing |
| `isClientAimAssistAllowed()` | `?bool`: the client's own aim assist switch, `null` until it reported |
| `getPlayer()` | `?Player` (`null` when offline) |

The state is what CameraAPI sent. If another mod or the client changes something on its own, the session does not know.

## Unregistered presets

When a camera preset is unregistered, sessions that used it get `clear()` and the other sessions keep pointing at the
preset they used. When an aim assist preset is unregistered, the sessions that used it are cleared. See
[presets.md](presets.md).
