<?php
/**
 * Forged forms: every request below is something a player could craft by hand. Each one must be
 * refused, or must leave other players' things untouched.
 */
require __DIR__ . '/bootstrap.php';
global $wpdb;
IH_Test::sandbox(100, 9, ['team_min_active' => 0]);
$A  = IH_Test::hacker(999997, 'Attacker');
$V  = IH_Test::hacker(999998, 'Victim');
$Mt = IH_Test::hacker(999999, 'Mate');
$a = function () { return IH_Player::by_user(999997); };
$v = function () { return IH_Player::by_user(999998); };
$m = function () { return IH_Player::by_user(999999); };
$P = IH_DB::t('planets'); $F = IH_DB::t('fleets'); $T = IH_DB::t('players');

$out = (int) $wpdb->get_var('SELECT id FROM ' . IH_DB::t('sectors') . ' WHERE is_core = 0 ORDER BY id DESC LIMIT 1');
$wpdb->query("DELETE FROM $F WHERE sector_id = $out");
$wpdb->insert($P, ['sector_id' => $out, 'planet_name' => 'Victim Vault', 'planet_class' => 'T', 'owner_player_id' => $V->id, 'fighters' => 500, 'bastion_vault' => 50000]);
$vb = $wpdb->insert_id;
$wpdb->update($T, ['sector_id' => $out, 'fighters' => 500, 'shield_points' => 300, 'turns_remaining' => 25, 'credits' => 1000], ['user_id' => 999997]);
$wpdb->update($T, ['sector_id' => $out, 'shield_points' => 300], ['user_id' => 999998]);
IH_Combat::deploy($v(), 100, 'defensive');
$vf = (int) $wpdb->get_var("SELECT id FROM $F WHERE owner_player_id = " . $V->id);
$vault = function () use ($wpdb, $P, $vb) { return (int) $wpdb->get_var("SELECT bastion_vault FROM $P WHERE id = $vb"); };
$field = function () use ($wpdb, $F, $vf) { return $wpdb->get_row("SELECT fighter_count AS fighters, fleet_mode, owner_player_id FROM $F WHERE id = $vf"); };
$start_credits = (int) $v()->credits;

echo "Remote vault\n";
IH_Test::refused("withdraw another hacker's vault remotely", function () use ($a, $vb) { return IH_Test::action('remote_withdraw', ['planet_id' => $vb, 'amount' => '50000'], $a()); });
IH_Test::refused('withdraw a negative amount', function () use ($v, $vb) { return IH_Test::action('remote_withdraw', ['planet_id' => $vb, 'amount' => '-50000'], $v()); });
try { IH_Test::action('remote_withdraw', ['planet_id' => $vb, 'amount' => '99999999999999999999'], $v()); } catch (IH_Game_Exception $e) {}
IH_Test::check('a huge amount never takes more than the vault holds', (int) $v()->credits <= $start_credits + 50000, $v()->credits);
IH_Test::check('vault cannot go negative', $vault() >= 0, $vault());
IH_Test::refused('withdraw-all with no buildings', function () use ($a) { return IH_Test::action('remote_withdraw_all', [], $a()); });

echo "Buildings\n";
$before = $vault();
foreach (['vault withdraw from outside' => ['vault', ['dir' => 'withdraw', 'amount' => '100']],
          'fence toggle from outside'   => ['set_fence', ['on' => '0']],
          'claim from outside'          => ['claim_planet', []]] as $label => $req) {
    IH_Test::refused($label, function () use ($a, $req) { return IH_Test::action($req[0], $req[1], $a()); });
}
try { IH_Test::action('land', ['planet_id' => ['1', '2']], $a()); IH_Test::check('array as building id lands nowhere', (int) $a()->landed_planet_id === 0); }
catch (IH_Game_Exception $e) { IH_Test::check('array as building id refused', true); }
catch (Throwable $e) { IH_Test::fail('array as building id crashed: ' . $e->getMessage()); }
IH_Test::check('victim vault untouched', $vault() === $before, $vault());

echo "Honeypots\n";
$f0 = $field();
IH_Test::refused("take back another hacker's honeypots", function () use ($a, $vf) { return IH_Test::action('recall', ['fleet_id' => $vf, 'qty' => '100'], $a()); });
IH_Test::refused('deploy a negative number', function () use ($a) { return IH_Test::action('deploy', ['qty' => '-100', 'mode' => 'offensive'], $a()); });
try { IH_Test::action('deploy', ['qty' => '10', 'mode' => 'defensive'], $a()); } catch (IH_Game_Exception $e) {}
try { IH_Test::action('deploy', ['qty' => '1', 'mode' => '<script>'], $v()); } catch (IH_Game_Exception $e) {}
$f1 = $field();
IH_Test::check('victim field still belongs to the victim', (int) $f1->owner_player_id === (int) $V->id);
IH_Test::check("victim field never takes the attacker's honeypots", (int) $f1->fighters <= (int) $f0->fighters + 1);
IH_Test::check('bogus mode never stored', in_array($f1->fleet_mode, ['offensive', 'defensive'], true), $f1->fleet_mode);
IH_Test::refused('deploy into a rival-held subnet', function () use ($a) { return IH_Test::action('deploy', ['qty' => '10', 'mode' => 'defensive'], $a()); });

echo "Crews\n";
IH_Test::refused('a 7-character crew password', function () use ($v) { return IH_Test::action('team_create', ['team_name' => 'Short Pass', 'password' => 'secret1'], $v()); });
IH_Test::allowed('create a crew with HTML in its name', function () use ($v) { return IH_Test::action('team_create', ['team_name' => '<b>Evil</b><script>x()</script>', 'password' => 'orbit lantern 42'], $v()); });
$name = (string) $wpdb->get_var('SELECT team_name FROM ' . IH_DB::t('teams'));
IH_Test::check('crew name stored without tags', strpos($name, '<') === false, $name);
$tid = (int) $v()->team_id;
IH_Test::refused('100,000-character password', function () use ($a) { return IH_Test::action('team_create', ['team_name' => 'Long Pass', 'password' => str_repeat('x', 100000)], $a()); });
for ($i = 1; $i <= 6; $i++) { try { IH_Test::action('team_join', ['team_id' => $tid, 'password' => "guess$i"], $a()); } catch (IH_Game_Exception $e) {} }
IH_Test::refused('right password refused after six wrong guesses', function () use ($a, $tid) { return IH_Test::action('team_join', ['team_id' => $tid, 'password' => 'orbit lantern 42'], $a()); });
foreach (['kick as a non-member' => ['team_kick', ['member_id' => $V->id]],
          'make self leader as a non-member' => ['team_captain', ['member_id' => $A->id]],
          'disband as a non-member' => ['team_disband', []],
          'post to a crew as a non-member' => ['team_post', ['message' => 'hi']]] as $label => $req) {
    IH_Test::refused($label, function () use ($a, $req) { return IH_Test::action($req[0], $req[1], $a()); });
}
IH_Test::allowed('mate joins with the password', function () use ($m, $tid) { return IH_Test::action('team_join', ['team_id' => $tid, 'password' => 'orbit lantern 42'], $m()); });
IH_Test::allowed('mate posts a script tag', function () use ($m) { return IH_Test::action('team_post', ['message' => '<img src=x onerror=alert(1)>hello'], $m()); });
$chat = (string) $wpdb->get_var('SELECT message_text FROM ' . IH_DB::t('messages') . " WHERE team_id = $tid AND sender_player_id > 0");
IH_Test::check('crew chat stored without tags', stripos($chat, '<img') === false, $chat);
IH_Test::refused('a member kicks the leader', function () use ($m, $V) { return IH_Test::action('team_kick', ['member_id' => $V->id], $m()); });
IH_Test::refused("a crewmate withdraws the leader's vault remotely", function () use ($m, $vb) { return IH_Test::action('remote_withdraw', ['planet_id' => $vb, 'amount' => '100'], $m()); });

echo "Admin only\n";
wp_set_current_user(0);
$news = (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . IH_DB::t('news'));
IH_Test::refused('post news as a player', function () use ($a) { return IH_Test::action('post_news', ['news' => 'fake sysop news'], $a()); });
IH_Test::refused('broadcast as a player', function () use ($a) { return IH_Test::action('broadcast', ['subject' => 'x', 'message' => 'y'], $a()); });
IH_Test::check('no news written', (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . IH_DB::t('news')) === $news);
IH_Test::refused('unknown action', function () use ($a) { return IH_Test::action('drop_tables', [], $a()); });

echo "Rendering\n";
$admin = IH_Test::admin_id();
$wpdb->update($T, ['user_id' => $admin], ['user_id' => 999998]);
wp_set_current_user($admin);
foreach (['team' => [], 'rankings' => ['by' => 'teams']] as $k => $get) {
    $_GET = $get;
    $raw = IH_Test::page($k);
    $_GET = [];
    IH_Test::check("$k page escapes player text", stripos($raw, '<script>x()') === false && stripos($raw, '<img src=x') === false && stripos($raw, '<b>Evil') === false);
}
