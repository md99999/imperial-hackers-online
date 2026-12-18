<?php
if (!defined('ABSPATH')) exit;

/**
 * Hackers: their computer, storage, Room, turns, movement along routes and raids.
 *
 * The engine still calls a hacker a player, a computer a ship and storage cargo holds. The
 * Room is the player's fighters (security bots), shield_points (honeypots), colonists
 * (scammers) and worldseeds (Shell Companies) columns: none of it takes up storage.
 */
class IH_Player {
    /** Integer columns that may be changed with add(). */
    const COUNTERS = ['fighters', 'shield_points', 'cargo_holds', 'ore', 'organics', 'equipment',
                      'isotopes', 'colonists', 'worldseeds', 'credits', 'experience', 'alignment',
                      'turns_remaining', 'kills', 'deaths', 'hack_left', 'vending_machines'];

    /** How far around Aurelia a new hacker's map reaches. */
    const STARTING_CHART_HOPS = 3;

    private static $current = false;

    /** The logged-in user's hacker, or null. Applies the daily turn reset. */
    public static function current() {
        if (self::$current === false) {
            self::$current = is_user_logged_in() ? self::by_user(get_current_user_id()) : null;
            if (self::$current) {
                global $wpdb;
                IH_DB::update(IH_DB::t('players'), ['last_seen' => current_time('mysql')], ['id' => self::$current->id]);
            }
        }
        return self::$current;
    }

    public static function by_user($user_id) {
        global $wpdb;
        $row = IH_DB::row($wpdb->prepare('SELECT * FROM %i WHERE user_id = %d', IH_DB::t('players'), $user_id));
        return $row ? self::apply_turn_reset($row) : null;
    }

    public static function get($id) {
        global $wpdb;
        $row = IH_DB::row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', IH_DB::t('players'), $id));
        return $row ? self::apply_turn_reset($row) : null;
    }

    public static function refresh($p) {
        $fresh = self::get($p->id);
        if (!$fresh) return $p;
        foreach (get_object_vars($fresh) as $k => $v) $p->$k = $v;
        return $p;
    }

    public static function name($id) {
        global $wpdb;
        $name = IH_DB::value($wpdb->prepare('SELECT alias_name FROM %i WHERE id = %d', IH_DB::t('players'), $id));
        return $name ? $name : 'Unknown';
    }

    /** Turns reset once per calendar day (site timezone). Unused turns do not carry over. */
    private static function apply_turn_reset($p) {
        $today = IH_Game::today();
        if ($p->last_turn_reset !== $today) {
            global $wpdb;
            $turns = (int) IH_Settings::get('turns_per_day');
            IH_DB::query($wpdb->prepare(
                'UPDATE %i SET turns_remaining = %d, last_turn_reset = %s
                 WHERE id = %d AND (last_turn_reset IS NULL OR last_turn_reset <> %s)', IH_DB::t('players'),
                $turns, $today, $p->id, $today
            ));
            $p->turns_remaining = $turns;
            $p->last_turn_reset = $today;
        }
        return $p;
    }

    public static function create($user_id, $alias, $ship_name) {
        global $wpdb;
        $alias = trim(sanitize_text_field($alias));
        $ship_name = trim(sanitize_text_field($ship_name));
        if (!IH_Settings::get('allow_new_players')) throw new IH_Game_Exception('New hacker registration is currently closed.');
        if (!IH_Game::universe_exists()) throw new IH_Game_Exception('The network has not been founded yet. Ask an administrator to found the network.');
        if (self::by_user($user_id)) throw new IH_Game_Exception('You already have a hacker.');
        if (strlen($alias) < 3 || strlen($alias) > 41) throw new IH_Game_Exception('Your hacker name must be 3 to 41 characters.');
        if (self::is_reserved_name($alias)) throw new IH_Game_Exception('That name belongs to the network itself. Choose another.');
        if (IH_DB::value($wpdb->prepare('SELECT id FROM %i WHERE alias_name = %s', IH_DB::t('players'), $alias))) {
            throw new IH_Game_Exception('That hacker name is already taken.');
        }
        if ($ship_name === '') $ship_name = $alias . "'s Rig";
        $s = IH_Settings::all();
        // The WordPress display name is deliberately not copied here. Other players only ever see
        // the hacker name, so the game has no use for it, and the less of it the game table holds
        // the less there is to leak.
        $ok = IH_DB::insert(IH_DB::t('players'), [
            'user_id' => $user_id, 'alias_name' => $alias,
            'ship_name' => mb_substr($ship_name, 0, 41), 'ship_type' => IH_Ships::DEFAULT_TYPE,
            'sector_id' => 1, 'fighters' => $s['starting_fighters'], 'shield_points' => $s['starting_shields'],
            'cargo_holds' => $s['starting_holds'], 'credits' => $s['starting_credits'],
            'turns_remaining' => $s['turns_per_day'], 'last_turn_reset' => IH_Game::today(),
            'created_at' => current_time('mysql'), 'last_seen' => current_time('mysql'),
        ]);
        // A failed insert (most likely a second hacker for the same account, from a double submit:
        // user_id is UNIQUE) must stop here, not carry on with id 0.
        $id = $ok ? (int) $wpdb->insert_id : 0;
        if (!$id) throw new IH_Game_Exception('Your hacker could not be registered. If you already have one, open the game home page.');
        // The name check above and the insert are two statements, so two players could claim the same
        // name at once. The earlier row keeps it; the later one is withdrawn.
        $first = (int) IH_DB::value($wpdb->prepare('SELECT MIN(id) FROM %i WHERE alias_name = %s', IH_DB::t('players'), $alias));
        if ($first && $first !== $id) {
            IH_DB::delete(IH_DB::t('players'), ['id' => $id]);
            throw new IH_Game_Exception('That hacker name was just taken.');
        }
        self::mark_visited($id, 1);
        // New hackers know the neighbourhood: everything within three hops of Aurelia, so the
        // nearest DataHouses and Syndicates are on their map from the start.
        self::chart($id, array_keys(IH_Pathfinder::distances(null, 1, self::STARTING_CHART_HOPS)));
        IH_Log::news('new_player', sprintf('%s has logged on to the Cryptara Prime net as a new hacker.', $alias));
        IH_Messages::system($id, 'Welcome to Cryptara Prime',
            "Welcome, $alias!\n\nYou begin in Aurelia (subnet 001), home of the Imperium Hackers Group. Hack low, sell high: " .
            "connect to a DataHouse that sells a data class cheaply, then route to a Syndicate that buys it. Use the Scanner to " .
            "route to subnets and find systems, and the Map to see what you have charted.\n\nYour computer scans neighbouring subnets " .
            "whenever you arrive. First visits beyond the Imperial Core often turn up caches, abandoned security bots or old " .
            "network maps, but the Federal Security Forces raid hackers out there, so carry honeypots.\n\nYou receive " .
            $s['turns_per_day'] . " turns each day. Following a route and connecting to a system cost turns. Good luck, hacker.");
        self::$current = false;
        return $id;
    }

    /**
     * Names a player may not take, because other players would read them as the game or the sysop
     * speaking: "The Imperium Hackers Group" signs every system message. Compared with case, spaces
     * and punctuation ignored, so "the imperium-hackers group" is caught too.
     */
    public static function is_reserved_name($name) {
        $flat = preg_replace('/[^a-z0-9]/', '', strtolower(remove_accents((string) $name)));
        if ($flat === '') return true;
        if (strpos($flat, 'imperiumhackersgroup') !== false) return true;
        return in_array($flat, ['sysop', 'admin', 'administrator', 'system', 'moderator', 'unknown', 'imperium', 'imperialhackersonline'], true);
    }

    /** Atomically deducts turns or throws. */
    public static function spend_turns($p, $n) {
        if ($n <= 0) return;
        global $wpdb;
        $ok = IH_DB::query($wpdb->prepare(
            'UPDATE %i SET turns_remaining = turns_remaining - %d WHERE id = %d AND turns_remaining >= %d', IH_DB::t('players'),
            $n, $p->id, $n
        ));
        if (!$ok) {
            throw new IH_Game_Exception(sprintf('You need %d turn(s) and have %d left. Turns reset daily.', esc_html($n), esc_html($p->turns_remaining)));
        }
        $p->turns_remaining -= $n;
        if ($p->turns_remaining === 0) {
            IH_Log::news('turns_spent', sprintf('%s has used the last turn of the day.',
                $p->alias_name));
        }
    }

    /**
     * Atomically deducts credits or throws. A price is quantity times unit cost, so a huge quantity
     * can push it past what an integer holds; casting that float back to int would wrap it to
     * zero or below and make the purchase free. Anything that large is refused outright.
     */
    public static function spend_credits($p, $amount) {
        if (!is_numeric($amount) || !is_finite((float) $amount) || (float) $amount >= PHP_INT_MAX) {
            throw new IH_Game_Exception('That costs more credits than exist on Cryptara Prime.');
        }
        $amount = (int) ceil($amount);
        if ($amount <= 0) return;
        global $wpdb;
        $ok = IH_DB::query($wpdb->prepare(
            'UPDATE %i SET credits = credits - %d WHERE id = %d AND credits >= %d', IH_DB::t('players'),
            $amount, $p->id, $amount
        ));
        if (!$ok) throw new IH_Game_Exception(sprintf('That costs %s credits; you only have %s.', esc_html(IH_Game::fmt($amount)), esc_html(IH_Game::fmt($p->credits))));
        $p->credits -= $amount;
    }

    /**
     * Atomically takes things the hacker holds (data, security bots, honeypots, Shell Companies...)
     * or throws. Each column is guarded in the WHERE clause, so two requests fired at once can never
     * both spend the same units: the second one finds too few left and is refused.
     *
     * Use this, never add() with a negative delta, wherever a player chooses to spend something they
     * hold: add() checks nothing, and the in-memory $p it is compared against can be stale.
     *
     * @param object $p
     * @param array  $amounts [column => quantity to take], every quantity greater than zero
     * @param string $message what the player sees when there is not enough
     */
    public static function take($p, array $amounts, $message = 'You do not have that many.') {
        global $wpdb;
        $set_args = [];
        $guard_args = [];
        foreach ($amounts as $col => $qty) {
            if (!in_array($col, self::COUNTERS, true)) throw new IH_Game_Exception('You cannot spend that.');
            $qty = (int) $qty;
            if ($qty <= 0) throw new IH_Game_Exception('Enter a quantity greater than zero.');
            array_push($set_args, $col, $col, $qty);
            array_push($guard_args, $col, $qty);
            $amounts[$col] = $qty;
        }
        if (!$amounts) return;
        // One guarded UPDATE: every column is taken, or (when any is short) none is.
        $ok = IH_DB::query($wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders repeat once per row/column via array_fill(); the argument array is built to match.
            'UPDATE %i SET ' . implode(', ', array_fill(0, count($amounts), '%i = %i - %d'))
                . ' WHERE id = %d AND ' . implode(' AND ', array_fill(0, count($amounts), '%i >= %d')),
            array_merge([IH_DB::t('players')], $set_args, [(int) $p->id], $guard_args)
        ));
        if (!$ok) {
            self::refresh($p);   // show the player what they really have now
            throw new IH_Game_Exception(esc_html($message));
        }
        foreach ($amounts as $col => $qty) $p->$col = (int) $p->$col - $qty;
    }

    /** Adds (or subtracts) values from integer columns, announcing any promotion that results. */
    public static function add($p, array $deltas) {
        global $wpdb;
        $rank_before = isset($deltas['experience']) ? IH_Game::rank_title($p->experience) : null;
        $credits = 0;
        $pinned = [];
        $pinned_args = [];
        foreach ($deltas as $col => $delta) {
            if (!in_array($col, self::COUNTERS, true)) continue;
            // Credits are BIGINT and can never get near its limit; every other counter is an INT
            // and is pinned to its range so a score can never roll over or make the update fail.
            if ($col === 'credits') {
                $credits += (int) $delta;
                $p->$col += (int) $delta;
            } else {
                $pinned[] = $col;
                array_push($pinned_args, $col, $col, (int) $delta);
                $p->$col = IH_DB::clamp_int((int) $p->$col + (int) $delta);
            }
        }
        if ($credits !== 0 || $pinned) {
            IH_DB::query($wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders repeat once per row/column via array_fill(); the argument array is built to match.
                'UPDATE %i SET credits = credits + %d'
                    . implode('', array_fill(0, count($pinned), ', %i = LEAST(GREATEST(CAST(%i AS SIGNED) + %d, -2147483648), 2147483647)'))
                    . ' WHERE id = %d',
                array_merge([IH_DB::t('players'), $credits], $pinned_args, [(int) $p->id])
            ));
        }
        if ($rank_before !== null) {
            $rank_after = IH_Game::rank_title($p->experience);
            if ($rank_after !== $rank_before) {
                IH_Log::news('promotion', sprintf('%s has risen to %s.', $p->alias_name, $rank_after));
                IH_Messages::system($p->id, 'You have been promoted',
                    sprintf('The Imperium Hackers Group has raised you from %s to %s. Congratulations, %s.', $rank_before, $rank_after, $rank_after));
            }
        }
    }

    public static function update($p, array $data) {
        global $wpdb;
        IH_DB::update(IH_DB::t('players'), $data, ['id' => $p->id]);
        foreach ($data as $k => $v) $p->$k = $v;
    }

    /*
     * Map knowledge lives in the explored table. A row means the hacker has CHARTED the subnet
     * (knows its system and buildings, e.g. from a scan, an old network map or a chart);
     * visited = 1 means they have actually routed there.
     */

    /**
     * Records a visit.
     * @return bool true if this is the hacker's first visit to the subnet
     */
    public static function mark_visited($player_id, $sector_id) {
        global $wpdb;
        $t = IH_DB::t('explored');
        $before = IH_DB::value($wpdb->prepare('SELECT visited FROM %i WHERE player_id = %d AND sector_id = %d', $t, $player_id, $sector_id));
        $now = current_time('mysql');
        IH_DB::query($wpdb->prepare(
            'INSERT INTO %i (player_id, sector_id, visited, visited_at) VALUES (%d, %d, 1, %s)
             ON DUPLICATE KEY UPDATE visited = 1, visited_at = COALESCE(visited_at, %s)', $t,
            $player_id, $sector_id, $now, $now
        ));
        return $before === null || (int) $before === 0;
    }

    /**
     * Adds subnets to the hacker's charts without visiting them.
     * @return int how many subnets were newly charted
     */
    public static function chart($player_id, array $sector_ids) {
        global $wpdb;
        $sector_ids = array_unique(array_map('intval', $sector_ids));
        $added = 0;
        foreach (array_chunk($sector_ids, 500) as $chunk) {
            $args = [IH_DB::t('explored')];
            foreach ($chunk as $sid) array_push($args, (int) $player_id, $sid);
            $added += (int) IH_DB::query($wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders repeat once per row/column via array_fill(); the argument array is built to match.
                'INSERT IGNORE INTO %i (player_id, sector_id, visited) VALUES ' . implode(',', array_fill(0, count($chunk), '(%d, %d, 0)')),
                $args
            ));
        }
        return $added;
    }

    /** Subnets the hacker has routed to. */
    public static function visited_ids($player_id) {
        global $wpdb;
        return array_map('intval', IH_DB::col($wpdb->prepare(
            'SELECT sector_id FROM %i WHERE player_id = %d AND visited = 1', IH_DB::t('explored'), $player_id
        )));
    }

    /** Subnets whose contents the hacker knows: visited or charted. */
    public static function charted_ids($player_id) {
        global $wpdb;
        return array_map('intval', IH_DB::col($wpdb->prepare(
            'SELECT sector_id FROM %i WHERE player_id = %d', IH_DB::t('explored'), $player_id
        )));
    }

    /** Arrival routine: log the visit, scan neighbouring subnets, and roll for a discovery on a first visit. */
    public static function arrive($p) {
        $first = self::mark_visited($p->id, $p->sector_id);
        self::chart($p->id, self::warps_from($p->sector_id));
        if (!$first) return [];
        self::report_exploration($p);
        return IH_Discovery::first_visit($p);
    }

    /** Every 50th subnet visited is worth a line in the news. */
    private static function report_exploration($p) {
        global $wpdb;
        $visited = (int) IH_DB::value($wpdb->prepare(
            'SELECT COUNT(*) FROM %i WHERE player_id = %d AND visited = 1', IH_DB::t('explored'), $p->id
        ));
        if ($visited > 0 && $visited % 50 === 0) {
            IH_Log::news('explore', sprintf('%s has now visited %s subnets of the Cryptara Prime net.',
                $p->alias_name, IH_Game::fmt($visited)));
        }
    }

    public static function warps_from($sector_id) {
        global $wpdb;
        return array_map('intval', IH_DB::col($wpdb->prepare(
            'SELECT to_sector FROM %i WHERE from_sector = %d ORDER BY to_sector', IH_DB::t('warps'), $sector_id
        )));
    }

    /**
     * Follows a route to an adjacent subnet.
     * @return array list of [type, message]: discoveries are 'success', combat is 'warning'.
     *               $p->hostile_contact is set when anything attacked the computer.
     */
    public static function move($p, $to) {
        $to = (int) $to;
        if (!in_array($to, self::warps_from($p->sector_id), true)) {
            throw new IH_Game_Exception(sprintf('There is no route from subnet %s to subnet %s.', esc_html(IH_Game::subnet($p->sector_id)), esc_html(IH_Game::subnet($to))));
        }
        self::spend_turns($p, (int) IH_Settings::get('move_turn_cost'));
        $kicked = IH_Combat::detect($p, $to, 'route');
        if ($kicked) {
            // Traced on the way in: the hop is wasted and the hacker stays where they were.
            $p->hostile_contact = true;
            return [['warning', $kicked]];
        }
        self::update($p, ['sector_id' => $to, 'prev_sector_id' => $p->sector_id, 'docked_port_id' => 0, 'landed_planet_id' => 0]);
        $msgs = array_map(function ($m) { return ['success', $m]; }, self::arrive($p));
        $combat = IH_Combat::sector_entry($p);
        if (empty($p->destroyed)) $combat = array_merge($combat, IH_Combat::raid($p));
        $p->hostile_contact = (bool) $combat;
        foreach ($combat as $m) $msgs[] = ['warning', $m];
        if (empty($p->destroyed) && ($bounty = IH_Bounty::check($p))) $msgs[] = ['success', $bounty];
        if (empty($p->destroyed) && ($seen = self::buildings_here($p))) $msgs[] = ['success', $seen];
        return $msgs;
    }

    /**
     * A note of the buildings in the subnet just routed into, so they are not missed by hackers who
     * go straight from system to system. Aurelia Prime is left out: everyone knows where it is.
     */
    public static function buildings_here($p) {
        $names = [];
        foreach (IH_Planets::in_sector($p->sector_id) as $pl) {
            if ($pl->planet_class === IH_Planets::CROWN_WORLD) continue;
            if (IH_Planets::is_friendly($p, $pl)) $who = 'yours';
            elseif (!(int) $pl->owner_player_id) $who = 'unclaimed';
            else $who = 'owned by ' . IH_Planets::owner_label($pl);
            $names[] = sprintf('%s (%s)', $pl->planet_name, $who);
        }
        if (!$names) return '';
        return sprintf('%s in subnet %s: %s. Enter from the Scanner page.',
            count($names) === 1 ? 'Building' : 'Buildings', IH_Game::subnet($p->sector_id), implode(', ', $names));
    }

    /**
     * Auto-Route: follows the shortest route toward $target one hop at a time. Discoveries along
     * the way are reported; it stops early when turns run out or the computer is attacked.
     * @return array list of [type, message]
     */
    public static function autopilot($p, $target) {
        $target = (int) $target;
        $path = IH_Pathfinder::shortestPath(null, (int) $p->sector_id, $target);
        if (!$path) throw new IH_Game_Exception(sprintf('No known route to subnet %s.', esc_html(IH_Game::subnet($target))));
        if (count($path) === 1) throw new IH_Game_Exception('You are already there.');
        $cost = (int) IH_Settings::get('move_turn_cost');
        $msgs = [];
        foreach (array_slice($path, 1) as $next) {
            if ($p->turns_remaining < $cost) {
                $msgs[] = ['warning', sprintf('Auto-Route stopped in subnet %s: out of turns.', IH_Game::subnet($p->sector_id))];
                break;
            }
            $msgs = array_merge($msgs, self::move($p, $next));
            if (!empty($p->hostile_contact)) {
                if (empty($p->destroyed)) $msgs[] = ['warning', sprintf('Auto-Route stopped in subnet %s.', IH_Game::subnet($p->sector_id))];
                break;
            }
        }
        if ((int) $p->sector_id === $target) $msgs[] = ['success', sprintf('Routed into subnet %s.', IH_Game::subnet($target))];
        return $msgs;
    }

    /**
     * Route & Connect, or Route & Enter: Auto-Route to a subnet and, if asked, connect to its
     * system or enter a building on arrival, so a data run or a visit to one of your buildings is
     * one click. Lands the hacker on the page that matches where they ended up.
     *
     * @param  int $land_planet_id a building to enter instead of connecting, when it is still there
     * @return array [messages, page key to redirect to]
     */
    public static function fly($p, $target, $dock = false, $land_planet_id = 0) {
        $msgs = self::autopilot($p, $target);
        $arrived = (int) $p->sector_id === (int) $target;
        if ($land_planet_id) {
            if (!$arrived || !empty($p->destroyed)) return [$msgs, 'sector'];
            try {
                $planet = IH_Planets::land($p, (int) $land_planet_id);
                $msgs[] = ['success', sprintf('Entered %s.', $planet->planet_name)];
                return [$msgs, 'planet'];
            } catch (IH_Game_Exception $e) {
                // Arriving is still worth something, so report why entering failed and stop there.
                $msgs[] = ['warning', $e->getMessage()];
                return [$msgs, 'sector'];
            }
        }
        if (!$dock || !$arrived || !empty($p->destroyed)) {
            return [$msgs, 'sector'];
        }
        $port = IH_Ports::in_sector($p->sector_id);
        if (!$port) {
            $msgs[] = ['warning', 'There is no system in this subnet to connect to.'];
            return [$msgs, 'sector'];
        }
        $cost = (int) IH_Settings::get('dock_turn_cost');
        if ((int) $p->docked_port_id !== (int) $port->id && (int) $p->turns_remaining < $cost) {
            $msgs[] = ['warning', sprintf('You routed into subnet %s but have no turn left to connect to %s.', IH_Game::subnet($p->sector_id), $port->port_name)];
            return [$msgs, 'sector'];
        }
        IH_Ports::dock($p);
        foreach ($p->raid_messages as $m) $msgs[] = ['warning', $m];
        if (!empty($p->destroyed) || !empty($p->kicked)) return [$msgs, 'sector'];
        $msgs[] = ['success', IH_Ports::tool_message($p, $port)];
        return [$msgs, 'port'];
    }

    /** Wipes data from storage. */
    public static function jettison($p, $commodity, $qty) {
        if (!isset(IH_Game::COMMODITIES[$commodity])) throw new IH_Game_Exception('Invalid data class.');
        $qty = min((int) $qty, (int) $p->$commodity);
        if ($qty <= 0) throw new IH_Game_Exception('Nothing to wipe.');
        // Atomic, so storage can never be wiped below zero (which would read as free space).
        self::take($p, [$commodity => $qty], 'That data has already gone from your storage.');
        return sprintf('Wiped %s datacrons of %s from storage.', IH_Game::fmt($qty), IH_Game::label($commodity));
    }

    public static function rename_ship($p, $name) {
        $name = trim(sanitize_text_field($name));
        if ($name === '' || strlen($name) > 41) throw new IH_Game_Exception('Computer names must be 1 to 41 characters.');
        self::update($p, ['ship_name' => $name]);
        return 'Your computer now answers to ' . $name . '.';
    }

    public static function ship($p) {
        return IH_Ships::get($p->ship_type);
    }

    /**
     * What actually defends the computer: the Room's security bots and honeypots, up to the
     * computer type's limits. Anything above the limit waits at Aurelia Prime.
     *
     * @return array [security bots, honeypots]
     */
    /**
     * In a subnet a computer's only defence is its honeypots: security bots are for buildings
     * (and for attacking), never for guarding the computer itself.
     */
    public static function honeypots($p) {
        return min((int) $p->shield_points, (int) self::ship($p)['max_shields']);
    }

    public static function defense($p) {
        $ship = self::ship($p);
        return [min((int) $p->fighters, (int) $ship['max_fighters']), min((int) $p->shield_points, (int) $ship['max_shields'])];
    }

    /** Storage in use: only data takes storage; the Room takes none. */
    public static function holds_used($p) {
        $used = 0;
        foreach (array_keys(IH_Game::COMMODITIES) as $key) $used += (int) $p->$key;
        return $used;
    }

    public static function holds_free($p) {
        return max(0, (int) $p->cargo_holds - self::holds_used($p));
    }

    public static function net_worth($p) {
        global $wpdb;
        $s = IH_Settings::all();
        $ship = self::ship($p);
        $worth = (int) $p->credits
            + $p->fighters * $s['price_fighter'] + $p->shield_points * $s['price_shield']
            + $p->colonists * $s['price_colonist']
            + (int) ($ship['price'] / 2) + $p->worldseeds * $s['price_worldseed']
            + (int) $p->vending_machines * $s['price_vending'];
        foreach (IH_Game::COMMODITIES as $key => $def) $worth += (int) $p->$key * $def['base'];
        $planets = IH_DB::row($wpdb->prepare(
            'SELECT COALESCE(SUM(bastion_vault),0) cr, COALESCE(SUM(fighters),0) f, COALESCE(SUM(colonists),0) col,
                    COALESCE(SUM(shield_points),0) hp, COALESCE(SUM(ore),0) o, COALESCE(SUM(organics),0) g,
                    COALESCE(SUM(equipment),0) e, COALESCE(SUM(vending_machines),0) vm, COALESCE(SUM(vending_fund),0) vf
             FROM %i WHERE owner_player_id = %d', IH_DB::t('planets'), $p->id
        ));
        if ($planets) {
            $worth += $planets->cr + $planets->f * $s['price_fighter'] + $planets->col * $s['price_colonist']
                + $planets->hp * $s['price_shield'] + $planets->o * IH_Game::COMMODITIES['ore']['base']
                + $planets->g * IH_Game::COMMODITIES['organics']['base'] + $planets->e * IH_Game::COMMODITIES['equipment']['base']
                + $planets->vm * $s['price_vending'] + $planets->vf;
        }
        return $worth;
    }

    /**
     * Computer lost, to a raid, a rival or the Colonial Counter Hack Team: exactly like a ship loss in Imperial
     * Barons. The hacker is back in Aurelia on a fresh Scrapdeck 386 and grounded for the day,
     * having lost the computer, its data and the Room. Credits, rank, buildings and everything
     * in them, vaults included, are kept.
     */
    public static function destroy($p, $reason) {
        $s = IH_Settings::all();
        self::update($p, [
            'ship_type' => IH_Ships::DEFAULT_TYPE, 'cargo_holds' => $s['starting_holds'], 'fighters' => 0, 'shield_points' => 0,
            'ore' => 0, 'organics' => 0, 'equipment' => 0, 'isotopes' => 0,
            'colonists' => 0, 'worldseeds' => 0, 'vending_machines' => 0,
            'sector_id' => 1, 'prev_sector_id' => 0, 'docked_port_id' => 0, 'landed_planet_id' => 0,
            'turns_remaining' => 0, 'last_turn_reset' => IH_Game::today(),
        ]);
        self::add($p, ['deaths' => 1]);
        IH_Messages::system($p->id, 'Your computer was lost',
            "$reason\n\nYou slipped away and made it back to Aurelia, where the Imperium Hackers Group set you up with a fresh " .
            "Scrapdeck 386. The data in storage and everything in your Room were lost; the credits you still hold (less any the authorities confiscated), your buildings and your vaults are safe. " .
            "You can hack again tomorrow.");
        IH_Log::news('destroyed', sprintf('%s lost their computer. %s', $p->alias_name, $reason));
    }

    public static function all_active($exclude_id = 0) {
        global $wpdb;
        return IH_DB::results($wpdb->prepare(
            'SELECT id, alias_name FROM %i WHERE id <> %d ORDER BY alias_name', IH_DB::t('players'), $exclude_id
        ));
    }

    /** Other hackers currently in a subnet (not inside a building). */
    public static function in_sector($sector_id, $exclude_id = 0) {
        global $wpdb;
        return IH_DB::results($wpdb->prepare(
            'SELECT * FROM %i WHERE sector_id = %d AND id <> %d AND landed_planet_id = 0 ORDER BY alias_name', IH_DB::t('players'),
            $sector_id, $exclude_id
        ));
    }
}
