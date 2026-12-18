<?php
/**
 * Core helpers shared by every part of the game: table names, settings,
 * game-level exceptions, logging and rank titles.
 */
if (!defined('ABSPATH')) exit;

/**
 * Thrown by services when a player action cannot be completed.
 * The message is shown to the player; $type controls the flash colour.
 *
 * The message is HTML-safe text: wherever one is thrown, every value put into it goes through
 * esc_html() there, so it is safe even if it ever reaches a page uncaught. Where it is shown, it is
 * printed through wp_kses() with no tags allowed, which keeps those entities as they are.
 */
class IH_Game_Exception extends Exception {
    public $type;
    public function __construct($message, $type = 'error') {
        parent::__construct($message);
        $this->type = $type;
    }
}

class IH_DB {
    const TABLES = ['players', 'sectors', 'warps', 'ports', 'planets', 'teams', 'messages', 'fleets', 'explored', 'news', 'admin_log', 'throttle'];

    public static function t($name) {
        global $wpdb;
        return $wpdb->prefix . 'ih_' . $name;
    }

    /*
     * Every query on the game's own tables goes through the methods below, so the two rules that
     * cannot apply to them are answered once, here, with the reason, rather than on every call:
     *
     * - DirectDatabaseQuery: WordPress has no API for a plugin's own tables, so they are queried
     *   directly. These tables are the live game state (credits, turns, stock), and the game's
     *   guarded UPDATEs depend on every read seeing the database as it is now, so they are not put
     *   behind the object cache either.
     * - PreparedSQL / DirectDB on $sql: the SQL arrives already prepared. Every caller writes
     *   IH_DB::row($wpdb->prepare('...%i...', IH_DB::t('players'), ...)), so Plugin Check still
     *   checks each query where it is written, and tests/test-static.php fails if any caller passes
     *   anything other than a $wpdb->prepare() call straight in.
     *
     * Table and column names go in as %i placeholders (WordPress 6.2+), never concatenated.
     */

    /** One row, or null. @param string $sql from $wpdb->prepare() */
    public static function row($sql, $output = OBJECT) {
        global $wpdb;
        return $wpdb->get_row($sql, $output); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- see above: prepared by the caller, live game state.
    }

    /** All rows. @param string $sql from $wpdb->prepare() */
    public static function results($sql, $output = OBJECT) {
        global $wpdb;
        return $wpdb->get_results($sql, $output); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- see above: prepared by the caller, live game state.
    }

    /** One value, or null. @param string $sql from $wpdb->prepare() */
    public static function value($sql) {
        global $wpdb;
        return $wpdb->get_var($sql); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- see above: prepared by the caller, live game state.
    }

    /** One column. @param string $sql from $wpdb->prepare() */
    public static function col($sql) {
        global $wpdb;
        return $wpdb->get_col($sql); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- see above: prepared by the caller, live game state.
    }

    /** A write; rows affected, or false. @param string $sql from $wpdb->prepare() */
    public static function query($sql) {
        global $wpdb;
        return $wpdb->query($sql); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- see above: prepared by the caller, live game state.
    }

    /** $wpdb->insert() on a game table (it escapes the values itself). */
    public static function insert($table, array $data, $format = null) {
        global $wpdb;
        return $wpdb->insert($table, $data, $format); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- see above: the game's own table.
    }

    /** $wpdb->update() on a game table (it escapes the values itself). */
    public static function update($table, array $data, array $where, $format = null, $where_format = null) {
        global $wpdb;
        return $wpdb->update($table, $data, $where, $format, $where_format); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- see above: the game's own table, live game state.
    }

    /** $wpdb->delete() on a game table (it escapes the values itself). */
    public static function delete($table, array $where, $where_format = null) {
        global $wpdb;
        return $wpdb->delete($table, $where, $where_format); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- see above: the game's own table, live game state.
    }

    /** The range of the game's INT(11) columns: scores, counts and stock. */
    const INT_MIN = -2147483648;
    const INT_MAX = 2147483647;

    /*
     * Adding to an INT column without ever rolling over or erroring: the sum is done as BIGINT and
     * pinned to the column's range, written in each query as
     *     %i = LEAST(GREATEST(CAST(%i AS SIGNED) + %d, -2147483648), 2147483647)
     * with the column name passed twice and the amount once. The two numbers are INT_MIN and
     * INT_MAX; tests/test-static.php checks every copy of the expression against them.
     */

    /** The same pin in PHP, for keeping an in-memory copy in step. */
    public static function clamp_int($n) {
        return (int) max(self::INT_MIN, min(self::INT_MAX, (float) $n));
    }
}

class IH_Settings {
    const OPTION = 'ih_settings';

    public static function defaults() {
        return [
            'turns_per_day'        => 75,
            'starting_credits'     => 10000,
            'starting_fighters'    => 30,
            'starting_shields'     => 25,
            'starting_holds'       => 30,
            'move_turn_cost'       => 1,
            'dock_turn_cost'       => 1,
            'attack_turn_cost'     => 1,
            'port_regen_percent'   => 5,
            'datahouse_discount_percent' => 65,
            'fence_percent'        => 50,
            'max_haggle_attempts'  => 3,
            'core_sectors'     => 10,
            'news_retention_days'  => 14,
            'allow_new_players'    => 1,
            'price_fighter'        => 50,
            'price_shield'         => 40,
            'price_hold_base'      => 200,
            'price_worldseed'        => 20000,
            'price_colonist'       => 25,
            'planet_output_percent' => 120,
            'crew_growth_percent'  => 2,
            'price_vending'        => 500,
            'vending_per_1000'     => 1,
            'vending_restock'      => 100,
            'vending_stack_percent' => 10,
            'vending_vault_pays'   => 0,
            'vending_warn_days'    => 3,
            'vending_grace_days'   => 3,
            'vending_desert_percent' => 5,
            'price_nebula_chart'   => 1500,
            'discovery_chance'     => 30,
            'raid_chance'          => 3,
            'detect_chance'        => 5,
            'repeat_free_visits'   => 2,
            'hack_news_chance'     => 60,
            'repeat_detect_step'   => 15,
            'loot_percent'         => 25,
            'team_max_members'     => 6,
            'team_min_active'      => 12,
            'team_active_days'     => 7,
            'siege_hours'          => 24,
            'detect_penalty_percent' => 3,
            'vault_turn_cost'      => 5,
            'vault_detect_chance'  => 70,
            'vault_fine_percent'   => 10,
            'vault_payout_percent' => 25,
            'vault_seed'           => 500,
            'takedown_seize_percent' => 10,
            'bounty_seed'          => 1000,
            'bounty_growth_percent' => 5,
            'raid_strength_percent' => 100,
            'vraxori_regeneration_rate' => 100,
            'syndicate_payment'    => 10000,
            'mail_per_hour'        => 30,
        ];
    }

    /**
     * Ceilings for the percentage settings, so a typo or a heavy hand (1000%) cannot break the
     * economy or the odds. Values above a ceiling are saved at the ceiling. Chances top out at 100;
     * the multipliers that are meant to go above 100 have their own, higher ceilings.
     */
    const MAX = [
        'port_regen_percent'         => 50,
        'datahouse_discount_percent' => 90,
        'fence_percent'              => 100,
        'planet_output_percent'      => 1000,
        'crew_growth_percent'        => 20,
        'vending_desert_percent'     => 50,
        'vending_stack_percent'      => 100,
        'discovery_chance'           => 100,
        'raid_chance'                => 100,
        'detect_chance'              => 80,
        'hack_news_chance'           => 100,
        'repeat_detect_step'         => 80,
        'loot_percent'               => 100,
        'detect_penalty_percent'     => 100,
        'raid_strength_percent'      => 500,
        'vault_detect_chance'        => 95,
        'vault_fine_percent'         => 100,
        'vault_payout_percent'       => 100,
        'takedown_seize_percent'     => 100,
        'bounty_growth_percent'      => 100,
        // Credits, not a percentage: the nightly Imperial Syndicate Payment to every hacker. The
        // ceiling keeps a typo from flooding the economy (or the credits column) overnight.
        'syndicate_payment'          => 50000,
        // Messages, not a percentage: how many private or crew messages a hacker may send an hour.
        'mail_per_hour'              => 1000,
    ];

    /** Ceilings in MAX that are amounts rather than percentages, so the admin page shows no % sign. */
    const PLAIN_CEILINGS = ['syndicate_payment', 'mail_per_hour'];

    /** Whether a setting's ceiling is a percentage. */
    public static function is_percent($key) {
        return isset(self::MAX[$key]) && !in_array($key, self::PLAIN_CEILINGS, true);
    }

    /** Settings that are free text rather than integers. (None at present: every setting is a number.) */
    public static function text_keys() {
        return [];
    }

    public static function all() {
        $saved = get_option(self::OPTION, []);
        return wp_parse_args(is_array($saved) ? $saved : [], self::defaults());
    }

    public static function get($key) {
        $all = self::all();
        return isset($all[$key]) ? $all[$key] : null;
    }

    /** Settings the last update() brought down to their ceiling: [key => ceiling]. */
    public static $capped = [];

    /** Settings the last update() refused because the value was not a whole number of 0 or more; each kept its old value. */
    public static $rejected = [];

    /**
     * A submitted number setting as an int, or null when it is not a whole number of 0 or more.
     * Strict on purpose: (int) would quietly turn "abc" into 0, "-5" into -5 and "1e9" into a
     * billion, so a stray keystroke could zero a price or flood the economy. Up to 18 digits, so
     * the value always fits a PHP int and the BIGINT columns it is added to.
     */
    public static function parse_count($value) {
        if (is_int($value)) return $value >= 0 ? $value : null;
        if (!is_string($value)) return null;
        $value = trim($value);
        return preg_match('/^[0-9]{1,18}$/D', $value) ? (int) $value : null;
    }

    public static function update(array $values) {
        self::$capped = [];
        self::$rejected = [];
        $current = self::all();
        foreach (self::defaults() as $key => $default) {
            if (!array_key_exists($key, $values)) continue;
            if (in_array($key, self::text_keys(), true)) {
                $current[$key] = sanitize_text_field(is_scalar($values[$key]) ? (string) $values[$key] : '');
                continue;
            }
            $n = self::parse_count($values[$key]);
            if ($n === null) {
                self::$rejected[] = $key;
                continue;
            }
            $current[$key] = $n;
            if (isset(self::MAX[$key]) && $current[$key] > self::MAX[$key]) {
                self::$capped[$key] = self::MAX[$key];
                $current[$key] = self::MAX[$key];
            }
        }
        $current['turns_per_day'] = max(1, $current['turns_per_day']);
        $current['vending_vault_pays'] = min(1, (int) $current['vending_vault_pays']);
        update_option(self::OPTION, $current);
        return $current;
    }
}

class IH_Log {
    /** Public Imperial Hacker News item shown to all players. */
    public static function news($type, $message) {
        global $wpdb;
        IH_DB::insert(IH_DB::t('news'), [
            'event_type' => $type,
            'message'    => $message,
            'created_at' => current_time('mysql'),
        ]);
    }

    /** Administrative audit log. */
    public static function admin($type, $message) {
        global $wpdb;
        IH_DB::insert(IH_DB::t('admin_log'), [
            'event_type' => $type,
            'message'    => $message,
            'user_id'    => get_current_user_id(),
            'created_at' => current_time('mysql'),
        ]);
    }

    /** Every security event is stored with this prefix on its type, so it can be listed and purged apart. */
    const SECURITY_PREFIX = 'security_';

    /** The most entries one user can add of one kind an hour; past it, further ones are dropped. */
    const SECURITY_PER_HOUR = 20;

    /** Days security events are kept; daily maintenance deletes older ones. */
    const SECURITY_KEEP_DAYS = 90;

    /**
     * A security event for the sysop: a refused or suspicious request. Shown under Logs, apart from
     * the admin audit trail.
     *
     * What is stored is deliberately thin: the kind of event, a short plain-text description the
     * caller writes, the WordPress user and the connecting IP address. Never pass a password, a
     * nonce, a cookie or a raw posted value in $message: callers describe what happened in their own
     * words. Tags and control characters are stripped and the text is cut to 300 characters anyway.
     *
     * Each user can add at most SECURITY_PER_HOUR entries of one kind an hour, so a script hammering
     * a form cannot fill the table; the cap is approximate (it is only there to bound the log).
     *
     * @param string $type    a short key such as 'nonce_failed'
     * @param string $message what happened, in plain words
     */
    public static function security($type, $message) {
        global $wpdb;
        $type = substr(sanitize_key((string) $type), 0, 50 - strlen(self::SECURITY_PREFIX));
        if ($type === '') return;
        $user = get_current_user_id();
        $cap_key = 'ih_seclog_' . $user . '_' . md5($type);
        $count = (int) get_transient($cap_key);
        if ($count >= self::SECURITY_PER_HOUR) return;
        set_transient($cap_key, $count + 1, HOUR_IN_SECONDS);

        $text = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', wp_strip_all_tags((string) $message));
        $text = mb_substr(trim((string) $text), 0, 300);
        $text .= ' [IP ' . self::client_ip() . ']';
        if ($count + 1 === self::SECURITY_PER_HOUR) $text .= ' Further events of this kind from this user are not logged for an hour.';
        IH_DB::insert(IH_DB::t('admin_log'), [
            'event_type' => self::SECURITY_PREFIX . $type,
            'message'    => $text,
            'user_id'    => $user,
            'created_at' => current_time('mysql'),
        ]);
    }

    /**
     * The connecting address, as the web server saw it. Headers such as X-Forwarded-For are ignored
     * on purpose: any client can write them, so trusting them would let an attacker put any address
     * in the log. Behind a proxy this is the proxy's address, which is at least true.
     */
    public static function client_ip() {
        $ip = isset($_SERVER['REMOTE_ADDR']) && is_string($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : 'unknown';
    }

    /** Daily: security events older than SECURITY_KEEP_DAYS are deleted. @return int rows removed */
    public static function purge_security() {
        global $wpdb;
        $cutoff = gmdate('Y-m-d H:i:s', current_time('timestamp') - self::SECURITY_KEEP_DAYS * DAY_IN_SECONDS);
        return (int) IH_DB::query($wpdb->prepare(
            'DELETE FROM %i WHERE event_type LIKE %s AND created_at < %s', IH_DB::t('admin_log'),
            $wpdb->esc_like(self::SECURITY_PREFIX) . '%', $cutoff
        ));
    }
}

/**
 * Fixed-window rate limits kept in the database, so they hold across requests, processes and
 * servers, and cannot be raced: the check and the count are one guarded UPDATE.
 *
 * A window is a slot of $window seconds counted from the Unix epoch (a 3600-second window starts
 * on the hour). The limit is per window, so a burst straddling the boundary can reach twice the
 * limit across two windows; that is the usual trade for a limit with no race in it.
 */
class IH_Throttle {
    /**
     * Records $n hits against $key if, and only if, that keeps the window within $limit.
     *
     * @param string $key    what is limited, e.g. 'mail:12'; at most 64 characters
     * @param int    $window seconds per window, 60 or more
     * @param int    $limit  hits allowed per window; 0 or less means no limit
     * @param int    $n      hits this request uses
     * @return bool true when allowed (and counted), false when it would go over the limit
     */
    public static function hit($key, $window, $limit, $n = 1) {
        global $wpdb;
        $limit = (int) $limit;
        $n = max(1, (int) $n);
        if ($limit <= 0) return true;
        if ($n > $limit) return false;
        $key = substr((string) $key, 0, 64);
        $window = max(60, (int) $window);
        $bucket = intdiv(time(), $window);
        $t = IH_DB::t('throttle');
        IH_DB::query($wpdb->prepare(
            'INSERT IGNORE INTO %i (throttle_key, bucket, hits, expires_at) VALUES (%s, %d, 0, %d)', $t,
            $key, $bucket, ($bucket + 1) * $window
        ));
        return (bool) IH_DB::query($wpdb->prepare(
            'UPDATE %i SET hits = hits + %d WHERE throttle_key = %s AND bucket = %d AND hits + %d <= %d', $t,
            $n, $key, $bucket, $n, $limit
        ));
    }

    /** Hits recorded against $key in the current window. */
    public static function used($key, $window) {
        global $wpdb;
        $window = max(60, (int) $window);
        return (int) IH_DB::value($wpdb->prepare(
            'SELECT hits FROM %i WHERE throttle_key = %s AND bucket = %d', IH_DB::t('throttle'),
            substr((string) $key, 0, 64), intdiv(time(), $window)
        ));
    }

    /** When the current window for $window seconds ends, as a Unix time. */
    public static function window_ends($window) {
        $window = max(60, (int) $window);
        return (intdiv(time(), $window) + 1) * $window;
    }

    /** Daily: windows that have closed are deleted. @return int rows removed */
    public static function purge() {
        global $wpdb;
        return (int) IH_DB::query($wpdb->prepare('DELETE FROM %i WHERE expires_at < %d', IH_DB::t('throttle'), time()));
    }
}

class IH_Game {
    /**
     * Data classes: the commerce of the net.
     *
     * Every trading system (classes 1-8) handles the three data classes, and the system's class
     * code is its buy/sell stance on them. Crypto Vaults are the one rare find: dearer, swinging
     * further in price, and dealt in by only some systems. 'col' is the system's column prefix
     * for the three classes, while Crypto Vaults live in the system's spec_* columns.
     * 'vol' scales how far the price moves from base as stock or demand changes.
     *
     * The keys are the engine's original column names, kept so the schema stays simple.
     */
    const COMMODITIES = [
        'ore'       => ['label' => 'Private Data',       'short' => 'Class 1', 'base' => 30,  'col' => 'ore', 'vol' => 1.0, 'specialist' => false],
        'organics'  => ['label' => 'Consortium Secrets', 'short' => 'Class 2', 'base' => 50,  'col' => 'org', 'vol' => 1.0, 'specialist' => false],
        'equipment' => ['label' => 'Imperial Data',      'short' => 'Class 3', 'base' => 90,  'col' => 'equ', 'vol' => 1.0, 'specialist' => false],
        'isotopes'  => ['label' => 'Crypto Vaults',      'short' => 'Rare',    'base' => 320, 'col' => '',    'vol' => 1.7, 'specialist' => true],
    ];

    /** @return string[] commodity keys: staples by default, specialists when $specialist is true. */
    public static function commodities($specialist = false) {
        $out = [];
        foreach (self::COMMODITIES as $key => $c) {
            if ((bool) $c['specialist'] === (bool) $specialist) $out[] = $key;
        }
        return $out;
    }

    public static function is_specialist($commodity) {
        return isset(self::COMMODITIES[$commodity]) && !empty(self::COMMODITIES[$commodity]['specialist']);
    }

    /** Experience thresholds and titles, lowest first. */
    const RANKS = [
        0 => 'Vagrant', 2 => 'Script Kiddie', 8 => 'Zapper', 32 => 'Lurker',
        64 => 'Phreaker', 128 => 'Packet Rat', 256 => 'System Cracker', 512 => 'PC Baron',
        1000 => 'Netrunner', 2000 => 'Root Knight', 5000 => 'Shadow Count', 10000 => 'Cipher Lord',
        15000 => 'Duke', 30000 => 'Grand Duke of Data', 65000 => 'Archon of the Net', 130000 => 'Imperial Hacker',
    ];

    /** Names players see for the engine's Room columns. */
    const LEDGER_LABELS = [
        'colonists' => 'Scammers', 'fighters' => 'Security bots', 'shield_points' => 'Honeypots',
        'worldseeds' => 'Shell Companies', 'cargo_holds' => 'Storage', 'vending_machines' => 'Vending machines',
    ];

    /** Display name for a storage/Room column key. */
    public static function label($key) {
        if (isset(self::COMMODITIES[$key])) return self::COMMODITIES[$key]['label'];
        if (isset(self::LEDGER_LABELS[$key])) return self::LEDGER_LABELS[$key];
        return ucfirst(str_replace('_', ' ', $key));
    }

    public static function rank_title($experience) {
        $title = 'Vagrant';
        foreach (self::RANKS as $threshold => $name) {
            if ($experience >= $threshold) $title = $name;
        }
        return $title;
    }

    public static function alignment_label($alignment) {
        if ($alignment >= 1000) return 'Saintly';
        if ($alignment >= 100)  return 'Good';
        if ($alignment > -100)  return 'Neutral';
        if ($alignment > -1000) return 'Evil';
        return 'Notorious';
    }

    public static function universe_exists() {
        global $wpdb;
        return (int) IH_DB::value($wpdb->prepare('SELECT COUNT(*) FROM %i', IH_DB::t('sectors'))) > 0;
    }

    public static function is_core($sector_id) {
        global $wpdb;
        return (bool) IH_DB::value($wpdb->prepare(
            'SELECT is_core FROM %i WHERE id = %d', IH_DB::t('sectors'), $sector_id
        ));
    }

    public static function today() {
        return current_time('Y-m-d');
    }

    /** A subnet number as players see it: three digits, so sector 7 is subnet 007. */
    public static function subnet($id) {
        return sprintf('%03d', (int) $id);
    }

    public static function fmt($n) {
        return number_format_i18n((float) $n);
    }

    /**
     * A random whole number from $min to $max inclusive, for play: raids, finds, combat rolls,
     * haggling. It comes from wp_rand(), PHP's cryptographically secure generator, so no player can
     * predict or steer an outcome. A range that is empty or back to front gives $min, as a range of
     * one would, rather than a surprise. (Universe generation alone uses the seeded mt_rand(): the
     * same seed must forge the same universe.)
     */
    public static function rand($min, $max) {
        $min = (int) $min;
        $max = (int) $max;
        return $max <= $min ? $min : $min + (int) wp_rand(0, $max - $min);
    }

    /** A random fraction from 0 up to (not including) 1, from the same generator as rand(). */
    public static function chance() {
        return wp_rand(0, 999999999) / 1000000000;
    }
}
