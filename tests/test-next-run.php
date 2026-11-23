<?php
/** "Where to hack or buy next": empty storage mixes DataHouses and Syndicates, includes this subnet, and escapes output. */
require __DIR__ . '/bootstrap.php';
global $wpdb;
IH_Test::sandbox(200, 11);
$PT = IH_DB::t('ports');
$p = IH_Test::hacker(999994, 'Next Runner', ['credits' => 50000, 'turns_remaining' => 500]);
$get = function () { return IH_Player::by_user(999994); };

// Chart every subnet so every trading system is a candidate.
IH_Player::chart($p->id, $wpdb->get_col('SELECT sector_id FROM ' . $PT));
$ports = $wpdb->get_results('SELECT * FROM ' . $PT . ' WHERE port_class BETWEEN 1 AND 8');
$syn = null;
foreach ($ports as $port) {
    if (!IH_Ports::is_datahouse($port) && IH_Ports::sells_data($port)) { $syn = $port; break; }
}
if (!$syn) { IH_Test::fail('the test network has a Syndicate that sells a data class'); exit(1); }

// Fill every system's stock so nothing is skipped for want of stock.
$sets = [];
foreach (IH_Game::commodities() as $key) {
    $col = IH_Game::COMMODITIES[$key]['col'];
    $sets[] = "{$col}_qty = {$col}_max";
}
$wpdb->query('UPDATE ' . $PT . ' SET ' . implode(', ', $sets));
foreach (array_keys(IH_Game::COMMODITIES) as $key) $empty[$key] = 0;

echo "Empty storage, connected to a Syndicate\n";
IH_Player::update($get(), array_merge($empty, ['sector_id' => (int) $syn->sector_id, 'docked_port_id' => (int) $syn->id]));
$runs = IH_Ports::runs_for($get(), 8);
$actions = array_column($runs, 'action');
IH_Test::check('suggests something', count($runs) > 0 && count($runs) <= 8, count($runs));
IH_Test::check('never suggests selling', !in_array('sell', $actions, true), json_encode($actions));
IH_Test::check('mixes DataHouses to hack and Syndicates to buy from', in_array('hack', $actions, true) && in_array('buy', $actions, true), json_encode($actions));
IH_Test::check('the Syndicate in this subnet is listed first', !empty($runs[0]['here']) && (int) $runs[0]['port']->id === (int) $syn->id
    && $runs[0]['action'] === 'buy' && $runs[0]['turns'] === 0, json_encode([$runs[0]['port']->id, $runs[0]['here'], $runs[0]['turns']]));
$ok = true;
foreach ($runs as $r) {
    if ($r['action'] !== (IH_Ports::is_datahouse($r['port']) ? 'hack' : 'buy')) $ok = false;
    if (IH_Ports::mode($r['port'], $r['commodity']) !== 'selling' || $r['units'] < 1) $ok = false;
}
IH_Test::check('each row is something the system actually sells, with the right verb', $ok);
$rest = array_values(array_filter($runs, function ($r) { return empty($r['here']); }));
$alternates = count($rest) >= 2 && $rest[0]['action'] !== $rest[1]['action'];
IH_Test::check('the rest take turns between DataHouses and Syndicates', $alternates, json_encode(array_column($rest, 'action')));

echo "Not connected yet\n";
IH_Player::update($get(), ['docked_port_id' => 0]);
$runs = IH_Ports::runs_for($get(), 8);
IH_Test::check('this subnet costs only the connect turn', !empty($runs[0]['here']) && $runs[0]['turns'] === (int) IH_Settings::get('dock_turn_cost'));

echo "Limits\n";
IH_Player::update($get(), ['credits' => 0]);
IH_Test::check('no credits, nothing to buy', IH_Ports::runs_for($get(), 8) === []);
IH_Player::update($get(), ['credits' => 50000]);
IH_Test::check('a silly limit is clamped', count(IH_Ports::runs_for($get(), 100000)) <= 50 && count(IH_Ports::runs_for($get(), -3)) === 1);

echo "Carrying data\n";
$buys = null;
foreach ($ports as $port) {
    foreach (IH_Ports::goods($port) as $key) {
        if (!IH_Game::is_specialist($key) && IH_Ports::mode($port, $key) === 'buying' && (int) $port->sector_id !== (int) $syn->sector_id) { $buys = $key; break 2; }
    }
}
IH_Player::update($get(), [$buys => 5]);
$runs = IH_Ports::runs_for($get(), 8);
IH_Test::check('selling lists only buyers elsewhere', $runs && !array_filter($runs, function ($r) { return $r['action'] !== 'sell' || !empty($r['here']); }));
IH_Player::update($get(), [$buys => 0]);

echo "The page\n";
$wpdb->update($PT, ['port_name' => '<script>alert(1)</script>'], ['id' => (int) $syn->id]);
IH_Player::update($get(), ['docked_port_id' => (int) $syn->id]);
// Pages render for the signed-in WordPress user, so borrow the admin's id inside the throwaway tables.
$admin = IH_Test::admin_id();
$wpdb->update(IH_DB::t('players'), ['user_id' => $admin], ['user_id' => 999994]);
wp_set_current_user($admin);
$html = IH_Test::page('port');
wp_set_current_user(0);
$wpdb->update(IH_DB::t('players'), ['user_id' => 999994], ['user_id' => $admin]);
IH_Test::check('the heading asks where to hack or buy next', strpos($html, 'Where to hack or buy next') !== false);
IH_Test::check('the old heading is gone', strpos($html, 'What to hack or sell next') === false);
IH_Test::check('rows say Hack and Buy', strpos($html, '>Hack</span>') !== false && strpos($html, '>Buy</span>') !== false);
IH_Test::check('a system name is escaped', strpos($html, '<script>alert(1)</script>') === false && strpos($html, '&lt;script&gt;') !== false);
