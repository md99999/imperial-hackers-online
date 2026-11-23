<?php
/**
 * Core game rules: vending machines feed buildings, crewmates can only add to each other's
 * buildings, a defended building takes a day to capture, and every page renders cleanly.
 */
require __DIR__ . '/bootstrap.php';
global $wpdb;
IH_Test::sandbox(100, 9, ['team_min_active' => 0]);
$P = IH_DB::t('planets'); $T = IH_DB::t('players');
$out = (int) $wpdb->get_var('SELECT id FROM ' . IH_DB::t('sectors') . ' WHERE is_core = 0 ORDER BY id DESC LIMIT 1');
$wpdb->query("UPDATE $P SET colonists = 0");
$wpdb->query('DELETE FROM ' . IH_DB::t('fleets') . " WHERE sector_id = $out");
$o = function () { return IH_Player::by_user(999998); };
$r = function () { return IH_Player::by_user(999999); };
$owner = IH_Test::hacker(999998, 'Owner');
IH_Test::hacker(999999, 'Raider');
$row = function ($id) use ($wpdb, $P) { return $wpdb->get_row("SELECT * FROM $P WHERE id = " . (int) $id); };
$building = function ($name, array $f = []) use ($wpdb, $P, $out, $owner) {
    $wpdb->insert($P, array_merge(['sector_id' => $out, 'planet_name' => $name, 'planet_class' => 'T', 'owner_player_id' => $owner->id, 'created_at' => current_time('mysql')], $f));
    return $wpdb->insert_id;
};

echo "Vending machines\n";
$store = IH_Ports::in_sector(1);
IH_Player::update($o(), ['sector_id' => 1, 'docked_port_id' => $store->id, 'credits' => 20000]);
IH_Test::allowed('buy machines at the Imperial Store', function () use ($o) { return IH_Ports::buy_hardware($o(), 'vending', 12); });
IH_Test::check('machines are in the hold', (int) $o()->vending_machines === 12, $o()->vending_machines);
IH_Test::check('the Network Building sells them too', isset(IH_Ports::hardware_catalog($o(), (object) ['port_class' => IH_Ports::SHIPYARD])['vending']));

$fed   = $building('Well Fed', ['colonists' => 10000, 'vending_machines' => 20, 'vending_fund' => 100000, 'bastion_vault' => 5000]);
$broke = $building('Broke', ['colonists' => 4000, 'vending_machines' => 4, 'vending_fund' => 0, 'bastion_vault' => 99999]);
$v0 = (int) $row($broke)->bastion_vault;
$days = (int) IH_Settings::get('vending_grace_days') + 2;
for ($d = 1; $d <= $days; $d++) { IH_Planets::vending_daily(); IH_Planets::grow(); }
IH_Test::check('a funded building is never short', (int) $row($fed)->vending_short_days === 0);
IH_Test::check('a funded building grows', (int) $row($fed)->colonists > 10000, $row($fed)->colonists);
IH_Test::check('the vault does not pay by default', (int) $row($broke)->bastion_vault === $v0, $row($broke)->bastion_vault);
IH_Test::check('an unfunded building counts short days', (int) $row($broke)->vending_short_days >= $days, $row($broke)->vending_short_days);
IH_Test::check('scammers walk out after the grace days', (int) $row($broke)->colonists < 4000, $row($broke)->colonists);
IH_Test::check('the owner is told', (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . IH_DB::t('messages') . " WHERE recipient_player_id = {$owner->id} AND subject LIKE '%walked out%'") > 0);
IH_Test::check('the news reports it', (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . IH_DB::t('news') . " WHERE event_type = 'vending'") > 0);
IH_Test::check('notices wait for the next visit', count(IH_Planets::take_notices($owner->id)) > 0);

$lvl = $building('Level Four', ['colonists' => 5000, 'vending_machines' => 5, 'bastion_level' => 4]);
IH_Test::check('a level 4 building pays 40% more per machine', IH_Planets::vending_unit_cost($row($lvl)) === 140, IH_Planets::vending_unit_cost($row($lvl)));
IH_Test::check('vault-pays is saved as 0 or 1 only', (int) IH_Settings::update(array_merge(IH_Settings::all(), ['vending_vault_pays' => 7]))['vending_vault_pays'] === 1);
update_option(IH_Settings::OPTION, array_merge(get_option(IH_Settings::OPTION), ['vending_vault_pays' => 0]));
IH_Player::update($o(), ['sector_id' => $out, 'docked_port_id' => 0, 'credits' => 5000]);
IH_Test::refused('a negative contribution', function () use ($o, $broke) { return IH_Planets::vending_contribute($o(), -5, $broke); });
IH_Test::allowed('fund a building from the Buildings list', function () use ($o, $broke) { return IH_Planets::vending_contribute($o(), 2000, $broke); });
IH_Test::check('the fund received it', (int) $row($broke)->vending_fund === 2000, $row($broke)->vending_fund);
IH_Test::refused("fund a stranger's building", function () use ($r, $broke) { return IH_Planets::vending_contribute($r(), 100, $broke); });

echo "Crewmates only add\n";
$hq = $building('Owner HQ', ['fighters' => 500, 'shield_points' => 50, 'ore' => 40, 'bastion_vault' => 9000, 'bastion_level' => 1]);
IH_Teams::create($o(), 'Shared Desk', 'quiet harbor 77');
IH_Teams::join($r(), $o()->team_id, 'quiet harbor 77');
IH_Player::update($r(), ['sector_id' => $out, 'fighters' => 100, 'credits' => 5000]);
IH_Planets::land($r(), $hq);
IH_Test::refused('crewmate removes security bots', function () use ($r) { return IH_Planets::transfer($r(), 'fighters', 'take', 100); });
IH_Test::refused('crewmate downloads data', function () use ($r) { return IH_Planets::transfer($r(), 'ore', 'take', 10); });
IH_Test::refused('crewmate withdraws from the vault', function () use ($r) { return IH_Planets::vault($r(), 'withdraw', 100); });
IH_Test::refused('crewmate turns the fence off', function () use ($r) { return IH_Planets::set_fence($r(), false); });
IH_Test::allowed('crewmate assigns security bots', function () use ($r) { return IH_Planets::transfer($r(), 'fighters', 'leave', 50); });
IH_Test::allowed('crewmate deposits credits', function () use ($r) { return IH_Planets::vault($r(), 'deposit', 1000); });
IH_Test::check('the building only gained', (int) $row($hq)->fighters === 550 && (int) $row($hq)->bastion_vault === 10000, json_encode([$row($hq)->fighters, $row($hq)->bastion_vault]));
IH_Planets::leave($r());
IH_Teams::leave($r());

echo "Sieges\n";
$keep = $building('Guarded', ['fighters' => 40, 'shield_points' => 10, 'bastion_vault' => 9999]);
$wpdb->update($T, ['sector_id' => $out, 'fighters' => 500, 'turns_remaining' => 25, 'ship_type' => 'scrapdeck_386'], ['user_id' => 999999]);
IH_Combat::attack_planet($r(), $keep, IH_Player::defense($r())[0]);
IH_Test::check('the attack clears the defenders and starts a siege', (int) $row($keep)->fighters === 0 && !empty($row($keep)->siege_started_at), json_encode([$row($keep)->fighters, $row($keep)->siege_started_at]));
IH_Planets::land($r(), $keep);
IH_Test::refused('claim on the same day', function () use ($r) { return IH_Planets::claim($r()); });
$wpdb->update($P, ['siege_started_at' => date('Y-m-d H:i:s', current_time('timestamp') - 25 * 3600)], ['id' => $keep]);
IH_Test::allowed('claim after the siege window', function () use ($r) { return IH_Planets::claim($r()); });
IH_Test::check('ownership changed', (int) $row($keep)->owner_player_id === (int) $r()->id);
IH_Planets::leave($r());
$free = $building('Abandoned', ['owner_player_id' => 0]);
IH_Planets::land($r(), $free);
IH_Test::allowed('an unowned building is claimed at once', function () use ($r) { return IH_Planets::claim($r()); });
IH_Planets::leave($r());

echo "Lost haggle locks the data class\n";
// A Syndicate that buys a plain data class, with demand left, so the hacker can sell to it.
$syn = null; $hag = null;
foreach ($wpdb->get_results('SELECT * FROM ' . IH_DB::t('ports') . ' ORDER BY id') as $cand) {
    if (IH_Ports::kind($cand) !== 'Syndicate') continue;
    foreach (IH_Game::commodities() as $k) {
        if (IH_Ports::mode($cand, $k) === 'buying' && IH_Ports::qty($cand, $k) >= 10) { $syn = $cand; $hag = $k; break 2; }
    }
}
IH_Test::check('the test network has a Syndicate that buys data', $syn !== null);
if ($syn) {
    // Haggle transients are keyed by player and port id, which can match a real game's: save and restore them.
    $hkey = 'ih_hag_' . (int) $o()->id . '_' . (int) $syn->id . '_' . $hag;
    $hsaved = [$hkey => get_transient($hkey), $hkey . '_lock' => get_transient($hkey . '_lock')];
    register_shutdown_function(function () use ($hsaved) {
        foreach ($hsaved as $k => $v) { if ($v === false) delete_transient($k); else set_transient($k, $v, HOUR_IN_SECONDS); }
    });
    delete_transient($hkey); delete_transient($hkey . '_lock');
    IH_Player::update($o(), ['sector_id' => $syn->sector_id, 'docked_port_id' => $syn->id, $hag => 20]);
    $greedy = IH_Ports::price($syn, $hag) * 10;
    $max = max(1, (int) IH_Settings::get('max_haggle_attempts'));
    for ($i = 1; $i <= $max; $i++) {
        IH_Test::refused("greedy haggle $i of $max", function () use ($o, $hag, $greedy) { return IH_Ports::trade($o(), $hag, 1, $greedy); });
    }
    IH_Test::check('the class is locked after the last failed haggle', IH_Ports::haggle_locked_minutes($o(), $syn, $hag) > 0);
    IH_Test::refused('sell at the listed price while locked', function () use ($o, $hag) { return IH_Ports::trade($o(), $hag, 1, 0); });
    IH_Test::refused('a forged trade form while locked', function () use ($o, $hag) { return IH_Test::action('trade', ['commodity' => $hag, 'qty' => '1', 'offer' => '0'], $o()); });
    IH_Test::check('nothing was sold while locked', (int) $o()->$hag === 20, $o()->$hag);
    $admin = IH_Test::admin_id();
    $wpdb->update($T, ['user_id' => $admin], ['user_id' => 999998]);
    wp_set_current_user($admin);
    $html = IH_Test::page('port');
    $wpdb->update($T, ['user_id' => 999998], ['user_id' => $admin]);
    IH_Test::check('the Systems page grays out the locked class', strpos($html, 'ih-trade-locked') !== false && strpos($html, 'disabled') !== false);
    delete_transient($hkey . '_lock');
    IH_Test::allowed('trading opens again when the lock ends', function () use ($o, $hag) { return IH_Ports::trade($o(), $hag, 1, 0); });
    IH_Player::update($o(), ['docked_port_id' => 0, 'sector_id' => $out]);
}

echo "Pages\n";
$admin = IH_Test::admin_id();
$wpdb->update($T, ['user_id' => $admin], ['user_id' => 999998]);
wp_set_current_user($admin);
foreach (array_keys(IH_UI::PAGES) as $key) {
    $html = IH_Test::page($key);
    IH_Test::check("$key renders", $html !== '' && !preg_match('/(Warning|Notice|Deprecated|Fatal error):/', $html));
}
$wpdb->update($T, ['user_id' => 999998], ['user_id' => $admin]);
$html = IH_Test::page('rankings', ['compact' => '1']);
IH_Test::check('compact rankings show the logo', strpos($html, 'ih-logo.svg') !== false && strpos($html, 'ih-rankings-compact') !== false);
IH_Test::check('compact rankings with logo="0" leave it off', strpos(IH_Test::page('rankings', ['compact' => '1', 'logo' => '0']), 'ih-logo.svg') === false);
foreach (['gazette', 'faq', 'howto'] as $key) {
    IH_Test::check("compact $key shows the logo", strpos(IH_Test::page($key, ['compact' => '1']), 'ih-logo.svg') !== false);
    IH_Test::check("compact $key with logo=\"0\" leaves it off", strpos(IH_Test::page($key, ['compact' => '1', 'logo' => '0']), 'ih-logo.svg') === false);
}
wp_set_current_user(0);
IH_Test::check('compact home page shows the logo to visitors', strpos(IH_Test::page('dashboard', ['compact' => '1']), 'ih-logo.svg') !== false);
