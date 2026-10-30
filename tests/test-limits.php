<?php
/**
 * Edges: page keys that try to pick another file, scores at the top of their range, and symbolic
 * links in the plugin folder.
 */
require __DIR__ . '/bootstrap.php';
global $wpdb;
IH_Test::sandbox();

echo "Page includes\n";
foreach (['../../../wp-config', '..\\..\\wp-config', 'faq/../../x', 'nope', 'FAQ', "faq\0", 'index'] as $k) {
    IH_Test::check('render ' . json_encode($k) . ' is refused', IH_Shortcodes::render($k, []) === '');
}
try { IH_Test::check('render an array key is refused', IH_Shortcodes::render(['faq'], []) === ''); }
catch (Throwable $e) { IH_Test::fail('render an array key crashed: ' . $e->getMessage()); }
IH_Test::check('render "faq" works', strlen(IH_Shortcodes::render('faq', [])) > 1000);
IH_Test::check('render "sector" still works (alias for the scanner)', IH_Shortcodes::render('sector', []) !== '');

echo "Scores at their limits\n";
$wpdb->suppress_errors(true);
$p = IH_Test::hacker(999998, 'Max Score');
$T = IH_DB::t('players'); $P = IH_DB::t('planets');
$wpdb->update($T, ['experience' => 2147483600, 'kills' => 2147483646, 'fighters' => 2147483000, 'alignment' => -2147483600], ['user_id' => 999998]);
$p = IH_Player::by_user(999998);
$wpdb->last_error = '';
IH_Player::add($p, ['experience' => 1000, 'kills' => 5, 'fighters' => 5000, 'alignment' => -500, 'credits' => 1000]);
$r = $wpdb->get_row("SELECT experience, kills, fighters, alignment FROM $T WHERE user_id = 999998");
IH_Test::check('no database error adding past the top', $wpdb->last_error === '', $wpdb->last_error);
IH_Test::check('experience stops at the top', (int) $r->experience === IH_DB::INT_MAX, $r->experience);
IH_Test::check('pwns stop at the top', (int) $r->kills === IH_DB::INT_MAX, $r->kills);
IH_Test::check('security bots stop at the top', (int) $r->fighters === IH_DB::INT_MAX, $r->fighters);
IH_Test::check('alignment stops at the bottom', (int) $r->alignment === IH_DB::INT_MIN, $r->alignment);
IH_Test::check('the in-memory copy matches', (int) $p->experience === IH_DB::INT_MAX, $p->experience);

$wpdb->insert($P, ['sector_id' => 50, 'planet_name' => 'Full Up', 'planet_class' => 'T', 'owner_player_id' => $p->id, 'colonists' => 30000,
    'ore' => 2147483640, 'fighters' => 2147483640, 'shield_points' => 2147483646, 'bastion_level' => 6]);
$id = $wpdb->insert_id;
$wpdb->last_error = '';
for ($h = 0; $h < 24; $h++) IH_Planets::produce();
$b = $wpdb->get_row("SELECT ore, fighters, shield_points FROM $P WHERE id = $id");
IH_Test::check('a day of building output at the top causes no error', $wpdb->last_error === '', $wpdb->last_error);
IH_Test::check('building counters stay in range', (int) $b->ore <= IH_DB::INT_MAX && (int) $b->ore >= 0 && (int) $b->fighters <= IH_DB::INT_MAX && (int) $b->shield_points <= IH_DB::INT_MAX, json_encode($b));

$wpdb->insert(IH_DB::t('teams'), ['team_name' => 'Maxed', 'captain_player_id' => $p->id, 'combat_medals' => IH_DB::INT_MAX]);
$tid = $wpdb->insert_id;
IH_Teams::award_medal($tid);
IH_Test::check('crew pwns stop at the top', (int) $wpdb->get_var('SELECT combat_medals FROM ' . IH_DB::t('teams') . " WHERE id = $tid") === IH_DB::INT_MAX);
try { $nw = IH_Player::net_worth(IH_Player::by_user(999998)); IH_Test::check('net worth of a maxed hacker is a positive number', $nw > 0, $nw); }
catch (Throwable $e) { IH_Test::fail('net worth crashed: ' . $e->getMessage()); }

echo "Symbolic links\n";
// Built in a temporary folder, never the plugin's own, then scanned with the health check's walker.
$tmp = sys_get_temp_dir() . '/ih-symlink-test-' . getmypid();
@mkdir("$tmp/plugin", 0777, true);
@mkdir("$tmp/outside", 0777, true);
file_put_contents("$tmp/outside/secret.txt", 'x');
file_put_contents("$tmp/plugin/real.php", '<?php');
$linked = @symlink("$tmp/outside", "$tmp/plugin/escape");
if (!$linked) {
    echo "  skip this system cannot create symbolic links (Windows needs Developer Mode)\n";
} else {
    $found = [];
    $scan = new ReflectionMethod('IH_Health', 'scan_unexpected');
    $scan->invokeArgs(null, ["$tmp/plugin", '', ['real.php' => 0], &$found, 0]);
    IH_Test::check('a symlinked folder is reported', in_array('escape/', $found, true), json_encode($found));
    IH_Test::check('the scan never follows it outside the plugin', !preg_grep('/secret/', $found), json_encode($found));
    @unlink("$tmp/plugin/escape") || @rmdir("$tmp/plugin/escape");
}
@unlink("$tmp/plugin/real.php"); @unlink("$tmp/outside/secret.txt");
@rmdir("$tmp/plugin"); @rmdir("$tmp/outside"); @rmdir($tmp);
