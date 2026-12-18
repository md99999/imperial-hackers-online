<?php
/** Bug Bounty: hidden, found by routing in, grows daily, moves and resets when found. */
require __DIR__ . '/bootstrap.php';
global $wpdb;
IH_Test::sandbox();
$T = IH_DB::t('players');
$h = function () { return IH_Player::by_user(999998); };
IH_Test::hacker(999998, 'Bounty Hunter');

echo "The bounty\n";
IH_Test::check('a new bounty holds the 1,000 seed', IH_Bounty::pot() === 1000, IH_Bounty::pot());
$at = IH_Bounty::sector();
IH_Test::check('it hides outside the Imperial Core', $at > 0 && !IH_Game::is_core($at), $at);
IH_Test::check('it stays put until found', IH_Bounty::sector() === $at);
IH_Test::check('it never shares the vault subnet', $at !== (int) get_option(IH_Seized::VAULT_OPTION, 0));
IH_Bounty::grow();
IH_Test::check('a day grows it 5%', IH_Bounty::pot() === 1050, IH_Bounty::pot());
IH_Bounty::grow();
IH_Test::check('growth compounds', IH_Bounty::pot() === 1102, IH_Bounty::pot());
update_option(IH_Settings::OPTION, array_merge(get_option(IH_Settings::OPTION), ['bounty_growth_percent' => 9999]));
IH_Test::check('growth is capped at 100% a day', (int) IH_Settings::update(['bounty_growth_percent' => 9999])['bounty_growth_percent'] === 100);
update_option(IH_Settings::OPTION, array_merge(get_option(IH_Settings::OPTION), ['bounty_growth_percent' => 5]));

echo "Finding it\n";
// Routes can be one-way, so start from a subnet that has a route into the bounty's subnet.
$next = (int) $wpdb->get_var($wpdb->prepare('SELECT from_sector FROM %i WHERE to_sector = %d LIMIT 1', IH_DB::t('warps'), $at));
IH_Test::check('some subnet routes into the bounty', $next > 0, $at);
$wpdb->update($T, ['sector_id' => $next, 'credits' => 0, 'turns_remaining' => 50], ['user_id' => 999998]);
// Clear any Counter Hack Team groups out of the bounty's subnet: an attack on arrival is a matter
// of chance, and this test is about the bounty, not the fight.
$wpdb->delete(IH_DB::t('fleets'), ['sector_id' => $at]);
$msgs = IH_Player::move($h(), $at);
IH_Test::check('routing in finds it', (bool) array_filter($msgs, function ($m) { return strpos($m[1], 'discovered a Bug Bounty and took 1,102 credits') !== false; }), json_encode($msgs));
IH_Test::check('the hacker takes all of it', (int) $h()->credits === 1102, $h()->credits);
IH_Test::check('a new one starts at the seed', IH_Bounty::pot() === 1000, IH_Bounty::pot());
IH_Test::check('and hides somewhere else', IH_Bounty::sector() !== $at && !IH_Game::is_core(IH_Bounty::sector()));
IH_Test::check('the news reports it', (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . IH_DB::t('news') . " WHERE message LIKE '%discovered a Bug Bounty%'") === 1);
IH_Test::check('passing through again finds nothing', IH_Bounty::check($h()) === '');

echo "Daily maintenance\n";
$before = IH_Bounty::pot();
(new ReflectionMethod('IH_Maintenance', 'run_daily'))->invoke(null, IH_Game::today());
IH_Test::check('the daily run grows it', IH_Bounty::pot() === (int) floor($before * 1.05), IH_Bounty::pot());

echo "Pages\n";
$admin = IH_Test::admin_id();
$wpdb->update($T, ['user_id' => $admin], ['user_id' => 999998]);
wp_set_current_user($admin);
IH_Test::check('Rankings show the bounty', strpos(IH_Test::page('rankings'), 'Bug Bounty: <strong>' . IH_Game::fmt(IH_Bounty::pot())) !== false);
IH_Test::check('Rankings never show where', strpos(IH_Test::page('rankings'), 'subnet ' . IH_Game::subnet(IH_Bounty::sector())) === false);
IH_Test::check('compact rankings show it', strpos(IH_Test::page('rankings', ['compact' => '1']), 'Bug Bounty: <strong>') !== false);
IH_Test::check('the FAQ explains it', strpos(IH_Test::page('faq'), 'What is the Bug Bounty?') !== false);
$wpdb->update($T, ['user_id' => 999998], ['user_id' => $admin]);

echo "New network\n";
(new IH_Universe_Forge())->generate(['sectors' => 100, 'seed' => 10]);
IH_Test::check('founding a new network resets it to the seed', IH_Bounty::pot() === 1000, IH_Bounty::pot());
