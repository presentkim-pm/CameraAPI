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


<!-- ABOUT THE PROJECT -->

<!-- TABLE OF CONTENTS -->
## Table of contents

- [Overview](#overview)
- [Installation & Requirements](#installation--requirements)
  - [Configuration](#configuration)
- [Quick Start](#quick-start)
- [Using CameraAPI from your plugin](#using-cameraapi-from-your-plugin)
- [API Documentation](#api-documentation)
  - [1. Entry Point: `Camera`](#1-entry-point-camera)
  - [2. `CameraSession`](#2-camerasession)
    - [2.1 Position / Rotation: `set() : CameraSetBuilder`](#21-position--rotation-set--camerasetbuilder)
    - [2.2 Screen Fade: `fade() : CameraFadeBuilder`](#22-screen-fade-fade--camerafadebuilder)
    - [2.3 Target Tracking: `target() : CameraTargetBuilder`](#23-target-tracking-target--cameratargetbuilder)
    - [2.4 FOV Control: `fov() : CameraFovBuilder`](#24-fov-control-fov--camerafovbuilder)
    - [2.5 Fog (atmosphere): `fog() : CameraFogBuilder`](#25-fog-atmosphere-fog--camerafogbuilder)
    - [2.6 Shake / Reset](#26-shake--reset)
    - [2.7 Control scheme: `controlScheme() : ControlSchemeBuilder`](#27-control-scheme-controlscheme--controlschemebuilder)
    - [2.8 Attach / Detach entity: `attachToEntity(Entity|int)` and `detachFromEntity()`](#28-attach--detach-entity-attachtoentityentityint-and-detachfromentity)
    - [2.9 State tracking: `reapply()`](#29-state-tracking-reapply)
    - [2.10 `stop()` vs `clear()` vs `reset()`](#210-stop-vs-clear-vs-reset)
  - [3. `CameraTimeline` (Cutscenes / Sequences)](#3-cameratimeline-cutscenes--sequences)
    - [3.1 Signal-based waiting (no per-tick polling)](#31-signal-based-waiting-no-per-tick-polling)
    - [3.2 Data-driven timelines (JSON)](#32-data-driven-timelines-json)
    - [3.3 Events: `CameraTimelinePlayEvent` / `CameraTimelineStopEvent`](#33-events-cameratimelineplayevent--cameratimelinestopevent)
    - [3.4 Errors and failure behavior](#34-errors-and-failure-behavior)
  - [4. Presets: `CameraPresetRegistry` / `CameraPresetBuilder`](#4-presets-camerapresetregistry--camerapresetbuilder)
    - [4.1 Registering a preset](#41-registering-a-preset)
    - [4.2 Looking up / using presets](#42-looking-up--using-presets)
  - [5. Camera markers (in-world placement)](#5-camera-markers-in-world-placement)
  - [6. HUD presets (utility)](#6-hud-presets-utility)
  - [7. Aim‑assist presets (beta)](#7-aimassist-presets-beta)
    - [7.1 Basic usage (vanilla default)](#71-basic-usage-vanilla-default)
    - [7.2 Registering a custom aim‑assist preset](#72-registering-a-custom-aimassist-preset)
    - [7.3 Current limitations & planned improvements](#73-current-limitations--planned-improvements)
    - [7.4 Using aim‑assist from `CameraSession`](#74-using-aimassist-from-camerasession)
    - [7.5 Actor priorities and the client's aim‑assist toggle](#75-actor-priorities-and-the-clients-aimassist-toggle)
- [Implementation & Architecture Overview](#implementation--architecture-overview)
- [Examples](#examples)
  - [Example 1. Simple intro fade + camera move](#example-1-simple-intro-fade--camera-move)
  - [Example 2. Boss cutscene timeline (with fog)](#example-2-boss-cutscene-timeline-with-fog)
  - [Example 3. Top‑down minigame using presets](#example-3-topdown-minigame-using-presets)
- [Best Practices & Pitfalls](#best-practices--pitfalls)
- [Troubleshooting](#troubleshooting)
  - [`send()` does nothing](#send-does-nothing)
  - [Other common errors](#other-common-errors)

<!-- /TABLE OF CONTENTS -->

---

## Overview

- **What it does**
  - Wraps low-level packets like `CameraInstructionPacket` and `CameraPresetsPacket` behind a fluent PHP API.
  - Manages per-player `CameraSession` objects and exposes builder-style helpers for sending camera instructions.
- **Why it exists**
  - Bedrock Creator Cameras are powerful but difficult to use directly: packet structures are complex and
    preset/timeline management is verbose.
  - This plugin hides that complexity behind **simple method chaining** and a **timeline DSL**.
- **Key concepts**
  - `Camera::of(Player)` – main entry point to obtain a camera session for a player (`Camera::get(Player)` returns it
    without creating one).
  - `CameraSession` – per-player object that manages camera state and scheduled tasks.
  - Builders – `CameraSetBuilder`, `CameraFadeBuilder`, `CameraTargetBuilder`, `CameraFovBuilder`,
    `CameraFogBuilder`, `CameraSplineBuilder` (deprecated, see the warning in §3).
  - `CameraTimeline` – utility to queue and play camera instructions over time (cutscenes).
  - `CameraPresetRegistry` / `CameraPresetBuilder` – registration and synchronization of camera presets with the client.
  - `AimAssistPresetRegistry` – registration and synchronization of aim‑assist categories and presets with the client.
  - `HudPresetRegistry` / `HudPreset` – named HUD layouts that show or hide client HUD elements.
  - `CameraMarker` – in-world helper entity (fake player) to place and preview camera viewpoints; supports interact and attack callbacks.

---

## Installation & Requirements

- **Server**
  - [axolotl-pm/PocketMine-MP](https://github.com/axolotl-pm/PocketMine-MP) `5.51` or higher (`plugin.yml` `api: [5.51.0]`),
    which uses BedrockProtocol 64 (Bedrock `1.26.60`).
  - PHP `8.4` or higher.
- **Installation**
  - Download `CameraAPI.phar` from [GitHub Releases][releases-url] and place it into your server's `plugins` directory.
  - Restart the server; the plugin will load automatically according to `plugin.yml`.
- **Old versions**
  - The version for the original [pmmp/PocketMine-MP](https://github.com/pmmp/PocketMine-MP) `5.42`+ (Bedrock 1.26.10,
    PHP 8.3) is kept on the [`legacy/pmmp-5.44`](https://github.com/presentkim-pm/CameraAPI/tree/legacy/pmmp-5.44) branch.
- **Development of CameraAPI itself**
  - `composer install`, then `composer test` runs the PHPUnit tests, which encode every packet the plugin builds with
    the real BedrockProtocol serializer, and `composer analyse` runs PHPStan (level 9 with the strict rules). CI runs
    both.
  - To write a plugin that uses CameraAPI, see [Using CameraAPI from your plugin](#using-cameraapi-from-your-plugin).
- **How it works at runtime**
  - The `Main` plugin class is loaded and:
    - On `PlayerJoinEvent` (priority `LOWEST`, so before other plugins' join handlers), it creates the player's session
      (an existing session is kept), then sends the aim‑assist presets and the camera presets to the client.
    - On `PlayerQuitEvent`, it stops and removes the session.
  - When `StartGamePacket` or `ResourcePackStackPacket` is sent, the plugin automatically enables the
    `experimental_creator_cameras` experiment flag (see [Configuration](#configuration)).
  - When the plugin is disabled, every session is reset (camera, FOV, aim assist, fog, HUD and control scheme return to their defaults) and
    all camera markers are closed.

### Configuration

`plugin_data/CameraAPI/config.yml` (created on the first start):

```yaml
# Whether CameraAPI enables the "Creator Cameras" experiment for players who join.
enable-creator-cameras-experiment: true
```

- `enable-creator-cameras-experiment` (bool, default `true`): the client needs the `experimental_creator_cameras`
  experiment for camera presets such as `fixed_boom` / `follow_orbit` and for attaching to entities. Aim assist, spline
  and attach-to-entity stopped being experimental in Bedrock 1.26.10, but the other features have not been confirmed to
  work without the experiment, so leave it on unless another plugin already enables it or you know your clients do not
  need it.
- The file is read when the server loads the plugin, and the flag is sent while a player logs in. After changing it,
  restart the server and have players rejoin.

---

## Quick Start

A complete minimal plugin: `/topview` moves your camera 10 blocks above you, looking down at yourself, and
`/topview off` gives the camera back.

`plugin.yml`:

```yaml
name: TopView
main: topview\Main
version: 1.0.0
api: [ 5.51.0 ]
depend: [ CameraAPI ]
commands:
  topview:
    description: Look down at yourself from 10 blocks above ("/topview off" to restore the camera)
    usage: /topview [off]
```

`src/topview/Main.php`:

```php
<?php

declare(strict_types=1);

namespace topview;

use kim\present\cameraapi\Camera;
use kim\present\cameraapi\camera\preset\CameraPresetRegistry;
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
            $session->clear(); // give the camera back to the player
            return true;
        }

        $session->set()
            ->preset(CameraPresetRegistry::PRESET_FREE)
            ->positionOffset(new Vector3(0, 10, 0))  // 10 blocks above the player
            ->rotationTo($sender->getEyePos())       // look at the player
            ->send();
        return true;
    }
}
```

`Camera::of($player)` returns the player's `CameraSession`, `set()` builds a camera instruction (the preset is
required, `send()` throws if it is not registered) and `clear()` removes every camera instruction again. Apart from
`set()`, the session has builders for fades, FOV, targets, fog and more (see [CameraSession](#2-camerasession)).

A screen fade needs no camera position at all:

```php
Camera::of($player)->fade()
    ->in(1.0)    // fade to black for 1s
    ->stay(1.0)  // stay black for 1s
    ->out(1.0)   // fade back for 1s
    ->send();
```

---

## Using CameraAPI from your plugin

CameraAPI is a **plugin**, not a library: the `CameraAPI.phar` on your server provides the classes, and your plugin
calls them.

- **`plugin.yml`**
  - Use `depend: [ CameraAPI ]` when your plugin cannot work without it. The server then loads and enables CameraAPI
    before your plugin and refuses to start yours when it is missing.
  - Use `softdepend: [ CameraAPI ]` when the camera features are optional, and only touch CameraAPI's classes after
    checking that it is installed:

    ```php
    $cameraApi = $this->getServer()->getPluginManager()->getPlugin("CameraAPI");
    if($cameraApi !== null && $cameraApi->isEnabled()){
        // safe to use kim\present\cameraapi\...
    }
    ```
- **No extra installation.** The release `CameraAPI.phar` already contains its own dependency
  ([resourcepack-register](https://github.com/presentkim-pm/resourcepack-register)), shaded into CameraAPI's
  namespace, so nothing else has to be installed on the server.
- **Development setup.** To get autocompletion and static analysis in your IDE, add the package as a development
  dependency: `composer require --dev presentkim/cameraapi`. Do not bundle it into your own phar; at runtime the
  classes come from the installed CameraAPI plugin.
- **Join handlers.** CameraAPI handles `PlayerJoinEvent` at priority `LOWEST`. By the time your own (`NORMAL`)
  handler runs, the player's session exists and the camera and aim‑assist presets have already been sent, so you can
  use the camera there directly, for example `Camera::of($event->getPlayer())->fade()->...->send()`.
- **Registering presets.** Register your camera / aim‑assist / HUD presets in your plugin's `onEnable()`. Presets that
  are registered later are sent to the players that are online at that time, but a timeline or `set()` that uses a
  preset before it is registered fails (see [Troubleshooting](#troubleshooting)).
- **Disabled plugin.** `CameraTimeline::play()` throws a `\LogicException` when CameraAPI is not enabled.

---

## API Documentation

### 1. Entry Point: `Camera`

```php
Camera::of(Player $player) : CameraSession
```

- **Description**: Returns the `CameraSession` for the given player, creating it if necessary.
  - For a player who is no longer connected and has no session, nothing is created or stored: a **detached** session
    is returned. It is safe to call methods on it, but it sends no packets and is not kept.
- **Parameters**
  - `Player $player` – target player whose camera will be controlled.
- **Returns**
  - `CameraSession` – session object managing camera state and commands for the player.
- **Example**

```php
$session = Camera::of($player);
$session->clear(); // Remove the camera instructions, back to the normal view
```

```php
Camera::get(Player $player) : ?CameraSession
```

- **Description**: Returns the player's existing session **without creating one**, or `null` if the player has none
  (not joined yet, or already quit). Use it when you only want to act on a session that exists, e.g. in a quit or
  cleanup handler.

```php
Camera::get($player)?->stop();
```

- **Timeline helpers**

```php
Camera::timeline() : CameraTimeline
Camera::loadTimeline(string $json) : CameraTimeline
```

- `timeline()` creates an empty, code-driven timeline.
- `loadTimeline()` builds a timeline from a JSON description using `CameraTimelineParser` (see §3.2). It throws
  `\InvalidArgumentException` for invalid JSON.

- **Markers**: `Camera::spawnMarker(...)` spawns a camera marker entity (see §5).

---

### 2. `CameraSession`

The session keeps camera context per player and provides builders and utility methods.

- **Method summary**
  - `getPlayer() : ?Player`
  - `set() : CameraSetBuilder`
  - `fade() : CameraFadeBuilder`
  - `target() : CameraTargetBuilder`
  - `fov() : CameraFovBuilder`
  - `fog() : CameraFogBuilder` – manage client-side fog (atmosphere) layers (see §2.5).
  - `controlScheme() : ControlSchemeBuilder` – fluent control scheme sender (see §2.7).
  - `attachToEntity(Entity|int $entityOrRuntimeId) : self` – attach camera to an entity or runtime ID, e.g. POV spectator (see §2.8).
  - `detachFromEntity() : self` – detach camera from the current entity (see §2.8).
  - `hud(HudPreset|string $presetOrName) : self` – apply a HUD preset by instance or registry name (see §6).
  - `aimAssist() : AimAssistBuilder` – configure and send a camera aim‑assist packet (see §7.4).
  - `aimAssistActorPriority() : AimAssistActorPriorityBuilder` – override the aim‑assist priority of single actors (see §7.5).
  - `getCurrentAimAssist() : ?CameraAimAssistPacket` – the aim assist that is currently active (see §7.4).
  - `isClientAimAssistAllowed() : ?bool` – aim assist setting last reported by the client (null until it reports; see §7.5).
  - `reapply() : self` – send the remembered camera / FOV / target / attachment / aim assist / HUD / control scheme / fog state again (see §2.9).
  - `isTimelinePlaying() : bool` / `getWaitingSignal() : ?string` – query the running timeline (see §3).
  - `spline() : CameraSplineBuilder` (**deprecated**: disconnects reported on Bedrock 1.26.0, not verified on 1.26.60; do not use in production)
  - `shake(float $intensity = 0.5, float $duration = 1.0, int $type = CameraShakePacket::TYPE_POSITIONAL) : self`
  - `stopShake(int $type = CameraShakePacket::TYPE_POSITIONAL) : self` – the type is `TYPE_POSITIONAL` or
    `TYPE_ROTATIONAL`, intensity and duration are finite and 0 or more (`\InvalidArgumentException` otherwise).
  - `clear() : self` – remove the camera instructions (see §2.10).
  - `stop() : self` – stop the running timeline (see §2.10).
  - `reset() : self` – stop the timeline and return camera, FOV, attachment, aim assist, fog, HUD and control scheme to the defaults (see §2.10).
  - `sendPacket(ClientboundPacket $pk) : self`
  - `emitSignal(string $signalName) : self` – resume a timeline waiting for this signal (see §3.1).

The remaining public methods of `CameraSession` (its constructor, `setFogStack()`, `setClientAimAssistAllowed()`,
`setCurrentHud()`, `setWaitingSignal()`, `addTimelineTask()`, `cancelTimelineTasks()`) and of `CameraSessionManager`
(`createSession()`, `removeSession()`) are marked `@internal`: they are for CameraAPI itself and may change without
notice.

#### 2.1 Position / Rotation: `set() : CameraSetBuilder`

```php
use pocketmine\network\mcpe\protocol\types\camera\CameraSetInstructionEaseType;

$session->set()
    ->preset("minecraft:free")
    ->position($pos)
    ->rotation(30, 90)
    ->ease(CameraSetInstructionEaseType::LINEAR, 2.0)
    ->send();
```

- Or, if you prefer to orient the camera toward a specific point:

```php
use pocketmine\math\Vector3;

$target = new Vector3(0, 64, 0); // Look at this world-space position

$session->set()
    ->preset("minecraft:free")
    ->position($pos)
    ->rotationTo($target) // compute pitch/yaw so the camera looks at $target
    ->send();
```

- **Key methods**
  - `preset(string $preset) : self` – **required**; `send()` throws if it is missing or not registered.
    - e.g. `"minecraft:first_person"`, `"minecraft:third_person"`, `"minecraft:free"`, or your custom presets.
  - `ease(CameraSetInstructionEaseType $type, float $duration) : self`
    - Use the `CameraSetInstructionEaseType` enum cases (e.g. `CameraSetInstructionEaseType::LINEAR`).
  - `position(Vector3 $position) : self`
  - `positionOffset(Vector3 $offset) : self` – world-space offset from the player's current position (see below for when it is calculated).
  - `positionLocal(Vector3 $offset, bool $followPitch = false) : self` – local-space offset relative to the player's view (X: right/left, Y: up/down, Z: forward/backward).
  - `rotation(float $pitch, float $yaw) : self`
  - `rotationTo(Vector3 $target) : self` – compute and set rotation so the camera at the current position looks at the given world-space target.
  - `facing(Vector3 $position) : self`
  - `facingOffset(Vector3 $offset) : self` – world-space offset for the target the camera should look at.
  - `facingLocal(Vector3 $offset, bool $followPitch = false) : self` – local-space offset for the facing target, using the same convention as `positionLocal()`.
  - `viewOffset(Vector2 $offset) : self`
  - `entityOffset(Vector3 $offset) : self`
  - `setDefault(bool $value = true) : self` – `asDefault(bool $value = true)` is an alias.
  - `removeIgnoreStartingValues(bool $remove = true) : self` – sets the protocol's `removeIgnoreStartingValuesComponent` flag.
  - `build() : CameraSetInstruction` – builds the protocol instruction without sending it (e.g. to put it into your own packet).
  - `send() : CameraSession`

`ease()` throws `\InvalidArgumentException` for a negative, NaN or infinite duration.

**When relative positions are calculated**

`positionOffset()`, `positionLocal()`, `facingOffset()`, `facingLocal()` and `rotationTo()` are resolved when the
instruction is **built** (`build()` / `send()`), from the player's pose at that moment, not when the method is called.
This is what makes them work in delayed timeline steps.

- They need an online player: `send()` sends nothing for an offline player and returns the session, while calling
  `build()` directly throws `\LogicException` when a relative position is used (they used to be ignored silently).
- `rotationTo()` can be called before or after the position methods. Without any camera position (`position()`,
  `positionOffset()` or `positionLocal()`), `build()` throws a `\LogicException` that says how to fix it. A later
  `rotation()` call replaces `rotationTo()`.

**World vs local offsets**

- World-space helpers (`positionOffset`, `facingOffset`) simply add the given offset to the player's current world position.
- Local-space helpers (`positionLocal`, `facingLocal`) interpret the offset in the player's view space:
  - X: right (+) / left (-)
  - Y: up (+) / down (-)
  - Z: forward (+) / backward (-)
  - The offset is relative to the player's **feet** position. By default only the player's yaw is used (forward stays horizontal); pass `$followPitch = true` to tilt the forward/up axes by the player's pitch as well.

#### 2.2 Screen Fade: `fade() : CameraFadeBuilder`

```php
use pocketmine\block\utils\DyeColor;
use pocketmine\color\Color;

$session->fade()
    ->in(0.5)      // Fade in over 0.5 seconds
    ->stay(1.0)    // Stay fully opaque for 1 second
    ->out(0.5)     // Fade out over 0.5 seconds
    ->color(Color::fromRGB(255, 0, 0)) // Red curtain color
    ->send();

// The same with channel values that are checked, or with a dye color
$session->fade()->colorRgb(255, 0, 0)->send();
$session->fade()->color(DyeColor::WHITE())->send();
```

- **Methods**
  - `in(float $seconds) : self`
  - `stay(float $seconds) : self`
  - `out(float $seconds) : self` – the three times are finite and 0 or more, and are clamped to
    `CameraFadeBuilder::MAX_SECONDS` (10 seconds, the official maximum).
  - `color(Color|DyeColor $color) : self` – the default is black.
  - `colorRgb(int $r, int $g, int $b) : self` – like `color()` with 0-255 channels. Unlike `new Color()`, which wraps
    values outside of 0-255 around silently, it throws `\InvalidArgumentException`.
  - `build() : CameraFadeInstruction` – builds the instruction without sending it.
  - `send() : CameraSession`

The times must be finite and not negative, otherwise the setter throws `\InvalidArgumentException`.

#### 2.3 Target Tracking: `target() : CameraTargetBuilder`

```php
use pocketmine\math\Vector3;

$session->target()
    ->entity($targetEntity)
    ->offset(new Vector3(0, 1.6, 0)) // Look at the entity's head
    ->send();
```

- **Methods**
  - `offset(Vector3 $offset) : self`
  - `entity(?Entity $entity) : self` – set or clear the tracked entity (null to clear).
  - `entityId(?int $id) : self` – set or clear the tracked entity ID (null to clear).
  - `send() : CameraSession` – sends a target instruction, or a "remove target" instruction when no entity is set
    (e.g. `$session->target()->send()` removes the current target).

#### 2.4 FOV Control: `fov() : CameraFovBuilder`

```php
use pocketmine\network\mcpe\protocol\types\camera\CameraSetInstructionEaseType as EaseType;

$session->fov()
    ->set(90.0)
    ->ease(EaseType::IN_CUBIC, 1.0)
    ->send();
```

- **Methods**
  - `set(float $fov) : self` — default is 70. The value has to be greater than 0 and less than 180 degrees,
    otherwise it throws `\InvalidArgumentException`. `value(float $fov)` is an alias.
  - `ease(CameraSetInstructionEaseType $type, float $duration) : self` — the duration must be finite and not negative.
  - `clear(bool $clear = true) : self` — clear the FOV set by previous instructions (like `/camera fov_clear`).
  - `build() : CameraFovInstruction` – builds the instruction without sending it.
  - `send() : CameraSession`

#### 2.5 Fog (atmosphere): `fog() : CameraFogBuilder`

Controls client-side fog layers (e.g. vanilla biome fogs like Nether or Crimson Forest). Fog is managed as a stack similar to the vanilla `/fog` command: each layer has a `fogId` and a `userProvidedId`. You can push the same fog ID multiple times with different `userProvidedId`s; `remove($userProvidedId)` removes all layers that were pushed with that id; `send()` transmits the current stack as a single packet. The stack is kept per player on the `CameraSession`, so every `fog()` call starts from the stack that was last sent.

Vanilla fog IDs are available as constants in **`kim\present\cameraapi\utils\VanillaFogIds`** (e.g. `VanillaFogIds::FOG_HELL`, `VanillaFogIds::FOG_CRIMSON_FOREST`, `VanillaFogIds::FOG_THE_END`). See that class for the full list.

```php
use kim\present\cameraapi\utils\VanillaFogIds;

// Add fog (e.g. Nether-style atmosphere) with a userProvidedId
$session->fog()
    ->push(VanillaFogIds::FOG_HELL, "nether_phase")
    ->send();

// Remove a fog layer
$session->fog()
    ->remove("nether_phase")
    ->send();

// Multiple layers (stack order preserved)
$session->fog()
    ->push(VanillaFogIds::FOG_CRIMSON_FOREST, "layer1")
    ->push(VanillaFogIds::FOG_HELL, "layer2")
    ->send();
```

- **Methods**
  - `push(string $fogId, ?string $userProvidedId = null) : self` – push a fog layer; the same fog ID can be pushed multiple times with different user IDs. `userProvidedId` defaults to `fogId`.
  - `remove(string $userProvidedId) : self` – remove all layers that were pushed with the given `userProvidedId`.
  - `clear() : self` – remove every layer.
  - `send() : CameraSession` – send the current fog stack to the client.

#### 2.6 Shake / Reset

```php
// Apply camera shake
$session->shake(0.8, 2.0);

// Stop shaking
$session->stopShake();

// Remove the camera instructions (to also stop a timeline or reset aim assist, fog and HUD, see §2.10)
$session->clear();
```

#### 2.7 Control scheme: `controlScheme() : ControlSchemeBuilder`

Sends a control scheme packet to the player to change how movement/input is interpreted (e.g. camera-relative vs player-relative). Use the predefined packets from `ControlSchemePackets`. Some schemes require a specific camera preset (e.g. `follow_orbit` or `fixed_boom`) to take effect.

```php
use kim\present\cameraapi\Camera;

$session = Camera::of($player);

// Lock player-relative strafe (commonly used with free camera)
$session->controlScheme()->lockedPlayerRelativeStrafe();

// Camera-relative controls (requires follow_orbit or fixed_boom preset)
$session->set()->preset("minecraft:follow_orbit")->send();
$session->controlScheme()->cameraRelative();

// Name-based sending (case-insensitive)
$session->controlScheme()->byName("CAMERA_RELATIVE_STRAFE");
```

- **Available schemes** (from `ControlSchemePackets`)
  - `LOCKED_PLAYER_RELATIVE_STRAFE` – default / free camera style.
  - `CAMERA_RELATIVE` – movement relative to camera (requires `follow_orbit` or `fixed_boom`).
  - `CAMERA_RELATIVE_STRAFE` – same as above with strafe (requires `follow_orbit` or `fixed_boom`).
  - `PLAYER_RELATIVE` – player-relative (requires `fixed_boom`).
  - `PLAYER_RELATIVE_STRAFE` – player-relative with strafe (requires `fixed_boom`).

#### 2.8 Attach / Detach entity: `attachToEntity(Entity|int)` and `detachFromEntity()`

Attaches the player's camera to an entity so they see through that entity's eyes (POV spectator). Accepts either an
`Entity` (uses its runtime ID via `getId()`) or an `int` runtime ID directly. The entity must exist and be visible to
the client when the packet is sent. For the attachment to have a visible effect, the active camera preset must support
entity attachment, such as `"minecraft:follow_orbit"` or `"minecraft:fixed_boom"`.

```php
use kim\present\cameraapi\Camera;
use pocketmine\entity\Entity;

$session = Camera::of($player);

// Attach camera to another player or entity (see through their eyes)
$session->attachToEntity($targetEntity);

// Or pass the entity runtime ID directly
$session->attachToEntity($targetEntity->getId());

// Later: detach and return to normal view
$session->detachFromEntity();
```

- **attachToEntity(Entity|int $entityOrRuntimeId) : self** – sends a camera instruction to attach to the given entity (uses `getId()`) or runtime ID.
- **detachFromEntity() : self** – sends a camera instruction to detach from the current entity.

---

#### 2.9 State tracking: `reapply()`

The session remembers what it sent to the client: the active camera `set` instruction, FOV, target, the attached
entity, the active aim assist, the last HUD preset, the control scheme and the fog stack. They are cleared again by
`clear()`, a FOV clear, removing the target, detaching, or clearing the aim assist.

- Getters: `getCurrentSet()`, `getCurrentFov()`, `getCurrentTarget()`, `getAttachedEntityId()`,
  `getCurrentAimAssist()`, `getCurrentHud()`, `getCurrentControlScheme()`.
- The aim assist (`aimAssist()` builder) and the HUD (`hud()`, `HudPreset::send()`) always go through the session, so
  they are part of this state. A packet sent with `sendPacket()` is tracked as well; the plugin does not track packets
  that you send to the player directly.
- `reapply()` sends that state again, e.g. after the client may have lost it (respawn, dimension change). Eases are
  dropped so nothing animates twice. Nothing is reapplied automatically; call it from your own event handler.

```php
use kim\present\cameraapi\Camera;
use pocketmine\event\player\PlayerRespawnEvent;

public function onRespawn(PlayerRespawnEvent $event) : void{
    Camera::of($event->getPlayer())->reapply();
}
```

#### 2.10 `stop()` vs `clear()` vs `reset()`

| | `stop()` | `clear()` | `reset()` |
|---|---|---|---|
| Stops the running timeline (cancels its steps, forgets a pending `waitUntil()`) | yes | no | yes |
| Calls `CameraTimelineStopEvent` (`REASON_STOPPED`) when a timeline was running | yes | no | yes (through `stop()`) |
| Removes the camera `set` / FOV / target on the client | no | yes (sends the clear packet) | yes, if a `set`, FOV or target is active (a clear packet, plus a FOV clear if the FOV was changed) |
| Detaches from an attached entity | no | no | yes, if attached |
| Clears the aim assist | no | no | yes, if one is active |
| Removes all fog layers | no | no | yes, if there are any |
| Restores the default HUD | no | no | yes, if the HUD was changed |
| Restores the default control scheme (`LOCKED_PLAYER_RELATIVE_STRAFE`) | no | no | yes, if it was changed |
| Typical use | end a cutscene early, cleanup on quit | return the view to normal after a shot | give the player back everything the plugin changed |

- `reset()` only restores what was changed through this session: no clear packet is sent when no camera `set`, FOV or
  target is active, no detach packet when the camera was never attached, no HUD packets when the HUD was never changed
  and no control scheme packet when the scheme was never changed. A control scheme that was changed goes back to
  `LOCKED_PLAYER_RELATIVE_STRAFE`, the default of the client.
- CameraAPI calls `reset()` for every session when it is disabled (`CameraSessionManager::close()`), and `stop()` when
  a player quits. Both therefore call `CameraTimelineStopEvent` with `REASON_STOPPED` for a running timeline.
- Another plugin's `stop()` / `reset()` also ends *your* timeline, since all plugins share the player's one session.
  Use `CameraTimelinePlayEvent` / `CameraTimelineStopEvent` (see §3.3) to keep cutscenes from interrupting each other.

### 3. `CameraTimeline` (Cutscenes / Sequences)

`CameraTimeline` lets you queue multiple camera instructions in **time order** and play them as a cutscene.

```php
use kim\present\cameraapi\timeline\CameraTimeline;

$timeline = new CameraTimeline();

$timeline
    ->fade(fn($b) => $b->in(0.5)->stay(0.5)->out(0.5))
    ->wait(0.5)
    ->set(fn($b) => $b->preset("minecraft:free")->position($pos))
    ->wait(3.0)
    ->shake(0.6, 1.5)
    ->wait(1.0)
    ->clear();

$timeline->play($player);
```

- **Method overview**
  - `wait(float $seconds) : self` – throws `\InvalidArgumentException` for a negative, NaN or infinite value.
  - `waitUntil(string $signalName) : self` – when the timeline reaches this point, pause it until the given signal is emitted for that player's `CameraSession` (see below).
  - `add(\Closure(CameraSession): mixed $action) : self` – run your own code at this point of the timeline; the closure
    receives the player's session (the return value is ignored).
  - `set(\Closure(CameraSetBuilder): mixed $setup) : self`
  - `fade(\Closure(CameraFadeBuilder): mixed $setup) : self`
  - `target(\Closure(CameraTargetBuilder): mixed $setup) : self`
  - `fov(\Closure(CameraFovBuilder): mixed $setup) : self`
  - `fog(\Closure(CameraFogBuilder): mixed $setup) : self` – add a fog instruction (push/remove layers) at this point in the timeline.
  - `controlScheme(ClientboundControlSchemeSetPacket $packet) : self` – send a control scheme packet at this point (use `ControlSchemePackets::…()`).
  - `attachToEntity(Entity|int $entityOrRuntimeId) : self` – attach camera to the entity or runtime ID at this point in the timeline.
  - `detachFromEntity() : self` – detach camera from the entity at this point.
  - `spline(\Closure(CameraSplineBuilder): mixed $setup) : self`
  - `shake(float $intensity = 0.5, float $duration = 1.0, int $type = CameraShakePacket::TYPE_POSITIONAL) : self`
  - `stopShake(int $type = CameraShakePacket::TYPE_POSITIONAL) : self`
  - `clear() : self`
  - `setLoop(bool $loop = true) : self` – when enabled, the full sequence automatically restarts after it finishes, until the underlying `CameraSession` is stopped. A looping timeline needs at least one `wait()`.
  - `requireCameraPreset(string $name) : self`, `requireAimAssistPreset(string $identifier) : self`,
    `requireHudPreset(string $name) : self` – declare presets that `play()` must find registered (see §3.4).
  - `play(Player|CameraSession $player) : void` – start the timeline. A timeline that is already running on the same
    session is stopped first. Steps do not run for a player who is no longer connected. Can throw (see §3.4).

**Timing**

- Seconds are converted to ticks (20 per second) by **rounding**, not truncating: `wait(0.7)->wait(0.1)` is 16 ticks.
- Steps that fall on the same tick always run in the order they were added.
- A looping timeline restarts after the steps of its last tick have run.
- If a scheduled step (after a `wait()`) stops the session (`stop()`, `reset()`) or plays another timeline on it, the
  remaining steps of the same tick and the loop restart do not run.
- Steps at the very start (before the first `wait()`) can play another timeline to chain timelines: the rest of the
  timeline keeps running, so `->add(fn($s) => $intro->play($s))->wait(3.0)->add(fn($s) => $main->play($s))` works.
  Only `stop()` or a failing step ends it there.

To loop a timeline indefinitely until you clear/stop the camera session:

```php
$timeline
    ->set(/* ... */)
    ->wait(2.0)
    ->clear()
    ->setLoop()   // enable looping
    ->play($player);
```

**Note**: Splines only play on the `minecraft:free` camera preset, so `spline()` also sends that preset in the same
packet (skipped when the session's current camera already uses it, which keeps its position). `spline()` uses
`CameraSplineBuilder` under the hood, which is currently marked **deprecated**: client
disconnects were reported on Bedrock 1.26.0, and it has not been verified with a real client on 1.26.60.

#### 3.1 Signal-based waiting (no per-tick polling)

`waitUntil()` lets you pause a timeline until an external event (boss spawn, door open, etc.) explicitly resumes it.  
This avoids per-tick polling and integrates cleanly with PocketMine-MP's single-threaded scheduler.

**Concept**

- In the middle of a timeline, insert `->waitUntil("some_signal")`.
- The timeline pauses when it **reaches** that point, i.e. after the `wait()`s before it have elapsed.
- Later, another plugin or event handler calls `$session->emitSignal("some_signal")` for each player that should resume.
- A signal emitted **before** the timeline reaches the `waitUntil()` is remembered: the timeline resumes as soon as it
  gets there, and the steps and waits before the `waitUntil()` still play in order. Remembered signals are dropped when
  the timeline stops, is replaced or ends, and when a timeline starts (so emit the signal after `play()`).
- The steps after the `waitUntil()` are timed from the moment the timeline resumes.

**Example – boss spawn cutscene**

```php
use kim\present\cameraapi\Camera;
use pocketmine\math\Vector3;
use pocketmine\player\Player;

function playBossIntro(Player $player, Vector3 $doorPos, Vector3 $bossPos) : void{
    $timeline = Camera::timeline()
        ->set(fn($b) => $b->preset("minecraft:free")->position($doorPos))
        ->wait(2.0)
        ->waitUntil("boss_spawned") // pause here until the boss actually spawns
        ->set(fn($b) => $b->preset("minecraft:free")->position($bossPos))
        ->shake(0.8, 2.0)
        ->wait(2.0)
        ->clear();

    $timeline->play($player);
}
```

In your boss plugin or event listener:

```php
use kim\present\cameraapi\Camera;

// BossSpawnEvent is an example event of your own plugin
public function onBossSpawn(BossSpawnEvent $event) : void{
    foreach($event->getPlayersInArena() as $player){
        $session = Camera::of($player);
        $session->emitSignal("boss_spawned");
    }
}
```

**Notes**  
- `waitUntil()` executes the timeline in **chunks (segments between signals)** and does not start the next chunk until the specified signal is emitted (or was emitted earlier).  
- `getWaitingSignal()` is only set while the timeline is actually paused on the signal, not from `play()` on.  
- This allows you to implement complex cutscene state machines **without any per-tick polling**.

#### 3.2 Data-driven timelines (JSON)

You can also describe timelines in JSON (or arrays) and load them at runtime.  
This is useful if non-programmers (builders / designers) need to tweak cutscenes without touching PHP code.

**Supported JSON step types**

- `wait` – `{ "type": "wait", "seconds": 2.0 }` (`seconds` defaults to 0)
- `waitUntil` – `{ "type": "waitUntil", "signal": "boss_spawned" }`
- `shake` – `{ "type": "shake", "intensity": 0.8, "duration": 1.5, "shakeType": "positional" }`
  (`shakeType`: `"positional"` (default) or `"rotational"`, or `0` / `1`)
- `stopShake` – `{ "type": "stopShake", "shakeType": "positional" }`
- `clear` – `{ "type": "clear" }`
- `set` – camera position / preset (`preset` is required; loading fails without it):

  ```json
  {
    "type": "set",
    "preset": "minecraft:free",
    "position": [100, 60, 100],
    "rotation": [30, 90],
    "facing": [100, 60, 120],
    "ease": { "type": "in_out_sine", "duration": 1.0 }
  }
  ```

  `ease.type` accepts the vanilla `/camera` ease name (e.g. `"linear"`, `"in_out_sine"`, `"out_bounce"`; case is
  ignored; recommended) or the ordinal of a `CameraSetInstructionEaseType` case (e.g. `0` for `LINEAR`; the ordinals
  can change when the protocol does). The same applies to `fov`.

- `fade` – screen fade:

  ```json
  {
    "type": "fade",
    "in": 0.5,
    "stay": 1.0,
    "out": 0.5,
    "color": [255, 0, 0]
  }
  ```

- `fov` – field of view:

  ```json
  {
    "type": "fov",
    "set": 90.0,
    "ease": { "type": 0, "duration": 1.0 }
  }
  ```

  Use `"clear": true` to clear the FOV instead (like `/camera fov_clear`).

- `fog` – push and/or remove fog layers. `push`: array of `{ "fogId": "...", "userProvidedId": "..." }` (`userProvidedId` defaults to `fogId`). `remove`: array of `userProvidedId` strings. Order: remove then push. Layers persist between steps (the stack is stored per player).

  ```json
  {
    "type": "fog",
    "push": [
      { "fogId": "minecraft:fog_hell", "userProvidedId": "phase1" }
    ],
    "remove": ["phase0"]
  }
  ```

- `controlScheme` – send a control scheme packet. `scheme` must be one of (case-insensitive): `LOCKED_PLAYER_RELATIVE_STRAFE`, `CAMERA_RELATIVE`, `CAMERA_RELATIVE_STRAFE`, `PLAYER_RELATIVE`, `PLAYER_RELATIVE_STRAFE`. Unknown names fail when loading:

  ```json
  { "type": "controlScheme", "scheme": "LOCKED_PLAYER_RELATIVE_STRAFE" }
  ```

- `target` – set or clear camera target entity. Use `entityId` (runtime ID). Optional `offset` `[x, y, z]`:

  ```json
  { "type": "target", "entityId": 42, "offset": [0, 1.6, 0] }
  ```
  Omit `entityId` (or use null) to clear target.

- `attachToEntity` – attach camera to an entity by runtime ID (POV spectator). Use `entityId` or `runtimeId`:

  ```json
  { "type": "attachToEntity", "entityId": 42 }
  ```

- `detachFromEntity` – detach camera from the current entity:

  ```json
  { "type": "detachFromEntity" }
  ```

- `hud` – apply a HUD preset registered in `HudPresetRegistry` (e.g. `DEFAULT`, `CLEAR`); an unregistered name makes `play()` throw (not the parser, since the preset may be registered later):

  ```json
  { "type": "hud", "preset": "CLEAR" }
  ```

- `aimAssist` – activate an aim‑assist preset, or clear it when `preset` is omitted / `"clear": true`. Optional `viewAngle` `[horizontal, vertical]` (10–90), `distance` (1–16), `targetMode` (`"angle"` / `"distance"`) and `debug`. The preset has to be registered when `play()` is called:

  ```json
  { "type": "aimAssist", "preset": "cameraapi:aim_assist_entity_only", "distance": 12 }
  ```

`set` steps also accept `viewOffset` `[x, y]`, `entityOffset` `[x, y, z]` and `default` (bool). Steps with an unknown `type` are skipped, and a warning is written to the server log.

**Validation of the JSON**

- The top level has to be an object (`{ "loop": false, "steps": [ ... ] }`). Every step has to be an object.
- Case is ignored for enum-like values: ease names, `shakeType`, `targetMode` and control scheme names (`"Linear"`,
  `"ROTATIONAL"`, ...). Field names and `type` values are case-sensitive.
- Required fields are `signal` (`waitUntil`), `preset` (`set`, `hud`), `scheme` (`controlScheme`),
  `entityId` or `runtimeId` (`attachToEntity`) and `fogId` of every `fog` `push` entry. A missing required field, a value
  of the wrong type (e.g. `position` that is not a list of three numbers, `ease` that is not an object) or an unusable
  value throws, it is not skipped silently.
- Values that cannot be negative are rejected: `wait.seconds`, the `fade` times, `shake` `intensity` / `duration` and
  `ease.duration`. `fade.color` channels have to be 0-255.
- `ease.type` should be the **name** (`"in_out_sine"`). The ordinal of the enum case (`0` is `linear`, `1` is `spring`,
  ...) is still accepted, but it follows the order of the protocol's enum, which can change with a protocol update, so
  prefer names in files you keep.
- `shakeType` is `"positional"` or `"rotational"` (any case), or the numbers `0` / `1`.
- Errors are described in §3.4.

**Full example – `boss_intro.json`**

```json
{
  "loop": false,
  "steps": [
    {
      "type": "fade",
      "in": 0.5,
      "stay": 1.0,
      "out": 0.5
    },
    {
      "type": "set",
      "preset": "minecraft:free",
      "position": [100, 60, 100],
      "rotation": [30, 90]
    },
    {
      "type": "fov",
      "set": 90.0,
      "ease": { "type": 0, "duration": 1.0 }
    },
    {
      "type": "wait",
      "seconds": 2.0
    },
    {
      "type": "shake",
      "intensity": 0.8,
      "duration": 1.5
    },
    {
      "type": "wait",
      "seconds": 1.5
    },
    {
      "type": "clear"
    }
  ]
}
```

**Loading a JSON timeline**

```php
use kim\present\cameraapi\Camera;

$json = file_get_contents($this->getDataFolder() . "cutscenes/boss_intro.json");
$timeline = Camera::loadTimeline($json);
$timeline->play($player);
```

#### 3.3 Events: `CameraTimelinePlayEvent` / `CameraTimelineStopEvent` / `CameraTimelineFinishEvent`

All plugins share the player's single `CameraSession`, so playing a timeline stops whatever another plugin was
playing. These events let plugins notice and control this. All extend `PlayerEvent`.

- **`CameraTimelinePlayEvent`** (cancellable) is called by `CameraTimeline::play()` before the timeline starts, after the
  presets were checked.
  - `getSession() : CameraSession`, `getTimeline() : CameraTimeline`
  - `isReplacingTimeline() : bool` – whether a timeline (or a `waitUntil()` pause) is already running on the session
    and would be stopped. It is `false` when the timeline that is running plays this one from its very last step
    (a hand-off to the next timeline).
  - Cancelling it leaves the running timeline untouched and the new timeline is not played.
  - It is not called when a looping timeline restarts itself.
- **`CameraTimelineStopEvent`** (not cancellable) is called when a timeline is stopped **before it finished** on its
  own, right **after** its scheduled steps were cancelled. Calling `stop()` / `reset()` from a listener therefore does
  not call the event again.
  - `getSession() : CameraSession`, `getTimeline() : ?CameraTimeline` (`null` when it is not known)
  - `getReason() : string`, one of `CameraTimelineStopEvent::REASON_STOPPED` (`CameraSession::stop()`, which `reset()`, a
    player quitting and the plugin being disabled also call), `REASON_REPLACED` (another timeline was played on the session) or
    `REASON_ERROR` (a step threw, see §3.4).

- **`CameraTimelineFinishEvent`** (not cancellable) is called when a timeline that does not loop has run all of its
  steps. It is not called for a stopped, replaced or failed timeline, nor for a looping one.
  - `getSession() : CameraSession`, `getTimeline() : CameraTimeline`
  - A step that plays another timeline as the very last step of a timeline hands the session over: the finished timeline
    is still reported here, and no `CameraTimelineStopEvent` is called for it.

```php
use kim\present\cameraapi\event\CameraTimelinePlayEvent;

// Keep other plugins' timelines from interrupting a running cutscene
public function onTimelinePlay(CameraTimelinePlayEvent $event) : void{
    if($event->isReplacingTimeline() && $this->isInCutscene($event->getPlayer())){
        $event->cancel();
    }
}
```

#### 3.4 Errors and failure behavior

| When | What happens |
|---|---|
| Parsing JSON (`Camera::loadTimeline()`, `CameraTimelineParser::fromJson()` / `fromArray()`) | Invalid JSON, a top level that is not an object, a missing or mistyped field or an out-of-range value throws `\InvalidArgumentException`. The message names the step: `steps[3] (set): 'preset' is required` (counting from 0). Unknown step types are only skipped with a warning. |
| `CameraTimeline::play()` | Throws `\InvalidArgumentException` listing every camera, aim assist and HUD preset the timeline uses that is not registered, and `\LogicException` when CameraAPI is not loaded or is disabled. Nothing has been played when it throws. |
| While the timeline runs | An exception thrown by a step (a builder rejecting a value, an offline player for a relative position, your own `add()` closure, ...) does not crash the server tick. It is logged, `CameraTimelineStopEvent` is called with `REASON_ERROR`, and **only that player's timeline** stops. An `\Error` (a programming mistake) is not caught. |

Which presets `play()` checks:

- Presets used by `set`, `hud` and `aimAssist` steps of a **JSON** timeline are recorded automatically. The parser itself
  does not fail for an unregistered preset, because it may be registered later, but `play()` does.
- A **code-built** timeline cannot be inspected, so declare the presets its closures use:

```php
Camera::timeline()
    ->requireCameraPreset("myplugin:topdown")
    ->requireHudPreset("minimal_hotbar")
    ->requireAimAssistPreset("mygame:aim_assist_bow")
    ->set(fn($b) => $b->preset("myplugin:topdown")->positionOffset(new Vector3(0, 10, 0)))
    ->wait(3.0)
    ->clear()
    ->play($player); // throws \InvalidArgumentException at once if a preset is missing
```

- Without `require...()`, a missing preset only surfaces when the step runs, and then follows the "while the timeline
  runs" row.
- The range checks of the camera builders (FOV 0-180, aim assist angle and distance) also happen when the step runs.

---

### 4. Presets: `CameraPresetRegistry` / `CameraPresetBuilder`

On the client, preset names like `"minecraft:free"` are resolved from a list sent by the server.  
This plugin registers **vanilla presets** and provides an API for registering your own.

- **Built-in constants**
  - `PRESET_FIRST_PERSON = "minecraft:first_person"`
  - `PRESET_FIXED_BOOM = "minecraft:fixed_boom"`
  - `PRESET_FOLLOW_ORBIT = "minecraft:follow_orbit"`
  - `PRESET_FREE = "minecraft:free"`
  - `PRESET_THIRD_PERSON = "minecraft:third_person"`
  - `PRESET_THIRD_PERSON_FRONT = "minecraft:third_person_front"`

#### 4.1 Registering a preset

```php
use kim\present\cameraapi\camera\preset\CameraPresetBuilder;
use kim\present\cameraapi\camera\preset\CameraPresetRegistry;
use pocketmine\math\Vector3;

CameraPresetRegistry::register(
    CameraPresetBuilder::create("myplugin:topdown")
        ->setPos(new Vector3(0, 50, 0))
        ->setPitch(-90.0)
        ->build()
);
```

- You can call this after the server starts (e.g. in another plugin's `onEnable()`),  
  and then re-sync presets to a specific player via `CameraPresetRegistry::sendTo($player)`.

- **Rules**
  - Names are case-insensitive and are **stored in lowercase**. The lowercase name is also what the client receives,
    so look presets up with any case but expect `getName()` to return it in lowercase.
  - A preset needs a name (`\InvalidArgumentException` otherwise), and registering a name twice throws as well. A
    parent (`CameraPresetBuilder::setParent()`) that is not registered yet only logs a warning and the preset is still
    registered; register parents first, since the client cannot resolve the preset without its parent.
  - The preset list is sent to all online players on every registration; use `registerAll()` to register several at
    once and send it only once.

```php
// All or nothing: if one preset is invalid, none of them is registered. A preset may use an earlier one as its parent.
$registered = CameraPresetRegistry::registerAll(
    CameraPresetBuilder::create("myplugin:base")->setPos(new Vector3(0, 50, 0))->build(),
    CameraPresetBuilder::create("myplugin:topdown")->setParent("myplugin:base")->setPitch(-90.0)->build()
); // CameraPresetData[]

// Remove a custom preset again (true if it was registered)
CameraPresetRegistry::unregister("myplugin:topdown");
```

- `register(CameraPreset $preset) : CameraPresetData`
- `registerAll(CameraPreset ...$presets) : CameraPresetData[]`
- `unregister(string $name) : bool` – the vanilla presets cannot be removed (`\InvalidArgumentException`), and a preset
  that is the parent of another one cannot be removed either (`\LogicException`: unregister the child first). Network IDs
  are positions in the registration order, so **the IDs of later presets shift down**: do not keep
  `CameraPresetData` objects or IDs around, look them up again with `get()` / `getIdByName()`. The camera `set`
  instruction a session remembers is remapped to the new ID, so `reapply()` never sends a different preset. A session
  whose camera `set` used the removed preset gets a `clear()` (the camera instructions are removed on the client).
- `get(string $name) : ?CameraPresetData`, `getIdByName(string $name) : ?int`, `isRegistered(string $name) : bool`,
  `getAll()`.

#### 4.2 Looking up / using presets

```php
use kim\present\cameraapi\camera\preset\CameraPresetRegistry;

$id = CameraPresetRegistry::getIdByName("myplugin:topdown"); // int|null
```

`CameraPresetBuilder::setAudioListenerType()` is unset (`null`) by default, so a preset inherits the audio listener type
of its parent preset. Set `CameraPreset::AUDIO_LISTENER_TYPE_PLAYER` / `AUDIO_LISTENER_TYPE_CAMERA` explicitly if you
want a fixed value.

The `CameraPresetBuilder` setters reject NaN and infinite numbers, a negative `radius`, `rotationSpeed` or
`blockListeningRadius`, and an `audioListenerType` that is not one of the two `CameraPreset` constants
(`\InvalidArgumentException`).

Bedrock 1.26.60 added two preset fields, available as `CameraPresetBuilder::setApplyInheritedStartingRotation(bool)`
and `setStartingRotation(?Vector2)` (and the matching `createDirect()` arguments).

`CameraSetBuilder::preset()` internally uses `getIdByName()`, so in most cases you only need to pass the preset name
string.

---

### 5. Camera markers (in-world placement)

Camera markers are small in-world entities you can spawn to define camera positions and orientations. They appear as
fake players (with a plugin-supplied skin), support yaw/pitch from the spawn location, and can have an interact button
and callbacks for left-click (attack) and right-click (interact). Use them for map creation or cutscene keyframes.

- **Spawning**: `Camera::spawnMarker(Location $location, ?string $label = null, ?array $viewers = null) : CameraMarker`
  - `$location` – world position and rotation (yaw/pitch) for the marker; e.g. use the player's location (optionally
    offset to eye height) so the marker faces the same direction.
  - `$viewers` – optional list of `Player`s that may see the marker (e.g. only admins editing a cutscene); `null` shows it to everyone.
- **Methods on `CameraMarker`**
  - `isAlive() : bool` – whether the marker is still in the world. A marker stops being alive after `remove()`,
    `CameraMarkerRegistry::closeAll()`, or when its entity is closed by something else (e.g. its world is unloaded).
  - `setPosition(Vector3 $pos)`, `lookAt(Vector3 $target)`, `setNameTag(string $name)`, `setInteractButton(string $buttonText)`
  - `setViewers(?array $players)` – change who can see the marker later (`null` = everyone).
  - `setOnAttack(?\Closure $onAttack)` – callback `fn(CameraMarker $marker, Player $player)` when a player left-clicks
    the marker (e.g. remove it). It is only called for players: hits from mobs, arrows or other damage are ignored.
  - `setOnClick(?\Closure $onClick)` – callback `fn(CameraMarker $marker, Player $player)` when a player right-clicks
    the marker (e.g. apply marker to camera and play a timeline).
  - `applyToSession(CameraSession $session, ?CameraSetInstructionEaseType $easeType = null, ?float $easeDuration = null)` – sets the camera to the marker's eye level (its location plus about 0.25 blocks, the height `lookAt()` aims from) and rotation (vanilla FREE preset). Optionally pass an ease type (e.g. `CameraSetInstructionEaseType::LINEAR`) and duration in seconds for a smooth transition.
  - `remove()` – despawns the marker. Does nothing if it is already gone.

**Lifecycle**

- Every method except `isAlive()`, `getEntity()` and `remove()` throws `\LogicException` for a marker that is no longer
  alive, instead of silently doing nothing. Check `isAlive()` before using a marker you kept for a long time.
- A marker keeps the chunk it stands in loaded (it follows the marker when you move it), so it is no longer closed
  silently by a chunk unload.
- `CameraMarkerRegistry` tracks the markers that are alive: `getAll() : list<CameraMarkerEntity>`, `count() : int` and
  `closeAll()`, which removes every marker. CameraAPI calls `closeAll()` when it is disabled, so no marker is left
  behind; call it yourself if you want to remove all markers earlier.
- Spawning a marker needs the CameraAPI plugin to be enabled (it loads the marker's skin); add `depend: [ CameraAPI ]`.

**Example: create a marker, remove on attack, preview on interact**

```php
use kim\present\cameraapi\Camera;
use kim\present\cameraapi\marker\CameraMarker;
use kim\present\cameraapi\session\CameraSession;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat;

// Create a marker at the player's eye position, facing the same direction
$markerLocation = $sender->getLocation();
$markerLocation->y += $sender->getEyeHeight();
$this->markers[$markerName] = Camera::spawnMarker($markerLocation, $markerName)
    ->setOnAttack(function(CameraMarker $marker, Player $player) use ($markerName) : void{
        $marker->remove();
        unset($this->markers[$markerName]);
        $player->sendMessage(TextFormat::GREEN . "Removed '$markerName' camera marker.");
    })
    ->setInteractButton("Test")
    ->setOnClick(fn(CameraMarker $marker, Player $player) => Camera::timeline()
        ->add(fn(CameraSession $session) => $marker->applyToSession($session))
        ->wait(3)
        ->clear()
        ->play($player)
    );
$sender->sendMessage(TextFormat::GREEN . "Created '$markerName' camera marker.");
```

- Right-clicking the marker applies its pose to the player's camera, holds for 3 seconds, then clears. Left-clicking
  removes the marker.

**Using ease for smooth transitions**

You can pass an ease type and duration so the camera moves smoothly to the marker's pose instead of snapping:

```php
use pocketmine\network\mcpe\protocol\types\camera\CameraSetInstructionEaseType as EaseType;

// Instant (default)
$marker->applyToSession($session);

// 1.5 second linear transition to the marker's position and rotation
$marker->applyToSession($session, EaseType::LINEAR, 1.5);

// 2 second cubic ease-in transition
$marker->applyToSession($session, EaseType::IN_CUBIC, 2.0);
```

---

### 6. HUD presets (utility)

CameraAPI provides **HUD presets**: immutable layouts that describe which `HudElement` entries should be visible.  
They can be applied directly to a `Player` or `CameraSession` via `send()`, or via **`CameraSession::hud()`** (see below). Optional presets can be stored in `HudPresetRegistry`.

- **Classes**
  - `kim\present\cameraapi\hud\HudPreset` – immutable preset value object
  - `kim\present\cameraapi\hud\HudPresetBuilder` – fluent builder for presets
  - `kim\present\cameraapi\hud\HudPresetRegistry` – string-keyed registry of presets

**HudPreset**

- `readonly` class with one `bool` property per HUD element:
  - `paperDoll`, `armor`, `tooltips`, `touchControls`, `crosshair`, `hotbar`,
    `health`, `xp`, `food`, `airBubbles`, `horseHealth`, `statusEffects`, `itemText`
- Constructor defaults every flag to `true` so you can use **named parameters** to turn off only what you need:

```php
use kim\present\cameraapi\hud\HudPreset;

// Hide everything (e.g. for a clean cinematic shot)
$clear = new HudPreset(
    paperDoll: false,
    armor: false,
    tooltips: false,
    touchControls: false,
    crosshair: false,
    hotbar: false,
    health: false,
    xp: false,
    food: false,
    airBubbles: false,
    horseHealth: false,
    statusEffects: false,
    itemText: false,
);

$clear->send($player);
// or
$clear->send(Camera::of($player));
```

- **`send(CameraSession|Player $target) : void`**  
  Applies this preset to the target through `CameraSession::hud()`: hides all known HUD elements, then re-enables those flagged `true` in this preset. The session remembers the preset (`getCurrentHud()`), so `reapply()` sends it again and `reset()` restores the default HUD. No-op if the player is offline or disconnected.

- **`HudPreset::getAllElements() : list<HudElement>`**  
  Static: every HUD element the plugin knows, in the order they are hidden.

- **`getVisibleElements() : list<HudElement>`**  
  Returns the list of `HudElement` enum cases that are enabled in this preset.

- **`fromVisibleElements(list<HudElement> $visibleElements) : self`**  
  Static factory: builds a preset where only the given HUD elements are visible; all others are hidden.

**HudPresetBuilder**

Fluent builder if you prefer a chainable API over named parameters:

- **`create() : self`** – new builder with all elements enabled.
- **Per-element setters** – `paperDoll(bool $value = true)`, `armor(bool $value = true)`, …, `itemText(bool $value = true)`.
- **`hideAll() : self`** – sets every element to false.
- **`build() : HudPreset`** – returns an immutable preset from the current state.

```php
use kim\present\cameraapi\hud\HudPresetBuilder;

$minimal = HudPresetBuilder::create()
    ->hideAll()
    ->hotbar(true)
    ->health(true)
    ->build();

$minimal->send($player);
```

**HudPresetRegistry**

- **Built-in presets**
  - `HudPresetRegistry::PRESET_DEFAULT` – all HUD elements visible (`new HudPreset()`).
  - `HudPresetRegistry::PRESET_CLEAR` – all HUD elements hidden (`HudPreset::fromVisibleElements([])`).

- **API**
  - `register(string $name, HudPreset $preset) : void` – register a preset by name (case-insensitive). Registering a
    name that already exists **overwrites** the previous preset (built-in ones included) without an error.
  - `get(string $name) : ?HudPreset` – get a preset by name.
  - `unregister(string $name) : bool` – remove a custom preset; `false` if it was not registered, `\InvalidArgumentException` for the built-in `DEFAULT` and `CLEAR`.
    Sessions that already applied it keep it as their current HUD.
  - `isRegistered(string $name) : bool` – whether a preset with that name exists.
  - `getAll() : array<string, HudPreset>` – all registered presets (built-in + custom), keyed by lowercased name.

**Applying HUD from a session**

You can apply a preset from a `CameraSession` with **`hud(HudPreset|string)`**: pass either a `HudPreset` instance or a name registered in `HudPresetRegistry`. Returns the session for chaining.

```php
use kim\present\cameraapi\Camera;
use kim\present\cameraapi\hud\HudPreset;
use kim\present\cameraapi\hud\HudPresetRegistry;

$session = Camera::of($player);

// By registry name (e.g. hide all HUD for a cutscene)
$session->hud(HudPresetRegistry::PRESET_CLEAR);

// By preset instance
$session->hud(new HudPreset(crosshair: true, hotbar: true));
```

**Example – registry and custom preset**

```php
use kim\present\cameraapi\hud\HudPresetRegistry;

// Apply built-in “all hidden” preset
$preset = HudPresetRegistry::get(HudPresetRegistry::PRESET_CLEAR);
if($preset !== null){
    $preset->send($player);
}
```

```php
use kim\present\cameraapi\hud\HudPresetBuilder;
use kim\present\cameraapi\hud\HudPresetRegistry;

// Register a custom preset and use it later
$minimal = HudPresetBuilder::create()->hideAll()->hotbar(true)->build();
HudPresetRegistry::register("minimal_hotbar", $minimal);

$preset = HudPresetRegistry::get("minimal_hotbar");
if($preset !== null){
    $preset->send($player);
}
```

---

### 7. Aim‑assist presets (beta)

CameraAPI also manages **camera aim‑assist presets** and categories and synchronizes them to the client via  
`CameraAimAssistPresetsPacket`. This wraps the vanilla `"minecraft:aim_assist_default"` preset and lets you extend it
with your own categories / presets if you need per‑item aim‑assist behavior.

- **Classes**
  - `kim\present\cameraapi\aimassist\AimAssistPresetRegistry` – static registry for aim‑assist categories and presets.
  - `kim\present\cameraapi\aimassist\DefaultAimAssistPresetIds` – constants for the built-in IDs:
    - `MINECRAFT_DEFAULT = 'minecraft:aim_assist_default'`
    - `ENTITY_ONLY = 'cameraapi:aim_assist_entity_only'` – preset added by CameraAPI that targets entities only
    - `CATEGORY_BUCKET = 'minecraft:bucket'`
    - `CATEGORY_EMPTY_HAND = 'minecraft:empty_hand'`
    - `CATEGORY_DEFAULT = 'minecraft:default'`
    - `CATEGORY_ENTITY_ONLY = 'cameraapi:entity_only'`
  - PocketMine-MP DTOs (from `pocketmine\network\mcpe\protocol\types\camera`):
    - `CameraAimAssistCategory`, `CameraAimAssistCategoryPriorities`, `CameraAimAssistCategoryPriority`
    - `CameraAimAssistPreset`, `CameraAimAssistPresetExclusionDefinition`, `CameraAimAssistPresetItemSettings`

- **What the plugin does automatically**
  - On plugin enable, `AimAssistPresetRegistry::init()` is called from `Main::onEnable()`.
  - `AimAssistPresetRegistry` registers the vanilla preset **`minecraft:aim_assist_default`** and three categories:
    - `minecraft:bucket` – higher priority for cauldrons and liquids when holding a bucket.
    - `minecraft:empty_hand` – higher priority for various log blocks when empty‑handed.
    - `minecraft:default` – higher priority for buttons / levers.
  - It also registers `cameraapi:aim_assist_entity_only` (category `cameraapi:entity_only`), a preset that only targets
    entities.
  - The built-in entries are broadcast once after setup. After that, every registry change calls
    `AimAssistPresetRegistry::sendToAll()`, which sends the full category + preset list to all online players that have
    a session. A player who has not joined yet has no session and is skipped; the join handler below sends the list.
    `CameraPresetRegistry::sendToAll()` works the same way.
  - On `PlayerJoinEvent` (priority `LOWEST`), `Main` calls `AimAssistPresetRegistry::sendTo($player)` so the joining
    client receives the current list before other plugins' join handlers run.

#### 7.1 Basic usage (vanilla default)

If you only want vanilla‑style behavior, you usually **do not need to call anything**: the plugin already registers and
sends the `minecraft:aim_assist_default` preset and categories.

To explicitly re‑send the full category + preset list:

```php
use kim\present\cameraapi\aimassist\AimAssistPresetRegistry;
use pocketmine\player\Player;

function syncAimAssist(Player $player) : void{
    // Already done on join, but safe to call again
    AimAssistPresetRegistry::sendTo($player);
}

// Or to every online player
AimAssistPresetRegistry::sendToAll();
```

The list is always sent as a whole (all categories and presets together); there is no API to send a single preset.

> Note: **Activating** a preset for a player is done with `CameraSession::aimAssist()` (see §7.4). When the client
> switches its own aim assist on or off, `ClientCameraAimAssistPacket` is received by CameraAPI, which stores the
> setting and calls `CameraAimAssistToggleEvent` (see §7.5).

#### 7.2 Registering a custom aim‑assist preset

The current API is intentionally low‑level: you build PocketMine-MP DTOs directly and pass them into the registry.

```php
use kim\present\cameraapi\aimassist\AimAssistPresetRegistry;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistCategory;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistCategoryPriorities;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistCategoryPriority;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistPreset;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistPresetExclusionDefinition;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistPresetItemSettings;

function registerBowAimAssistPreset() : void{
    // 1) Category: prefer "target dummy" blocks when holding a bow
    $priorities = new CameraAimAssistCategoryPriorities(
        entities: [],
        blocks: [
            new CameraAimAssistCategoryPriority('mygame:target_dummy', 60),
        ],
        blockTags: [],
        entityTypeFamilies: [],
        defaultEntityPriority: null,
        defaultBlockPriority: 30,
    );

    $categoryName = 'mygame:bow';
    AimAssistPresetRegistry::registerCategory(
        new CameraAimAssistCategory($categoryName, $priorities)
    );

    // 2) Preset: map bow item to the category
    $exclusion = new CameraAimAssistPresetExclusionDefinition(
        blocks: [],
        entities: [],
        blockTags: [],
        entityTypeFamilies: [],
    );

    $presetId = 'mygame:aim_assist_bow';
    $preset = new CameraAimAssistPreset(
        $presetId,
        $exclusion,
        liquidTargetingList: [],
        itemSettings: [
            new CameraAimAssistPresetItemSettings('minecraft:bow', $categoryName),
        ],
        defaultItemSettings: $categoryName,
        defaultHandSettings: null,
    );

    AimAssistPresetRegistry::registerPreset($preset);
}
```

- When you call `registerCategory()` / `registerPreset()`, the registry automatically calls `sendToAll()` so all clients
  see the updated aim‑assist configuration.
- **Register categories first.** `registerPreset()` still registers a preset that refers to a category that is not
  registered yet, but logs a warning; the client cannot resolve the category until it is registered.
- **Duplicates overwrite.** Registering a category or preset under a name that already exists replaces the previous one
  (built-in entries included) and keeps its position in the list. Names are case-insensitive: the registry stores and
  sends a lowercase copy (identifier, category name and the category names inside the preset), and `aimAssist()->preset()`
  sends the lowercase identifier. (Camera presets behave
  differently: `CameraPresetRegistry::register()` throws for a duplicate name.)
- **Unregistering.** `unregisterPreset(string $identifier) : bool` and `unregisterCategory(string $name) : bool` remove
  an entry (`false` if it was not registered) and re-send the list. `unregisterPreset()` also clears the aim assist of
  sessions that use the removed preset. `unregisterCategory()` throws `\LogicException`
  while a registered preset still refers to the category, and both throw `\InvalidArgumentException` for the built-in
  entries (`DefaultAimAssistPresetIds`). `isPresetRegistered()` and `isCategoryRegistered()` check for
  an entry.

#### 7.3 Current limitations & planned improvements

Right now, the aim‑assist API is **somewhat low‑level and verbose** because it directly exposes PocketMine-MP DTOs.
To make it easier to use in real plugins, the following improvements are planned:

- **Builder API for aim‑assist** (similar to camera presets / HUD):
  - `AimAssistCategoryBuilder` – fluent helpers for adding block/entity priorities and defaults.
  - `AimAssistPresetBuilder` – helpers for exclusions, liquid targeting, and item mappings.
- **Bulk registration without auto‑broadcast**:
  - Option to disable the current `sendToAll()` side‑effect in `registerCategory()` / `registerPreset()`, or a
    `beginBatch()` / `endBatch()` API that only sends once at the end.
- **Config‑driven definitions**:
  - Load categories/presets from YAML/JSON files so designers can tweak behavior without PHP changes.
- **Higher‑level helpers for common cases**:
  - e.g. `registerSimpleBlockPriorityCategory(string $name, list<string> $blocks, int $priority = 60)` to cut down on
    boilerplate when you only care about blocks.

Until these improvements land, the recommended way to use aim assist is:

1. Rely on the plugin’s built‑in `minecraft:aim_assist_default` where possible.
2. For custom behavior, create small helper functions in your own plugin (as in §7.2) that hide the DTO boilerplate.

#### 7.4 Using aim‑assist from `CameraSession`

For most gameplay code, you should not have to touch `CameraAimAssistPresetsPacket` or `CameraAimAssistPacket`
directly. Instead, use the `CameraSession::aimAssist()` builder so you can start from `Camera::of($player)`:

```php
use kim\present\cameraapi\Camera;
use kim\present\cameraapi\aimassist\DefaultAimAssistPresetIds;

// Enable the built-in entity-only aim-assist preset with default angle/distance
$session = Camera::of($player);
$session->aimAssist()
    ->preset(DefaultAimAssistPresetIds::ENTITY_ONLY)
    ->send();
```

If you need to override angle, distance, or target mode:

```php
use kim\present\cameraapi\Camera;
use kim\present\cameraapi\aimassist\DefaultAimAssistPresetIds;
use pocketmine\network\mcpe\protocol\types\camera\CameraAimAssistTargetMode;

Camera::of($player)->aimAssist()
    ->preset(DefaultAimAssistPresetIds::MINECRAFT_DEFAULT)
    ->viewAngle(60.0, 45.0)                              // horizontal/vertical angle (10-90)
    ->distance(12.0)                                     // max targeting distance (1-16)
    ->targetMode(CameraAimAssistTargetMode::ANGLE)       // or ::DISTANCE
    ->send();
```

To clear an active aim-assist configuration, use `clear()` (or `preset(null)`):

```php
use kim\present\cameraapi\Camera;

Camera::of($player)->aimAssist()
    ->clear()
    ->send();
```

`distance()` only accepts 1–16 blocks (`AimAssistBuilder::MIN_DISTANCE` / `MAX_DISTANCE`) and throws
`\InvalidArgumentException` outside of it. `viewAngle()` throws for angles that are 0 or less, NaN or infinite, and
**clamps** other values into 10–90 degrees per axis (`AimAssistBuilder::MIN_VIEW_ANGLE` / `MAX_VIEW_ANGLE`, the range
the official documentation gives), so `viewAngle(5.0, 120.0)` becomes 10 and 90. `send()` throws
`\InvalidArgumentException` for a preset that is not registered in `AimAssistPresetRegistry`.

The session remembers the active aim assist: `CameraSession::getCurrentAimAssist()` returns the last packet that
activated it (`null` after it was cleared), `reapply()` sends it again and `reset()` clears it (see §2.9 and §2.10).
`send()` does nothing when the player is offline.

#### 7.5 Actor priorities and the client's aim‑assist toggle

- `Camera::of($player)->aimAssistActorPriority()->add($presetId, $categoryId, $actorId, $priority)->send()` overrides
  the priority of an actor listed in a registered category. The builder resolves the preset/category/actor positions
  that the protocol uses from `AimAssistPresetRegistry` (see `getPresetIndex()` / `getCategoryIndex()`) when `add()` is
  called, and throws `\InvalidArgumentException` for an unknown preset, category or actor. Those positions are list
  indexes, so `unregisterPreset()` / `unregisterCategory()` shift them: call `add()` again after unregistering. This
  packet has not been verified against a real client yet.
- **The client's aim assist toggle is listened to.** When a client reports that its aim assist was switched on or off
  (`ClientCameraAimAssistPacket`), the plugin stores the setting (`CameraSession::isClientAimAssistAllowed()`, `null`
  until the client reports) and calls `CameraAimAssistToggleEvent` (`getPresetId()`, `getActionType()`,
  `isAimAssistAllowed()`).

---

## Implementation & Architecture Overview

- **Plugin entry (`Main`)**
  - Extends PocketMine-MP's `PluginBase` and implements `Listener`.
  - Registers its event listeners in `onEnable()` and initializes `CameraSessionManager`, `CameraPresetRegistry` and
    `AimAssistPresetRegistry`.
  - Initializes and syncs both camera presets and aim‑assist presets:
    - On `PlayerJoinEvent` (`LOWEST`): reuses or creates the session, then calls
      `AimAssistPresetRegistry::sendTo($player)` and `CameraPresetRegistry::sendTo($player)`.
    - On `PlayerQuitEvent`: stops and removes the session.
    - On `DataPacketReceiveEvent`: stores the client's aim assist toggle and calls `CameraAimAssistToggleEvent`.
    - In `onDisable()`: closes every camera marker (`CameraMarkerRegistry::closeAll()`) and resets all sessions.
  - Enables the `experimental_creator_cameras` experiment with
    [resourcepack-register](https://github.com/presentkim-pm/resourcepack-register)'s `ExperimentFlags`, which adds it
    to `StartGamePacket` / `ResourcePackStackPacket` next to the flags other plugins added.

- **Session management (`CameraSessionManager`)**
  - Uses an internal `\WeakMap<Player, CameraSession>` so sessions are automatically cleaned up with the player objects.
  - `getSession()` returns an existing session; `createSession()` never replaces one (it returns the stored session) and
    `removeSession()` stops and forgets it. Plugins use `Camera::of()` / `Camera::get()` instead of calling the manager.
  - `close()` (plugin disable) resets every session and forgets them.

- **Timeline (`CameraTimeline`)**
  - Uses the server scheduler and `ClosureTask` to convert seconds to ticks (`20 ticks/sec`, rounded) and schedules one
    task per tick, which runs that tick's steps in the order they were added.
  - Stores `TaskHandler` instances in the `CameraSession` and cancels them on `session->stop()` to avoid **memory leaks
    and orphaned tasks**.
  - A step that throws is logged and stops only that player's timeline.

- **Dependencies**
  - axolotl-pm/PocketMine-MP 5.51+ network packets and camera types (BedrockProtocol 64).
  - PHP 8.4 `WeakReference` / `WeakMap`.

---

## Examples

### Example 1. Simple intro fade + camera move

```php
use kim\present\cameraapi\Camera;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\math\Vector3;

class IntroListener implements Listener{
    public function onJoin(PlayerJoinEvent $event) : void{
        $player = $event->getPlayer();
        $session = Camera::of($player);

        $spawn = $player->getWorld()->getSpawnLocation()->add(0, 10, 0);

        $session->fade()
            ->in(0.5)->stay(0.5)->out(0.5)
            ->send();

        $session->set()
            ->preset("minecraft:free")
            ->position($spawn)
            ->facing($player->getPosition())
            ->send();
    }
}
```

### Example 2. Boss cutscene timeline (with fog)

```php
use kim\present\cameraapi\Camera;
use kim\present\cameraapi\timeline\CameraTimeline;
use kim\present\cameraapi\utils\VanillaFogIds;
use pocketmine\math\Vector3;
use pocketmine\player\Player;

function playBossCutscene(Player $player, Vector3 $bossPos) : void{
    $timeline = new CameraTimeline();

    $timeline
        ->fade(fn($b) => $b->in(0.5)->stay(0.5))
        ->wait(0.5)
        ->set(fn($b) => $b
            ->preset("minecraft:free")
            ->position($bossPos->add(0, 15, -10))
            ->facing($bossPos)
        )
        ->fog(fn($b) => $b->push(VanillaFogIds::FOG_HELL))  // Add Nether-style fog for the boss phase
        ->wait(3.0)
        ->shake(0.7, 2.0)
        ->wait(1.0)
        ->fog(fn($b) => $b->remove(VanillaFogIds::FOG_HELL)) // Clear fog before reset
        ->clear();

    $timeline->play($player);
}
```

### Example 3. Top‑down minigame using presets

```php
use kim\present\cameraapi\Camera;
use kim\present\cameraapi\camera\preset\CameraPresetBuilder;
use kim\present\cameraapi\camera\preset\CameraPresetRegistry;
use pocketmine\math\Vector3;
use pocketmine\player\Player;

function registerTopdownPreset() : void{
    CameraPresetRegistry::register(
        CameraPresetBuilder::create("mygame:topdown")
            ->setPos(new Vector3(0, 30, 0))
            ->setPitch(-90.0)
            ->build()
    );
}

function applyTopdownCamera(Player $player) : void{
    // Presets are sent to every online player when they are registered, no extra sync is needed
    Camera::of($player)->set()
        ->preset("mygame:topdown")
        ->send();
}
```

---

## Best Practices & Pitfalls

- **Reuse sessions**
  - `Camera::of($player)` internally caches sessions, so calling it repeatedly is cheap and recommended. Use
    `Camera::get($player)` when you must not create a session (e.g. when cleaning up).
- **Timeline overlapping**
  - A player has one session shared by all plugins, and `CameraTimeline::play()` stops the timeline that is running on
    it. Listen to `CameraTimelinePlayEvent` (cancel it to protect a cutscene) and `CameraTimelineStopEvent` to
    coordinate (see §3.3).
  - If you want multiple overlapping timelines, you must manage scheduling and cancellation yourself.
- **Validate early**
  - Load JSON timelines when your plugin enables, not when the player triggers them, so a typo shows up at startup
    (`steps[N]` in the message) and not in the middle of the game. `play()` also throws at once for unregistered
    presets, before anything is shown to the player.
- **Avoid `spline()` for now**
  - `CameraSession::spline()` and `CameraTimeline::spline()` use `CameraSplineBuilder`, which is marked deprecated.
    Client disconnects were reported on Bedrock 1.26.0, and it has not been verified with a real client on 1.26.60.
- **Experimental flag conflicts**
  - This plugin automatically enables `experimental_creator_cameras`. The flag is added to the experiments already in
    the packets, so plugins that enable other experiments the same way (`ExperimentFlags`) keep theirs. A plugin that
    replaces the whole `Experiments` of the packets later can still remove it.
- **Exceptions & edge cases**
  - Sending to a player who is offline or disconnected does nothing (`send()` returns the session). Only calling
    `CameraSetBuilder::build()` yourself throws `\LogicException` for the relative position helpers
    (`positionOffset()`, `positionLocal()`, `facingOffset()`, `facingLocal()`), which cannot be calculated without the
    player.
  - `CameraPresetRegistry::get()` / `getIdByName()` return `null` for unknown preset names.
  - `CameraSetBuilder::send()` throws `\LogicException` when no preset was set and `\InvalidArgumentException`
    when the preset is not registered.
    - Presets registered after players joined are re-sent automatically, but registering them during your plugin's
      initialization is still preferred.
  - The builders validate their values and throw `\InvalidArgumentException` at the setter: negative, NaN or infinite
    times and durations, a FOV outside 0-180, spline key frame times, an aim assist angle of 0 or less (angles
    outside 10-90 are clamped) and an aim assist distance outside 1-16.
  - Registries differ on duplicates: camera presets throw, aim assist presets / categories and HUD presets overwrite.

## Troubleshooting

### `send()` does nothing

Work through this list in order:

1. **Is the player online?** Every builder sends nothing for a player who is disconnected. `Camera::of($player)` for a
   disconnected player without a session returns a detached session that sends nothing and is not stored;
   `Camera::get($player)` returns `null` for such a player.
2. **Is the plugin enabled?** CameraAPI has to be loaded and enabled (`/plugins`). Add `depend: [ CameraAPI ]` to your
   `plugin.yml`; without it, your plugin may enable first. `CameraTimeline::play()` throws a `\LogicException` that says
   so when CameraAPI is not enabled.
3. **Is the experiment flag on?** `enable-creator-cameras-experiment` in `plugin_data/CameraAPI/config.yml` has to be
   `true` (the default), or another plugin has to enable `experimental_creator_cameras` itself. The setting is only
   applied while a player logs in, so restart the server and rejoin after changing it. A plugin that replaces the whole
   `Experiments` of the start packets after CameraAPI can remove the flag again.
4. **Is the preset registered?** `CameraSetBuilder::send()` / `build()` throw `\InvalidArgumentException` for a preset
   name that is not registered; the message lists the registered presets. Register your preset with
   `CameraPresetRegistry::register()` before using it (in your plugin's `onEnable()`; CameraAPI is already enabled
   thanks to `depend`). A camera `set()` also throws `\LogicException` when no preset was set at all.
5. **Did an exception get swallowed?** In a timeline, a failing step does not crash the server: it is logged (look for
   `Camera timeline for <player> was stopped because a step failed`) and that player's timeline stops.
6. **Did something else take over the camera?** Several plugins share one session per player. Another plugin's
   `clear()`, `stop()`, `reset()` or timeline can undo yours; listen to `CameraTimelinePlayEvent` /
   `CameraTimelineStopEvent` to find out who.

### Other common errors

- `LogicException: ... needs an online player to calculate the position from`: `positionOffset()` / `positionLocal()` /
  `facingOffset()` / `facingLocal()` are calculated from the player's pose. This is thrown when you call `build()`
  yourself for an offline player; `send()` sends nothing in that case.
- `LogicException: ... rotationTo() needs a camera position`: set `position()`, `positionOffset()` or `positionLocal()`
  on the same builder.
- `LogicException: This camera marker has been removed ...`: check `CameraMarker::isAlive()` before using a marker that
  may be gone.
- `InvalidArgumentException` when loading a timeline JSON: the message starts with `steps[N] (type): ...`, with `N`
  counting from 0.

-----

[author-discord]: https://discordapp.com/users/345772340279508993

[version-badge]: https://img.shields.io/github/v/release/presentkim-pm/CameraAPI?display_name=tag&style=for-the-badge&label=VERSION

[stars-badge]: https://img.shields.io/github/stars/presentkim-pm/CameraAPI.svg?style=for-the-badge

[license-badge]: https://img.shields.io/github/license/presentkim-pm/CameraAPI.svg?style=for-the-badge

[stars-url]: https://github.com/presentkim-pm/CameraAPI/stargazers

[releases-url]: https://github.com/presentkim-pm/CameraAPI/releases

[issues-url]: https://github.com/presentkim-pm/CameraAPI/issues

[changelog-url]: https://github.com/presentkim-pm/CameraAPI/blob/main/CHANGELOG.md

[license-url]: https://github.com/presentkim-pm/CameraAPI/blob/main/LICENSE

