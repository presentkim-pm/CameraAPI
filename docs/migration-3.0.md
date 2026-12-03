# Migrating from 2.x to 3.0

3.0 is a breaking release and has **no compatibility layer**: the 2.x names are gone. Everything 2.2.0 fixed (validation,
same-tick ordering, tick rounding, `waitUntil` latching, step error isolation, clean-up when presets are unregistered,
`reset()` restoring state, marker eye level) still works, with the same behavior, through the new API.

The changes in short:

1. Camera changes are **immutable command objects** (`kim\present\cameraapi\command`) sent with `CameraSession::apply()`.
2. The public API contains **no BedrockProtocol types**: new enums and value objects in `kim\present\cameraapi\type`.
3. The four **registries share one shape** and protect their built-in entries.
4. Timelines play as **runs** (`TimelineRun`) and are joined with `include()` and `then()`.
5. Values that used to be clamped now **throw**.

Every example below uses the namespaces `kim\present\cameraapi\command\...`, `...\type\...`, `...\timeline\...`.

## Before and after

2.x:

```text
Camera::of($player)->set()
    ->preset(CameraPresetRegistry::PRESET_FREE)
    ->position(new Vector3(0, 70, 0))
    ->ease(CameraSetInstructionEaseType::IN_OUT_SINE, 2.0)
    ->send();
Camera::of($player)->fade()->in(1.0)->stay(1.0)->out(1.0)->send();
```

3.0:

```php
Camera::of($player)->apply(
    CameraSet::preset(CameraPresetRegistry::PRESET_FREE)
        ->position(new Vector3(0, 70, 0))
        ->ease(EaseType::IN_OUT_SINE, 2.0),
    CameraFade::create()->in(1.0)->stay(1.0)->out(1.0)
);
```

## Commands and sessions

| 2.x | 3.0 |
|---|---|
| `$s->set()->preset(p)->position(v)->send()` | `$s->apply(CameraSet::preset(p)->position(v))` |
| `->setDefault()` / `->asDefault()` | `->asDefault()` |
| `->rotationTo(v)`, `->rotation(p, y)`, `->facing*(v)` | same names on `CameraSet`; see [Combinations that throw](#combinations-that-throw) |
| `->ease(CameraSetInstructionEaseType::X, t)` | `->ease(EaseType::X, t)` |
| `$s->fade()->in()->stay()->out()->color()->colorRgb()->send()` | `$s->apply(CameraFade::create()->in()->stay()->out()->color()->rgb())` |
| `$s->fov()->set(f)` / `->value(f)` / `->clear()` | `CameraFov::set(f)` / `CameraFov::clear()` |
| `$s->target()->entity($e)->offset(v)->send()`, `entityId(null)` | `CameraTarget::entity($e)->offset(v)`, `CameraTarget::clear()` |
| `$s->attachToEntity($e)` / `detachFromEntity()` | `$s->apply(CameraAttach::entity($e))` / `CameraAttach::clear()` |
| `$s->fog()->push()->remove()->clear()->send()` | `CameraFog::push()` / `::remove()` / `::clear()` (one command per operation) |
| `$s->getFogStack()` as `list<array{fogId, userProvidedId}>` | `list<FogLayer>` (`getFogId()`, `getUserProvidedId()`) |
| `$s->shake(i, d, CameraShakePacket::TYPE_X)` / `stopShake(type)` | `CameraShake::start(i, d, ShakeType::X)` / `CameraShake::stop(ShakeType::X)` (`reset()` stops a shake that is still running now) |
| `$s->controlScheme()->cameraRelative()`, `byName()`, `ControlSchemePackets::X()` | `CameraControlScheme::of(ControlScheme::CAMERA_RELATIVE)` |
| `$s->hud($presetOrName)`, `HudPreset::send()` | `CameraHud::preset($name)` / `CameraHud::elements(HudElement::HEALTH, ...)`; to show everything again `CameraHud::clear()` |
| `$s->aimAssist()->preset()->viewAngle()->distance()->targetMode()->debug()->send()` | `CameraAimAssist::preset()->viewAngle()->distance()->targetMode()->debug()` |
| `$s->aimAssist()->clear()->send()`, `$s->clearAimAssist()` | `$s->apply(CameraAimAssist::clear())` |
| `$s->aimAssistActorPriority()->add(p, c, a, n)->send()` | `CameraAimAssistPriority::create()->withActor(p, c, a, n)` |
| `$s->spline()->time()->ease()->addPoint()->addRotation()->addProgress()->send()` | `CameraSpline::create($first, $second)->time()->ease()->point()->rotation()->progress()` (still deprecated). `create()` takes the 2 points a path needs, where 2.x threw `\InvalidArgumentException` from `build()` / `send()` for fewer |
| `$s->getCurrentSet()`, `getCurrentFov()`, `getCurrentTarget()` | `getCameraPreset()`, `getFov()`, `getTargetEntityId()` |
| `$s->getCurrentHud()`, `getCurrentControlScheme()`, `getCurrentAimAssist()` | `getHud()` (and `getVisibleHudElements()`), `getControlScheme()`, `getAimAssistPreset()`. The types change too: `getHud()` returns the preset name (`?string`, 2.x returned a `?HudPreset`) and `getControlScheme()` returns the `?ControlScheme` enum (2.x returned the protocol type) |
| `$s->sendPacket($pk)` | no public replacement: send a command with `$s->apply()` (the method moved to `CameraSessionInternals`, `@internal`, see [Methods that became `@internal`](#methods-that-became-internal)) |
| `CameraSessionManager` | `@internal` |
| classes in `camera\builder` (`CameraSetBuilder`, ...), `ControlSchemeBuilder`, `AimAssistBuilder`, `AimAssistActorPriorityBuilder`, `HudPresetBuilder` | removed; see the command classes |
| `CameraValueGuard`, `RelativeOffset` (`camera\builder`) | moved to `utils\CameraValueGuard` and `command\RelativeOffset`, both `@internal` |

## Registries and presets

| 2.x | 3.0 |
|---|---|
| `CameraPresetBuilder::setX()`, `setPos()`, `setParent()`, ... | `x()`, `position()`, `parent()`, ... (no `set` prefix) |
| `setAudioListenerType(int)` | `audioListener(AudioListener)` |
| `setControlScheme(<protocol type>)` | `controlScheme(ControlScheme)` |
| `CameraPresetBuilder::build()` returns a protocol `CameraPreset`, `createDirect()` | `build()` returns `CameraPresetDefinition`; `createDirect()` removed |
| `CameraPresetRegistry::register(CameraPreset) : CameraPresetData` | `register(CameraPresetDefinition) : void` |
| `CameraPresetRegistry::isRegistered()` | `has()` |
| `CameraPresetRegistry::registerAll(CameraPreset ...) : CameraPresetData[]` | `registerAll(CameraPresetDefinition ...) : void` |
| `get()` returned `?CameraPresetData` | `get() : ?CameraPresetDefinition` |
| `getAll()` as a list of `CameraPresetData` | `getAll() : array<string, CameraPresetDefinition>` |
| `getIdByName()`, `CameraPresetData::getId()`, `VanillaCameraPresetIds` | removed: IDs are internal, use names |
| `CameraPresetRegistry::createUnknownPresetMessage()` | removed: `RegistryReference::describe()` / `createUnknownException()` |
| The one `AimAssistPresetRegistry` for presets and categories: `registerPreset(CameraAimAssistPreset)`, `registerCategory(CameraAimAssistCategory)`, `registerPresetDirect()`, `registerCategoryDirect()`, `unregisterPreset()`, `unregisterCategory()`, `getPreset()`, `getPresets()`, `getCategory()`, `getCategories()`, `isPresetRegistered()`, `isCategoryRegistered()`; it overwrote on register | Two registries with the same methods: `AimAssistPresetRegistry` (`AimAssistPresetBuilder` / `AimAssistPresetDefinition`) and `AimAssistCategoryRegistry` (`AimAssistCategoryBuilder` / `AimAssistCategoryDefinition`), each with `register()`, `registerAll()`, `replace()`, `unregister()`, `get()`, `has()`, `getAll()`; built-ins are protected; `register()` throws on duplicates |
| `DefaultAimAssistPresetIds::MINECRAFT_DEFAULT`, `ENTITY_ONLY` | `AimAssistPresetRegistry::PRESET_DEFAULT`, `PRESET_ENTITY_ONLY` (the class is removed; the IDs are the same strings) |
| `DefaultAimAssistPresetIds::CATEGORY_BUCKET`, `CATEGORY_EMPTY_HAND`, `CATEGORY_DEFAULT`, `CATEGORY_ENTITY_ONLY` | `AimAssistCategoryRegistry::CATEGORY_BUCKET`, `CATEGORY_EMPTY_HAND`, `CATEGORY_DEFAULT`, `CATEGORY_ENTITY_ONLY` |
| `AimAssistBuilder::MIN_VIEW_ANGLE`, `MAX_VIEW_ANGLE` | `CameraAimAssist::MIN_VIEW_ANGLE`, `MAX_VIEW_ANGLE` |
| `HudPreset::getAllElements()` | `HudElement::cases()` |
| `HudPresetRegistry::register($name, $preset)` (overwrote) | `register(HudPreset)` throws on duplicates; `replace()`; `isRegistered()` is `has()` |
| `new HudPreset(health: false, ...)`, `HudPreset::fromVisibleElements()`, `HudPresetBuilder` | `HudPreset::create($name, ...$visible)` / `HudPreset::createHiding($name, ...$hidden)`, then register |
| built-in HUD names `DEFAULT`, `CLEAR` (uppercase) | `default`, `clear` (lowercase; the constants `PRESET_DEFAULT`, `PRESET_CLEAR` keep their names) |

Duplicate names are now an error for all three registries. If your plugin relied on `register()` overwriting a preset
or a HUD layout (a reload, for example), call `replace()` or check `has()`. If you passed protocol DTOs
(`CameraAimAssistCategory`, `CameraAimAssistPreset`, ...) to the aim assist registry, build
`AimAssistCategoryBuilder` and `AimAssistPresetBuilder` instead; see [presets.md](presets.md).

## Timelines and events

| 2.x | 3.0 |
|---|---|
| `CameraTimeline::add(\Closure)` | `call(\Closure(CameraSession) : mixed)` (the return value is ignored; arrow functions work) |
| `CameraTimeline::setLoop(bool)` | `loop(bool = true)`, `isLoop()` |
| `set()`, `fade()`, `target()`, `fov()`, `fog()`, `spline()`, `shake()`, `stopShake()`, `controlScheme()`, `attachToEntity()`, `detachFromEntity()`, `clear()` with a builder closure | `step(CameraCommand ...)` |
| `requireCameraPreset()`, `requireAimAssistPreset()`, `requireHudPreset()` | removed: `step()` records what its commands need and `play()` checks it |
| (none) | `include($timeline)`, `then($timeline)`, `setName()` |
| `CameraTimeline::play() : void` | `play() : ?TimelineRun` (`null` when the player is offline or disconnected, checked before the play event is called, or when `CameraTimelinePlayEvent` was cancelled) |
| `CameraTimeline::playFromQueue()`, `onSessionStopped()` | removed (run internals) |
| `CameraSession::isTimelinePlaying()` | `$session->getRun() !== null` or `$run->isRunning()` |
| `CameraSession::getWaitingSignal()` | `$session->getRun()?->getWaitingSignal()` |
| `CameraSession::stop()` | still exists, now `getRun()?->stop()`; `TimelineRun::stop()` stops one run |
| `cancelTimelineTasks()`, `addTimelineTask()`, `setWaitingSignal()`, `reachSignal()`, `releaseTimelineTask()`, `isTimelineFinishing()`, `setTimelineFinishing()`, `getStopCount()`, `getTimelineGeneration()` | removed: the state lives in `TimelineRun` |
| `CameraTimelinePlayEvent::isReplacingTimeline()` | `getReplacedRun() !== null` |
| `CameraTimelineStopEvent::getTimeline()` / `getSession()` | `getRun()->getTimeline()` / `getRun()->getSession()` |
| `CameraTimelineFinishEvent::getTimeline()` / `getSession()` | `getRun()->getTimeline()` / `getRun()->getSession()` |
| stop reasons `STOPPED`, `REPLACED`, `ERROR` | plus `REASON_QUIT` (player left) and `REASON_DISABLED` (plugin disabled), which used to be `STOPPED` |
| `CameraAimAssistToggleEvent::getActionType()` returns the protocol `CameraAimAssistActionType` | returns `AimAssistAction` (`SET`, `CLEAR`) |
| `CameraMarker::applyToSession($session, ?CameraSetInstructionEaseType, ?float)` | `$session->apply($marker->toCommand(?EaseType, ?float))` |
| `CameraMarker::getEntity()` | removed: everything a plugin needs is on `CameraMarker` |
| `CameraTimelineParser::fromJson()`, `fromArray()` | unchanged; plus `registerStepType()` / `unregisterStepType()` |

## Changed behavior

### Values that were clamped now throw

2.x silently changed out-of-range values. 3.0 throws `\InvalidArgumentException` when the command is created:

- `CameraFade::in()`, `stay()`, `out()`: values above 10 seconds were clamped to 10, now an exception (0 to 10 is valid).
- `CameraAimAssist::viewAngle()`: values outside 10-90 degrees were clamped, now an exception. `distance()` was already checked.
- The JSON parser checks the same ranges while parsing, with the step in the message (`steps[2] (fade): ...`).

Fix: pass values in range, or cut them yourself if the value comes from a config file or a player:

```php
// 2.x: ->stay($seconds) silently used 10 when $seconds was 25
$fade = CameraFade::create()->stay(min(CameraFade::MAX_SECONDS, $seconds));

// 2.x: ->viewAngle(120, 5) silently used 90 and 10 ($h and $v are floats from your config)
$aim = CameraAimAssist::preset($name)->viewAngle(max(10.0, min(90.0, $h)), max(10.0, min(90.0, $v)));
```

### Closures that calculated a value on every run

In 2.x a step closure ran every time the step ran, so it could build a fresh value (a random offset, the current position
of an entity) on each lap of a loop. A 3.0 command is built once, so `->step(CameraSet::...->position($random))` repeats
the first value. Move the calculation to where it is run:

`randomSpot()` stands for your own method that returns a `Vector3`; CameraAPI has no such method.

```text
// 2.x
$timeline->set(fn(CameraSetBuilder $b) => $b->preset(CameraPresetRegistry::PRESET_FREE)->position(self::randomSpot()));
```

3.0, one command: `DeferredCommand` creates it again each time (`randomSpot()` is your own method that returns a
`Vector3`):

```php
$timeline->step(DeferredCommand::of(
    static fn(CameraSession $session) => CameraSet::preset(CameraPresetRegistry::PRESET_FREE)->position(self::randomSpot()),
    RegistryReference::cameraPreset(CameraPresetRegistry::PRESET_FREE)
));

// 3.0, several commands or other code: call()
$timeline->call(static fn(CameraSession $session) => $session->apply(
    CameraSet::preset(CameraPresetRegistry::PRESET_FREE)->position(self::randomSpot()),
    CameraFade::create()
));
```

`call()` does not tell `play()` which presets it needs, so register them before the timeline can run, or use
`DeferredCommand` with the references.

### Methods that became `@internal`

These stayed `public` because CameraAPI calls them itself, but they are no longer API: they may change in any release,
and nothing replaces them for plugins. Use the commands, the registries' `register()` and the session getters instead.

| 2.x | 3.0 |
|---|---|
| `AimAssistPresetRegistry::getPresetIndex()`, `getCategoryIndex()` | `AimAssistPresetRegistry::getIndex()`, `AimAssistCategoryRegistry::getIndex()`, `@internal`: positions in the packet; `CameraAimAssistPriority` looks them up |
| `AimAssistPresetRegistry::createCameraAimAssistPresetsPacket()`, `sendToAll()`, `sendTo()` | `RegistrySync` (`@internal`): presets are sent on registration and on join |
| `CameraPresetRegistry::getNetworkId()` (was `getIdByName()`), `getNameByNetworkId()` | `@internal`: use names. `createCameraPresetsPacket()`, `sendToAll()`, `sendTo()` and `init()` moved to `RegistrySync` (`@internal`) |
| `CameraSession::sendPacket()`, `setFogStack()`, `setCurrentHud()`, `clearAimAssist()`, `setClientAimAssistAllowed()`, `remapCameraPreset()`, `trackRun()` and the other internal methods of the session | `CameraSessionInternals` (`@internal`, `CameraSession::internals()`); the setters are renamed to `recordFogStack()`, `recordHud()` and `recordClientAimAssistAllowed()`. Nothing replaces them for plugins: a packet is sent by applying a command (`apply()`), the aim assist is cleared with `apply(CameraAimAssist::clear())`, and the commands record the state themselves |
| `TimelineRun::end()`, `begin()`; `CameraTimeline::getNext()`, `toTicks()` | `@internal` |
| `ColorUtils`, `PluginConfig`, `Main` | `@internal`: not API, use `CameraFade::rgb()` / `color()` and the commands |
| `CameraMarkerRegistry::track()`, `untrack()`, `closeAll()`, `getAll()` (it returns entities; `count()` stays public); `CameraMarkerEntity` | `@internal`: use `CameraMarker` |

### A nested `play()` at tick 0 no longer lets the outer timeline continue

In 2.x, a step that played another timeline at **tick 0** of the outer timeline (before its first `wait()`) was a special
case: the outer timeline kept running. In every later tick the outer timeline was replaced. 3.0 removes the special case: **playing a timeline from a step always replaces the current run**
(`CameraTimelineStopEvent::REASON_REPLACED`), whatever the tick.

To join timelines, say so explicitly:

```php
<?php

declare(strict_types=1);

namespace example;

use kim\present\cameraapi\Camera;
use kim\present\cameraapi\command\CameraFade;
use kim\present\cameraapi\timeline\CameraTimeline;
use kim\present\cameraapi\timeline\TimelineRun;
use pocketmine\player\Player;

final class Joined{

    public static function play(Player $player, CameraTimeline $loop) : ?TimelineRun{
        $init = Camera::timeline()->step(CameraFade::create()->in(0.5)->stay(0.5)->out(0.5));

        // 2.x: ->add(fn($s) => $loop->play($s)) at the start of the timeline
        // 3.0: write $init's steps first, wait, then continue with $loop as a new run
        return Camera::timeline()->include($init)->wait(3.0)->then($loop)->play($player);
    }
}
```

- `include($timeline)` puts the steps of another timeline in place (as if written there).
- `then($timeline)` ends this run normally (`CameraTimelineFinishEvent`) and plays the next timeline as a new run. In 2.x
  the only way was to play the next timeline from the last step, which was not reported as a replacement and could not be
  recognized in the events.

### Combinations that throw

Wrong combinations are found when the command is built, and a value that is wrong on its own is found when it is created
(`\InvalidArgumentException`). A combination or an order that cannot work throws `\LogicException` from the method that
makes it invalid:

- `CameraSet::rotationTo()` needs a position: call `position()`, `positionOffset()` or `positionLocal()` first. 2.x
  failed when the instruction was built, in any order of the calls.
- A rotation (`rotation()`, `rotationTo()`) and a facing position (`facing()`, `facingOffset()`, `facingLocal()`)
  exclude each other, as in the vanilla command, where `rot` and `facing` are alternatives and the position combines with either. 2.x sent both. A later `rotation()` still
  replaces an earlier `rotationTo()` and the other way round, and the same holds inside the facing family.
- `CameraSet::asDefault()` carries no pose: with a position, rotation, facing position, view offset or entity offset
  (in either order) it throws; `asDefault(false)` takes the mark back. 2.x sent both, which the client ignores in part.
- A 17th fog layer: `CameraFog::push()` throws when it is applied to a stack that holds 16 layers already (the limit of
  the protocol). Remove a layer first.
- `AimAssistPresetRegistry::unregister()` throws while a registered camera preset names the aim assist preset in its
  `aimAssist()` settings, like the parent rule of camera presets.
- An offset on `CameraTarget::clear()`, and `then()` together with `loop()`, have no meaning and throw as well.
- Empty names (`RegistryReference`, `CameraAimAssistPriority::withActor()`), empty fog IDs (also in `CameraFog::remove()`),
  a pitch outside -90 to 90 (`CameraSet::rotation()`, `CameraPresetBuilder::pitch()`, the JSON `rotation`) and aim
  assist priorities that do not fit 32 bits throw `\InvalidArgumentException`. A JSON `set` step with a rotation and a
  facing position, or `default` and a pose, throws it too, with the step in the message.

### Other behavior

- `CameraSession::emitSignal()` goes to the current run. Without a run the signal is dropped (2.x remembered it on the session
  until the next timeline started, then dropped it).
- Relative positions for an offline player: `CameraSet` sends nothing and does not throw (2.x threw from `build()` but
  skipped offline players in `send()`).
- A JSON `fog` step with several operations sends one fog update per operation; the resulting stack is the same.
- `CameraHud::elements()` leaves `getHud()` `null` and reports the elements in `getVisibleHudElements()`.
- The JSON `ease.type` still accepts a name or an ordinal; names are the vanilla ones (`EaseType` values).
- A JSON `fov` step needs `set` or `clear`. 2.x silently used 70 degrees when both were missing.
- A looping timeline whose laps take no time (no `wait()`, or no steps) runs one lap and finishes, instead of never
  restarting silently. `CameraTimelineFinishEvent` is called for it.
- `CameraClear` (and `CameraSession::clear()`) keeps the FOV in the session state, like the vanilla `/camera clear` keeps
  it on the client; 2.x forgot it, so `reset()` after a clear never took the FOV back. An attachment stays after a clear
  too (`CameraAttach::clear()` removes it).
- `CameraSession::reapply()` sends the remembered `set` only when no spline came after it (2.x moved the camera to the
  default position of `minecraft:free`), restores the last `CameraAimAssistPriority`, and `reset()` takes the priority
  overrides back. The session sends the priority again, with new positions, when an aim assist preset or category
  changes.
- `CameraFade::create()` fades to pure black (0, 0, 0). 2.x used `DyeColor::BLACK`, which is (29, 29, 33). The times
  still default to 0.5 seconds each; the vanilla `/camera fade` command is said to use 1, 0.5 and 1 (not verified).
- `CameraSession::reset()` sends `CameraShake::stop()` for a shake that is still running (2.x left it to run out).
- `CameraSession::reapply()` sends consecutive `CameraSet` commands of the same preset as one merged pose (2.x
  remembered only the last one), and sends a target or an attachment only if its entity is in the world of the player.
- Registry names are trimmed and lowercased wherever you pass them (`CameraSet::preset(" Free ")`, `CameraHud::preset()`,
  `CameraAimAssist::preset()`, `RegistryReference`), and `RegistryReference::getName()` returns the normalized name.
- `CameraMarker::remove()` takes the marker out of `CameraMarkerRegistry` at once, and a closed marker drops its
  `setOnAttack()` / `setOnClick()` closures and viewers.
- `EaseType` has the 32 vanilla names. The protocol type of 2.x had `INVERSE_LERP`, which is not in the vanilla list and
  is not part of 3.0.
- `CameraMarker::toCommand()` and `lookAt()` use the eye height of a player (1.62 blocks). 2.2.0 used 0.25 blocks, so the
  camera of `toCommand()` is about 1.37 blocks higher than before.
- A run whose player is not connected at a scheduled step ends with `REASON_QUIT`. A looping timeline with only
  `waitUntil()` steps runs one lap per signal, and a loop keeps the signals that arrived during its trailing `wait()`.
  If a stop listener plays another timeline while a run is replaced, the session still ends with one running run.
- New config option `reapply-on-respawn` (default `false`): see the [README](../README.md#configuration).
- Parse errors of the enums (`EaseType::fromName()` and the others, JSON ease and shake types, unknown step types) list the
  valid names.

## Migration checklist

1. Replace `->send()` chains with `$session->apply(Command::...)`. Search for `->set()`, `->fade()`, `->fov()`, `->target()`,
   `->fog()`, `->shake(`, `->hud(`, `->aimAssist()`, `->controlScheme()`.
2. Replace protocol types in your code (`CameraSetInstructionEaseType`, `CameraShakePacket::TYPE_*`, the control scheme and
   target mode types, `HudElement` of the protocol) with `EaseType`, `ShakeType`, `ControlScheme`, `AimAssistTargetMode`
   and `HudElement` from `kim\present\cameraapi\type`.
3. Rewrite registry code: builders without `set`, `*Definition` classes, `has()` instead of `isRegistered()`, `replace()`
   where you relied on overwriting, and `AimAssistPresetRegistry` / `AimAssistCategoryRegistry` for what the one aim
   assist registry did.
4. Timelines: `add()` to `call()`, `setLoop()` to `loop()`, builder-closure steps to `step()`, remove `require*Preset()`,
   check nested `play()` calls for `include()` / `then()`. A step closure that calculated a value on every run needs
   `DeferredCommand` or `call()`.
5. Values that used to be clamped (fade above 10 seconds, aim assist view angle outside 10-90) now throw, and so does a
   pitch outside -90 to 90: cut them with `min()` / `max()` where they come from outside.
6. Events: `getRun()` instead of `getTimeline()` / `getSession()`, `getReplacedRun()`, `AimAssistAction`.
7. Markers: `applyToSession()` to `apply($marker->toCommand())`.
8. Run PHPStan against 3.0: the removed names show up as errors.
