<?php
/**
 * Crew password changes, the crew join and mail limits, and the security log. Every request is
 * one a player could send by hand; the log must record what happened and never a secret.
 */
require __DIR__ . '/bootstrap.php';
global $wpdb;
IH_Test::sandbox(100, 9, ['team_min_active' => 0, 'mail_per_hour' => 5]);
// The security log caps entries per user and kind an hour with transients keyed by user id, and
// these tests run as user 0: clear the caps so a second run within the hour starts fresh.
$ih_kinds = ['crew_password_failed', 'crew_join_throttled', 'crew_password_changed', 'crew_password_change_failed',
             'crew_password_change_throttled', 'mail_throttled', 'privilege_refused', 'test_markup', 'test_flood', 'nonce_failed'];
$ih_clear = function () use ($ih_kinds) { foreach ($ih_kinds as $k) delete_transient('ih_seclog_0_' . md5($k)); };
$ih_clear();
register_shutdown_function($ih_clear);
$L = IH_Test::hacker(999990, 'Leader');
$G = IH_Test::hacker(999991, 'Guesser');
$M = IH_Test::hacker(999992, 'Member');
$l = function () { return IH_Player::by_user(999990); };
$g = function () { return IH_Player::by_user(999991); };
$m = function () { return IH_Player::by_user(999992); };
$log = function ($type) use ($wpdb) {
    return $wpdb->get_col($wpdb->prepare('SELECT message FROM ' . IH_DB::t('admin_log') . ' WHERE event_type = %s', IH_Log::SECURITY_PREFIX . $type));
};
$all_log = function () use ($wpdb) { return implode("\n", $wpdb->get_col('SELECT message FROM ' . IH_DB::t('admin_log'))); };

echo "Crew password rule\n";
IH_Test::refused('form a crew with a 9-character password', function () use ($l) { return IH_Test::action('team_create', ['team_name' => 'Night Owls', 'password' => 'nine char'], $l()); });
IH_Test::refused('form a crew with a common password', function () use ($l) { return IH_Test::action('team_create', ['team_name' => 'Night Owls', 'password' => 'password123'], $l()); });
IH_Test::refused('form a crew whose password contains its name', function () use ($l) { return IH_Test::action('team_create', ['team_name' => 'Night Owls', 'password' => 'night owls rule'], $l()); });
IH_Test::allowed('form a crew with a passphrase', function () use ($l) { return IH_Test::action('team_create', ['team_name' => 'Night Owls', 'password' => 'copper kettle rain'], $l()); });
$tid = (int) $l()->team_id;
$hash = (string) $wpdb->get_var($wpdb->prepare('SELECT password_hash FROM ' . IH_DB::t('teams') . ' WHERE id = %d', $tid));
IH_Test::check('the password is stored hashed', $hash !== '' && strpos($hash, 'copper') === false);

echo "Existing crews keep working\n";
$wpdb->update(IH_DB::t('teams'), ['password_hash' => wp_hash_password('old4')], ['id' => $tid]);
IH_Test::allowed('a member joins with a short password set before the rule', function () use ($m, $tid) { return IH_Test::action('team_join', ['team_id' => $tid, 'password' => 'old4'], $m()); });

echo "Changing the password\n";
IH_Test::refused('a member who is not the leader', function () use ($m) { return IH_Test::action('team_password', ['current_password' => 'old4', 'new_password' => 'brass lantern sky'], $m()); });
IH_Test::refused('the wrong current password', function () use ($l) { return IH_Test::action('team_password', ['current_password' => 'nope', 'new_password' => 'brass lantern sky'], $l()); });
IH_Test::refused('a new password that breaks the rule', function () use ($l) { return IH_Test::action('team_password', ['current_password' => 'old4', 'new_password' => 'short'], $l()); });
IH_Test::refused('an array posted as the new password', function () use ($l) { return IH_Test::action('team_password', ['current_password' => 'old4', 'new_password' => ['brass lantern sky']], $l()); });
IH_Test::allowed('the leader changes it', function () use ($l) { return IH_Test::action('team_password', ['current_password' => 'old4', 'new_password' => 'brass lantern sky'], $l()); });
IH_Test::check('the member is still in the crew', (int) $m()->team_id === $tid);
IH_Test::check('the change is logged', count($log('crew_password_changed')) === 1);

echo "Crew join limit\n";
for ($i = 1; $i <= IH_Teams::JOIN_TRIES_PER_HOUR; $i++) { try { IH_Test::action('team_join', ['team_id' => $tid, 'password' => "wrong guess $i"], $g()); } catch (IH_Game_Exception $e) {} }
IH_Test::refused('the right password after the limit', function () use ($g, $tid) { return IH_Test::action('team_join', ['team_id' => $tid, 'password' => 'brass lantern sky'], $g()); });
IH_Test::check('the guesser is not in the crew', (int) $g()->team_id === 0);
IH_Test::check('each wrong guess is logged', count($log('crew_password_failed')) === IH_Teams::JOIN_TRIES_PER_HOUR, count($log('crew_password_failed')));
IH_Test::check('hitting the limit is logged', count($log('crew_join_throttled')) >= 1);

echo "Mail limit\n";
$wpdb->update(IH_DB::t('players'), ['team_id' => 0], ['id' => $g()->id]);
for ($i = 1; $i <= 5; $i++) IH_Test::allowed("message $i of 5", function () use ($g, $L, $i) { return IH_Test::action('send_message', ['recipient_id' => $L->id, 'subject' => "hi $i", 'message' => 'hello'], $g()); });
IH_Test::refused('message 6 in the hour', function () use ($g, $L) { return IH_Test::action('send_message', ['recipient_id' => $L->id, 'subject' => 'six', 'message' => 'hello'], $g()); });
$inbox = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . IH_DB::t('messages') . ' WHERE sender_player_id = %d', $g()->id));
IH_Test::check('only 5 messages were delivered', $inbox === 5, $inbox);
IH_Test::check('hitting the mail limit is logged', count($log('mail_throttled')) >= 1);
IH_Test::check('a refused message is not counted', IH_Throttle::used('mail:' . (int) $g()->id, HOUR_IN_SECONDS) === 5);
IH_Test::allowed('crew channel post within the limit', function () use ($m) { return IH_Test::action('team_post', ['message' => 'crew hello'], $m()); });
update_option(IH_Settings::OPTION, array_merge(IH_Settings::all(), ['mail_per_hour' => 0]));
IH_Test::allowed('no limit when the setting is 0', function () use ($g, $L) { return IH_Test::action('send_message', ['recipient_id' => $L->id, 'subject' => 'free', 'message' => 'hello'], $g()); });

echo "Throttle\n";
IH_Test::check('a hit within the limit is allowed', IH_Throttle::hit('test:a', 3600, 3, 2));
IH_Test::check('a hit that would pass the limit is refused', !IH_Throttle::hit('test:a', 3600, 3, 2));
IH_Test::check('the refused hit is not counted', IH_Throttle::used('test:a', 3600) === 2);
IH_Test::check('more hits than the limit in one go are refused', !IH_Throttle::hit('test:b', 3600, 3, 4));
IH_Test::check('a limit of 0 means no limit', IH_Throttle::hit('test:c', 3600, 0, 50));

echo "Security log\n";
wp_set_current_user(0);
IH_Test::refused('a player posts sysop news', function () use ($g) { return IH_Test::action('post_news', ['news' => 'fake'], $g()); });
IH_Test::check('the refused sysop action is logged', count($log('privilege_refused')) >= 1);
$text = $all_log();
foreach (['copper kettle rain', 'brass lantern sky', 'old4', 'wrong guess'] as $secret) {
    IH_Test::check("no password in the log ($secret)", stripos($text, $secret) === false);
}
IH_Test::check('entries carry an IP field', strpos($text, '[IP ') !== false);
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
$_SERVER['HTTP_X_FORWARDED_FOR'] = '6.6.6.6';
IH_Test::check('the IP is the connecting address, not a forwarded header', IH_Log::client_ip() === '203.0.113.9');
$_SERVER['REMOTE_ADDR'] = '<script>';
IH_Test::check('a malformed address is logged as unknown', IH_Log::client_ip() === 'unknown');
IH_Log::security('test_markup', "<b>bold</b>\nline\x07two " . str_repeat('x', 500));
$row = (string) $wpdb->get_var('SELECT message FROM ' . IH_DB::t('admin_log') . " WHERE event_type = 'security_test_markup'");
IH_Test::check('tags and control characters are stripped', strpos($row, '<') === false && strpos($row, "\n") === false && strpos($row, "\x07") === false, $row);
IH_Test::check('the message is cut short', mb_strlen($row) < 400, (string) mb_strlen($row));
for ($i = 0; $i < IH_Log::SECURITY_PER_HOUR + 10; $i++) IH_Log::security('test_flood', 'flood');
$flood = count($log('test_flood'));
IH_Test::check('one user cannot flood the log', $flood === IH_Log::SECURITY_PER_HOUR, (string) $flood);

echo "Purges\n";
$wpdb->insert(IH_DB::t('admin_log'), ['event_type' => 'security_old', 'message' => 'old', 'user_id' => 0, 'created_at' => '2000-01-01 00:00:00']);
$wpdb->insert(IH_DB::t('admin_log'), ['event_type' => 'settings', 'message' => 'old audit', 'user_id' => 0, 'created_at' => '2000-01-01 00:00:00']);
IH_Log::purge_security();
IH_Test::check('old security events are purged', !$log('old'));
IH_Test::check('the admin audit trail is kept', (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . IH_DB::t('admin_log') . " WHERE event_type = 'settings'") === 1);
$wpdb->insert(IH_DB::t('throttle'), ['throttle_key' => 'test:old', 'bucket' => 1, 'hits' => 9, 'expires_at' => 1]);
IH_Throttle::purge();
IH_Test::check('closed throttle windows are purged', !(int) $wpdb->get_var('SELECT COUNT(*) FROM ' . IH_DB::t('throttle') . " WHERE throttle_key = 'test:old'"));

echo "Stale copies (two requests at once)\n";
$wpdb->update(IH_DB::t('players'), ['organics' => 50, 'worldseeds' => 1], ['id' => $g()->id]);
$first = $g(); $second = $g();
IH_Test::allowed('first request wipes 50 datacrons', function () use ($first) { return IH_Player::jettison($first, 'organics', 50); });
IH_Test::refused('second request, holding the same stale copy, wipes them again', function () use ($second) { return IH_Player::jettison($second, 'organics', 50); });
IH_Test::check('storage never goes below zero', (int) $g()->organics === 0, (string) $g()->organics);
$first = $g(); $second = $g();
IH_Test::allowed('take the only Shell Company', function () use ($first) { IH_Player::take($first, ['worldseeds' => 1]); return 'ok'; });
IH_Test::refused('take it again from a stale copy', function () use ($second) { IH_Player::take($second, ['worldseeds' => 1]); return 'ok'; });
IH_Test::check('Shell Companies never go below zero', (int) $g()->worldseeds === 0, (string) $g()->worldseeds);
IH_Test::refused('take a column that is not a counter', function () use ($g) { IH_Player::take($g(), ['user_id' => 1]); return 'ok'; });
IH_Test::refused('take a negative amount', function () use ($g) { IH_Player::take($g(), ['credits' => -100]); return 'ok'; });
