<?php

/**
 *  ____                           _   _  ___
 * |  _ \ _ __ ___  ___  ___ _ __ | |_| |/ (_)_ __ ___
 * | |_) | '__/ _ \/ __|/ _ \ '_ \| __| ' /| | '_ ` _ \
 * |  __/| | |  __/\__ \  __/ | | | |_| . \| | | | | | |
 * |_|   |_|  \___||___/\___|_| |_|\__|_|\_\_|_| |_| |_|
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * @author       PresentKim (debe3721@gmail.com)
 * @link         https://github.com/PresentKim
 * @license      https://www.gnu.org/licenses/lgpl-3.0 LGPL-3.0 License
 *
 *   (\ /)
 *  ( . .) ♥
 *  c(")(")
 *
 * @noinspection PhpUnused
 */

declare(strict_types=1);

namespace kim\present\cameraapi\session;

use kim\present\cameraapi\camera\preset\CameraPresetRegistry;
use kim\present\cameraapi\command\CameraClear;
use kim\present\cameraapi\command\CameraCommand;
use kim\present\cameraapi\command\CameraSet;
use kim\present\cameraapi\timeline\CameraTimeline;
use kim\present\cameraapi\timeline\TimelineRun;
use kim\present\cameraapi\type\ControlScheme;
use kim\present\cameraapi\type\FogLayer;
use kim\present\cameraapi\type\HudElement;
use kim\present\cameraapi\type\ProtocolConverter;
use pocketmine\player\Player;

/**
 * The camera state and the way to change it for a single player.
 *
 * Everything is sent through {@see self::apply()} with {@see CameraCommand}s. The session remembers what was sent, so
 * it can be queried ({@see self::getCameraPreset()} and the other getters), sent again ({@see self::reapply()}) and
 * undone ({@see self::reset()}).
 *
 * Get a session with {@see \kim\present\cameraapi\Camera::of()}.
 *
 * The state of a session is only changed by the commands; the session has no setters. The code that sends packets and
 * records the state for the commands is in {@see CameraSessionInternals}, which only CameraAPI uses.
 */
final class CameraSession{

    /** @var \WeakReference<Player> */
    private \WeakReference $playerRef;
    private CameraSessionInternals $internals;

    /**
     * @param Player $player The player associated with this session.
     *
     * @internal Sessions are created by {@see CameraSessionManager}; use {@see \kim\present\cameraapi\Camera::of()}.
     */
    public function __construct(Player $player){
        $this->playerRef = \WeakReference::create($player);
        $this->internals = new CameraSessionInternals($this);
    }

    /**
     * Returns the object that sends packets and records the client state for the commands, the registries and the
     * timelines of CameraAPI.
     *
     * @return CameraSessionInternals
     *
     * @internal Not part of the API; use {@see self::apply()} and the getters.
     */
    public function internals() : CameraSessionInternals{
        return $this->internals;
    }

    /**
     * Retrieves the player object if they are still online.
     *
     * @return Player|null The player instance or null if offline.
     */
    public function getPlayer() : ?Player{
        return $this->playerRef->get();
    }

    /**
     * Applies commands to this session's player, in the given order. This is the only way to send camera, HUD, aim
     * assist and control scheme changes.
     *
     * A command is a value object that can be applied to any number of sessions. Commands do nothing when the player
     * is offline.
     *
     * Example: `$session->apply(CameraFade::create()->in(1.0), CameraShake::start(0.3, 1.0))`
     *
     * @param CameraCommand ...$commands The commands to apply.
     *
     * @return self This session, for chaining.
     *
     * @throws \InvalidArgumentException If a command refers to a registry entry that is not registered. The commands
     *                                   before it have been applied.
     */
    public function apply(CameraCommand ...$commands) : self{
        foreach($commands as $command){
            $command->applyTo($this);
        }
        return $this;
    }

    /**
     * Returns the fog stack last sent to the client through {@see \kim\present\cameraapi\command\CameraFog}, the
     * bottom layer first.
     *
     * @return list<FogLayer> The layers, bottom first; an empty list when there is no fog.
     */
    public function getFogStack() : array{
        return $this->internals->getFogStack();
    }

    /**
     * Whether the client allows aim assist, as last reported by the client; null if it has not reported yet.
     */
    public function isClientAimAssistAllowed() : ?bool{
        return $this->internals->getClientAimAssistAllowed();
    }

    /**
     * Clears all camera instructions and resets to the default view.
     *
     * Shorthand for applying {@see CameraClear}. The FOV and an attachment to an entity stay: take them back with
     * {@see \kim\present\cameraapi\command\CameraFov::clear()} and
     * {@see \kim\present\cameraapi\command\CameraAttach::clear()}.
     *
     * @return self This session, for chaining.
     */
    public function clear() : self{
        return $this->apply(CameraClear::create());
    }

    /**
     * Stops the current run ({@see stop()}) and restores the client's camera, FOV, aim assist, fog, HUD and control
     * scheme to their defaults, and stops a camera shake that is still running (a fade cannot be stopped).
     *
     * Only state that was changed through this session is restored: no clear packet is sent if no camera preset,
     * FOV or target is active, no detach packet if the camera was never attached, no HUD packets if the HUD was
     * never changed, no control scheme packet if the control scheme was never changed and no stop packet for a shake
     * that is over. The control scheme returns to {@see ControlScheme::LOCKED_PLAYER_RELATIVE_STRAFE}, the default of
     * the client.
     *
     * Used when the plugin is disabled, so players are not left with a frozen camera, leftover fog layers or a
     * hidden HUD once nothing is controlling them anymore.
     *
     * @return self This session, for chaining.
     */
    public function reset() : self{
        $this->internals->reset();
        return $this;
    }

    /**
     * Returns the name of the camera preset the camera is set to, or null if there is none (nothing was set yet, or
     * the camera was cleared).
     */
    public function getCameraPreset() : ?string{
        $set = $this->internals->getCurrentSet();
        return $set === null ? null : CameraPresetRegistry::getNameByNetworkId($set->getPreset());
    }

    /**
     * Returns the field of view in degrees that is active on the client, or null if it was not changed.
     *
     * {@see CameraClear} does not change it, like the vanilla `/camera clear`: only
     * {@see \kim\present\cameraapi\command\CameraFov::clear()} (and {@see reset()}) takes it back.
     */
    public function getFov() : ?float{
        return $this->internals->getCurrentFov()?->getFieldOfView();
    }

    /**
     * Returns the runtime ID of the entity the camera is targeting, or null if there is no target.
     */
    public function getTargetEntityId() : ?int{
        return $this->internals->getCurrentTarget()?->getActorUniqueId();
    }

    /**
     * Returns the runtime ID of the entity the camera is attached to, or null if it is not attached.
     */
    public function getAttachedEntityId() : ?int{
        return $this->internals->getAttachedEntityId();
    }

    /**
     * Returns the name of the HUD preset applied through {@see \kim\present\cameraapi\command\CameraHud::preset()},
     * or null if the HUD was never changed or was set from a list of elements.
     */
    public function getHud() : ?string{
        return $this->internals->getHudName();
    }

    /**
     * Returns the HUD elements that are visible after the last {@see \kim\present\cameraapi\command\CameraHud}, or
     * null if the HUD was never changed through this session. After
     * {@see \kim\present\cameraapi\command\CameraHud::clear()} it is the list of every element, not null.
     *
     * @return list<HudElement>|null The visible elements, or null if the HUD was never changed.
     */
    public function getVisibleHudElements() : ?array{
        return $this->internals->getHudElements();
    }

    /**
     * Returns the control scheme last set through this session, or null if none was set.
     */
    public function getControlScheme() : ?ControlScheme{
        $scheme = $this->internals->getCurrentControlScheme();
        return $scheme === null ? null : ProtocolConverter::fromControlScheme($scheme->getScheme());
    }

    /**
     * Returns the name of the aim assist preset that is active on the client, or null if there is none (nothing was
     * sent yet, or it was cleared).
     */
    public function getAimAssistPreset() : ?string{
        return $this->internals->getCurrentAimAssist()?->getPresetId();
    }

    /**
     * Sends the remembered camera, FOV, target, attachment, aim assist (and its priority overrides), HUD, control
     * scheme and fog state to the client again.
     *
     * Use it when the client may have lost that state, for example after a respawn or dimension change. Eases are
     * dropped so the restored state is applied immediately instead of animating again. The `reapply-on-respawn`
     * option of the config does this after a respawn and a change of world.
     *
     * Limits: the session remembers the `set` instructions of the same preset as one pose: a position sent first and
     * a rotation sent later are sent together again, the later value replacing the earlier one (a rotation and a
     * facing position replace each other). A different preset, a default `set` ({@see CameraSet::asDefault()}) and a
     * clear start the pose from scratch. A spline is not sent again, and neither is the `set` that came before it:
     * after a spline the camera is left alone instead of jumping to the default position of the `minecraft:free`
     * preset. A target or an attachment is sent again only if its entity is in the world of the player, otherwise
     * the session forgets it. Only the world is checked: an entity in a chunk the player cannot see (far away or
     * not loaded) is not filtered out. A fade and a shake are not repeated.
     *
     * @return self This session, for chaining.
     */
    public function reapply() : self{
        $this->internals->reapply();
        return $this;
    }

    /**
     * Returns the run that is playing on this session, or null if there is none. A run that finished or was stopped is
     * not returned.
     */
    public function getRun() : ?TimelineRun{
        return $this->internals->getRun();
    }

    /**
     * Stops the current run, if there is one. Shorthand for {@see TimelineRun::stop()}.
     *
     * @return self For chaining.
     */
    public function stop() : self{
        $this->internals->getRun()?->stop();
        return $this;
    }

    /**
     * Emits a signal to the current run. If it is waiting for the signal ({@see CameraTimeline::waitUntil()}), it
     * resumes. Otherwise the run remembers the signal for when it gets there. Does nothing without a run.
     *
     * @param string $signalName The name of the signal.
     *
     * @return self For chaining.
     */
    public function emitSignal(string $signalName) : self{
        $this->internals->getRun()?->emitSignal($signalName);
        return $this;
    }
}
