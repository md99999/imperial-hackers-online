<?php
/**
 * Core helpers shared by every part of the game: table names, settings,
 * game-level exceptions, logging and rank titles.
 */
if (!defined('ABSPATH')) exit;

/**
 * Thrown by services when a player action cannot be completed.
 * The message is shown to the player; $type controls the flash colour.
 */
class IH_Game_Exception extends Exception {
    public $type;
    public function __construct($message, $type = 'error') {
        parent::__construct($message);
        $this->type = $type;
    }
}

class IH_DB {
    const TABLES = ['players', 'sectors', 'warps', 'ports', 'planets', 'teams', 'messages', 'fleets', 'explored', 'news', 'admin_log'];

    public static function t($name) {
        global $wpdb;
        return $wpdb->prefix . 'ih_' . $name;
    }

    /** The range of the game's INT(11) columns: scores, counts and stock. */
    const INT_MIN = -2147483648;
    const INT_MAX = 2147483647;

    /**
     * SQL to add a (prepared) amount to an INT column without ever rolling over or erroring: the
     * sum is done as BIGINT and pinned to the column's range. Use as "SET " . IH_DB::add_int('fighters').
     */
    public static function add_int($col) {
        return sprintf('%1$s = LEAST(GREATEST(CAST(%1$s AS SIGNED) + %%d, %2$d), %3$d)', $col, self::INT_MIN, self::INT_MAX);
    }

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
            'syndicate_payment'    => 500,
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
        'syndicate_payment'          => 1000000,
    ];

    /** Ceilings in MAX that are amounts rather than percentages, so the admin page shows no % sign. */
    const PLAIN_CEILINGS = ['syndicate_payment'];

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
        $wpdb->insert(IH_DB::t('news'), [
            'event_type' => $type,
            'message'    => $message,
            'created_at' => current_time('mysql'),
        ]);
    }

    /** Administrative audit log. */
    public static function admin($type, $message) {
        global $wpdb;
        $wpdb->insert(IH_DB::t('admin_log'), [
            'event_type' => $type,
            'message'    => $message,
            'user_id'    => get_current_user_id(),
            'created_at' => current_time('mysql'),
        ]);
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
        return (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . IH_DB::t('sectors')) > 0;
    }

    public static function is_core($sector_id) {
        global $wpdb;
        return (bool) $wpdb->get_var($wpdb->prepare(
            'SELECT is_core FROM ' . IH_DB::t('sectors') . ' WHERE id = %d', $sector_id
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
}
