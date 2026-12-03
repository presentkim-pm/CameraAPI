# Events

All events are in `kim\present\cameraapi\event` and extend PocketMine's `PlayerEvent` (`getPlayer()`). All plugins share
the single session of a player, so these events are how plugins notice and control each other.

| Event | Cancellable | When |
|---|---|---|
| `CameraTimelinePlayEvent` | yes | Before a timeline starts for a player |
| `CameraTimelineStopEvent` | no | A run ends before it finished on its own |
| `CameraTimelineFinishEvent` | no | A run has run all of its steps |
| `CameraAimAssistToggleEvent` | no | The client switches its own aim assist on or off |

## CameraTimelinePlayEvent

Called by `CameraTimeline::play()` after the presets were checked and the player was found to be connected, and before
anything runs, and for a timeline that follows `then()`. For a player who is offline or disconnected `play()` returns
`null` first, so the event is not called. It is not called when a looping timeline restarts: that stays in the same run.

| Method | Meaning |
|---|---|
| `getSession() : CameraSession` | The session the timeline is about to play on. |
| `getTimeline() : CameraTimeline` | The timeline. |
| `getReplacedRun() : ?TimelineRun` | The run that this one would replace, or `null`. |

Cancelling it leaves the current run untouched; `play()` then returns `null`. A timeline started by `then()` has no
replaced run, because the run before it has finished, and a cancelled one leaves the session without a run.

```php
<?php

declare(strict_types=1);

namespace example;

use kim\present\cameraapi\event\CameraTimelinePlayEvent;
use pocketmine\event\Listener;
use pocketmine\player\Player;

final class CutsceneGuard implements Listener{

    /** @var array<int, true> runtime IDs of the players in a protected cutscene */
    private array $inCutscene = [];

    public function onTimelinePlay(CameraTimelinePlayEvent $event) : void{
        // Keep other plugins' timelines from interrupting a running cutscene
        if($event->getReplacedRun() !== null && $this->isInCutscene($event->getPlayer())){
            $event->cancel();
        }
    }

    private function isInCutscene(Player $player) : bool{
        return isset($this->inCutscene[$player->getId()]);
    }
}
```

## CameraTimelineStopEvent

Called right **after** the scheduled steps of the run were cancelled, so calling `stop()` or `reset()` from a listener does
not call it again.

| Method | Meaning |
|---|---|
| `getRun() : TimelineRun` | The run that ended (`getRun()->getTimeline()`, `getRun()->getSession()`). It is not running anymore. |
| `getReason() : string` | One of the constants below. |

| Constant | Reason |
|---|---|
| `REASON_STOPPED` | `TimelineRun::stop()` or `CameraSession::stop()` (also called by `reset()`) |
| `REASON_REPLACED` | Another timeline was played on the session. If a listener plays yet another timeline on the session, that run is replaced too, so the session never has two running runs. Listeners that keep doing so make `play()` throw `\LogicException` |
| `REASON_ERROR` | A step threw (the error is logged) |
| `REASON_QUIT` | The player left the server, or was not connected anymore at a scheduled step |
| `REASON_DISABLED` | CameraAPI was disabled |

## CameraTimelineFinishEvent

Called when a run has run all of its steps (and a trailing wait that is followed by `then()`). It is not called for a
stopped, replaced or failed run, nor when a looping timeline restarts. A looping timeline without any `wait()` takes no
time per lap, so it runs once and finishes; with a `waitUntil()` it takes the time of its signals instead. `getRun()`
returns the run. When the timeline ends with `then()`, the next timeline is played after this event.

```php
<?php

declare(strict_types=1);

namespace example;

use kim\present\cameraapi\event\CameraTimelineFinishEvent;
use kim\present\cameraapi\event\CameraTimelineStopEvent;
use pocketmine\event\Listener;

final class CutsceneLogger implements Listener{

    public function onFinish(CameraTimelineFinishEvent $event) : void{
        $name = $event->getRun()->getTimeline()->getName() ?? "unnamed";
        $event->getPlayer()->sendMessage("Cutscene '$name' finished.");
    }

    public function onStop(CameraTimelineStopEvent $event) : void{
        if($event->getReason() === CameraTimelineStopEvent::REASON_ERROR){
            $event->getPlayer()->sendMessage("The cutscene had to be stopped.");
        }
    }
}
```

## CameraAimAssistToggleEvent

When the client reports that its aim assist was switched on or off, CameraAPI stores the setting
(`CameraSession::isClientAimAssistAllowed()`, `null` until the client reports) and calls the event:

| Method | Meaning |
|---|---|
| `getPresetId() : string` | The aim assist preset the client reported about. |
| `getActionType() : AimAssistAction` | `AimAssistAction::SET` or `AimAssistAction::CLEAR` (a CameraAPI enum, not the protocol type). |
| `isAimAssistAllowed() : bool` | Whether the player allows aim assist. |

## Registering listeners

Register listeners in `onEnable()` of your plugin as usual (`CutsceneGuard` is the class of the example above):

```php
$this->getServer()->getPluginManager()->registerEvents(new CutsceneGuard(), $this);
```
