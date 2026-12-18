<?php
if (!defined('ABSPATH')) exit;

/**
 * The Colonial Counter Hack Team: the blue team defending Cryptara Prime, in six divisions. Their security bots live in
 * ih_fleets with owner_player_id = 0. (The constants keep the engine's original faction slots.)
 *
 * behavior: 'static' groups hold their subnet, 'roam' groups drift each hour.
 * mode:     'offensive' groups attack computers entering their subnet,
 *           'defensive' groups only fight when attacked.
 */
class IH_Factions {
    const VRAXORI_SYNDICATE  = 'cobalt_wardens';
    const THALORUUN_DOMINION = 'white_hat_institute';
    const GORVATH_CLANS      = 'aegis_watch';
    const ZEPHRYL_CONTINUUM  = 'bug_bounty_league';
    const MYRRAK_SWARM       = 'script_sentinels';
    const REAVER_PIRATES     = 'sentinel_corps';

    const VRAXORI_MAX_FIGHTERS = 2000;

    public static function all() {
        return [
            self::VRAXORI_SYNDICATE => [
                'name' => 'Cobalt Wardens', 'behavior' => 'static', 'mode' => 'offensive',
                'odds' => 1.2, 'bounty' => 12, 'alignment' => 1,
                'desc' => 'An elite Colonial Counter Hack Team division dug in around a remote cluster of subnets. Their defences regenerate.',
            ],
            self::GORVATH_CLANS => [
                'name' => 'Aegis Watch', 'behavior' => 'static', 'mode' => 'defensive',
                'odds' => 1.1, 'bounty' => 8, 'alignment' => 0,
                'desc' => 'Territorial network defenders. They leave you alone unless provoked.',
            ],
            self::REAVER_PIRATES => [
                'name' => 'Sentinel Corps', 'behavior' => 'roam', 'mode' => 'offensive',
                'odds' => 1.0, 'bounty' => 10, 'alignment' => 2,
                'desc' => 'Threat hunters who prowl the net for intruders. Beating them pays well.',
            ],
            self::MYRRAK_SWARM => [
                'name' => 'Script Sentinels', 'behavior' => 'roam', 'mode' => 'offensive',
                'odds' => 0.8, 'bounty' => 5, 'alignment' => 1,
                'desc' => 'Swarms of automated scanners that attack anything that moves.',
            ],
            self::THALORUUN_DOMINION => [
                'name' => 'White Hat Institute', 'behavior' => 'roam', 'mode' => 'defensive',
                'odds' => 1.1, 'bounty' => 0, 'alignment' => -3,
                'desc' => 'Harmless security researchers. Attacking them is a stain on your record.',
            ],
            self::ZEPHRYL_CONTINUUM => [
                'name' => 'Bug Bounty League', 'behavior' => 'roam', 'mode' => 'defensive',
                'odds' => 1.0, 'bounty' => 0, 'alignment' => -3,
                'desc' => 'Freelance testers wandering the net. Attacking them is a stain on your record.',
            ],
        ];
    }

    public static function get($key) {
        $all = self::all();
        return isset($all[$key]) ? $all[$key] : null;
    }

    public static function name($key) {
        $f = self::get($key);
        return $f ? $f['name'] : 'Unknown';
    }

    /**
     * Seeds Colonial Counter Hack Team defence groups into a freshly founded network.
     *
     * @param int[] $sector_ids   non-Imperial Core subnets
     * @param int   $home_sector  Cobalt Wardens home subnet (far from Aurelia)
     * @param array $adjacency    subnet => int[] outgoing routes
     */
    public static function seed(array $sector_ids, $home_sector, array $adjacency, $strength_pct = 100) {
        global $wpdb;
        $scale = max(0.1, count($sector_ids) / 1000) * max(0, $strength_pct) / 100;
        $now = current_time('mysql');
        $rows = [];

        // Cobalt Wardens home cluster: the home subnet and its neighbours.
        $cluster = array_merge([$home_sector], isset($adjacency[$home_sector]) ? $adjacency[$home_sector] : []);
        foreach (array_unique($cluster) as $sid) {
            $rows[] = [self::VRAXORI_SYNDICATE, $sid, mt_rand(1000, self::VRAXORI_MAX_FIGHTERS), 'offensive']; // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_mt_rand -- part of the seeded forge (called only from IH_Universe_Forge::generate()).
        }

        $plan = [
            self::GORVATH_CLANS      => [8, 200, 600],
            self::REAVER_PIRATES     => [5, 100, 400],
            self::MYRRAK_SWARM       => [12, 30, 120],
            self::THALORUUN_DOMINION => [4, 150, 500],
            self::ZEPHRYL_CONTINUUM  => [4, 150, 500],
        ];
        foreach ($plan as $faction => $spec) {
            $count = max(1, (int) round($spec[0] * $scale));
            $def = self::get($faction);
            for ($i = 0; $i < $count; $i++) {
                $sid = $sector_ids[array_rand($sector_ids)];
                $rows[] = [$faction, $sid, mt_rand($spec[1], $spec[2]), $def['mode']]; // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_mt_rand -- part of the seeded forge (called only from IH_Universe_Forge::generate()).
            }
        }

        foreach ($rows as $r) {
            IH_DB::insert(IH_DB::t('fleets'), [
                'faction' => $r[0], 'owner_player_id' => 0,
                'sector_id' => $r[1], 'fighter_count' => $r[2], 'fleet_mode' => $r[3], 'created_at' => $now,
            ]);
        }
        return count($rows);
    }

    /** Hourly AI: regenerate the Cobalt Wardens and move roaming Colonial Counter Hack Team divisions to a neighbouring non-Core subnet. */
    public static function tick() {
        global $wpdb;
        $fleets = IH_DB::t('fleets');
        $regen = (int) IH_Settings::get('vraxori_regeneration_rate');
        IH_DB::query($wpdb->prepare(
            'UPDATE %i SET fighter_count = LEAST(%d, fighter_count + %d) WHERE faction = %s', $fleets,
            self::VRAXORI_MAX_FIGHTERS, $regen, self::VRAXORI_SYNDICATE
        ));

        $roamers = [];
        foreach (self::all() as $key => $def) {
            if ($def['behavior'] === 'roam') $roamers[] = $key;
        }
        $moving = $roamers ? IH_DB::results($wpdb->prepare(
            'SELECT id, sector_id FROM %i WHERE owner_player_id = 0 AND faction IN (' . implode(',', array_fill(0, count($roamers), '%s')) . ')',
            array_merge([$fleets], $roamers)
        )) : [];
        $moved = 0;
        foreach ($moving as $fleet) {
            if (IH_Game::rand(1, 100) > 60) continue; // not every fleet moves every hour
            $options = IH_DB::col($wpdb->prepare(
                'SELECT w.to_sector FROM %i w JOIN %i s ON s.id = w.to_sector
                 WHERE w.from_sector = %d AND s.is_core = 0', IH_DB::t('warps'), IH_DB::t('sectors'), $fleet->sector_id
            ));
            if (!$options) continue;
            IH_DB::update($fleets, ['sector_id' => (int) $options[array_rand($options)]], ['id' => $fleet->id]);
            $moved++;
        }
        return $moved;
    }
}
