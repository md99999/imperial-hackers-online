<?php
if (!defined('ABSPATH')) exit;

/**
 * Computer system types, sold at the Imperial Network Building.
 *
 * A computer is a hacker's ship: its storage (the engine's cargo holds) caps how much data it
 * carries. max_fighters and max_shields cap how many security forces and honeypots from the
 * Room can defend it; anything beyond that waits at Aurelia Prime. off/def are combat odds
 * multipliers applied to security forces.
 */
class IH_Ships {
    const DEFAULT_TYPE = 'scrapdeck_386';

    public static function all() {
        return [
            'scrapdeck_386' => [
                'name' => 'Scrapdeck 386', 'base_holds' => 30, 'max_holds' => 75,
                'max_fighters' => 2500, 'max_shields' => 400, 'price' => 20000,
                'off' => 1.0, 'def' => 1.0,
                'desc' => 'A beige tower held together with tape. The Imperium Hackers Group hands one to every new recruit.',
            ],
            'alley_rig' => [
                'name' => 'Alley Rig', 'base_holds' => 40, 'max_holds' => 100,
                'max_fighters' => 1500, 'max_shields' => 500, 'price' => 30000,
                'off' => 0.9, 'def' => 1.0,
                'desc' => 'Salvaged parts in a milk crate, but there is room for more storage.',
            ],
            'packetmule_workstation' => [
                'name' => 'Packetmule Workstation', 'base_holds' => 60, 'max_holds' => 150,
                'max_fighters' => 2000, 'max_shields' => 1000, 'price' => 55000,
                'off' => 0.8, 'def' => 1.1,
                'desc' => 'A dependable hauler for serious data runs. Light on offence.',
            ],
            'darkfiber_server' => [
                'name' => 'Darkfiber Server', 'base_holds' => 80, 'max_holds' => 250,
                'max_fighters' => 1000, 'max_shields' => 600, 'price' => 75000,
                'off' => 0.6, 'def' => 1.0,
                'desc' => 'Racks of storage on a private fibre line. The biggest hauls, the thinnest defences.',
            ],
            'blackice_sentinel' => [
                'name' => 'Blackice Sentinel', 'base_holds' => 30, 'max_holds' => 80,
                'max_fighters' => 10000, 'max_shields' => 3000, 'price' => 90000,
                'off' => 1.4, 'def' => 1.4,
                'desc' => 'A hardened attack platform with excellent combat odds and little room for loot.',
            ],
            'spectre_mainframe' => [
                'name' => 'Spectre Mainframe', 'base_holds' => 50, 'max_holds' => 200,
                'max_fighters' => 8000, 'max_shields' => 1500, 'price' => 125000,
                'off' => 1.3, 'def' => 1.3,
                'desc' => 'Balanced, fast and quiet: the machine of a hacker who means business.',
            ],
            'quantum_throne' => [
                'name' => 'Quantum Throne', 'base_holds' => 60, 'max_holds' => 300,
                'max_fighters' => 20000, 'max_shields' => 2500, 'price' => 175000,
                'off' => 1.5, 'def' => 1.5,
                'desc' => 'The end-game machine. Few hackers have ever seen one switched on.',
            ],
        ];
    }

    public static function get($type) {
        $all = self::all();
        return isset($all[$type]) ? $all[$type] : $all[self::DEFAULT_TYPE];
    }
}
