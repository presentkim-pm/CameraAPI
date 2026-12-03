# Commands

Everything CameraAPI sends to a client is a **command**: an immutable value object in `kim\present\cameraapi\command`
that implements `CameraCommand`. You create it with a static factory, refine it with `with`-style methods (each returns
a **new** command and leaves the old one unchanged), and apply it with `CameraSession::apply()`.

```php
$session->apply(CameraFade::create()->in(1.0)->stay(1.0)->out(1.0));
```

- **Reuse.** A command holds no player. Build it once (in a constant, a field or `onEnable()`) and apply it to any
  number of sessions and timelines.
- **Validation.** Value errors (a negative time, NaN, a FOV outside 0-180, a fade longer than 10 seconds, ...) throw
  `\InvalidArgumentException` **when the command is created**. 3.0 never clamps a value silently. A combination or
  an order that is not allowed (`rotationTo()` before a position, a rotation together with a facing position) throws
  `\LogicException` from the method that makes it invalid. Only an unregistered name is left for the moment of applying.
- **Do not implement `CameraCommand`.** The interface may gain methods. For a value that is calculated when a timeline
  step runs use [`DeferredCommand`](#deferredcommand), and to run several commands in one step pass them to
  `CameraTimeline::step(...)`.
- **Registry references.** Preset names are looked up when the command is applied, so a command may refer to a
  preset that is registered later. `getRequirements()` lists the references (`RegistryReference`: kind, name,
  `isRegistered()`), and `CameraTimeline::play()` checks all of them before anything is shown.
- **Offline players.** Applying a command to a player who is offline does nothing.
- **Order.** `apply(...$commands)` applies the commands in the given order. If one throws (an unknown preset), the
  commands before it have already been applied.

Fragments on this page assume `$session` is a `CameraSession`, `$player` a `Player`, and the imports of the
classes they use (`kim\present\cameraapi\command\...`, `kim\present\cameraapi\type\...`, `pocketmine\block\utils\DyeColor`,
`pocketmine\math\Vector3`). A complete class follows the table.

| Command | Purpose |
|---|---|
| [`CameraSet`](#cameraset) | Position, rotate and ease the camera with a camera preset |
| [`CameraClear`](#cameraclear) | Remove camera instructions |
| [`CameraFade`](#camerafade) | Fade the screen to a color and back |
| [`CameraFov`](#camerafov) | Change or reset the field of view |
| [`CameraShake`](#camerashake) | Shake the camera |
| [`CameraTarget`](#cameratarget) | Track an entity |
| [`CameraAttach`](#cameraattach) | Attach the camera to an entity |
| [`CameraFog`](#camerafog) | Push, remove or clear fog layers |
| [`CameraHud`](#camerahud) | Show or hide HUD elements |
| [`CameraControlScheme`](#cameracontrolscheme) | Change how movement keys relate to the camera |
| [`CameraAimAssist`](#cameraaimassist), [`CameraAimAssistPriority`](#cameraaimassistpriority) | Aim assist |
| [`DeferredCommand`](#deferredcommand) | A command that is created each time it is applied |
| [`CameraSpline`](#cameraspline) | Path animation (deprecated) |

## A complete example

```php
<?php

declare(strict_types=1);

namespace example;

use kim\present\cameraapi\Camera;
use kim\present\cameraapi\camera\preset\CameraPresetRegistry;
use kim\present\cameraapi\command\CameraClear;
use kim\present\cameraapi\command\CameraFade;
use kim\present\cameraapi\command\CameraSet;
use kim\present\cameraapi\type\EaseType;
use pocketmine\math\Vector3;
use pocketmine\player\Player;

final class Showcase{

    private CameraSet $overview;

    public function __construct(Vector3 $center){
        // Created once, applied to every player
        $this->overview = CameraSet::preset(CameraPresetRegistry::PRESET_FREE)
            ->position($center->add(0, 15, 0))
            ->rotation(90.0, 0.0)
            ->ease(EaseType::IN_OUT_SINE, 1.5);
    }

    public function show(Player $player) : void{
        Camera::of($player)->apply(CameraFade::create()->in(0.3)->stay(0.2)->out(0.3), $this->overview);
    }

    public function hide(Player $player) : void{
        Camera::of($player)->apply(CameraClear::create());
    }
}
```

## CameraSet

Positions and rotates the camera using a camera preset (see [presets.md](presets.md)). The preset is required and is
looked up when the command is applied; the built-in ones are the `CameraPresetRegistry::PRESET_*` constants.

```php
$command = CameraSet::preset(CameraPresetRegistry::PRESET_FREE)
    ->position(new Vector3(100.0, 70.0, 100.0))
    ->rotation(30.0, 90.0)
    ->ease(EaseType::IN_OUT_SINE, 2.0);
```

| Method | Meaning |
|---|---|
| `preset(string $preset)` | Factory. Throws if the name is empty. |
| `position(Vector3)` | Absolute camera position. |
| `positionOffset(Vector3)` | Offset in world axes from the player's position, calculated when the command is applied. |
| `positionLocal(Vector3, bool $followPitch = false)` | Offset in the player's view: X right, Y up, Z forward, from the feet. `$followPitch` also tilts Y and Z by the pitch. |
| `rotation(float $pitch, float $yaw)` | Absolute rotation. Throws `\LogicException` after a `facing*()` call. |
| `rotationTo(Vector3 $target)` | Rotate so that the camera looks at `$target`. Call it after `position*()`, or it throws `\LogicException`. Replaces `rotation()`; cannot be combined with `facing*()`. |
| `facing(Vector3)`, `facingOffset(Vector3)`, `facingLocal(Vector3, bool = false)` | The point the camera faces (absolute, world offset or local offset from the player). Throws `\LogicException` after `rotation()` or `rotationTo()`, like `[pos | rot | facing]` of the vanilla command. |
| `viewOffset(Vector2)`, `entityOffset(Vector3)` | Offsets for presets that follow an entity. |
| `ease(EaseType, float $duration)` | Move smoothly. Duration 0 or more. |
| `asDefault(bool = true)` | Mark the instruction as the default camera state. |
| `removeIgnoreStartingValues(bool = true)` | Make the client discard the starting values of the preset. |

Relative positions (`positionOffset`, `positionLocal`, `facingOffset`, `facingLocal`) use the pose of the player **at the
moment the command is applied**, so the same command works in a delayed timeline step. For an offline player nothing
is sent and nothing is thrown. Every vector component must be finite.

## CameraClear

`CameraClear::create()` removes the camera instructions (set, target) so the player sees through their own eyes again.
Like the vanilla `/camera clear` it keeps the FOV, and it does not detach an attached camera (`CameraAttach::clear()`
does). The HUD, fog, aim assist and control scheme stay as well: `CameraSession::reset()` puts them all back (see
[sessions.md](sessions.md)).

## CameraFade

```php
$command = CameraFade::create()->in(1.0)->stay(2.0)->out(1.0)->color(DyeColor::WHITE());
```

> **Limit: 10 seconds.** `in()`, `stay()` and `out()` each accept 0 to `CameraFade::MAX_SECONDS` (`10.0`). Anything
> else, including NaN, throws `\InvalidArgumentException`. For a value you do not control,
> cut it yourself: `->stay(min(CameraFade::MAX_SECONDS, $seconds))`.

All times default to 0.5 seconds, and the color to black. Set the color with `color(Color|DyeColor)`
or `rgb(int $r, int $g, int $b)` (each 0-255).

## CameraFov

`CameraFov::set(float $fov)` changes the field of view in degrees (greater than 0 and less than 180).
`->ease(EaseType, float $duration)` makes the change gradual. `CameraFov::clear()` restores the client's FOV.
`CameraClear` does not touch the FOV, so clear it yourself or call `reset()`.

```php
$session->apply(CameraFov::set(90.0)->ease(EaseType::IN_OUT_SINE, 1.0));
$session->apply(CameraFov::clear());
```

## CameraShake

`CameraShake::start(float $intensity = 0.5, float $duration = 1.0, ShakeType $type = ShakeType::POSITIONAL)` and
`CameraShake::stop(ShakeType $type = ShakeType::POSITIONAL)`. Intensity and duration must be finite and 0 or more.
`ShakeType` is `POSITIONAL` or `ROTATIONAL`.

## CameraTarget

`CameraTarget::entity(Entity|int $entity)` makes the camera track an entity (the runtime ID is read when you create
the command). `->offset(Vector3)` aims at a point relative to the entity. `CameraTarget::clear()` stops tracking;
calling `offset()` on it throws `\LogicException`, which is why an offset without an entity cannot exist.

## CameraAttach

`CameraAttach::entity(Entity|int $entity)` attaches the camera to an entity and `CameraAttach::clear()` detaches it.
The attachment only shows with a preset that supports it, such as `minecraft:follow_orbit` or `minecraft:fixed_boom`.

## CameraFog

One command per operation. The session keeps the fog stack (`getFogStack()` returns `list<FogLayer>`) and each
command changes that stack and sends it:

| Factory | Effect |
|---|---|
| `CameraFog::push(string $fogId, ?string $userProvidedId = null)` | Add a layer. The ID defaults to the fog ID. Throws for an empty fog ID. |
| `CameraFog::remove(string $userProvidedId)` | Remove the layers with that user-provided ID. |
| `CameraFog::clear()` | Remove all layers. |

```php
$session->apply(CameraFog::push("minecraft:fog_hell", "phase1"));
// later
$session->apply(CameraFog::remove("phase1"));
```

`VanillaFogIds` in `kim\present\cameraapi\utils` lists the vanilla fog IDs.

## CameraHud

`CameraHud::preset(string $name)` applies a preset of `HudPresetRegistry` (looked up when applied; built-in names are
`HudPresetRegistry::PRESET_DEFAULT` and `PRESET_CLEAR`). `CameraHud::elements(HudElement ...$visible)` shows only the given
elements without registering a preset. Both hide everything first and then show the visible elements.
`CameraHud::reset()` shows every element again, like the vanilla `/hud @s reset`.

```php
$session->apply(CameraHud::preset(HudPresetRegistry::PRESET_CLEAR));
$session->apply(CameraHud::elements(HudElement::HOTBAR, HudElement::HEALTH));
```

`HudElement` has 13 cases: `PAPER_DOLL`, `ARMOR`, `TOOLTIPS`, `TOUCH_CONTROLS`, `CROSSHAIR`, `HOTBAR`, `HEALTH`, `XP`,
`FOOD`, `AIR_BUBBLES`, `HORSE_HEALTH`, `STATUS_EFFECTS`, `ITEM_TEXT`.

## CameraControlScheme

`CameraControlScheme::of(ControlScheme $scheme)`. The cases are `LOCKED_PLAYER_RELATIVE_STRAFE` (the client's default),
`CAMERA_RELATIVE`, `CAMERA_RELATIVE_STRAFE`, `PLAYER_RELATIVE` and `PLAYER_RELATIVE_STRAFE`.
`ControlScheme::fromName(string)` reads a name in any case and throws for an unknown one.

## CameraAimAssist

`CameraAimAssist::preset(string $preset)` activates a registered aim assist preset; `CameraAimAssist::clear()` clears the active one.

| Method | Range |
|---|---|
| `viewAngle(float $horizontal, float $vertical)` | 10 to 90 degrees each (`MIN_VIEW_ANGLE`, `MAX_VIEW_ANGLE`) |
| `distance(float)` | 1 to 16 blocks (`MIN_DISTANCE`, `MAX_DISTANCE`) |
| `targetMode(AimAssistTargetMode)` | `ANGLE` or `DISTANCE` |
| `debug(bool = true)` | Show the debug overlay |

Values outside a range throw `\InvalidArgumentException`. Presets are described in
[presets.md](presets.md); the client's own aim assist switch raises `CameraAimAssistToggleEvent`
([events.md](events.md)).

```php
$session->apply(
    CameraAimAssist::preset(AimAssistPresetRegistry::PRESET_ENTITY_ONLY)
        ->viewAngle(60.0, 45.0)
        ->distance(12.0)
        ->targetMode(AimAssistTargetMode::ANGLE)
);
```

## CameraAimAssistPriority

Overrides the priority of single actors of a registered category:
`CameraAimAssistPriority::create()->withActor(string $preset, string $category, string $actor, int $priority)`. Empty
names throw `\InvalidArgumentException` at once. The positions the protocol needs are calculated when the command is
applied, and the session calculates them again when an aim assist preset or category changes. Applying throws
`\InvalidArgumentException` for an unknown preset or category, or an actor the category does not list. A command
without `withActor()` calls takes the overrides back. The session remembers the last priority command only, sends it
again with `reapply()` and `reset()` takes it back.

## DeferredCommand

Every other command is fixed when you build it, so a timeline step like `CameraSet::...->position($random)` uses the same
position on every lap of a loop. `DeferredCommand` calls a factory **each time it is applied** and applies the command the
factory returns to that session:

```php
$shake = Camera::timeline()
    ->step(DeferredCommand::of(
        static fn(CameraSession $session) => CameraSet::preset(CameraPresetRegistry::PRESET_FREE)
            ->position($center->add(mt_rand(-3, 3), 0, mt_rand(-3, 3)))
            ->ease(EaseType::IN_OUT_SINE, 1.0),
        RegistryReference::cameraPreset(CameraPresetRegistry::PRESET_FREE)
    ))
    ->wait(2.0)
    ->loop();
```

- `DeferredCommand::of(\Closure(CameraSession) : CameraCommand $factory, RegistryReference ...$requirements)`.
- The factory gets the session, so it can use `$session->getPlayer()`. For an offline player it is not called.
- `getRequirements()` returns the references you passed. The registry cannot know what the factory will return, so name
  the presets here if you want `play()` to check them up front. Unnamed ones are still checked when the created command
  is applied (`\InvalidArgumentException`).
- An exception from the factory ends a timeline run with `REASON_ERROR`, like any failing step.
- For anything that is not a single command (several commands, other code), use `CameraTimeline::call()`.

## CameraSpline

`CameraSpline::create(Vector3 $first, Vector3 $second)->time(float)->ease(EaseType)->point(Vector3)->rotation(Vector3, float $time, EaseType)->progress(float, float, EaseType)`.
The two points of `create()` are the minimum (the client crashes with fewer); more come from `point()`. Applying it
sends the `minecraft:free` preset along. **Deprecated**: client disconnects were reported on Bedrock 1.26.0 and it is
not verified on 1.26.60. Do not use it. `reapply()` does not restore a spline.
