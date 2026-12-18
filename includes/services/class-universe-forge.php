<?php
if (!defined('ABSPATH')) exit;

/**
 * Founds the network of Cryptara Prime: subnets, routes, systems, buildings and the Colonial Counter Hack Team.
 *
 * Subnets (the engine's sectors) are scattered across a 1000x1000 plane (which gives the Map its
 * layout) and linked to their nearest neighbours by 1-6 routes each. The graph is made fully
 * connected, then a few routes are made one-way where that keeps every subnet reachable from,
 * and able to return to, Aurelia.
 */
class IH_Universe_Forge {
    /** How many ports the last run gave a specialist good. */
    private $specialist_ports = 0;

    const SECTORS = 500;
    const MAX_WARPS = 6;
    const MIN_SECTORS = 100;
    const MAX_SECTORS = 5000;

    /** Zones of the net, sold as network charts (the engine's nebulae). */
    const NEBULAE = ['The Darknet Marches', 'Botnet Basin', 'The Phantom Proxies', 'Deadlink Valley', 'The Gilded Firewall',
        'Cache Creek', 'The Kernel Rift', 'Cinderbyte', 'The Tollgate Routers', 'Serial Deep', 'The Hollow Root', 'Packet Verge',
        'The Pale Backbone', 'Ironvale Cloud', "Sysop's Folly", 'The Static Wastes', 'Marrowgate Mesh', 'The Amber Cluster', 'Duskmantle Grid',
        'The Shattered Mainframe', 'Orren Exchange Zone', 'The Weeping Wi-Fi', 'Castellan Relay', 'Thornwick Cluster', 'The Silent Switches',
        'Varrow Straits', 'The Legacy Belt', 'Highspire Datacenter', 'The Last Patch', 'Brannoch Expanse', 'The Heretic Shell',
        'Ysolde Subnet', 'The Forsaken Ports', 'Goldwater Basin', 'The Iron Covenant', 'Wyrmtail Bus', 'Coldharrow Colo',
        'The Exiled Domain', 'Starfall Uplink', 'The Outer Dominions'];

    public static function defaults() {
        return ['sectors' => self::SECTORS, 'port_density' => 40, 'planet_density' => 12, 'faction_strength' => 100, 'oneway_percent' => 4, 'seed' => 0];
    }

    /** @return array summary of what was created */
    public function generate($opts = []) {
        $o = wp_parse_args($opts, self::defaults());
        $n = max(self::MIN_SECTORS, min(self::MAX_SECTORS, (int) $o['sectors']));
        $fed = max(1, min((int) IH_Settings::get('core_sectors'), (int) ($n / 10)));
        $seed = (int) $o['seed'] ?: (int) wp_rand(1, 999999999);
        // The forge draws from PHP's seeded generator on purpose, so that a seed always forges the
        // same universe (the seed is shown to the admin and stored). Gameplay never uses it: see
        // IH_Game::rand(). The generator is reseeded at random again once the forge is done.
        mt_srand($seed); // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_seeding_mt_srand -- reproducible generation from a seed; see above.
        if (function_exists('set_time_limit')) @set_time_limit(600); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged, WordPress.PHP.NoSilencedErrors.Discouraged -- forging a large network can outlast the default limit; admin-only, and some hosts disable the function.
        $started = microtime(true);

        self::wipe();

        $sectors = $this->place_sectors($n, $fed);
        $links = $this->link_neighbours($sectors);
        $this->connect_components($sectors, $links);
        $graph = [];
        foreach ($links as $id => $set) $graph[$id] = array_keys($set);
        $one_way = $this->make_one_way($graph, $fed, (float) $o['oneway_percent']);
        $nebula = $this->assign_nebulae($sectors, $fed);

        $this->insert_sectors($sectors, $nebula, $fed);
        $warp_count = $this->insert_warps($graph);

        $dist = IH_Pathfinder::distances($graph, 1);
        $open = array_values(array_filter(array_keys($sectors), function ($id) use ($fed) { return $id > $fed; }));
        $drydock = $this->pick_drydock($dist, $fed);
        $ports = $this->create_ports($sectors, $drydock, (int) $o['port_density'], $dist);
        $planets = $this->create_planets($open, (int) $o['planet_density']);

        $home = 0;
        foreach ($dist as $id => $d) {
            if ($id > $fed && ($home === 0 || $d > $dist[$home])) $home = $id;
        }
        $fleets = IH_Factions::seed($open, $home, $graph, (int) $o['faction_strength']);
        mt_srand(); // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_seeding_mt_srand -- back to a random seed, so nothing after the forge can be predicted from the universe's seed.

        IH_Pathfinder::flush();
        $summary = [
            'seed' => $seed, 'sectors' => $n, 'core' => $fed, 'warps' => $warp_count, 'one_way' => $one_way,
            'ports' => $ports, 'specialist_ports' => $this->specialist_ports, 'planets' => $planets, 'fleets' => $fleets, 'drydock' => $drydock,
            'vraxori_home' => $home, 'generated_at' => current_time('mysql'),
            'seconds' => round(microtime(true) - $started, 1),
        ];
        update_option('ih_universe', $summary, false);
        IH_Log::news('forge', sprintf('The Imperium Hackers Group has opened Cryptara Prime! A new network of %s subnets is online. The Imperial Network Building lies in subnet %s.', IH_Game::fmt($n), IH_Game::subnet($drydock)));
        IH_Log::admin('forge', sprintf('Network founded: %d subnets, %d routes, %d systems, %d buildings, %d Colonial Counter Hack Team groups (seed %d).', $n, $warp_count, $ports, $planets, $fleets, $seed));
        return $summary;
    }

    /** Empties every game table (keeps the admin log). */
    public static function wipe() {
        global $wpdb;
        foreach (IH_DB::TABLES as $table) {
            if ($table === 'admin_log') continue;
            if (IH_DB::query($wpdb->prepare('TRUNCATE TABLE %i', IH_DB::t($table))) === false) {
                IH_DB::query($wpdb->prepare('DELETE FROM %i', IH_DB::t($table)));
            }
        }
        delete_option('ih_universe');
        IH_Seized::reset();
        IH_Bounty::reset();
        IH_Pathfinder::flush();
    }

    /**
     * Jittered grid placement: one sector per grid cell, randomly offset.
     * The Imperial Core takes the sectors nearest the centre; the rest get shuffled numbers.
     */
    private function place_sectors($n, $fed) {
        $cols = (int) ceil(sqrt($n));
        $rows = (int) ceil($n / $cols);
        $cw = 1000 / $cols;
        $ch = 1000 / $rows;
        $slots = range(0, $cols * $rows - 1);
        shuffle($slots);
        $points = [];
        foreach (array_slice($slots, 0, $n) as $slot) {
            $c = $slot % $cols;
            $r = intdiv($slot, $cols);
            $points[] = [
                'x' => round(($c + mt_rand(15, 85) / 100) * $cw, 1), // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_mt_rand -- seeded forge: the same seed must give the same universe.
                'y' => round(($r + mt_rand(15, 85) / 100) * $ch, 1), // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_mt_rand -- seeded forge: the same seed must give the same universe.
                'c' => $c, 'r' => $r,
            ];
        }
        usort($points, function ($a, $b) {
            return (($a['x'] - 500) ** 2 + ($a['y'] - 500) ** 2) <=> (($b['x'] - 500) ** 2 + ($b['y'] - 500) ** 2);
        });
        $ids = range($fed + 1, $n);
        shuffle($ids);
        $sectors = [];
        foreach ($points as $i => $pt) {
            $sectors[$i < $fed ? $i + 1 : $ids[$i - $fed]] = $pt;
        }
        ksort($sectors);
        return $sectors;
    }

    private static function dist2($a, $b) {
        return ($a['x'] - $b['x']) ** 2 + ($a['y'] - $b['y']) ** 2;
    }

    /** Links each sector to some of its nearest neighbours (bidirectional). */
    private function link_neighbours($sectors) {
        $grid = [];
        foreach ($sectors as $id => $s) $grid[$s['c']][$s['r']] = $id;
        $links = array_fill_keys(array_keys($sectors), []);
        $order = array_keys($sectors);
        shuffle($order);
        $weights = [1 => 5, 2 => 25, 3 => 35, 4 => 25, 5 => 10];

        foreach ($order as $id) {
            $want = $this->weighted($weights);
            if (count($links[$id]) >= $want) continue;
            $s = $sectors[$id];
            $cands = [];
            for ($dc = -2; $dc <= 2; $dc++) {
                for ($dr = -2; $dr <= 2; $dr++) {
                    $other = $grid[$s['c'] + $dc][$s['r'] + $dr] ?? null;
                    if ($other !== null && $other !== $id) $cands[$other] = self::dist2($s, $sectors[$other]);
                }
            }
            asort($cands);
            foreach ($cands as $other => $d) {
                if (count($links[$id]) >= $want) break;
                if (isset($links[$id][$other]) || count($links[$other]) >= self::MAX_WARPS) continue;
                $links[$id][$other] = true;
                $links[$other][$id] = true;
            }
        }
        return $links;
    }

    private function weighted(array $weights) {
        $roll = mt_rand(1, array_sum($weights)); // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_mt_rand -- seeded forge: the same seed must give the same universe.
        foreach ($weights as $value => $w) {
            if (($roll -= $w) <= 0) return $value;
        }
        return key($weights);
    }

    /** Joins any isolated clusters to the main body through their closest pair of sectors. */
    private function connect_components($sectors, &$links) {
        while (true) {
            $seen = [];
            $components = [];
            foreach (array_keys($sectors) as $start) {
                if (isset($seen[$start])) continue;
                $comp = [];
                $stack = [$start];
                $seen[$start] = true;
                while ($stack) {
                    $node = array_pop($stack);
                    $comp[] = $node;
                    foreach (array_keys($links[$node]) as $next) {
                        if (!isset($seen[$next])) { $seen[$next] = true; $stack[] = $next; }
                    }
                }
                $components[] = $comp;
            }
            if (count($components) <= 1) return;

            // Join the smallest component to its nearest outside sector, preferring sectors with free warp slots.
            usort($components, function ($a, $b) { return count($a) <=> count($b); });
            $small = array_flip($components[0]);
            $best = null;
            foreach ($components[0] as $a) {
                foreach ($sectors as $b => $sb) {
                    if (isset($small[$b])) continue;
                    $full = (count($links[$a]) >= self::MAX_WARPS || count($links[$b]) >= self::MAX_WARPS) ? 1e9 : 0;
                    $d = self::dist2($sectors[$a], $sb) + $full;
                    if ($best === null || $d < $best[2]) $best = [$a, $b, $d];
                }
            }
            $links[$best[0]][$best[1]] = true;
            $links[$best[1]][$best[0]] = true;
        }
    }

    private static function strongly_connected($graph, $count) {
        return count(IH_Pathfinder::distances($graph, 1)) === $count
            && count(IH_Pathfinder::distances(IH_Pathfinder::reverse($graph), 1)) === $count;
    }

    /** Converts a few two-way lanes outside the Imperial Core into one-way lanes. */
    private function make_one_way(&$graph, $fed, $percent) {
        $pairs = [];
        foreach ($graph as $a => $tos) {
            foreach ($tos as $b) {
                if ($a < $b && $a > $fed && $b > $fed) $pairs[] = [$a, $b];
            }
        }
        shuffle($pairs);
        $target = min(300, (int) round(count($pairs) * $percent / 100));
        $count = count($graph);
        $made = 0;
        foreach ($pairs as $pair) {
            if ($made >= $target) break;
            if (mt_rand(0, 1)) $pair = [$pair[1], $pair[0]]; // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_mt_rand -- seeded forge: the same seed must give the same universe.
            list($from, $to) = $pair; // remove from -> to, leaving only to -> from
            if (count($graph[$from]) < 2) continue;
            $before = $graph[$from];
            $graph[$from] = array_values(array_diff($graph[$from], [$to]));
            if (self::strongly_connected($graph, $count)) {
                $made++;
            } else {
                $graph[$from] = $before;
            }
        }
        return $made;
    }

    private function assign_nebulae($sectors, $fed) {
        $open = array_filter(array_keys($sectors), function ($id) use ($fed) { return $id > $fed; });
        $seed_count = max(4, min(count(self::NEBULAE), (int) round(count($sectors) / 80)));
        $seed_ids = (array) array_rand(array_flip($open), min($seed_count, count($open)));
        $names = self::NEBULAE;
        shuffle($names);
        $nebula = [];
        foreach ($sectors as $id => $s) {
            if ($id <= $fed) { $nebula[$id] = 'The Imperial Core'; continue; }
            $best = null;
            foreach ($seed_ids as $i => $sid) {
                $d = self::dist2($s, $sectors[$sid]);
                if ($best === null || $d < $best[1]) $best = [$i, $d];
            }
            $nebula[$id] = $names[$best[0] % count($names)];
        }
        return $nebula;
    }

    /**
     * Bulk inserts, 500 rows to a statement. Each table's column list and row placeholders are
     * written out literally so every statement is fully prepared.
     */
    private function insert_rows($table, array $rows) {
        global $wpdb;
        foreach (array_chunk($rows, 500) as $chunk) {
            $args = array_merge([IH_DB::t($table)], ...array_map('array_values', $chunk));
            switch ($table) {
                case 'sectors':
                    IH_DB::query($wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders repeat once per row/column via array_fill(); the argument array is built to match.
                        'INSERT INTO %i (id, x, y, nebula, is_core, beacon) VALUES '
                            . implode(',', array_fill(0, count($chunk), '(%d, %f, %f, %s, %d, %s)')),
                        $args
                    ));
                    break;
                case 'warps':
                    IH_DB::query($wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders repeat once per row/column via array_fill(); the argument array is built to match.
                        'INSERT INTO %i (from_sector, to_sector) VALUES ' . implode(',', array_fill(0, count($chunk), '(%d, %d)')),
                        $args
                    ));
                    break;
                case 'ports':
                    IH_DB::query($wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders repeat once per row/column via array_fill(); the argument array is built to match.
                        'INSERT INTO %i (sector_id, port_name, port_class, ore_qty, ore_max, org_qty, org_max, equ_qty, equ_max, spec_commodity, spec_mode, spec_qty, spec_max) VALUES '
                            . implode(',', array_fill(0, count($chunk), '(%d, %s, %d, %d, %d, %d, %d, %d, %d, %s, %s, %d, %d)')),
                        $args
                    ));
                    break;
                case 'planets':
                    IH_DB::query($wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders repeat once per row/column via array_fill(); the argument array is built to match.
                        'INSERT INTO %i (sector_id, planet_name, planet_class, owner_player_id, fighters, created_at) VALUES '
                            . implode(',', array_fill(0, count($chunk), '(%d, %s, %s, %d, %d, %s)')),
                        $args
                    ));
                    break;
                default:
                    throw new InvalidArgumentException('No bulk insert is defined for that table.');
            }
        }
    }

    private function insert_sectors($sectors, $nebula, $fed) {
        $rows = [];
        foreach ($sectors as $id => $s) {
            $beacon = $id === 1 ? 'Aurelia - Home of the Imperium Hackers Group' : ($id <= $fed ? 'Imperial Core - no attacks, no raids' : '');
            $rows[] = [$id, $s['x'], $s['y'], $nebula[$id], $id <= $fed ? 1 : 0, $beacon];
        }
        $this->insert_rows('sectors', $rows);
    }

    private function insert_warps($graph) {
        $rows = [];
        foreach ($graph as $from => $tos) {
            foreach ($tos as $to) $rows[] = [$from, $to];
        }
        $this->insert_rows('warps', $rows);
        return count($rows);
    }

    /** The Imperial Network Building sits a moderate distance from Aurelia: far enough to be a journey, close enough to reach. */
    private function pick_drydock($dist, $fed) {
        $cands = [];
        foreach ($dist as $id => $d) {
            if ($id > $fed && $d >= 4 && $d <= 8) $cands[] = $id;
        }
        if (!$cands) {
            foreach ($dist as $id => $d) if ($id > $fed) $cands[] = $id;
        }
        return $cands[array_rand($cands)];
    }

    /**
     * System names: a cyber-security in-joke, then a kind of site that tells you at a glance
     * whether it is a DataHouse or a Syndicate. A name already in use gets a node number.
     */
    private static function port_name($class, array &$used) {
        $jokes = ['Zero Day', 'Salted Hash', 'Rainbow Table', 'Null Pointer', 'Buffer Overflow', 'Race Condition', 'Sticky Bit',
            'Cold Boot', 'Root Shell', 'Side Channel', 'Hunter2', 'Bobby Tables', 'Chmod 777', 'Ping of Death', 'Segfault',
            'Heap Spray', 'Off-by-One', 'Stack Smash', 'Kernel Panic', 'Blue Screen', 'Sudo Sandwich', 'Default Password',
            'Admin Admin', 'Password123', 'Expired Cert', 'Self-Signed', 'Unpatched', 'Legacy Mainframe', 'Shadow IT', 'Phish Tank',
            'Spear Phish', 'Watering Hole', 'Evil Twin', 'Rubber Ducky', 'Tailgate', 'Dumpster Dive', 'Sneakernet', 'Air Gap',
            'Honeynet', 'Tarpit', 'Sinkhole', 'Dead Drop', 'Burner Phone', 'Black Hat', 'Grey Hat', 'Red Team', 'Purple Team',
            'Packet Storm', 'Port 31337', 'Localhost', '127 Dot Zero', 'Cron Job', 'Fork Bomb', 'Daemon Row', 'Patch Tuesday',
            'Mimikatz Alley', 'Kerberoast', 'Golden Ticket', 'Pass-the-Hash', 'Credential Stuffing'];
        $datahouse = ['Data Vault', 'Archive', 'Cache', 'Repository', 'Mainframe', 'Server Farm', 'Colo', 'Datacenter', 'Backup Silo', 'Cold Storage'];
        $syndicate = ['Exchange', 'Bazaar', 'Brokerage', 'Collective', 'Cartel', 'Darknet Market', 'Clearinghouse', 'Fence', 'Chop Shop', 'Auction House'];
        $kinds = IH_Ports::kind($class) === 'DataHouse' ? $datahouse : $syndicate;
        $name = $jokes[array_rand($jokes)] . ' ' . $kinds[array_rand($kinds)];
        if (isset($used[$name])) {
            $used[$name]++;
            $name .= ' Node ' . $used[$name];
        } else {
            $used[$name] = 1;
        }
        return $name;
    }

    /**
     * Trading systems all deal in the three data classes. Some also deal in Crypto Vaults: rarer,
     * dearer and stocked in far smaller quantities. They are scarce near Aurelia and more common
     * out on the frontier, so the long hauls are the profitable ones.
     *
     * @param array $dist hop distance from Aurelia, per sector
     */
    private function create_ports($sectors, $drydock, $density, $dist) {
        $no_spec = ['', '', 0, 0];
        $rows = [
            array_merge([1, 'The Imperial Store', IH_Ports::ARMORY, 0, 0, 0, 0, 0, 0], $no_spec),
            array_merge([$drydock, 'The Imperial Network Building', IH_Ports::SHIPYARD, 0, 0, 0, 0, 0, 0], $no_spec),
        ];
        $class_weights = [1 => 15, 2 => 15, 3 => 15, 4 => 12, 5 => 12, 6 => 12, 7 => 9, 8 => 10];
        $specialists = IH_Game::commodities(true);
        $this->specialist_ports = 0;
        $used_names = [];

        // A new hacker needs somewhere to start hacking, so the Imperial Core always holds at least
        // two DataHouses (classes 4-7 sell two or more data classes), whatever the dice say.
        $fed = max(1, min((int) IH_Settings::get('core_sectors'), count($sectors)));
        $core_datahouses = 0;
        foreach (array_keys($sectors) as $id) {
            $seed_core = $id > 1 && $id <= $fed && $id !== $drydock && $core_datahouses < 2;
            if ($id === 1 || $id === $drydock || (!$seed_core && mt_rand(1, 100) > $density)) continue; // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_mt_rand -- seeded forge: the same seed must give the same universe.
            $class = $seed_core ? mt_rand(4, 7) : $this->weighted($class_weights); // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_mt_rand -- seeded forge: the same seed must give the same universe.
            if ($id <= $fed && IH_Ports::kind($class) === 'DataHouse') $core_datahouses++;
            $row = [$id, self::port_name($class, $used_names), $class];
            for ($i = 0; $i < 3; $i++) {
                $max = mt_rand(100, 350) * 10; // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_mt_rand -- seeded forge: the same seed must give the same universe.
                $row[] = (int) ($max * mt_rand(50, 100) / 100); // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_mt_rand -- seeded forge: the same seed must give the same universe.
                $row[] = $max;
            }
            // Roughly 13% of ports near Aurelia, rising to about a third far out.
            $hops = isset($dist[$id]) ? min(20, (int) $dist[$id]) : 10;
            if ($specialists && mt_rand(1, 100) <= 12 + $hops) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_mt_rand -- seeded forge: the same seed must give the same universe.
                $spec_max = mt_rand(8, 40) * 10; // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_mt_rand -- seeded forge: the same seed must give the same universe.
                $row = array_merge($row, [
                    $specialists[array_rand($specialists)],
                    // A DataHouse only ever has Crypto Vaults available; only Syndicates buy them.
                    IH_Ports::kind($class) === 'DataHouse' || mt_rand(0, 1) ? 'S' : 'B', // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_mt_rand -- seeded forge: the same seed must give the same universe.
                    (int) ($spec_max * mt_rand(40, 100) / 100), // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_mt_rand -- seeded forge: the same seed must give the same universe.
                    $spec_max,
                ]);
                $this->specialist_ports++;
            } else {
                $row = array_merge($row, $no_spec);
            }
            $rows[] = $row;
        }
        $this->insert_rows('ports', $rows);
        return count($rows);
    }

    /** Building names: a street-level front, then what it looks like from outside. */
    private static function planet_name() {
        $a = ['Neon', 'Rust', 'Copper', 'Static', 'Glass', 'Concrete', 'Velvet', 'Signal', 'Cobalt', 'Ash', 'Lantern', 'Gutter',
              'Chrome', 'Ozone', 'Midnight', 'Faraday', 'Ratline', 'Overclock', 'Brick', 'Sodium'];
        $b = ['Row', 'Court', 'Arcade', 'Yards', 'Heights', 'Annex', 'Plaza', 'Works', 'Exchange', 'Terrace'];
        $c = ['', '', ' Unit 4', ' East', ' West', ' Basement', ' Tower B', ' Rear'];
        return $a[array_rand($a)] . ' ' . $b[array_rand($b)] . $c[array_rand($c)];
    }

    private function create_planets($open, $density) {
        $now = current_time('mysql');
        $rows = [[1, 'Aurelia Prime', IH_Planets::CROWN_WORLD, 0, 0, $now]];
        $count = min(count($open), (int) round(count($open) * $density / 100));
        if ($count > 0) {
            foreach ((array) array_rand(array_flip($open), $count) as $sid) {
                $rows[] = [$sid, self::planet_name(), IH_Planets::random_class(), 0, 0, $now];
            }
        }
        $this->insert_rows('planets', $rows);
        return count($rows);
    }

    /** @return array[] list of [level, message] where level is ok|warning|error */
    public static function validate() {
        global $wpdb;
        $out = [];
        $sectors = array_map('intval', IH_DB::col($wpdb->prepare('SELECT id FROM %i', IH_DB::t('sectors'))));
        $n = count($sectors);
        if (!$n) return [['error', 'No network exists. Found the network.']];
        $out[] = ['ok', sprintf('%s subnets present.', IH_Game::fmt($n))];

        $graph = IH_Pathfinder::graph();
        $known = array_flip($sectors);
        $dead = 0; $over = 0; $bad = 0;
        foreach ($sectors as $id) {
            $w = isset($graph[$id]) ? $graph[$id] : [];
            if (!$w) $dead++;
            if (count($w) > self::MAX_WARPS) $over++;
            foreach ($w as $to) if (!isset($known[$to])) $bad++;
        }
        $out[] = $dead ? ['error', "$dead subnets have no outgoing routes."] : ['ok', 'Every subnet has at least one outgoing route.'];
        $out[] = $over ? ['warning', "$over subnets have more than " . self::MAX_WARPS . ' routes.'] : ['ok', 'No subnet exceeds ' . self::MAX_WARPS . ' routes.'];
        $out[] = $bad ? ['error', "$bad routes point to missing subnets."] : ['ok', 'All routes lead to real subnets.'];

        $fwd = count(IH_Pathfinder::distances($graph, 1));
        $back = count(IH_Pathfinder::distances(IH_Pathfinder::reverse($graph), 1));
        $out[] = $fwd === $n ? ['ok', 'Every subnet is reachable from Aurelia.'] : ['error', ($n - $fwd) . ' subnets cannot be reached from Aurelia.'];
        $out[] = $back === $n ? ['ok', 'Every subnet can find its way back to Aurelia.'] : ['error', ($n - $back) . ' subnets are one-way traps with no route back to Aurelia.'];

        $classes = IH_DB::results($wpdb->prepare('SELECT port_class, COUNT(*) c FROM %i GROUP BY port_class ORDER BY port_class', IH_DB::t('ports')));
        $parts = [];
        $has = [];
        foreach ($classes as $c) { $parts[] = IH_Ports::class_code($c->port_class) . ': ' . $c->c; $has[(int) $c->port_class] = true; }
        $out[] = ['ok', 'Systems by class - ' . implode(', ', $parts)];
        if (empty($has[IH_Ports::ARMORY])) $out[] = ['error', 'The Imperial Store (class 0) is missing.'];
        if (empty($has[IH_Ports::SHIPYARD])) $out[] = ['error', 'The Imperial Network Building (class 9) is missing.'];
        if (!IH_DB::value($wpdb->prepare('SELECT id FROM %i WHERE planet_class = \'C\'', IH_DB::t('planets')))) $out[] = ['error', 'Aurelia Prime, the Crown building, is missing.'];
        $orphans = (int) IH_DB::value($wpdb->prepare('SELECT COUNT(*) FROM %i p LEFT JOIN %i s ON s.id = p.sector_id WHERE s.id IS NULL', IH_DB::t('players'), IH_DB::t('sectors')));
        if ($orphans) $out[] = ['error', "$orphans hackers are in subnets that do not exist."];
        return $out;
    }

    public static function export() {
        global $wpdb;
        $warps = [];
        foreach (IH_Pathfinder::graph() as $from => $tos) $warps[$from] = $tos;
        return [
            'exported_at' => current_time('mysql'),
            'universe' => get_option('ih_universe'),
            'sectors' => IH_DB::results($wpdb->prepare('SELECT * FROM %i ORDER BY id', IH_DB::t('sectors')), ARRAY_A),
            'warps' => $warps,
            'ports' => IH_DB::results($wpdb->prepare('SELECT * FROM %i ORDER BY sector_id', IH_DB::t('ports')), ARRAY_A),
            'planets' => IH_DB::results($wpdb->prepare('SELECT * FROM %i ORDER BY sector_id', IH_DB::t('planets')), ARRAY_A),
            'fleets' => IH_DB::results($wpdb->prepare('SELECT * FROM %i ORDER BY sector_id', IH_DB::t('fleets')), ARRAY_A),
        ];
    }
}
