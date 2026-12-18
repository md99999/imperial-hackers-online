<?php
if (!defined('ABSPATH')) exit;

/**
 * Exploration rewards: finds on a hacker's first visit to a subnet, and network charts.
 * (A zone of the net is the engine's nebula.)
 */
class IH_Discovery {
    const BEACON_RADIUS = 2;

    /** Relative weights of each kind of find. */
    const FINDS = ['salvage' => 30, 'cache' => 22, 'beacon' => 16, 'fighters' => 12, 'storm' => 8, 'tithe' => 7, 'ambush' => 5];

    /**
     * Called on a hacker's first visit to a subnet outside the Imperial Core.
     * @return string[] messages
     */
    public static function first_visit($p) {
        if (IH_Game::is_core($p->sector_id)) return [];
        IH_Player::add($p, ['experience' => 1]);
        if (IH_Game::rand(1, 100) > (int) IH_Settings::get('discovery_chance')) {
            return [sprintf('Subnet %s added to your charts. (+1 experience)', IH_Game::subnet($p->sector_id))];
        }
        $roll = IH_Game::rand(1, array_sum(self::FINDS));
        foreach (self::FINDS as $kind => $weight) {
            if (($roll -= $weight) <= 0) break;
        }
        return [call_user_func([__CLASS__, 'find_' . $kind], $p) . ' (+1 experience)'];
    }

    /** Files a short news item about something that befell a hacker out on the frontier. */
    private static function report($p, $line) {
        IH_Log::news('discovery', sprintf('%s, in subnet %s: %s',
            $p->alias_name, IH_Game::subnet($p->sector_id), $line));
    }

    private static function dump_name() {
        $kind = ['an unsecured S3 bucket', 'a forgotten FTP server', 'an open Elasticsearch node', 'a backup tape in a skip',
                 'an unlocked admin panel', 'a pastebin dump', 'a misconfigured test server'];
        $owner = ['Vesper Logistics', 'the Ministry of Forms', 'Lady Ysolde\'s Fintech', 'Tithe Collections Ltd', 'Marrow Star Media',
                  'Faithful Oath Insurance', 'Cinder Rose Pharma', 'Brannoch Holdings', 'Last Ember Bank', 'Kestrel Telecom'];
        return $kind[array_rand($kind)] . ' belonging to ' . $owner[array_rand($owner)];
    }

    private static function credit_find($p, $min, $max) {
        $credits = IH_Game::rand($min, $max);
        IH_Player::add($p, ['credits' => $credits]);
        return $credits;
    }

    private static function find_salvage($p) {
        $dump = self::dump_name();
        $commodity = array_rand(IH_Game::COMMODITIES);
        $qty = min(IH_Game::rand(5, 25), IH_Player::holds_free($p));
        if ($qty <= 0) {
            $credits = self::credit_find($p, 50, 150);
            return sprintf('Your scan turns up %s. Your storage is full, so you sell the login instead: %s credits.', $dump, IH_Game::fmt($credits));
        }
        IH_Player::add($p, [$commodity => $qty]);
        self::report($p, sprintf('copied %d datacrons of %s out of %s.', $qty, IH_Game::label($commodity), $dump));
        return sprintf('Your scan turns up %s and you copy %d datacrons of %s.', $dump, $qty, IH_Game::label($commodity));
    }

    private static function find_cache($p) {
        $credits = self::credit_find($p, 100, 600);
        self::report($p, sprintf('found a forgotten crypto wallet worth %s credits.', IH_Game::fmt($credits)));
        return sprintf('A forgotten crypto wallet, seed phrase saved in a text file next to it: %s credits!', IH_Game::fmt($credits));
    }

    private static function find_fighters($p) {
        $qty = IH_Game::rand(5, 30);
        IH_Player::add($p, ['fighters' => $qty]);
        self::report($p, sprintf('took over %d abandoned security bots.', $qty));
        return sprintf('%d abandoned security bots, still running default credentials, now answer to you. They join your Room.', $qty);
    }

    private static function find_beacon($p) {
        $sectors = array_keys(IH_Pathfinder::distances(null, (int) $p->sector_id, self::BEACON_RADIUS));
        $added = IH_Player::chart($p->id, $sectors);
        if ($added) self::report($p, sprintf('found an old network map and charted %d more subnets.', $added));
        return $added
            ? sprintf('An old network map on a dusty file share charts %d more subnets for you.', $added)
            : 'You find an old network map, but it shows nothing you don\'t already know.';
    }

    private static function find_ambush($p) {
        global $wpdb;
        IH_DB::insert(IH_DB::t('fleets'), [
            'faction' => IH_Factions::REAVER_PIRATES, 'owner_player_id' => 0,
            'sector_id' => $p->sector_id, 'fighter_count' => IH_Game::rand(15, 50), 'fleet_mode' => 'offensive',
            'created_at' => current_time('mysql'),
        ]);
        self::report($p, 'connected to a Colonial Counter Hack Team honeypot, and the connection set off an alert in the Sentinel Corps SIEM.');
        return 'A juicy-looking server with "passwords.xlsx" on the desktop... it is a honeypot! Your connection sets off an alert in the Sentinel Corps SIEM, and they lock onto you.';
    }

    /** An intrusion detection system catches the copy in progress: some of the data is wiped. */
    private static function find_storm($p) {
        $carried = [];
        foreach (array_keys(IH_Game::COMMODITIES) as $key) {
            if ((int) $p->$key > 0) $carried[] = $key;
        }
        if (!$carried) {
            return 'An intrusion detection system flags your connection. With nothing in storage, there is nothing for it to wipe.';
        }
        $commodity = $carried[array_rand($carried)];
        $lost = max(1, (int) round((int) $p->$commodity * IH_Game::rand(10, 35) / 100));
        IH_Player::add($p, [$commodity => -$lost]);
        self::report($p, sprintf('lost %d datacrons of %s to an intrusion detection system.', $lost, IH_Game::label($commodity)));
        return sprintf('An intrusion detection system catches you mid-copy and wipes %d datacrons of %s from storage.',
            $lost, IH_Game::label($commodity));
    }

    /** An Imperial auditor takes the Imperium's cut from hackers passing through. */
    private static function find_tithe($p) {
        $due = min((int) $p->credits, max(50, (int) round((int) $p->credits * IH_Game::rand(3, 8) / 100)));
        if ($due < 1) {
            return "An Imperial auditor comes for the Imperium's cut, finds your accounts empty, and lets you go.";
        }
        IH_Player::add($p, ['credits' => -$due]);
        self::report($p, sprintf('paid %s credits to an Imperial auditor.', IH_Game::fmt($due)));
        return sprintf("An Imperial auditor takes the Imperium's cut: %s credits.", IH_Game::fmt($due));
    }

    /** @return array zone name => [subnets, charted by this hacker], excluding the Imperial Core */
    public static function nebulae($p) {
        global $wpdb;
        $rows = IH_DB::results($wpdb->prepare(
            'SELECT s.nebula, COUNT(*) total, SUM(e.sector_id IS NOT NULL) charted
             FROM %i s
             LEFT JOIN %i e ON e.sector_id = s.id AND e.player_id = %d
             WHERE s.is_core = 0 GROUP BY s.nebula ORDER BY s.nebula', IH_DB::t('sectors'), IH_DB::t('explored'), $p->id
        ));
        $out = [];
        foreach ($rows as $r) $out[$r->nebula] = [(int) $r->total, (int) $r->charted];
        return $out;
    }

    public static function buy_nebula_chart($p, $nebula) {
        global $wpdb;
        $port = IH_Ports::require_docked($p);
        if (!in_array((int) $port->port_class, [IH_Ports::ARMORY, IH_Ports::SHIPYARD], true)) {
            throw new IH_Game_Exception('Network charts are sold only at the Imperial Store and the Imperial Network Building.');
        }
        $sectors = array_map('intval', IH_DB::col($wpdb->prepare(
            'SELECT id FROM %i WHERE nebula = %s AND is_core = 0', IH_DB::t('sectors'), $nebula
        )));
        if (!$sectors) throw new IH_Game_Exception('No such zone is known to the Imperium cartographers.');
        IH_Player::spend_credits($p, (int) IH_Settings::get('price_nebula_chart'));
        $added = IH_Player::chart($p->id, $sectors);
        return sprintf('You buy the network chart of %s: %d new subnets added to your map.', $nebula, $added);
    }
}
