<?php
/**
 * Test bootstrap: loads a local WordPress that has this plugin active, then sandboxes the game.
 *
 * Safety (these tests run against a real development site):
 * - Every game table used is a throwaway copy: the table prefix is switched to "ihtest_" before
 *   anything is created, and those tables are dropped when the test ends, however it ends.
 * - Options are shared by every prefix, so the real ih_settings, ih_universe and ih_db_version are
 *   saved first and put back by a shutdown function, even if a test dies part-way.
 * - Test hackers use WordPress user ids 999990-999999 (no real user) unless a test needs a real
 *   administrator, and then only inside the throwaway tables.
 *
 * Point it at your site with the IH_TEST_WP environment variable (the path to wp-load.php);
 * it defaults to the TradeWarsDev Local site. Command line only.
 */
if (PHP_SAPI !== 'cli') exit("CLI only.\n");
if (defined('IH_TEST_BOOT')) return;
define('IH_TEST_BOOT', true);

$_SERVER['HTTP_HOST'] = $_SERVER['SERVER_NAME'] = getenv('IH_TEST_HOST') ?: 'tradewarsdev.local';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['REQUEST_METHOD'] = 'GET';
define('WP_USE_THEMES', false);
$ih_wp = getenv('IH_TEST_WP') ?: 'C:/dev/wordpress-local/tradewarsdev/app/public/wp-load.php';
if (!file_exists($ih_wp)) { fwrite(STDERR, "WordPress not found at $ih_wp (set IH_TEST_WP).\n"); exit(2); }
// Local by Flywheel's MySQL listens on its own port; "localhost" in wp-config uses PHP's default.
ini_set('mysqli.default_port', getenv('IH_TEST_DB_PORT') ?: '10005');
require $ih_wp;
if (!class_exists('IH_Game')) { fwrite(STDERR, "The Imperial Hackers Online plugin is not active on that site.\n"); exit(2); }

// Any PHP notice, warning or deprecation from the plugin is a failure.
set_error_handler(function ($no, $str, $file, $line) {
    if (!(error_reporting() & $no)) return false;   // silenced on purpose with @
    if (stripos($file, 'imperial-hackers-online') !== false || strpos($file, dirname(__DIR__)) === 0) {
        IH_Test::fail("PHP[$no] $str at " . basename($file) . ":$line");
    }
    return false;
});

class IH_Test {
    public static $pass = 0;
    public static $fail = 0;
    private static $saved;
    private static $transients = [];

    /** Switch to throwaway tables and a freshly founded network. */
    public static function sandbox($sectors = 100, $seed = 9, array $settings = []) {
        global $wpdb;
        self::$saved = [$wpdb->prefix, get_option('ih_universe'), get_option('ih_db_version'), get_option(IH_Settings::OPTION),
                        get_option('ih_seized_funds'), get_option('ih_cht_hidden_vault'), get_option('ih_bug_bounty'), get_option('ih_bug_bounty_sector')];
        foreach (range(1, 30) as $id) foreach (['ih_crew_tries_', 'ih_bnotice_'] as $k) self::$transients[$k . $id] = get_transient($k . $id);
        register_shutdown_function([__CLASS__, 'restore']);
        $wpdb->prefix = 'ihtest_';
        $wpdb->suppress_errors(true);
        IH_Installer::install_schema();
        (new IH_Universe_Forge())->generate(['sectors' => $sectors, 'seed' => $seed]);
        update_option(IH_Settings::OPTION, array_merge(IH_Settings::defaults(), ['raid_chance' => 0, 'detect_chance' => 0, 'discovery_chance' => 0], $settings));
    }

    public static function restore() {
        global $wpdb;
        if (!self::$saved) return;
        list($real, $universe, $ver, $settings, $seized, $vault, $bounty, $bounty_at) = self::$saved;
        self::$saved = null;
        $wpdb->prefix = 'ihtest_';
        foreach (IH_DB::TABLES as $t) $wpdb->query('DROP TABLE IF EXISTS ' . IH_DB::t($t));
        $wpdb->prefix = $real;
        update_option('ih_universe', $universe, false);
        update_option('ih_db_version', $ver);
        update_option(IH_Settings::OPTION, $settings);
        foreach (['ih_seized_funds' => $seized, 'ih_cht_hidden_vault' => $vault, 'ih_bug_bounty' => $bounty, 'ih_bug_bounty_sector' => $bounty_at] as $k => $v) { if ($v === false) delete_option($k); else update_option($k, $v, false); }
        // Player-keyed transients: test ids can match real ones, so put back exactly what was there.
        foreach (self::$transients as $key => $value) {
            if ($value === false) delete_transient($key); else set_transient($key, $value, DAY_IN_SECONDS * 30);
        }
        if (get_option(IH_Settings::OPTION) != $settings) { echo "  FAIL real settings were not restored\n"; self::$fail++; }
        self::summary();
    }

    public static function check($name, $ok, $detail = '') {
        if ($ok) { self::$pass++; echo "  ok   $name\n"; }
        else { self::fail($name . ($detail !== '' ? " ($detail)" : '')); }
    }

    public static function fail($what) { self::$fail++; echo "  FAIL $what\n"; }

    /** Expects $fn to throw IH_Game_Exception (a refusal). */
    public static function refused($name, callable $fn) {
        try { $r = $fn(); self::fail("$name: allowed, said " . (is_array($r) ? json_encode($r) : $r)); }
        catch (IH_Game_Exception $e) { self::check($name, true); }
    }

    /** Expects $fn to succeed; returns its result. */
    public static function allowed($name, callable $fn) {
        try { $r = $fn(); self::check($name, true); return $r; }
        catch (IH_Game_Exception $e) { self::fail("$name: refused, said " . $e->getMessage()); return null; }
    }

    public static function hacker($user_id, $name, array $fields = []) {
        global $wpdb;
        IH_Player::create($user_id, $name, '');
        if ($fields) $wpdb->update(IH_DB::t('players'), $fields, ['user_id' => $user_id]);
        return IH_Player::by_user($user_id);
    }

    public static function admin_id() {
        $ids = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID']);
        return (int) $ids[0];
    }

    /** Renders a game page as a fresh request would. */
    public static function page($key, $atts = []) {
        (new ReflectionProperty('IH_Player', 'current'))->setValue(null, false);
        return IH_Shortcodes::render($key, $atts);
    }

    /** Runs a front-end action through the real dispatcher, as a forged form would. */
    public static function action($action, array $post, $p) {
        $_POST = $post;
        try { return (new ReflectionMethod('IH_Actions', 'dispatch'))->invoke(null, $action, $p); }
        finally { $_POST = []; }
    }

    public static function summary() {
        // summary() runs from a shutdown function and exits, which would replace PHP's own exit code
        // of 255 after a fatal error or an uncaught exception, and a test file that died half way
        // would pass. Count that as a failure.
        $last = error_get_last();
        if ($last && in_array($last['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR], true)) {
            self::fail('PHP fatal error, the test file stopped: ' . strtok($last['message'], "\n") . ' at ' . basename($last['file']) . ':' . $last['line']);
        }
        echo sprintf("  -- %d passed, %d failed\n", self::$pass, self::$fail);
        exit(self::$fail ? 1 : 0);
    }
}
