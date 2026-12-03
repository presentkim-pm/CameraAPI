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

namespace kim\present\cameraapi\utils;

/**
 * Vanilla fog IDs for use with {@see \kim\present\cameraapi\command\CameraFog}.
 *
 * These strings are the same as those used by the Minecraft client for biome/effect fog.
 * Availability may depend on client version and resource packs.
 *
 * @see https://wiki.bedrock.dev/documentation/fog-ids
 */
final class VanillaFogIds{

    /** The fog of the bamboo jungle biome. */
    public const FOG_BAMBOO_JUNGLE = "minecraft:fog_bamboo_jungle";
    /** The fog of the bamboo jungle hills biome. */
    public const FOG_BAMBOO_JUNGLE_HILLS = "minecraft:fog_bamboo_jungle_hills";
    /** The fog of the basalt deltas biome. */
    public const FOG_BASALT_DELTAS = "minecraft:fog_basalt_deltas";
    /** The fog of the beach biome. */
    public const FOG_BEACH = "minecraft:fog_beach";
    /** The fog of the birch forest biome. */
    public const FOG_BIRCH_FOREST = "minecraft:fog_birch_forest";
    /** The fog of the birch forest hills biome. */
    public const FOG_BIRCH_FOREST_HILLS = "minecraft:fog_birch_forest_hills";
    /** The fog of the cherry grove biome. */
    public const FOG_CHERRY_GROVE = "minecraft:fog_cherry_grove";
    /** The fog of the cold beach biome. */
    public const FOG_COLD_BEACH = "minecraft:fog_cold_beach";
    /** The fog of the cold ocean biome. */
    public const FOG_COLD_OCEAN = "minecraft:fog_cold_ocean";
    /** The fog of the cold taiga biome. */
    public const FOG_COLD_TAIGA = "minecraft:fog_cold_taiga";
    /** The fog of the cold taiga hills biome. */
    public const FOG_COLD_TAIGA_HILLS = "minecraft:fog_cold_taiga_hills";
    /** The fog of the cold taiga biome (mutated variant). */
    public const FOG_COLD_TAIGA_MUTATED = "minecraft:fog_cold_taiga_mutated";
    /** The fog of the crimson forest biome. */
    public const FOG_CRIMSON_FOREST = "minecraft:fog_crimson_forest";
    /** The fog of the deep cold ocean biome. */
    public const FOG_DEEP_COLD_OCEAN = "minecraft:fog_deep_cold_ocean";
    /** The fog of the deep frozen ocean biome. */
    public const FOG_DEEP_FROZEN_OCEAN = "minecraft:fog_deep_frozen_ocean";
    /** The fog of the deep lukewarm ocean biome. */
    public const FOG_DEEP_LUKEWARM_OCEAN = "minecraft:fog_deep_lukewarm_ocean";
    /** The fog of the deep ocean biome. */
    public const FOG_DEEP_OCEAN = "minecraft:fog_deep_ocean";
    /** The fog of the deep warm ocean biome. */
    public const FOG_DEEP_WARM_OCEAN = "minecraft:fog_deep_warm_ocean";
    /** The default fog of the client. */
    public const FOG_DEFAULT = "minecraft:fog_default";
    /** The fog of the desert biome. */
    public const FOG_DESERT = "minecraft:fog_desert";
    /** The fog of the desert hills biome. */
    public const FOG_DESERT_HILLS = "minecraft:fog_desert_hills";
    /** The fog of the extreme hills biome. */
    public const FOG_EXTREME_HILLS = "minecraft:fog_extreme_hills";
    /** The fog of the extreme hills edge biome. */
    public const FOG_EXTREME_HILLS_EDGE = "minecraft:fog_extreme_hills_edge";
    /** The fog of the extreme hills biome (mutated variant). */
    public const FOG_EXTREME_HILLS_MUTATED = "minecraft:fog_extreme_hills_mutated";
    /** The fog of the extreme hills plus trees biome. */
    public const FOG_EXTREME_HILLS_PLUS_TREES = "minecraft:fog_extreme_hills_plus_trees";
    /** The fog of the extreme hills plus trees biome (mutated variant). */
    public const FOG_EXTREME_HILLS_PLUS_TREES_MUTATED = "minecraft:fog_extreme_hills_plus_trees_mutated";
    /** The fog of the flower forest biome. */
    public const FOG_FLOWER_FOREST = "minecraft:fog_flower_forest";
    /** The fog of the forest biome. */
    public const FOG_FOREST = "minecraft:fog_forest";
    /** The fog of the forest hills biome. */
    public const FOG_FOREST_HILLS = "minecraft:fog_forest_hills";
    /** The fog of the frozen ocean biome. */
    public const FOG_FROZEN_OCEAN = "minecraft:fog_frozen_ocean";
    /** The fog of the frozen river biome. */
    public const FOG_FROZEN_RIVER = "minecraft:fog_frozen_river";
    /** The fog of the Nether (nether wastes). */
    public const FOG_HELL = "minecraft:fog_hell";
    /** The fog of the ice mountains biome. */
    public const FOG_ICE_MOUNTAINS = "minecraft:fog_ice_mountains";
    /** The fog of the ice plains biome. */
    public const FOG_ICE_PLAINS = "minecraft:fog_ice_plains";
    /** The fog of the ice plains spikes biome. */
    public const FOG_ICE_PLAINS_SPIKES = "minecraft:fog_ice_plains_spikes";
    /** The fog of the jungle biome. */
    public const FOG_JUNGLE = "minecraft:fog_jungle";
    /** The fog of the jungle edge biome. */
    public const FOG_JUNGLE_EDGE = "minecraft:fog_jungle_edge";
    /** The fog of the jungle hills biome. */
    public const FOG_JUNGLE_HILLS = "minecraft:fog_jungle_hills";
    /** The fog of the jungle biome (mutated variant). */
    public const FOG_JUNGLE_MUTATED = "minecraft:fog_jungle_mutated";
    /** The fog of the lukewarm ocean biome. */
    public const FOG_LUKEWARM_OCEAN = "minecraft:fog_lukewarm_ocean";
    /** The fog of the mangrove swamp biome. */
    public const FOG_MANGROVE_SWAMP = "minecraft:fog_mangrove_swamp";
    /** The fog of the mega spruce taiga biome. */
    public const FOG_MEGA_SPRUCE_TAIGA = "minecraft:fog_mega_spruce_taiga";
    /** The fog of the mega spruce taiga biome (mutated variant). */
    public const FOG_MEGA_SPRUCE_TAIGA_MUTATED = "minecraft:fog_mega_spruce_taiga_mutated";
    /** The fog of the mega taiga biome. */
    public const FOG_MEGA_TAIGA = "minecraft:fog_mega_taiga";
    /** The fog of the mega taiga hills biome. */
    public const FOG_MEGA_TAIGA_HILLS = "minecraft:fog_mega_taiga_hills";
    /** The fog of the mega taiga biome (mutated variant). */
    public const FOG_MEGA_TAIGA_MUTATED = "minecraft:fog_mega_taiga_mutated";
    /** The fog of the mesa biome. */
    public const FOG_MESA = "minecraft:fog_mesa";
    /** The fog of the mesa bryce biome. */
    public const FOG_MESA_BRYCE = "minecraft:fog_mesa_bryce";
    /** The fog of the mesa biome (mutated variant). */
    public const FOG_MESA_MUTATED = "minecraft:fog_mesa_mutated";
    /** The fog of the mesa plateau biome. */
    public const FOG_MESA_PLATEAU = "minecraft:fog_mesa_plateau";
    /** The fog of the mesa plateau stone biome. */
    public const FOG_MESA_PLATEAU_STONE = "minecraft:fog_mesa_plateau_stone";
    /** The fog of the mushroom island biome. */
    public const FOG_MUSHROOM_ISLAND = "minecraft:fog_mushroom_island";
    /** The fog of the mushroom island shore biome. */
    public const FOG_MUSHROOM_ISLAND_SHORE = "minecraft:fog_mushroom_island_shore";
    /** The fog of the ocean biome. */
    public const FOG_OCEAN = "minecraft:fog_ocean";
    /** The fog of the plains biome. */
    public const FOG_PLAINS = "minecraft:fog_plains";
    /** The fog of the river biome. */
    public const FOG_RIVER = "minecraft:fog_river";
    /** The fog of the roofed forest biome. */
    public const FOG_ROOFED_FOREST = "minecraft:fog_roofed_forest";
    /** The fog of the savanna biome. */
    public const FOG_SAVANNA = "minecraft:fog_savanna";
    /** The fog of the savanna biome (mutated variant). */
    public const FOG_SAVANNA_MUTATED = "minecraft:fog_savanna_mutated";
    /** The fog of the savanna plateau biome. */
    public const FOG_SAVANNA_PLATEAU = "minecraft:fog_savanna_plateau";
    /** The fog of the soulsand valley biome. */
    public const FOG_SOULSAND_VALLEY = "minecraft:fog_soulsand_valley";
    /** The fog of the stone beach biome. */
    public const FOG_STONE_BEACH = "minecraft:fog_stone_beach";
    /** The fog of the sunflower plains biome. */
    public const FOG_SUNFLOWER_PLAINS = "minecraft:fog_sunflower_plains";
    /** The fog of the swampland biome. */
    public const FOG_SWAMPLAND = "minecraft:fog_swampland";
    /** The fog of the swampland biome (mutated variant). */
    public const FOG_SWAMPLAND_MUTATED = "minecraft:fog_swampland_mutated";
    /** The fog of the taiga biome. */
    public const FOG_TAIGA = "minecraft:fog_taiga";
    /** The fog of the taiga hills biome. */
    public const FOG_TAIGA_HILLS = "minecraft:fog_taiga_hills";
    /** The fog of the taiga biome (mutated variant). */
    public const FOG_TAIGA_MUTATED = "minecraft:fog_taiga_mutated";
    /** The fog of the End. */
    public const FOG_THE_END = "minecraft:fog_the_end";
    /** The fog of the warm ocean biome. */
    public const FOG_WARM_OCEAN = "minecraft:fog_warm_ocean";
    /** The fog of the warped forest biome. */
    public const FOG_WARPED_FOREST = "minecraft:fog_warped_forest";

    private function __construct(){
        // NOOP
    }
}
