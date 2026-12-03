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

namespace kim\present\cameraapi\command;

use kim\present\cameraapi\session\CameraSession;
use kim\present\cameraapi\type\FogLayer;
use kim\present\cameraapi\utils\VanillaFogIds;
use pocketmine\network\mcpe\protocol\ListSizeLimits;
use pocketmine\network\mcpe\protocol\PlayerFogPacket;

/**
 * Changes the fog stack of the player: pushes a fog layer, removes one or removes all of them.
 *
 * The operation is applied to the fog stack of the session at the time the command is applied. For vanilla fog IDs
 * use {@see VanillaFogIds}.
 *
 * The stack holds at most {@see self::MAX_LAYERS} layers, the limit of the protocol. Pushing another one throws when
 * the command is applied (the size of the stack is state of the session, so it is not known before): remove a layer
 * with {@see self::remove()} first. Removing an ID that is not in the stack does nothing.
 *
 * There is no way to pop only the last layer: {@see self::remove()} takes every layer with the ID, and
 * {@see self::clear()} takes all of them. IDs are case-sensitive and used as written, they are not normalized. Applied
 * to an offline player, a command sends nothing and leaves the stack of the session as it is.
 *
 * Example: `$session->apply(CameraFog::push(VanillaFogIds::FOG_HELL, "boss_phase"))`
 */
final readonly class CameraFog implements CameraCommand{

    /** The most layers that the fog stack of a player can hold (the limit of the protocol). */
    public const MAX_LAYERS = ListSizeLimits::PLAYER_FOG_LAYERS;

    private const PUSH = 0;
    private const REMOVE = 1;
    private const CLEAR = 2;

    private function __construct(
        private int $operation,
        private string $fogId,
        private string $userProvidedId
    ){}

    /**
     * Creates a command that pushes a fog layer on top of the stack.
     *
     * @param string      $fogId          Vanilla or resource pack fog ID (see {@see VanillaFogIds}).
     * @param string|null $userProvidedId ID to remove the layer again with {@see self::remove()}; defaults to the fog
     *                                    ID.
     *
     * @return self A new command that pushes a fog layer.
     * @throws \InvalidArgumentException If the fog ID or the ID to remove it with is empty.
     */
    public static function push(string $fogId, ?string $userProvidedId = null) : self{
        return new self(
            self::PUSH,
            self::requireId($fogId, "The fog ID"),
            self::requireId($userProvidedId ?? $fogId, "The ID of the fog layer")
        );
    }

    /**
     * Creates a command that removes the layers with the given ID from the stack.
     *
     * @param string $userProvidedId The ID the layer was pushed with.
     *
     * @return self A new command that removes the layers with that ID.
     * @throws \InvalidArgumentException If the ID is empty.
     */
    public static function remove(string $userProvidedId) : self{
        return new self(self::REMOVE, "", self::requireId($userProvidedId, "The ID of the fog layer to remove"));
    }

    /**
     * @throws \InvalidArgumentException If the ID is empty or only whitespace.
     */
    private static function requireId(string $id, string $label) : string{
        if(trim($id) === ""){
            throw new \InvalidArgumentException("$label must not be empty");
        }
        return $id;
    }

    /**
     * Creates a command that removes every fog layer.
     *
     * @return self A command that removes every fog layer.
     */
    public static function clear() : self{
        return new self(self::CLEAR, "", "");
    }

    /**
     * Returns the registry entries this command needs: none, because it names no preset.
     *
     * @return list<RegistryReference> An empty list.
     */
    public function getRequirements() : array{
        return [];
    }

    /**
     * Does nothing, and does not change the stack that the session remembers, when the player is offline.
     *
     * @throws \LogicException If the command pushes a layer onto a stack that holds {@see self::MAX_LAYERS} already.
     *
     * @internal Use {@see CameraSession::apply()}.
     */
    public function applyTo(CameraSession $session) : void{
        if($this->operation === self::PUSH && count($session->getFogStack()) >= self::MAX_LAYERS){
            throw new \LogicException(
                "The fog stack of a player holds at most " . self::MAX_LAYERS . " layers, so \"{$this->fogId}\" " .
                "cannot be pushed. Remove a layer first with CameraFog::remove()"
            );
        }
        $player = $session->getPlayer();
        if($player === null || !$player->isConnected()){
            // Nothing is sent, so the stack of the client does not change either
            return;
        }
        $stack = match($this->operation){
            self::PUSH => [...$session->getFogStack(), new FogLayer($this->fogId, $this->userProvidedId)],
            self::REMOVE => array_values(array_filter(
                $session->getFogStack(),
                fn(FogLayer $layer) : bool => $layer->getUserProvidedId() !== $this->userProvidedId
            )),
            default => []
        };
        $session->internals()->recordFogStack($stack);
        $session->internals()->sendPacket(PlayerFogPacket::create(array_map(
            static fn(FogLayer $layer) : string => $layer->getFogId(),
            $stack
        )));
    }
}
