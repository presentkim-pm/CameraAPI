# Presets and registries

CameraAPI keeps four registries. Camera presets, aim assist presets and aim assist categories are synchronized with the
clients, HUD presets only live on the server:

| Registry | Entry (definition) | Built-in entries |
|---|---|---|
| `kim\present\cameraapi\camera\preset\CameraPresetRegistry` | `CameraPresetDefinition`, built with `CameraPresetBuilder` | the six `PRESET_*` constants, e.g. `PRESET_FREE` (`minecraft:free`) |
| `kim\present\cameraapi\aimassist\AimAssistPresetRegistry` | `AimAssistPresetDefinition`, built with `AimAssistPresetBuilder` | `minecraft:aim_assist_default` and `cameraapi:aim_assist_entity_only` (`PRESET_DEFAULT`, `PRESET_ENTITY_ONLY`) |
| `kim\present\cameraapi\aimassist\AimAssistCategoryRegistry` | `AimAssistCategoryDefinition`, built with `AimAssistCategoryBuilder` | four categories (the `CATEGORY_*` constants) |
| `kim\present\cameraapi\hud\HudPresetRegistry` | `HudPreset` | `default` (everything visible) and `clear` (everything hidden) |

## Rules shared by all four

| Method | Behavior |
|---|---|
| `register(definition) : void` | Adds an entry. Throws `\InvalidArgumentException` when the name is taken: `The camera preset "x" is already registered`. It never overwrites. |
| `registerAll(definition ...) : void` | Adds several entries, all or none, and sends the lists once. |
| `replace(definition) : void` | Swaps the definition of a registered entry and keeps its position. Throws when the name is not registered or the entry is built in. |
| `unregister(string $name) : bool` | Removes an entry. `false` when it was not registered. Throws for built-in entries. |
| `get(string $name)` | The definition, or `null`. |
| `has(string $name) : bool` | Whether the name is registered. |
| `getAll() : array<string, definition>` | All entries by name, built-in ones included. |

- **Use `namespace:name`** (for example `myplugin:chase`) so your names cannot collide with those of other plugins. The
  registries accept any non-empty name.
- **Names are case-insensitive** and stored in lowercase (surrounding spaces are trimmed). Definitions normalize their name
  in the constructor, so `getName()`, the registry key and what the client receives always agree. Look names up in any case.
- **Built-in entries cannot be replaced or unregistered.**
- **Numeric IDs are not public.** The client refers to presets by their position in the list that is sent; that is an
  internal detail (`@internal`), refer to presets by name.
- **Register early.** Do it in `onEnable()`. Registering later is allowed and the lists are sent to the players online at that
  time. Commands and timelines look names up when they are applied or played.
- `register()` for a name that is taken is the usual mistake of a plugin that reloads its presets: check `has()`, call
  `replace()`, or `unregister()` first.
- The client takes the aim assist categories and presets in one packet, so a change of either registry sends both.

## Camera presets

```text
CameraPresetBuilder::create(string $name) : CameraPresetBuilder
```

Every method returns the builder, validates its value (`\InvalidArgumentException` for NaN, infinity, a negative
radius, rotation speed or listening radius) and accepts `null` to leave a value unset, so it is inherited from the
parent. `build()` returns an immutable `CameraPresetDefinition`.

| Method | Type | Meaning |
|---|---|---|
| `parent(string)` | name | Inherit from a registered preset. A parent that is not registered yet only logs a warning. |
| `position(Vector3)` | | Shorthand for `x()`, `y()` and `z()`. |
| `x(?float)`, `y(?float)`, `z(?float)` | | Position of the camera relative to the target or origin. |
| `pitch(?float)`, `yaw(?float)` | | Start rotation. |
| `rotationSpeed(?float)` | 0 or more | Rotation speed of the camera. |
| `snapToTarget(?bool)` | | Whether the camera snaps to the target entity. |
| `horizontalRotationLimit(?Vector2)`, `verticalRotationLimit(?Vector2)` | (min, max) | Rotation limits. |
| `continueTargeting(?bool)` | | Whether the camera keeps targeting the entity. |
| `blockListeningRadius(?float)` | 0 or more | Radius for checking block collisions (listeners). |
| `viewOffset(?Vector2)`, `entityOffset(?Vector3)` | | Offset from the center of the screen, and from the entity's position. |
| `radius(?float)` | 0 or more | Camera radius (distance from the pivot). |
| `yawLimitMin(?float)`, `yawLimitMax(?float)` | | Minimum and maximum yaw. |
| `audioListener(?AudioListener)` | `CAMERA`, `PLAYER` | Where sound is heard from. Unset inherits the parent's value. |
| `playerEffects(?bool)` | | Whether player effects are rendered. |
| `aimAssist(?PresetAimAssist)` | | Aim assist settings of the preset (`presetId`, `targetMode`, `viewAngle`, `distance`). |
| `controlScheme(?ControlScheme)` | | Control scheme (input controls) of the preset. |
| `applyInheritedStartingRotation(bool)` | | Inherit the starting rotation from the previous camera (Bedrock 1.26.60+). |
| `startingRotation(?Vector2)` | (pitch, yaw) | Starting rotation (Bedrock 1.26.60+). |
| `build()` | `CameraPresetDefinition` | Throws when the name is empty. |

`CameraPresetDefinition` has a public constructor with all fields and a getter for each (`getName()`, `getParent()`,
`getX()`, ...), but prefer the builder.

`CameraPresetRegistry::registerAll(CameraPresetDefinition ...$definitions)` registers the presets in the given order, so
a preset may use an earlier one of the same call as its parent. Like every `registerAll()` it is all or nothing and sends
the list only once. `CameraPresetRegistry::unregister()` additionally throws `\LogicException` when another preset
still uses the preset as its parent: unregister the child first. After `unregister()`, sessions whose camera used the
preset get `clear()`.

```php
<?php

declare(strict_types=1);

namespace example;

use kim\present\cameraapi\camera\preset\CameraPresetBuilder;
use kim\present\cameraapi\camera\preset\CameraPresetRegistry;
use pocketmine\math\Vector2;
use pocketmine\plugin\PluginBase;

final class Main extends PluginBase{

    public const PRESET_CHASE = "example:chase";

    protected function onEnable() : void{
        // A camera that follows an entity from 8 blocks away, a little above and to the right
        CameraPresetRegistry::register(
            CameraPresetBuilder::create(self::PRESET_CHASE)
                ->parent(CameraPresetRegistry::PRESET_FOLLOW_ORBIT)
                ->radius(8.0)
                ->viewOffset(new Vector2(0.5, 0.5))
                ->build()
        );
    }

    protected function onDisable() : void{
        if(CameraPresetRegistry::has(self::PRESET_CHASE)){
            CameraPresetRegistry::unregister(self::PRESET_CHASE);
        }
    }
}
```

Use it with `CameraSet::preset(Main::PRESET_CHASE)` and `CameraTarget::entity($entity)` (or `CameraAttach`) to follow an
entity. A preset is a set of defaults for the camera, not a place in the world: a fixed camera is placed by the
`CameraSet` that selects `minecraft:free` or a preset derived from it.

## Aim assist presets

An aim assist preset maps items to categories, and a category lists the priorities of entities and blocks. Both are
immutable definitions that you create with a builder (`AimAssistPresetBuilder::create($name)`,
`AimAssistCategoryBuilder::create($name)`, then `build()`), in two registries because the client takes them as two
lists:

```php
<?php

declare(strict_types=1);

namespace example;

use kim\present\cameraapi\aimassist\AimAssistCategoryBuilder;
use kim\present\cameraapi\aimassist\AimAssistCategoryRegistry;
use kim\present\cameraapi\aimassist\AimAssistPresetBuilder;
use kim\present\cameraapi\aimassist\AimAssistPresetRegistry;
use kim\present\cameraapi\Camera;
use kim\present\cameraapi\command\CameraAimAssist;
use pocketmine\plugin\PluginBase;
use pocketmine\player\Player;

final class BowAssist extends PluginBase{

    private const CATEGORY = "example:bow";
    private const PRESET = "example:aim_assist_bow";

    protected function onEnable() : void{
        // Register the category first: a preset that refers to an unknown category only logs a warning
        AimAssistCategoryRegistry::register(AimAssistCategoryBuilder::create(self::CATEGORY)
            ->entity("minecraft:zombie", 60)
            ->block("example:target_dummy", 70)
            ->defaultEntityPriority(30)
            ->build());
        AimAssistPresetRegistry::register(AimAssistPresetBuilder::create(self::PRESET)
            ->itemSetting("minecraft:bow", self::CATEGORY)
            ->defaultItemSettings(self::CATEGORY)
            ->build());
    }

    public function activate(Player $player) : void{
        Camera::of($player)->apply(CameraAimAssist::preset(self::PRESET)->distance(14.0));
    }
}
```

- `AimAssistCategoryBuilder`: `entity(id, priority)`, `block()`, `blockTag()`, `entityTypeFamily()`,
  `defaultEntityPriority()`, `defaultBlockPriority()`. The order of the `entity()` calls is the order
  `CameraAimAssistPriority` refers to. Empty identifiers and priorities that do not fit 32 bits throw
  `\InvalidArgumentException`.
- `AimAssistPresetBuilder`: `exclusionBlocks(...$ids)`, `exclusionEntities()`, `exclusionBlockTags()`,
  `exclusionEntityTypeFamilies()`, `liquidTargeting()`, `itemSetting(item, category)`, `defaultItemSettings(category)`
  and `defaultHandSettings(category)`.
- `AimAssistPresetRegistry::unregister()` clears the aim assist of the sessions that used the preset.
  `AimAssistCategoryRegistry::unregister()` throws `\LogicException` while a registered preset still refers to the
  category. Both throw for built-in entries.
- The session remembers the last `CameraAimAssistPriority` and sends it again with `reapply()` and when the lists change
  (the client refers to presets, categories and actors by position); overrides whose entry is gone are dropped.
- Built-in names are constants of the registries: `AimAssistPresetRegistry::PRESET_DEFAULT`, `PRESET_ENTITY_ONLY` and
  `AimAssistCategoryRegistry::CATEGORY_BUCKET`, `CATEGORY_EMPTY_HAND`, `CATEGORY_DEFAULT`, `CATEGORY_ENTITY_ONLY`.
- Applying an unknown name throws `Unknown aim assist preset 'x' (registered: ...)`.

## HUD presets

A `HudPreset` is a named set of `HudElement` cases. Applying it hides everything first and then shows its elements.

```text
HudPreset::create(string $name, HudElement ...$visible)        // shows only these
HudPreset::createHiding(string $name, HudElement ...$hidden)   // shows everything except these
```

`getName()`, `getVisibleElements()` and `isVisible(HudElement)` read it. A preset is read when `CameraHud::preset()` is applied,
so `replace()` only affects later applications. Presets are not sent to clients.

```php
<?php

declare(strict_types=1);

namespace example;

use kim\present\cameraapi\Camera;
use kim\present\cameraapi\command\CameraHud;
use kim\present\cameraapi\hud\HudPreset;
use kim\present\cameraapi\hud\HudPresetRegistry;
use kim\present\cameraapi\type\HudElement;
use pocketmine\player\Player;

final class MinimalHud{

    private const NAME = "example:minimal";

    public static function register() : void{
        HudPresetRegistry::register(HudPreset::create(self::NAME, HudElement::HOTBAR, HudElement::HEALTH));
    }

    public static function apply(Player $player) : void{
        Camera::of($player)->apply(CameraHud::preset(self::NAME));
    }

    public static function restore(Player $player) : void{
        Camera::of($player)->apply(CameraHud::preset(HudPresetRegistry::PRESET_DEFAULT));
    }
}
```

Applying an unknown name throws `Unknown HUD preset 'x' (registered: default, clear, ...)`.

## Registry references

`CameraCommand::getRequirements()` returns `list<RegistryReference>`. A reference has `getKind()` (`RegistryKind`:
`CAMERA_PRESET`, `AIM_ASSIST_PRESET`, `AIM_ASSIST_CATEGORY`, `HUD_PRESET`), `getName()`, `isRegistered()`,
`getRegisteredNames()`, `describe()` and `createUnknownException()`. Use it to check your own commands before you apply them.
