# Camera markers

A camera marker is a small helper entity (a fake player with a skin supplied by the plugin) that you place in the world
to mark a camera position and direction. Builders can stand where the camera should be, look in the direction it should
face, and a plugin turns the marker into a command. Markers support an interact button and callbacks for left-click and
right-click.

Markers need CameraAPI to be enabled (it loads the marker skin), so add `depend: [ CameraAPI ]` to your `plugin.yml`.

## Spawning

```text
Camera::spawnMarker(Location $location, ?string $label = null, ?list<Player> $viewers = null) : CameraMarker
```

- `$location`: world position and rotation (yaw, pitch) of the marker. The marker stands there; its eyes are where the
  camera will be.
- `$label`: name tag above the marker.
- `$viewers`: the `Player`s that can see it (for example the admins who edit a cutscene). `null` shows it to everyone.

## CameraMarker

| Method | Meaning |
|---|---|
| `isAlive() : bool` | Whether the marker is still in the world. It is not after `remove()`, after CameraAPI was disabled (it removes every marker) or when its entity was closed by something else (for example an unloaded world). |
| `setPosition(Vector3)` | Move the marker. |
| `lookAt(Vector3)` | Turn the marker towards a point (from its eye height). |
| `setNameTag(string)`, `setInteractButton(string)` | Name tag and interact button text. |
| `setViewers(?list<Player> $players)` | Change who can see it later. `null` shows it to everyone. The marker remembers the UUIDs of the players, not the objects, so a player who left holds nothing in memory and sees the marker again after rejoining. Call it again with the current list to drop them. |
| `setOnAttack(?\Closure(CameraMarker, Player) : void)` | Called when a player left-clicks the marker. Hits from mobs, arrows and other damage are ignored. |
| `setOnClick(?\Closure(CameraMarker, Player) : void)` | Called when a player right-clicks (interacts with) the marker. |
| `toCommand(?EaseType $easeType = null, ?float $easeDuration = null) : CameraSet` | A command that puts the camera at the marker. |
| `remove() : void` | Despawn the marker. Does nothing if it is already gone. |

**Hitbox and eyes.** The marker looks like a player (its eyes are 1.62 blocks above its feet, where `toCommand()` puts the
camera), but its hitbox is only 0.3 x 0.3 blocks at its feet. A click reaches the callbacks only when the player aims
at that small box, so tell your builders to aim at the marker's feet: a click at its head usually misses.

Every method except `isAlive()` and `remove()` throws `\LogicException` for a marker that is not alive.
Check `isAlive()` before you use a marker you kept for a long time. The marker entity behind it is not part of the API:
everything a plugin needs is on `CameraMarker`.

## toCommand()

`toCommand()` returns a `CameraSet` for the `minecraft:free` preset at the marker's **eye level** (its position plus 1.62
blocks, the eye height of a player and the height `lookAt()` aims from) with the marker's pitch and yaw. When both an ease
type and a duration above 0 are given, it also eases there.

The command is a **snapshot** of the pose when you call `toCommand()`; it does not follow the marker. Since it is an
ordinary command, apply it to a session or add it to a timeline. In the fragment `$marker` is a `CameraMarker` from
`Camera::spawnMarker()`, `$session` the `CameraSession` of a player (`Camera::of($player)`) and `$timeline` a
`CameraTimeline` from `Camera::timeline()`:

```php
$session->apply($marker->toCommand(EaseType::IN_OUT_SINE, 1.5));
$timeline->step($marker->toCommand());
```

## Registry and lifecycle

- A marker keeps its chunk loaded (the chunk follows the marker when you move it, also into another world), so a chunk
  unload does not silently remove it.
- A marker that was removed or closed forgets its `setOnAttack()` and `setOnClick()` closures and its viewer list, so a
  closure that holds your plugin or a player cannot keep them alive, and no callback runs after the marker is gone.
- `CameraMarkerRegistry` tracks the live markers: `count() : int` is the number of them (`getAll()` returns the
  `@internal` entity objects). `CameraMarker::remove()` takes the marker out of the registry at once, so `count()` is
  already lower when it returns. CameraAPI removes every marker when it is disabled (`closeAll()` is `@internal`).

## A complete example

`/camera-point <name>` puts a marker where you stand, a right-click on it previews the camera (and clears again 3
seconds later), and a left-click removes it.

```php
<?php

declare(strict_types=1);

namespace example;

use kim\present\cameraapi\Camera;
use kim\present\cameraapi\command\CameraClear;
use kim\present\cameraapi\marker\CameraMarker;
use kim\present\cameraapi\type\EaseType;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\scheduler\ClosureTask;
use pocketmine\utils\TextFormat;

final class Main extends PluginBase{

    /** @var array<string, CameraMarker> */
    private array $markers = [];

    public function onCommand(CommandSender $sender, Command $command, string $label, array $args) : bool{
        $name = $args[0] ?? "";
        if(!$sender instanceof Player || $name === ""){
            $sender->sendMessage("Usage (in game): /camera-point <name>");
            return true;
        }
        if(isset($this->markers[$name]) && $this->markers[$name]->isAlive()){
            $sender->sendMessage(TextFormat::RED . "A marker named '$name' exists already.");
            return true;
        }

        // The marker's eyes end up where the player's eyes are, looking the same way
        $marker = Camera::spawnMarker($sender->getLocation(), $name, [$sender]);
        $marker
            ->setInteractButton("Preview")
            ->setOnClick(function(CameraMarker $marker, Player $player) : void{
                $session = Camera::of($player);
                $session->apply($marker->toCommand(EaseType::IN_OUT_SINE, 1.0));
                $this->getScheduler()->scheduleDelayedTask(new ClosureTask(static function() use ($session) : void{
                    $session->apply(CameraClear::create());
                }), 60);
            })
            ->setOnAttack(function(CameraMarker $marker, Player $player) use ($name) : void{
                $marker->remove();
                unset($this->markers[$name]);
                $player->sendMessage(TextFormat::GREEN . "Removed the '$name' camera marker.");
            });
        $this->markers[$name] = $marker;
        $sender->sendMessage(TextFormat::GREEN . "Placed the '$name' camera marker.");
        return true;
    }
}
```
