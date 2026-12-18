<?php
/** Seized Funds: detection fines fill the Counter Hack Team vault; cracking it pays a share. */
require __DIR__ . '/bootstrap.php';
global $wpdb;
IH_Test::sandbox(100, 9, ['detect_chance' => 80]);
$T = IH_DB::t('players');
$h = function () { return IH_Player::by_user(999998); };
IH_Test::hacker(999998, 'Vault Cracker');

echo "The pot\n";
IH_Test::check('a new network starts with the 500 seed', IH_Seized::pot() === 500, IH_Seized::pot());
$vault = IH_Seized::vault_sector();
IH_Test::check('the vault is outside the Imperial Core', $vault > 0 && !IH_Game::is_core($vault), $vault);
IH_Test::check('the vault has a region to hint at', IH_Seized::region() !== '');
IH_Test::check('the vault stays put', IH_Seized::vault_sector() === $vault);

$wpdb->update($T, ['credits' => 10000], ['user_id' => 999998]);
// The arithmetic below is clearer without the seed; it is tested on its own at the end.
update_option(IH_Settings::OPTION, array_merge(get_option(IH_Settings::OPTION), ['vault_seed' => 0]));
$caught = '';
for ($i = 0; $i < 50 && $caught === ''; $i++) $caught = IH_Combat::detect($h(), $vault, 'connect');
$fine = 10000 - (int) $h()->credits;
IH_Test::check('a detection fine goes into the pot', $caught !== '' && $fine > 0 && IH_Seized::pot() === $fine, IH_Seized::pot() . " vs fine $fine");

echo "Cracking the vault\n";
$wpdb->update($T, ['sector_id' => $vault, 'turns_remaining' => 100, 'credits' => 1000], ['user_id' => 999998]);
IH_Seized::reset();
$vault = IH_Seized::vault_sector();
$wpdb->update($T, ['sector_id' => $vault], ['user_id' => 999998]);
IH_Test::refused('an empty vault is not worth trying', function () use ($h) { return IH_Seized::crack($h()); });
IH_Test::check('no turns spent on a refusal', (int) $h()->turns_remaining === 100);
IH_Seized::add(100000);
$wpdb->update($T, ['sector_id' => 1], ['user_id' => 999998]);
IH_Test::refused('not from another subnet', function () use ($h) { return IH_Seized::crack($h()); });
$wpdb->update($T, ['sector_id' => $vault], ['user_id' => 999998]);

update_option(IH_Settings::OPTION, array_merge(get_option(IH_Settings::OPTION), ['vault_detect_chance' => 0]));
IH_Test::allowed('crack it when the odds allow', function () use ($h) { return IH_Seized::crack($h()); });
IH_Test::check('the vault moves after a crack', IH_Seized::vault_sector() !== $vault && !IH_Game::is_core(IH_Seized::vault_sector()), IH_Seized::vault_sector());
update_option(IH_Seized::VAULT_OPTION, $vault, false);   // put it back for the tests below
IH_Test::check('the hacker takes 25%', (int) $h()->credits === 1000 + 25000, $h()->credits);
IH_Test::check('the rest stays in the pot', IH_Seized::pot() === 75000, IH_Seized::pot());
IH_Test::check('it costs the turns', (int) $h()->turns_remaining === 100 - (int) IH_Settings::get('vault_turn_cost'));
IH_Test::check('the news reports it', (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . IH_DB::t('news') . " WHERE message LIKE '%cracked the Colonial Counter Hack Team vault%'") === 1);

update_option(IH_Settings::OPTION, array_merge(get_option(IH_Settings::OPTION), ['vault_detect_chance' => 100]));
$before = (int) $h()->credits;
$pot_before = IH_Seized::pot();
// Detection is capped at 95%, and the roll comes from a secure generator nothing can seed, so a
// crack can still succeed 1 time in 20. Put everything back and try again until the hacker is
// caught (40 misses in a row would take 0.05^40 odds).
$caught = '';
for ($try = 0; $try < 40 && $caught === ''; $try++) {
    $wpdb->update($T, ['credits' => $before, 'turns_remaining' => 100, 'sector_id' => $vault], ['user_id' => 999998]);
    update_option(IH_Seized::OPTION, (string) $pot_before, false);
    update_option(IH_Seized::VAULT_OPTION, $vault, false);
    $r = IH_Seized::crack($h());
    if (strpos($r, 'caught you') !== false) $caught = $r;
}
IH_Test::check('get caught at the vault', $caught !== '', $try);
IH_Test::check('getting caught does not move it', IH_Seized::vault_sector() === $vault);
$fine = $before - (int) $h()->credits;
IH_Test::check('the fine is 10% of credits on hand', $fine === (int) round($before * 0.10), $fine);
IH_Test::check('the fine goes into the pot', IH_Seized::pot() === 75000 + $fine, IH_Seized::pot());
IH_Test::check('the vault detection chance is capped at 95%', (int) IH_Settings::update(['vault_detect_chance' => 500])['vault_detect_chance'] === 95);

echo "Takedowns\n";
update_option(IH_Settings::OPTION, array_merge(get_option(IH_Settings::OPTION), ['vault_seed' => 0, 'raid_chance' => 100, 'raid_strength_percent' => 500]));
IH_Seized::reset();
update_option(IH_Seized::VAULT_OPTION, $vault, false);
$far = $vault;
$wpdb->update($T, ['sector_id' => $far, 'credits' => 5000, 'shield_points' => 0], ['user_id' => 999998]);
$msgs = [];
for ($i = 0; $i < 30 && empty($h()->deaths); $i++) { $x = $h(); $msgs = IH_Combat::raid($x); }
IH_Test::check('a Federal raid took the computer', (int) $h()->deaths > 0);
IH_Test::check('the raid confiscated 10% into the pot', (int) $h()->credits === 4500 && IH_Seized::pot() === 500, $h()->credits . ' / ' . IH_Seized::pot());
IH_Test::check('the hacker is told', (bool) preg_grep('/confiscate 500 of your credits/', $msgs));
update_option(IH_Settings::OPTION, array_merge(get_option(IH_Settings::OPTION), ['raid_chance' => 0]));

$F = IH_DB::t('fleets');
$wpdb->query("DELETE FROM $F WHERE sector_id = $far");
$wpdb->insert($F, ['faction' => IH_Factions::REAVER_PIRATES, 'owner_player_id' => 0, 'team_id' => 0, 'sector_id' => $far, 'fighter_count' => 100000, 'fleet_mode' => 'offensive', 'created_at' => current_time('mysql')]);
$wpdb->update($T, ['sector_id' => $far, 'credits' => 1000, 'shield_points' => 0], ['user_id' => 999998]);
$x = $h(); IH_Combat::sector_entry($x);
IH_Test::check('a Counter Hack Team group takedown confiscates too', (int) $h()->credits === 900 && IH_Seized::pot() === 600, $h()->credits . ' / ' . IH_Seized::pot());

$wpdb->query("DELETE FROM $F WHERE sector_id = $far");
IH_Test::hacker(999997, 'Field Owner');
$wpdb->insert($F, ['faction' => '', 'owner_player_id' => IH_Player::by_user(999997)->id, 'team_id' => 0, 'sector_id' => $far, 'fighter_count' => 100000, 'fleet_mode' => 'offensive', 'created_at' => current_time('mysql')]);
$wpdb->update($T, ['sector_id' => $far, 'credits' => 1000, 'shield_points' => 0], ['user_id' => 999998]);
$x = $h(); IH_Combat::sector_entry($x);
IH_Test::check("a rival's honeypot field confiscates nothing", (int) $h()->credits === 1000 && IH_Seized::pot() === 600, $h()->credits . ' / ' . IH_Seized::pot());
$wpdb->query("DELETE FROM $F WHERE sector_id = $far");
$wpdb->update($T, ['sector_id' => $far, 'turns_remaining' => 100], ['user_id' => 999998]);

echo "Pages\n";
$admin = IH_Test::admin_id();
$wpdb->update($T, ['user_id' => $admin], ['user_id' => 999998]);
wp_set_current_user($admin);
$scan = IH_Test::page('computer');
IH_Test::check('the Scanner shows the vault in its subnet', strpos($scan, 'Colonial Counter Hack Team vault') !== false
    // Attribute order is not fixed (the page prints helper HTML through wp_kses()), so match the input either way round.
    && preg_match('/<input(?=[^>]*\\bname="ih_action")(?=[^>]*\\bvalue="crack_vault")[^>]*>/', $scan) === 1);
$wpdb->update($T, ['sector_id' => 1], ['user_id' => $admin]);
IH_Test::check('the Scanner elsewhere does not', strpos(IH_Test::page('computer'), 'crack_vault') === false);
$rk = IH_Test::page('rankings');
IH_Test::check('Rankings show the pot and the region', strpos($rk, 'Seized Funds: <strong>' . IH_Game::fmt(IH_Seized::pot())) !== false && strpos($rk, esc_html(IH_Seized::region())) !== false);
IH_Test::check('Rankings keep the subnet secret', strpos($rk, 'subnet ' . IH_Game::subnet($vault)) === false);
IH_Test::check('the FAQ explains it', strpos(IH_Test::page('faq'), 'What are the Seized Funds') !== false);
$wpdb->update($T, ['user_id' => 999998], ['user_id' => $admin]);

echo "New network\n";
update_option(IH_Settings::OPTION, array_merge(get_option(IH_Settings::OPTION), ['vault_seed' => 500]));
(new IH_Universe_Forge())->generate(['sectors' => 100, 'seed' => 10]);
IH_Test::hacker(999998, 'Seed Taker');
IH_Test::check('founding a new network resets the pot to the seed', IH_Seized::pot() === 500, IH_Seized::pot());
$wpdb->update($T, ['sector_id' => IH_Seized::vault_sector(), 'turns_remaining' => 100, 'credits' => 0, 'landed_planet_id' => 0, 'docked_port_id' => 0], ['user_id' => 999998]);
update_option(IH_Settings::OPTION, array_merge(get_option(IH_Settings::OPTION), ['vault_detect_chance' => 0]));
IH_Test::allowed('crack a vault holding just the seed', function () use ($h) { return IH_Seized::crack($h()); });
IH_Test::check('the seed pays 25% of 500', (int) $h()->credits === 125, $h()->credits);
IH_Test::check('the pot never drops below the seed', IH_Seized::pot() === 500, IH_Seized::pot());
IH_Test::check('compact rankings show the pot too', strpos(IH_Test::page('rankings', ['compact' => '1']), 'Seized Funds: <strong>') !== false);
