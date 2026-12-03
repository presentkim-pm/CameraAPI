<!-- PROJECT BADGES -->
<div align="center">

![Version][version-badge]
[![Stars][stars-badge]][stars-url]
[![License][license-badge]][license-url]

</div>


<!-- PROJECT LOGO -->
<br />
<div align="center">
  <img src="https://raw.githubusercontent.com/presentkim-pm/CameraAPI/main/assets/icon.png" alt="Logo" width="80" height="80">
  <h3>CameraAPI</h3>
  <p align="center">
    A high-level camera control API for Minecraft Bedrock (axolotl-pm/PocketMine-MP 5.51+, PHP 8.4+).

[Contact to me][author-discord] · [Report a bug][issues-url] · [Request a feature][issues-url] · [Changelog][changelog-url]

  </p>
</div>


<!-- TABLE OF CONTENTS -->
## Table of contents

- [Overview](#overview)
- [Requirements](#requirements)
- [Installation](#installation)
  - [On your server](#on-your-server)
  - [In your plugin](#in-your-plugin)
  - [Configuration](#configuration)
- [Quick start](#quick-start)
- [Core concepts](#core-concepts)
- [Troubleshooting](#troubleshooting)
- [Documentation](#documentation)
- [Stability and `@internal`](#stability-and-internal)
- [Upgrading from 2.x](#upgrading-from-2x)
- [License](#license)

---

## Overview

Bedrock's Creator Cameras are powerful but hard to use directly: the packets are complex, and presets and timelines
are verbose to manage. CameraAPI is a **plugin** that wraps them in a small PHP API:

- **Commands** are immutable value objects (`CameraSet`, `CameraFade`, `CameraFov`, `CameraShake`, `CameraHud`, ...). You
  create one once and apply it to any number of players.
- **Sessions** (`Camera::of($player)`) apply commands to a player and remember what the client currently shows.
- **Timelines** play commands over time (cutscenes), also from JSON files, and can be joined with `include()` and
  `then()`.
- **Registries** hold camera presets, aim assist presets and HUD presets, and keep them in sync with the clients.
- **Markers** are in-world helper entities for placing camera positions.

CameraAPI exposes its own types only. No BedrockProtocol class appears in the public API.

---

## Requirements

- [axolotl-pm/PocketMine-MP](https://github.com/axolotl-pm/PocketMine-MP) `5.51` or higher (`plugin.yml`
  `api: [5.51.0]`), which uses BedrockProtocol 64 (Bedrock `1.26.60`).
- PHP `8.4` or higher.
- The version for the original [pmmp/PocketMine-MP](https://github.com/pmmp/PocketMine-MP) `5.42`+ (Bedrock 1.26.10,
  PHP 8.3) is kept on the [`legacy/pmmp-5.44`](https://github.com/presentkim-pm/CameraAPI/tree/legacy/pmmp-5.44)
  branch.

---

## Installation

### On your server

1. Download `CameraAPI.phar` from [GitHub Releases][releases-url] and put it into the server's `plugins` directory.
2. Start the server. CameraAPI loads like any other plugin and needs nothing else: its only dependency
   ([resourcepack-register](https://github.com/presentkim-pm/resourcepack-register)) is already inside the phar.

At runtime CameraAPI creates the session of each player that joins (event priority `LOWEST`, before other plugins), sends
the camera and aim assist presets to the client, enables the `experimental_creator_cameras` experiment, and resets
every session when the plugin is disabled.

### In your plugin

CameraAPI is a plugin, not a library: the phar on the server provides the classes, your plugin calls them.

- **`plugin.yml`**: use `depend: [ CameraAPI ]` when your plugin cannot work without it. The server then enables
  CameraAPI first and refuses to start your plugin when it is missing. Use `softdepend: [ CameraAPI ]` when the camera
  features are optional, and touch CameraAPI classes only after checking the plugin:

  ```php
  $cameraApi = $this->getServer()->getPluginManager()->getPlugin("CameraAPI");
  if($cameraApi !== null && $cameraApi->isEnabled()){
      // safe to use kim\present\cameraapi\...
  }
  ```

- **IDE and static analysis** (optional): add the package as a *development* dependency so your IDE can resolve
  `kim\present\cameraapi\...`. Do not bundle it into your own phar.

  ```bash
  composer require --dev axolotl-pm/pocketmine-mp:^5.51 presentkim/cameraapi
  ```

  Name `axolotl-pm/pocketmine-mp` in the same command. It replaces `pocketmine/pocketmine-mp`, and CameraAPI's
  dependency `presentkim/resourcepack-register` allows any `pocketmine/pocketmine-mp` `^5.0`, so without it Composer
  may install the original PocketMine-MP, which does not have the 5.51 API. If your project requires
  `pocketmine/pocketmine-mp` already, replace that requirement with `axolotl-pm/pocketmine-mp`. If Composer cannot find
  the package, add the repository first with
  `composer config repositories.cameraapi vcs https://github.com/presentkim-pm/CameraAPI`. The package needs PHP 8.4.
- **Register presets in `onEnable()`.** Presets registered later are sent to the players that are online at that
  time, but a command or timeline that uses a preset before it is registered fails.
- **Join handlers.** By the time your own (`NORMAL`) `PlayerJoinEvent` handler runs, the session exists and the
  presets are sent, so `Camera::of($event->getPlayer())->apply(...)` works there.

### Configuration

`plugin_data/CameraAPI/config.yml` (created on the first start):

```yaml
# Whether CameraAPI enables the "Creator Cameras" experiment for players who join.
enable-creator-cameras-experiment: true

# Whether the camera state is sent again one tick after a respawn or a change of world.
reapply-on-respawn: false
```

The client needs the `experimental_creator_cameras` experiment for presets such as `fixed_boom` / `follow_orbit` and
for attaching to entities. Leave it on unless another plugin already enables it. The file is read when the plugin
loads and the flag is sent while a player logs in, so restart the server and rejoin after changing it.
`reapply-on-respawn` (off by default) calls `CameraSession::reapply()` one tick after `PlayerRespawnEvent` and after a
teleport into another world, because the client can lose the camera state there. Whether a client really loses it was
not verified on Bedrock `1.26.60`, which is why the option is off by default: turn it on if your players report a
camera that is gone after a respawn.

---

## Quick start

A complete minimal plugin (every complete example in this README and in `docs/` is a plugin class of its own, so
copy only the one you need): `/topview` puts your camera 10 blocks above you, looking down at yourself, and
`/topview off` gives the camera back. You need the CameraAPI phar and a Bedrock `1.26.60` client.

`TopView/plugin.yml`:

```yaml
name: TopView
main: topview\Main
version: 1.0.0
api: [ 5.51.0 ]
depend: [ CameraAPI ]
commands:
  topview:
    description: Look down at yourself from 10 blocks above ("/topview off" restores the camera)
    usage: /topview [off]
```

`TopView/src/topview/Main.php`:

```php
<?php

declare(strict_types=1);

namespace topview;

use kim\present\cameraapi\Camera;
use kim\present\cameraapi\camera\preset\CameraPresetRegistry;
use kim\present\cameraapi\command\CameraSet;
use kim\present\cameraapi\type\EaseType;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\math\Vector3;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;

final class Main extends PluginBase{

    public function onCommand(CommandSender $sender, Command $command, string $label, array $args) : bool{
        if(!$sender instanceof Player){
            $sender->sendMessage("Run this command in game.");
            return true;
        }

        $session = Camera::of($sender);
        if(($args[0] ?? "") === "off"){
            $session->clear(); // give the camera back
            return true;
        }

        $session->apply(
            CameraSet::preset(CameraPresetRegistry::PRESET_FREE)
                ->positionOffset(new Vector3(0, 10, 0)) // 10 blocks above the player
                ->rotationTo($sender->getEyePos())      // look at the player
                ->ease(EaseType::IN_OUT_SINE, 1.0)      // glide there in one second
        );
        return true;
    }
}
```

**Run it.**

1. Put `CameraAPI.phar` into `plugins/`.
2. Install `TopView`: either build a phar (for example with the DevTools plugin's `/makeplugin TopView`) or copy the
   `TopView` folder into `plugins/` while DevTools' folder plugin loader is installed.
3. Start the server, join with a Bedrock client and run `/topview`.

**What you should see.** The camera glides up for a second and then looks straight down at your character from 10
blocks above. Moving the character keeps the camera where it is (it is positioned once). `/topview off` returns the
camera to your eyes. This is what the commands ask the client to do; it was not checked on a real client for this
release (the same holds for every behavior of the client in these docs unless it says it was verified). If nothing
happens, see [Troubleshooting](#troubleshooting).

**Cleaning up.** A camera set stays on the client until it is cleared: `$session->clear()` removes the camera preset
and the target (FOV, attachment, fog and HUD stay), `$session->reset()` also restores FOV, attachment, HUD, fog, aim
assist and the control scheme, and stops a camera shake that is still running (a fade cannot be stopped). CameraAPI
calls `reset()` for every session when it is disabled and drops the session when the player quits.

A screen fade needs no camera position and ends by itself. It fades to black (pure black, 0, 0, 0) and each phase
lasts 0.5 seconds unless you pass a time; the vanilla `/camera fade` command is said to use 1, 0.5 and 1 seconds (not
verified). Fragment, needs `use kim\present\cameraapi\command\CameraFade;`:

```php
Camera::of($player)->apply(
    CameraFade::create()
        ->in(1.0)    // fade to black for 1 s
        ->stay(1.0)  // stay black for 1 s
        ->out(1.0)   // fade back for 1 s
);
```

Next, a small cutscene as a timeline. This is a fragment for a method of your plugin (it also needs
`use kim\present\cameraapi\command\CameraClear;`); complete classes are in [docs/timelines.md](docs/timelines.md):

```php
$top = CameraSet::preset(CameraPresetRegistry::PRESET_FREE)
    ->positionOffset(new Vector3(0, 10, 0))
    ->rotation(90.0, 0.0);

Camera::timeline()
    ->step(CameraFade::create()->in(0.5)->stay(0.5)->out(0.5))
    ->wait(0.5)
    ->step($top)
    ->wait(4.0)
    ->step(CameraClear::create())
    ->play($player);
```

---

## Core concepts

| Concept | What it is | Read more |
|---|---|---|
| **Command** | An immutable value object in `kim\present\cameraapi\command`. Value errors (negative times, a FOV outside 0-180, ...) throw `\InvalidArgumentException` when you create the command. | [docs/commands.md](docs/commands.md) |
| **Session** | `Camera::of($player)`: applies commands with `apply()`, remembers the client state (`getCameraPreset()`, `getFov()`, ...) and has `clear()`, `reset()`, `reapply()`. One session per player, shared by all plugins. | [docs/sessions.md](docs/sessions.md) |
| **Timeline** | `Camera::timeline()`: steps, waits, signals and your own code. `play()` returns a `TimelineRun`. Join timelines with `include()` and `then()`. | [docs/timelines.md](docs/timelines.md) |
| **Registry** | `CameraPresetRegistry`, `AimAssistPresetRegistry`, `AimAssistCategoryRegistry`, `HudPresetRegistry`: the same methods (`register`, `registerAll`, `replace`, `unregister`, `get`, `has`, `getAll`) and rules everywhere. | [docs/presets.md](docs/presets.md) |
| **Marker** | `Camera::spawnMarker()`: an in-world fake player that marks a camera pose and turns into a command with `toCommand()`. | [docs/markers.md](docs/markers.md) |

The factories that undo a state are all called `clear()` and remove what the commands of their own kind did:
`CameraTarget::clear()`, `CameraAttach::clear()`, `CameraFov::clear()`, `CameraHud::clear()`, `CameraFog::clear()`,
`CameraAimAssist::clear()` and `CameraClear::create()` (camera preset and target only). Two commands keep their own
verb: `CameraShake::stop()` goes with `start()`, and `CameraFog::remove($id)` takes one layer instead of all of them.

Name your presets `namespace:name` (for example `myplugin:chase`) so they cannot collide with the presets of other
plugins; the registries accept any non-empty name, and lowercase it.

Two rules explain most errors. **Value errors** are found when a command is created. **Registry errors** (a preset
name that is not registered) are found when the command is applied, and for timelines when `play()` is called, before
anything is shown.

---

## Troubleshooting

### Nothing happens on the client

Work through this list in order:

1. **Is the player online?** Commands send nothing to a disconnected player. `Camera::of()` for such a player without
   a session returns a detached session that is not stored; `Camera::get()` returns `null`.
2. **Is CameraAPI enabled?** Check `/plugins`. `CameraTimeline::play()` throws a `\LogicException` when it is not.
3. **Is the experiment flag on?** `enable-creator-cameras-experiment` must be `true`, or another plugin enables
   `experimental_creator_cameras`. It is applied while a player logs in: restart and rejoin after changing it.
4. **Is the preset registered?** An unknown name throws `\InvalidArgumentException`, see the table below.
5. **Did a step fail in a timeline?** The server log has `Camera timeline "name" for <player> was stopped because a
   step failed` (`"name"` is left out for a timeline without `setName()`); only that run stops.
6. **Did another plugin take over?** All plugins share one session per player: another plugin's `clear()`, `reset()` or
   timeline can undo yours. Listen to `CameraTimelinePlayEvent` / `CameraTimelineStopEvent` to find out who.

### `Class "kim\present\cameraapi\Camera" not found`

PHP cannot find CameraAPI's classes. Check, in order:

- `CameraAPI.phar` is in the server's `plugins` directory and `/plugins` lists it as enabled.
- Your `plugin.yml` has `depend: [ CameraAPI ]` (or `softdepend` with the `isEnabled()` check above). Without it your
  plugin may enable first, or run on a server that does not have CameraAPI.
- You did not bundle CameraAPI into your own phar. The development dependency from Composer is only for your IDE;
  the classes come from the installed plugin.
- Only your IDE reports unknown classes while the server works: add the development dependency (see
  [In your plugin](#in-your-plugin)), run `composer install` and reload the IDE index.

### Common errors

| Message | Cause and fix |
|---|---|
| `Unknown camera preset 'x' (registered: ...)` | The preset is not registered (names are case-insensitive). Register it in `onEnable()`. |
| `Unknown HUD preset 'x' (registered: default, clear, ...)` | Register a `HudPreset` first, or use `HudPresetRegistry::PRESET_DEFAULT` / `PRESET_CLEAR`. |
| `Unknown aim assist preset 'x' (registered: ...)` | Register an aim assist preset (`AimAssistPresetBuilder`), or use `AimAssistPresetRegistry::PRESET_DEFAULT`. |
| `Invalid control scheme: "x"` | Only in JSON: use one of the `ControlScheme` names (any case). In code use the enum. |
| `The camera preset "x" is already registered` | `register()` never overwrites. Check `has()` first or use `replace()`. The same message exists for HUD presets and aim assist presets and categories. |
| `rotationTo() needs a camera position` | Add `position()`, `positionOffset()` or `positionLocal()` to the same `CameraSet`. |
| `Timeline uses unregistered presets, register them before playing: ...` | Thrown by `play()`; nothing was played. Register the listed presets. |
| `The fog stack of a player holds at most 16 layers ...` | `\LogicException` when a 17th `CameraFog::push()` is applied. Remove a layer with `CameraFog::remove()` first. |
| `asDefault() cannot be combined with a position, rotation, ...` | `\LogicException`: a default `CameraSet` carries no pose. Use `asDefault()` alone, or drop it. |
| `The aim assist preset "x" is still used by the camera preset "y"` | `\LogicException` from `AimAssistPresetRegistry::unregister()`. Replace or unregister the camera preset first. |
| `steps[3] (set): ...` | A JSON step is invalid; the number counts from 0. |

---

## Documentation

- [docs/commands.md](docs/commands.md): every command, with examples
- [docs/sessions.md](docs/sessions.md): `Camera`, `CameraSession`, state getters, `clear()` / `reset()` / `reapply()`
- [docs/timelines.md](docs/timelines.md): steps, signals, `include()` / `then()`, JSON, `registerStepType()`
- [docs/presets.md](docs/presets.md): camera, aim assist and HUD presets and the shared registry rules
- [docs/markers.md](docs/markers.md): camera markers
- [docs/events.md](docs/events.md): timeline and aim assist events
- [docs/migration-3.0.md](docs/migration-3.0.md): moving from 2.x to 3.0
- [CHANGELOG.md](CHANGELOG.md)

---

## Stability and `@internal`

Classes, methods and constants that carry `@internal` in their PHPDoc are **not part of the public API and are not
covered by semantic versioning**: they can change or disappear in any release. This includes `CameraSessionManager`,
`ProtocolConverter`, `CameraCommand::applyTo()`, `TimelinePlan`, network IDs of presets and every method that is only
public so that CameraAPI's own classes can call it. Everything else follows semver; 3.0 is a breaking release, so
read the [migration guide](docs/migration-3.0.md) first.

---

## Upgrading from 2.x

3.0 replaces the builder methods of `CameraSession` with command objects and `CameraSession::apply()`, and changes
registries, timelines and events. The [migration guide](docs/migration-3.0.md) lists every old name with its
replacement.

---

## License

CameraAPI is licensed under the [LGPL-3.0-or-later][license-url].

[author-discord]: https://discordapp.com/users/345772340279508993
[version-badge]: https://img.shields.io/github/v/release/presentkim-pm/CameraAPI?display_name=tag&style=for-the-badge&label=VERSION
[stars-badge]: https://img.shields.io/github/stars/presentkim-pm/CameraAPI.svg?style=for-the-badge
[license-badge]: https://img.shields.io/github/license/presentkim-pm/CameraAPI.svg?style=for-the-badge
[stars-url]: https://github.com/presentkim-pm/CameraAPI/stargazers
[releases-url]: https://github.com/presentkim-pm/CameraAPI/releases
[issues-url]: https://github.com/presentkim-pm/CameraAPI/issues
[changelog-url]: https://github.com/presentkim-pm/CameraAPI/blob/main/CHANGELOG.md
[license-url]: https://github.com/presentkim-pm/CameraAPI/blob/main/LICENSE
