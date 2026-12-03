# Changelog

## 3.0.0 (2026-12-03)

3.0 is a breaking release without a compatibility layer. Read the [migration guide](docs/migration-3.0.md): it lists
every 2.x name with its replacement. Everything that 2.2.0 fixed or validates still applies.

### ⚠️ Breaking changes
- Camera, fade, FOV, target, attach, fog, shake, spline, HUD, aim assist and control scheme changes are immutable command
  objects in `kim\present\cameraapi\command` (`CameraSet`, `CameraClear`, `CameraFade`, `CameraFov`, `CameraShake`,
  `CameraTarget`, `CameraAttach`, `CameraFog`, `CameraHud`, `CameraControlScheme`, `CameraAimAssist`,
  `CameraAimAssistPriority`, `CameraSpline`), sent with `CameraSession::apply(CameraCommand ...)`. All of them carry the
  `Camera` prefix, so none is confused with an enum of `type`. The 2.x builder methods of `CameraSession` (`set()`,
  `fade()`, `fov()`, `target()`, `fog()`, `spline()`, `shake()`, `hud()`, `aimAssist()`, ...), the classes in
  `camera\builder`, `ControlSchemeBuilder`, `AimAssistBuilder`, `AimAssistActorPriorityBuilder` and `HudPresetBuilder`
  are removed. `CameraFadeBuilder::colorRgb()` is `CameraFade::rgb()`.
- One verb undoes a state: **`clear()` removes what the commands of its kind did** (`CameraTarget::clear()`,
  `CameraAttach::clear()`, `CameraFov::clear()`, `CameraAimAssist::clear()`, `CameraFog::clear()`,
  `CameraHud::clear()`, which shows every HUD element again). Two commands keep their own verb: `CameraShake::stop()`
  goes with `start()` and `CameraFog::remove($id)` takes one layer. `CameraClear` clears the camera preset and the
  target only; FOV, attachment, fog and HUD stay.
- Wrong combinations throw `\LogicException` when the command is built: `rotationTo()` needs a position first, a rotation
  (`rotation()`, `rotationTo()`) and a facing position (`facing*()`) exclude each other while the position combines with
  either (2.x sent both rotation and facing), `CameraSet::asDefault()` excludes a position, rotation, facing position, view offset
  and entity offset in either order, and `CameraSpline::create(Vector3 $first, Vector3 $second)` takes the two points a
  path needs (2.x threw `\InvalidArgumentException` from `build()` for fewer). Two checks need the state of the session
  and throw when the command is applied: a `CameraFog::push()` onto a stack of 16 layers (`CameraFog::MAX_LAYERS`, the
  limit of the protocol) and a `DeferredCommand` whose factory returns something that is not a `CameraCommand`.
  `AimAssistPresetRegistry::unregister()` throws `\LogicException` while a registered camera preset names the preset in its
  aim assist settings. `CameraPresetRegistry::register()`, `registerAll()` and `replace()` throw `\LogicException` when
  the parent chain of a preset leads back to the preset; a preset that is its own parent is rejected by its definition.
- Values that were clamped throw `\InvalidArgumentException`: fade times above 10 seconds (`CameraFade::MAX_SECONDS`) and
  aim assist view angles outside 10-90 degrees; cut them with `min()` / `max()` yourself. A pitch outside -90 to 90
  (`CameraSet::rotation()`, `CameraPresetBuilder::pitch()`, the JSON `rotation`), empty names in `RegistryReference` and
  `CameraAimAssistPriority::withActor()` and an empty fog ID (also in `CameraFog::remove()`) throw as well, and so does an
  empty name in `create()` of `CameraPresetBuilder`, `AimAssistPresetBuilder` and `AimAssistCategoryBuilder` (it used to
  fail in `build()`), a `startingRotation` pitch outside -90 to 90 and a `CameraShake` intensity outside 0 to 4 (the range of
  the official `/camerashake` command; 2.x only asked for 0 or more). A JSON `set`
  step that mixes fields that exclude each other fails with the step in the message.
- The public API no longer exposes BedrockProtocol types. New enums `EaseType`, `ShakeType`, `ControlScheme`,
  `AudioListener`, `HudElement`, `AimAssistTargetMode`, `AimAssistAction` and the value object `FogLayer` live in
  `kim\present\cameraapi\type`. `EaseType` has the 32 names of the vanilla list; `INVERSE_LERP` of the protocol type is
  not part of it. The session getters return them: `getCameraPreset()`, `getFov()`, `getTargetEntityId()`, `getHud()`,
  `getControlScheme()`, `getAimAssistPreset()`, `getFogStack()` (`list<FogLayer>`). The `getCurrent*()` getters and
  `sendPacket()` are removed from the API. `CameraAimAssistToggleEvent::getActionType()` returns `AimAssistAction`.
- The four registries share one shape (`register`, `registerAll`, `replace`, `unregister`, `get`, `has`, `getAll`).
  `register()` throws for a name that is taken (the aim assist and HUD registries used to overwrite), built-in entries
  cannot be replaced or unregistered, names are trimmed and lowercased by the registries, the definitions and
  `RegistryReference` alike (so `getName()`, the registry key and the name sent to the client agree), and numeric preset
  IDs are no longer public. `CameraPresetRegistry::registerAll()` returns `void`, `get()` returns
  `?CameraPresetDefinition` and `isRegistered()` is `has()`. The ID constants of the aim assist are on the registries
  (`AimAssistPresetRegistry::PRESET_DEFAULT`, `PRESET_ENTITY_ONLY`, `AimAssistCategoryRegistry::CATEGORY_*`);
  `DefaultAimAssistPresetIds` is removed.
- The aim assist registry is split in two: `AimAssistPresetRegistry` (`AimAssistPresetDefinition`, built with
  `AimAssistPresetBuilder`) and `AimAssistCategoryRegistry` (`AimAssistCategoryDefinition`, built with
  `AimAssistCategoryBuilder`). `CameraPresetBuilder` loses the `set` prefix and builds a `CameraPresetDefinition`. The
  constructors of the three definitions are `@internal` and check the same rules as the builders, so no path puts an
  invalid value into a registry. `HudPreset` is a named set of `HudElement` created with `create()` / `createHiding()`
  (`getAllElements()` is `HudElement::cases()`); the built-in HUD preset names are lowercase (`default`, `clear`).
- Timelines play as `TimelineRun` objects: `CameraTimeline::play()` returns `?TimelineRun` (`null` for a player who is
  offline or disconnected, before any event, or when the play event was cancelled), and a session has one current run
  (`CameraSession::getRun()`). `CameraSession::isTimelinePlaying()` and `getWaitingSignal()` are removed, and
  `emitSignal()` goes to the current run only (without a run the signal is dropped).
- `CameraTimeline::add()` is now `call()` and `setLoop()` is `loop()`. `step(CameraCommand ...)` replaces the
  builder-closure step methods and `require*Preset()`.
- Playing a timeline from a step of another timeline always replaces the running one, also at tick 0. The 2.x special case
  (the outer timeline kept running) is gone; join timelines with `include()` and `then()`.
- A looping timeline whose laps take no time (no `wait()`, or no steps) runs one lap and ends with
  `CameraTimelineFinishEvent` instead of ending without any event.
- `CameraTimelinePlayEvent::isReplacingTimeline()` is `getReplacedRun()`. `CameraTimelineStopEvent` and
  `CameraTimelineFinishEvent` expose `getRun()` instead of `getTimeline()` / `getSession()`.
- `CameraMarker::applyToSession()` is replaced by `CameraMarker::toCommand()`; apply the result with
  `CameraSession::apply()`. `CameraMarker::getEntity()` is removed. The camera of `toCommand()` is about 1.37 blocks
  higher than in 2.2.0: it sits at the eye height of a player (1.62 blocks), the height `lookAt()` aims from, instead of
  0.25 blocks. `CameraMarker::remove()` takes the marker out of `CameraMarkerRegistry` at once, and a closed marker drops
  its `setOnAttack()` / `setOnClick()` closures and viewers.
- `CameraFade::create()` fades to pure black (0, 0, 0); 2.x used `DyeColor::BLACK` (29, 29, 33). The times still default
  to 0.5 seconds each (the vanilla `/camera fade` is said to use 1, 0.5 and 1; not verified).
- A JSON `fov` step with neither `set` nor `clear` throws `\InvalidArgumentException` instead of silently setting 70
  degrees.
- `CameraSessionManager` is `@internal`, like `ProtocolConverter`, `TimelinePlan` and every method that CameraAPI only
  makes public for its own classes (among them the `getIndex()` methods of the aim assist registries, `RegistrySync`, the
  `sendTo()` / `sendToAll()` / packet methods of the registries, `CameraMarkerEntity`, `CameraMarkerRegistry::getAll()`
  and `closeAll()`). `@internal` code is not covered by semantic versioning. The internal methods of `CameraSession`
  (`sendPacket()`, `record*()`, `trackRun()`, ...) are in `CameraSessionInternals`, reached with
  `CameraSession::internals()`, so they do not show next to the public getters.

### ✨ Features
- `CameraAimAssistPriority::clear()` takes the priority overrides back, like the other `clear()` commands. The limits that
  the checks use are public: `CameraFov::MIN_FOV` / `MAX_FOV` (exclusive bounds), `CameraSet::MAX_PITCH` and
  `CameraShake::MAX_INTENSITY`.
- Commands can be created once and applied to any number of sessions and timelines. `CameraCommand::getRequirements()`
  lists the registry entries a command needs (`RegistryReference`), and `CameraTimeline::play()` checks them before
  anything is shown.
- `DeferredCommand::of($factory, ...$requirements)` creates a command each time it is applied, for values that must be
  calculated when a timeline step runs (a random offset on every lap of a loop). A factory that returns anything but a
  `CameraCommand` is reported with a clear message. `CameraTimeline::call()` accepts closures that return a value
  (`fn(CameraSession $s) => $s->apply(...)`); the return value is ignored.
- `CameraTimeline::include()` writes another timeline in place (waits and signal waits included), `then()` ends the run
  normally and plays the next timeline as a new run, and `setName()` names a timeline in log messages.
- `TimelineRun` has `stop()`, `isRunning()`, `getTimeline()`, `getSession()`, `getWaitingSignal()` and `emitSignal()`; each
  run owns its scheduled steps and its signal latch, so a session never has two running runs, even when a listener of
  `CameraTimelineStopEvent` plays another timeline (listeners that never stop make `play()` throw `\LogicException`).
  Signals that arrive during the trailing `wait()` of a lap are kept for the next lap. `CameraTimelineStopEvent::REASON_QUIT` and `REASON_DISABLED` tell a player leaving (or
  not connected at a step) and the plugin being disabled apart from a stop by code.
- `CameraTimelineParser::registerStepType()` and `unregisterStepType()` let plugins add step types to JSON timelines; the
  handler may return a value, which is ignored, and an `\InvalidArgumentException` of it gets the `steps[i] (type): `
  prefix while every other exception passes through unchanged.
- The option `reapply-on-respawn` (default `false`) of `config.yml` calls `CameraSession::reapply()` one tick after a
  respawn and after a teleport into another world, for servers whose clients lose the camera state there.
- `CameraSession::reapply()` and `reset()` handle the last `CameraAimAssistPriority`: the session looks up the positions
  of the preset, category and actor when the command is applied and calculates them again when an aim assist preset or
  category changes, and `reset()` takes the overrides back.
- `CameraSession::reapply()` sends consecutive `CameraSet` commands of the same preset as one merged pose (a position set
  first and a rotation set later come back together, like on the client), and sends a target or an attachment only if its
  entity is in the world of the player, otherwise it forgets it.
- `CameraSession::reset()` (also run when the plugin is disabled) stops a camera shake that is still running with
  `CameraShake::stop()`.
- All registries have `replace()`, `has()` and `registerAll()`. `HudPresetRegistry` checks for duplicates, and
  `CameraHud::elements()` shows a list of elements without registering a preset.
- The messages of `EaseType`, `ShakeType`, `ControlScheme`, `HudElement` and `AimAssistTargetMode` `fromName()`, of the
  JSON parser (ease type, shake type, unknown step type) list the valid names. `AudioListener::fromName()` is new.

### 🐛 Fixes
- A looping timeline with only `waitUntil()` steps runs one lap per signal instead of finishing after the first lap.
- `CameraClear` keeps the FOV in the session state, like the vanilla `/camera clear` keeps it on the client. The session
  used to forget it, so `reset()` after a clear never sent the FOV reset and `reapply()` did not restore it. An
  attachment is not removed by `CameraClear` either; only `CameraAttach::clear()` removes it.
- `CameraSession::reapply()` does not send the `minecraft:free` camera after a spline any more, which put the camera at
  the default position 0, 0, 0. Its PHPDoc lists the limits: no spline, fade or shake is sent again.

- A step that throws an `\Error` ends its `TimelineRun` with `REASON_ERROR` before the error is thrown again (the run
  used to stay on the session without ever continuing), and a finished run no longer leaves a reference cycle between
  its scheduled tasks and their closures.
- `CameraFog` does not record a push, remove or clear for a player who is offline, so the stack of the session keeps
  matching the client.

### 📝 Documentation
- The README is rewritten: overview, installation (with the Composer command for a development dependency), a complete
  quick start with how to run it and what to expect, core concepts and troubleshooting, including the `Class not found`
  case and the messages for unknown preset names and the new `\LogicException`s.
- New `docs/` pages for [commands](docs/commands.md) (with a table of the factories that create and undo each state and
  the list of `EaseType` names), [sessions](docs/sessions.md), [timelines](docs/timelines.md) (JSON format with a
  resource file, `registerStepType()` rules), [presets](docs/presets.md) (the six built-in camera presets),
  [markers](docs/markers.md) and [events](docs/events.md), and the [2.x to 3.0 migration guide](docs/migration-3.0.md). The
  exception rules (`\InvalidArgumentException` for a wrong value, `\LogicException` for a wrong combination or order)
  are on the commands page and in the PHPDoc of `CameraCommand`.
- All examples are complete classes or marked fragments with typed closures, and were checked with PHPStan at level 9.
- The PHPDoc of the public API is complete: descriptions, `@param`, `@return` and `@throws` (also for `null` values of
  `CameraPresetBuilder`, the getters of the definitions and the built-in constants), and `@internal` on everything that
  is only public for CameraAPI's own classes.

## 2.2.0 (2026-12-03)

### ✨ Features
- `CameraTimelineFinishEvent` (`getSession()`, `getTimeline()`, not cancellable) is called when a timeline that does
  not loop has run all of its steps.

### 🐛 Fixes
- The PHPDoc of `CameraPresetRegistry::register()` and `registerAll()` no longer claims that an unregistered parent
  throws: it only logs a warning (since 2.1.0).
- `CameraMarker::applyToSession()` puts the camera at the marker's eye level, the height `CameraMarkerEntity::lookAt()`
  aims from, so a marker aimed at a target at that height now looks straight at it. **The camera position is about
  0.25 blocks higher than before** (the eye height of the marker entity).
- `CameraPresetRegistry::sendToAll()` and `AimAssistPresetRegistry::sendToAll()` only send to players that have a
  session, so registering a preset while a player is still logging in no longer sends packets before the game started.
  Those players get the lists from the join handler (`LOWEST`), as before. Players who are online when the plugin
  enables get them from `onEnable()`.
- More value validation, which throws `InvalidArgumentException`: `CameraSession::shake()` / `stopShake()` and the
  same `CameraTimeline` methods accept only `CameraShakePacket::TYPE_POSITIONAL` / `TYPE_ROTATIONAL`, and the shake
  intensity and duration must be finite and 0 or more. The `CameraPresetBuilder` setters reject NaN and infinite
  numbers, negative `radius`, `rotationSpeed` and `blockListeningRadius`, and an `audioListenerType` that is not a
  `CameraPreset::AUDIO_LISTENER_TYPE_*` constant.
- `CameraFadeBuilder` clamps the fade-in, stay and fade-out times to 10 seconds (`CameraFadeBuilder::MAX_SECONDS`),
  the maximum the official camera command documents, instead of sending larger values.
- `CameraSplineBuilder::send()` also sets the `minecraft:free` camera preset in the same packet, because splines only
  play on that preset. It is skipped when the session's current camera already uses `minecraft:free`.
- `CameraSession::reset()` also restores the control scheme (to `LOCKED_PLAYER_RELATIVE_STRAFE`, if it was changed) and
  clears a FOV that was changed. It no longer sends a clear packet when no camera `set`, FOV or target is active.
- Unregistering a preset cleans up the clients that use it: `CameraPresetRegistry::unregister()` sends `clear()` to
  sessions whose camera `set` used the preset, and `AimAssistPresetRegistry::unregisterPreset()` clears the aim assist
  of sessions that used it. New `CameraSession::clearAimAssist()`.
- `AimAssistPresetRegistry` normalizes identifiers and category names to lowercase, including the category names
  inside a preset, and stores and sends that copy (like `CameraPresetRegistry`). Before, a mixed-case name was sent as
  is while lookups were case-insensitive. `aimAssist()->preset()` sends the registered identifier.
- The built-in aim assist presets and categories and the built-in HUD presets `DEFAULT` / `CLEAR` can no longer be
  unregistered (`\InvalidArgumentException`). These `unregister` methods are new in 2.1.0.
- A timeline that ends on its own is forgotten: the session no longer keeps its finished tasks and the timeline.
- A timeline that plays the next timeline from its very last step is no longer reported as replaced:
  `CameraTimelinePlayEvent::isReplacingTimeline()` is `false` and no `CameraTimelineStopEvent` is called for it.
- `CameraTimeline::waitUntil()` pauses when the timeline reaches it instead of when playback starts. Before, the
  `wait()`s ahead of it were skipped and the steps after it could run before the steps ahead of it. A signal emitted
  before the timeline gets there is remembered and resumes it on arrival (also when a step at the start of a resumed
  part emits the next signal); remembered signals are dropped when the timeline stops, is replaced or ends.
  `CameraSession::getWaitingSignal()` is therefore `null` until the pause is reached.
- `CameraSession::reapply()` keeps the `removeIgnoreStartingValues()` setting of the remembered camera `set` instead
  of always sending `false`.

## 2.1.1 (2026-12-03)

### 🐛 Fixes
- A timeline whose first steps play another timeline keeps running again, as in 2.0. 2.1.0 ended it, which broke
  chaining timelines (e.g. an intro timeline first, then the main timeline after a `wait()`). Calling `stop()` in such a
  step still ends the timeline.

## 2.1.0 (2026-12-03)

Backward compatible with 2.0.x: no method was removed or changed its signature. Several calls that were silently
accepted before are stricter now and throw, see "Stricter validation" under Fixes.

### ✨ Features
- `Camera::get(Player) : ?CameraSession` returns the existing session without creating one.
- `config.yml` option `enable-creator-cameras-experiment` (default `true`) turns the automatic enabling of the Creator
  Cameras experiment off, for servers where another plugin enables it or the clients do not need it.
- Timeline events. `CameraTimelinePlayEvent` is cancellable and is called by `CameraTimeline::play()`
  (`getSession()`, `getTimeline()`, `isReplacingTimeline()`; not called when a looping timeline restarts itself).
  `CameraTimelineStopEvent` is called when a timeline is stopped before it finished (`getSession()`, `getTimeline()`,
  `getReason()` with `REASON_STOPPED` / `REASON_REPLACED` / `REASON_ERROR`); `CameraSession::stop()` calls it with
  `REASON_STOPPED` while a timeline runs. Plugins can use them to keep cutscenes from interrupting each other.
- `CameraTimeline::requireCameraPreset()`, `requireAimAssistPreset()` and `requireHudPreset()` declare presets that
  `play()` must find registered. The JSON parser records the presets of its steps this way.
- Registries can remove and bulk-register entries: `CameraPresetRegistry::unregister()` (recalculates the network IDs
  and resyncs players) and `registerAll()` (all or nothing, sends the preset list once),
  `AimAssistPresetRegistry::unregisterPreset()`, `unregisterCategory()`, `isPresetRegistered()` and
  `isCategoryRegistered()`, and `HudPresetRegistry::unregister()`.
- The session tracks the aim assist: `CameraSession::getCurrentAimAssist()`, and `reapply()` / `reset()` include the
  aim assist and HUD state. `AimAssistBuilder` and `HudPreset::send()` now go through the session (`HudPreset::send()`
  delegates to `CameraSession::hud()`).
- Camera builders: `CameraSetBuilder::removeIgnoreStartingValues(bool $remove = true)`, which the README already
  documented but did not exist, `CameraFadeBuilder::colorRgb(int $r, int $g, int $b)` (rejects channels outside
  0-255, unlike `new Color()` which wraps them around), and the aliases `CameraFovBuilder::value()` (for `set()`) and
  `CameraSetBuilder::asDefault()` (for `setDefault()`).
- `AimAssistBuilder::MIN_VIEW_ANGLE` / `MAX_VIEW_ANGLE` and `HudPreset::getAllElements()`.
- Camera markers: `CameraMarker::isAlive()` and `CameraMarkerRegistry` (`getAll()`, `count()`, `closeAll()`). Markers
  keep the chunk they stand in loaded, and `Main::onDisable()` closes all of them.
- Development: PHPStan level 9 with `phpstan-strict-rules` and `phpstan-phpunit` (`composer analyse`), run by CI before
  the tests. More PHPUnit tests cover timeline scheduling and signals, the session lifecycle, presets, builders and
  markers.

### 🐛 Fixes
- Join order. The join handler overwrote an existing session, so timelines started by other plugins on join became
  unreachable for `stop()` / `emitSignal()`: `CameraSessionManager::createSession()` now returns the existing session.
  CameraAPI also creates the session and syncs the camera and aim assist presets at `PlayerJoinEvent` priority
  `LOWEST`, so camera commands that other plugins send from a normal join handler no longer arrive before the presets
  they use.
- `Camera::of()` created and stored sessions for players who already disconnected. It now returns a detached session
  that sends nothing and is not stored.
- `CameraSessionManager::close()` kept sessions after resetting them, and finished timeline task handles stayed in
  the session.
- `reset()` sent a detach packet and HUD packets even when the camera was never attached and the HUD never changed.
- Aim assist and HUD: `AimAssistBuilder` and `HudPreset::send()` bypassed the session, so their state was lost on
  `reapply()` and `reset()`, and the aim assist stayed active after the plugin was disabled.
- The built-in aim assist presets are sent once after setup instead of after every registration, and the actor priority
  entries use list indexes.
- Timeline scheduling. Steps on the same tick now always run in the order they were added (one scheduled task per tick
  instead of one per step), and a looping timeline restarts after its last tick's steps instead of cancelling them.
  Seconds are rounded to ticks instead of truncated (`wait(0.7)->wait(0.1)` is 16 ticks, not 15), also for the loop
  length.
- An exception inside a timeline step no longer crashes the server tick. It is logged, `CameraTimelineStopEvent` is
  called with `REASON_ERROR`, and only that player's timeline stops. Only `\Exception` is handled, an `\Error` still
  surfaces as a bug.
- `CameraSession` accepts timeline task handles and step closures that return any value.
- Camera markers. A `TypeError` when something other than a player (zombie, arrow, ...) hit a marker: the attack
  callback is now only called for players. Markers sank about 1.62 blocks into the ground after being moved or rotated
  (`getOffsetPosition()` now adds the player eye offset like `Human`), and the marker's `AddPlayerPacket` now carries
  the base abilities layer like `Human`. A chunk unload no longer closes markers silently, and markers are closed when
  the plugin is disabled.
- Relative camera positions (`positionOffset()`, `positionLocal()`, `facingOffset()`, `facingLocal()`) are calculated
  from the player's pose when the instruction is built, so they work in delayed timeline steps. `rotationTo()` is
  calculated at the same time, so it no longer has to be called after `position()`.
- A missing bundled resource fails with a clear `RuntimeException` instead of a type error, and the "unknown camera
  preset" error lists the registered presets and points to `CameraPresetRegistry::register()`. The missing marker skin
  error hints at `depend: [CameraAPI]`.
- Preset names are normalized to lowercase when registered, and the preset sent to the client carries the same name
  as the registry key (the registry key was lowercase while the packet kept the original case).
- `CameraPresetRegistry::unregister()` remaps the preset ID of the `set` instruction that online sessions remember (or
  forgets it when its preset was removed), so `reapply()` no longer sends a different preset.
- Timeline: when a step stops the session or plays another timeline, the remaining steps of the same tick and the loop
  restart no longer run. `CameraTimelineStopEvent` is now called after the scheduled steps were cancelled, so calling
  `stop()` / `reset()` from a listener does not recurse. `REASON_STOPPED` also applies to `reset()`, a player
  quitting and the plugin being disabled.
- A camera preset whose parent, or an aim assist preset whose category, is not registered yet is registered with a
  warning in the log instead of being rejected (the client cannot resolve it until the parent / category exists).
- PHPStan level 9 errors in the session, aim assist, HUD, builder, parser and main classes.
- Stricter validation. These calls used to be accepted silently (or failed late) and now throw, so check them when
  you update:
  - Timeline JSON: a missing required field (`signal` of `waitUntil`, `scheme` of `controlScheme`, `entityId` of
    `attachToEntity`, `fogId` of a fog `push` entry) or a field of the wrong type (a `position` that is not a list, an
    `ease` that is not an object, ...) throws `InvalidArgumentException` instead of being skipped. Negative or
    non-finite `wait` / `fade` / `ease` / `shake` values and `fade.color` channels outside 0-255 are rejected. The top
    level must be a JSON object, and `JSON_THROW_ON_ERROR` is used. Messages name the step, e.g.
    `steps[3] (set): 'preset' is required`. `shakeType` accepts `"positional"` / `"rotational"` or `0` / `1`.
  - `hud` steps with an unregistered preset no longer fail in the parser. Registration is checked for all `set`, `hud`
    and `aimAssist` steps in `CameraTimeline::play()` instead, which throws `InvalidArgumentException` listing the
    missing presets and `LogicException` when CameraAPI is not loaded or is disabled.
  - `CameraTimeline::wait()` rejects negative, NaN and infinite values.
  - Aim assist view angles that are 0 or less, NaN or infinite throw `InvalidArgumentException`; other values outside
    the documented 10-90 degrees are clamped into that range (they were passed on unchanged before).
  - `CameraPresetRegistry::register()` throws when the preset has no name.
  - `CameraSetBuilder::build()` throws `LogicException` when a relative position helper is used for an offline player
    (it was ignored silently), and `rotationTo()` without any camera position throws `LogicException`. `send()` sends
    nothing for an offline player.
  - Builder values: fade times, fov / set / spline ease durations and spline key frame times must be finite and not
    negative, fov must be greater than 0 and less than 180, spline progress values must be between 0 and 1.
  - Using a removed or closed `CameraMarker` (`setPosition()`, `lookAt()`, `applyToSession()`, ...) throws
    `LogicException` instead of doing nothing.

### 📝 Documentation
- README: table of contents and a consistent heading hierarchy; a Quick Start that moves the camera; a guide for plugins
  that use CameraAPI (`depend` / `softdepend`, the bundled resourcepack-register, Composer for development, join
  handler order); a troubleshooting checklist; a `stop()` / `clear()` / `reset()` comparison; the timeline events,
  error behavior and JSON validation; the new registry, builder and marker API; the `enable-creator-cameras-experiment`
  option.
- README: removed the non-existent `VanillaAimAssistPresetIds` and `AimAssistPresetRegistry::sendPresetToPlayer()`,
  fixed the contradiction about the client's aim assist toggle packet (it is listened to and calls
  `CameraAimAssistToggleEvent`), added missing imports and the `CameraMarker` callback argument, and targets
  axolotl-pm/PocketMine-MP 5.51+ / PHP 8.4+.
- The `CameraSplineBuilder` / `CameraSession::spline()` deprecation note now says the same everywhere: client
  disconnects were reported on Bedrock 1.26.0, and it was not verified with a real client on 1.26.60.
- PHPDoc (`@param` / `@return` / `@throws`) for the timeline, the camera builders, `CameraPresetBuilder` and the marker
  classes, and the build / `send()` methods of the builders. `CameraSession::__construct()`, `setFogStack()`,
  `setClientAimAssistAllowed()`, `setCurrentHud()`, `setWaitingSignal()`, `addTimelineTask()`,
  `cancelTimelineTasks()`, `CameraTimeline::playFromQueue()` and `CameraSessionManager::createSession()` /
  `removeSession()` are marked `@internal`.
- Registering a duplicate aim assist preset, aim assist category or HUD preset overwrites the previous one; this is
  documented now (camera presets throw).

## 2.0.1 (2026-12-02)

### 🔧 Changes
- The `experimental_creator_cameras` experiment is enabled with
  [resourcepack-register](https://github.com/presentkim-pm/resourcepack-register) 2.2's `ExperimentFlags` instead of
  writing into the private array of `Experiments` through a bound closure. The flag is added next to the experiments
  other plugins enabled, and stops being sent when the plugin is disabled.

## 2.0.0 (2026-11-27)

The Poggit plugin version for the original [pmmp/PocketMine-MP](https://github.com/pmmp/PocketMine-MP) 5.x is kept on the
[`legacy/pmmp-5.44`](https://github.com/presentkim-pm/CameraAPI/tree/legacy/pmmp-5.44) branch.

### ⚠️ Breaking changes
- Targets [axolotl-pm/PocketMine-MP](https://github.com/axolotl-pm/PocketMine-MP) `5.51` (BedrockProtocol 64,
  Bedrock `1.26.60`) and **PHP 8.4+**.
- Distributed as a phar from GitHub Releases instead of Poggit.
- Camera ease types are now the `CameraSetInstructionEaseType` enum instead of ints, because the protocol changed it
  to a string-backed enum:
  - `CameraSetBuilder::ease()`, `CameraFovBuilder::ease()`, `CameraSplineBuilder::ease()`,
    `CameraSplineBuilder::addRotation()`, `CameraSplineBuilder::addProgress()` and
    `CameraMarker::applyToSession()` take a `CameraSetInstructionEaseType` instead of an `int`.
  - In timeline JSON, `ease.type` is the vanilla ease name, or the ordinal of the enum case (`0` = `linear`, ...).
    An unknown name or ordinal now throws `InvalidArgumentException` when the timeline is parsed.
- `CameraPresetBuilder::createDirect()` has two new trailing parameters, `applyInheritedStartingRotation` and
  `startingRotation`, matching the Bedrock 1.26.60 `CameraPreset`.

### ✨ Features
- `CameraPresetBuilder::setApplyInheritedStartingRotation()` and `setStartingRotation()` for the new camera preset fields.
- PHPUnit tests that build every packet through the plugin's builders and registries and encode / decode them with the
  real BedrockProtocol serializer.

### 🔄 Changes
- The camera marker's fake player is spawned with the BedrockProtocol 64 `PlayerListPacket` / `AddPlayerPacket` API.
- `composer.json` added (Composer is only used for development and testing); `plugin.yml` has
  `src-namespace-prefix`.

### 🐛 Fixes
- The `ease` of `set` and `fov` timeline steps was silently ignored: the parsed ease was never passed into the step.
