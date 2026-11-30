<?php
/** Imperial Syndicate Payment: credits to every hacker once a night, never twice, setting validated. */
require __DIR__ . '/bootstrap.php';
global $wpdb;
IH_Test::sandbox();
$T = IH_DB::t('players');
$credits = function ($uid) { return (int) IH_Player::by_user($uid)->credits; };
IH_Test::hacker(999997, 'Syndicate One', ['credits' => 100]);
IH_Test::hacker(999996, 'Syndicate Two', ['credits' => 0]);
$today = IH_Game::today();
$news = function () use ($wpdb) { return (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . IH_DB::t('news') . " WHERE event_type = 'syndicate'"); };

echo "The setting\n";
IH_Test::check('defaults to 10,000', (int) IH_Settings::defaults()['syndicate_payment'] === 10000);
IH_Test::check('the highest allowed (50,000) saves', (int) IH_Settings::update(['syndicate_payment' => '50000'])['syndicate_payment'] === 50000 && !IH_Settings::$capped);
IH_Test::check('a whole number saves', (int) IH_Settings::update(['syndicate_payment' => '750'])['syndicate_payment'] === 750);
foreach (['-5', 'abc', '1e9', '12.5', '0x1F', '', ' 7 7'] as $bad) {
    $saved = IH_Settings::update(['syndicate_payment' => $bad]);
    IH_Test::check("'$bad' is refused and the old value kept", (int) $saved['syndicate_payment'] === 750 && IH_Settings::$rejected === ['syndicate_payment'], $saved['syndicate_payment']);
}
IH_Test::check('an array is refused', (int) IH_Settings::update(['syndicate_payment' => ['1']])['syndicate_payment'] === 750);
IH_Test::check('capped at 50,000', (int) IH_Settings::update(['syndicate_payment' => '50001'])['syndicate_payment'] === 50000
    && IH_Settings::$capped === ['syndicate_payment' => 50000]);
IH_Test::check('a huge value is capped at 50,000', (int) IH_Settings::update(['syndicate_payment' => '999999999'])['syndicate_payment'] === 50000);
IH_Test::check('the ceiling is not a percentage', !IH_Settings::is_percent('syndicate_payment') && IH_Settings::is_percent('loot_percent'));
IH_Settings::update(['syndicate_payment' => '500']);

echo "Paying\n";
$r = IH_Maintenance::syndicate_payment($today);
IH_Test::check('every hacker is paid', $r['ok'] && $r['paid'] === 2, json_encode($r));
IH_Test::check('500 credits each', $credits(999997) === 600 && $credits(999996) === 500, $credits(999997) . '/' . $credits(999996));
IH_Test::check('the news reports it', $news() === 1);
$r = IH_Maintenance::syndicate_payment($today);
IH_Test::check('a second run the same night pays nobody', $r['paid'] === 0 && $credits(999997) === 600, json_encode($r));
IH_Test::check('and adds no news', $news() === 1);
(new ReflectionMethod('IH_Maintenance', 'run_daily'))->invoke(null, $today);
IH_Test::check('a forced daily run the same night pays nobody', $credits(999997) === 600);
IH_Test::hacker(999995, 'Syndicate Late', ['credits' => 0]);
$r = IH_Maintenance::syndicate_payment($today);
IH_Test::check('a retry pays only who was missed', $r['paid'] === 1 && $credits(999995) === 500 && $credits(999997) === 600, json_encode($r));
$tomorrow = date('Y-m-d', strtotime($today . ' +1 day'));
$r = IH_Maintenance::syndicate_payment($tomorrow);
IH_Test::check('the next night pays everyone again', $r['paid'] === 3 && $credits(999997) === 1100, json_encode($r));
IH_Test::check('a bad date pays nobody', IH_Maintenance::syndicate_payment("2026-01-01' OR 1=1 -- ")['paid'] === 0 && $credits(999997) === 1100);

echo "Turned off\n";
IH_Settings::update(['syndicate_payment' => '0']);
$r = IH_Maintenance::syndicate_payment(date('Y-m-d', strtotime($today . ' +2 day')));
IH_Test::check('0 pays nobody', $r['ok'] && $r['paid'] === 0 && $credits(999997) === 1100, json_encode($r));
update_option(IH_Settings::OPTION, array_merge(get_option(IH_Settings::OPTION), ['syndicate_payment' => 'junk']));
$r = IH_Maintenance::syndicate_payment(date('Y-m-d', strtotime($today . ' +3 day')));
IH_Test::check('a corrupted setting fails closed', !$r['ok'] && $r['paid'] === 0 && $credits(999997) === 1100, json_encode($r));
IH_Settings::update(['syndicate_payment' => '500']);

echo "Upgrading from DB version 13\n";
$upgrade = function ($value) {
    update_option(IH_Settings::OPTION, array_merge(get_option(IH_Settings::OPTION), ['syndicate_payment' => $value]));
    update_option('ih_db_version', '13');
    IH_Installer::install_schema();
    return IH_Settings::get('syndicate_payment');
};
IH_Test::check('the old 500 default becomes 10,000', (int) $upgrade(500) === 10000);
IH_Test::check('a value the admin chose is kept', (int) $upgrade(750) === 750);
IH_Test::check('0 (turned off) stays off', (int) $upgrade(0) === 0);
IH_Test::check('a value above the new ceiling comes down to 50,000', (int) $upgrade(1000000) === 50000);
IH_Test::check('the upgrade records the new DB version', get_option('ih_db_version') === IH_DB_VERSION);
update_option(IH_Settings::OPTION, array_merge(get_option(IH_Settings::OPTION), ['syndicate_payment' => 500]));
IH_Installer::install_schema();
IH_Test::check('and does not run again: a 500 set after it stays 500', (int) IH_Settings::get('syndicate_payment') === 500);
update_option(IH_Settings::OPTION, array_merge(get_option(IH_Settings::OPTION), ['syndicate_payment' => 900000]));
$r = IH_Maintenance::syndicate_payment(date('Y-m-d', strtotime($today . ' +4 day')));
IH_Test::check('a stored value above the ceiling pays no more than 50,000', $r['amount'] === 50000, json_encode($r));
IH_Settings::update(['syndicate_payment' => '500']);
