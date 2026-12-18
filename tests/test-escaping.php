<?php
/**
 * Behaviour behind the Plugin Check fixes, run against WordPress: what the escaping, the SQL
 * builders, the random numbers and the .github health check actually do.
 */
require __DIR__ . '/bootstrap.php';
global $wpdb;
IH_Test::sandbox(100, 9);
$T = IH_DB::t('players');
IH_Test::hacker(999990, 'Escaper');
$h = function () { return IH_Player::by_user(999990); };

echo "Helper HTML through wp_kses()\n";
$allowed = IH_UI::allowed_html();
$btn = IH_UI::button('move', 'Go <script>alert(1)</script>', ['to' => 5], 'ih-btn-small', 'Really "go"? <b>x</b>');
$kept = wp_kses($btn, $allowed);
IH_Test::check('a button survives the allowlist whole', $kept === wp_kses($kept, $allowed)
    && preg_match('/<form[^>]*method="post"/', $kept) && strpos($kept, '</form>') !== false);
IH_Test::check('its action, nonce and fields survive', preg_match('/<input(?=[^>]*name="ih_action")(?=[^>]*value="move")/', $kept)
    && preg_match('/<input(?=[^>]*name="ih_nonce")(?=[^>]*value="[0-9a-f]{10}")/', $kept)
    && preg_match('/<input(?=[^>]*name="to")(?=[^>]*value="5")/', $kept));
IH_Test::check('its confirmation survives', strpos($kept, 'data-confirm="Really &quot;go&quot;? &lt;b&gt;x&lt;/b&gt;"') !== false, $kept);
IH_Test::check('a label cannot carry a script', stripos($kept, '<script') === false && strpos($kept, '&lt;script&gt;') !== false);
$evil = '<span onclick="steal()" style="x" class="ih-good">ok</span><script>bad()</script><a href="javascript:bad()">x</a><iframe src="//x"></iframe>';
$clean = wp_kses($evil, $allowed);
IH_Test::check('the allowlist drops event handlers and styles', stripos($clean, 'onclick') === false && stripos($clean, 'style=') === false, $clean);
IH_Test::check('the allowlist drops scripts and iframes', stripos($clean, '<script') === false && stripos($clean, '<iframe') === false, $clean);
IH_Test::check('the allowlist drops javascript: links', stripos($clean, 'javascript:') === false, $clean);
IH_Test::check('the allowlist keeps the class it allows', strpos($clean, 'class="ih-good"') !== false, $clean);
$badges = IH_UI::rating_badge(['level' => 2, 'label' => 'Fair'], 'tip "x"') . IH_UI::risk_badge(['level' => 3, 'label' => 'High']);
IH_Test::check('badges come through unchanged apart from attribute order', wp_kses($badges, $allowed) === wp_kses(wp_kses($badges, $allowed), $allowed)
    && substr_count(wp_kses($badges, $allowed), '&#9679;') === 5);

echo "Flash notices and exception messages\n";
// A game exception escapes the values in its message where it is thrown; the flash prints with
// wp_kses(..., []) so that is not escaped a second time, and anything that is markup goes.
wp_set_current_user(0);
delete_transient('ih_flash_0');
IH_UI::flash('error', 'Tom &amp; Jerry\'s <b>bold</b> & co');
$html = IH_UI::render_flashes();
IH_Test::check('an escaped entity is not escaped twice', strpos($html, 'Tom &amp; Jerry') !== false && strpos($html, '&amp;amp;') === false, $html);
IH_Test::check('markup in a message is stripped', strpos($html, '<b>') === false, $html);
IH_Test::check('a bare & is encoded', strpos($html, ' &amp; co') !== false, $html);
IH_UI::flash('error', 'line one' . "\n" . 'line two <script>x()</script>');
$html = IH_UI::render_flashes();
IH_Test::check('line breaks are kept and scripts are not', strpos($html, 'line one<br />') !== false && stripos($html, '<script') === false, $html);
$e = null;
try { IH_Player::spend_credits($h(), PHP_INT_MAX); } catch (IH_Game_Exception $x) { $e = $x; }
IH_Test::check('a game exception message carries only safe text', $e && $e->getMessage() === wp_kses($e->getMessage(), []) && strpos($e->getMessage(), '<') === false);

echo "Admin forms\n";
if (!class_exists('IH_Admin')) require_once IH_PATH . 'admin/class-ih-admin.php';
ob_start();
IH_Admin::print_form_open('player_delete', 'Delete "x"? </form><script>bad()</script>', 'margin:0');
$form = ob_get_clean();
IH_Test::check('the confirm text cannot break out of its attribute', stripos($form, '<script') === false && substr_count($form, '<form') === 1 && strpos($form, '</form>') === false, $form);
IH_Test::check('the confirm question is still asked', (bool) preg_match('/onsubmit="return confirm\([^"]*Delete[^"]*\);"/', $form), $form);
IH_Test::check('the admin nonce is printed', (bool) preg_match('/name="_ihnonce" value="[0-9a-f]{10}"/', $form));

echo "SQL builders\n";
$wpdb->update($T, ['ore' => 10, 'organics' => 3, 'credits' => 100], ['user_id' => 999990]);
IH_Test::refused('taking more than is there is refused', function () use ($h) { IH_Player::take($h(), ['ore' => 5, 'organics' => 4]); });
IH_Test::check('and nothing at all is taken', (int) $h()->ore === 10 && (int) $h()->organics === 3, $h()->ore . '/' . $h()->organics);
IH_Test::allowed('taking what is there works', function () use ($h) { IH_Player::take($h(), ['ore' => 5, 'organics' => 3]); });
IH_Test::check('every column is taken', (int) $h()->ore === 5 && (int) $h()->organics === 0);
IH_Test::refused('a column that is not a counter is refused', function () use ($h) { IH_Player::take($h(), ['alias_name' => 1]); });
$p = $h();
IH_Player::add($p, ['credits' => 50, 'ore' => 7, 'experience' => 3, 'alias_name' => 'x']);
$fresh = $h();
IH_Test::check('add() updates credits and pinned counters together', (int) $fresh->credits === 150 && (int) $fresh->ore === 12, $fresh->credits . '/' . $fresh->ore);
IH_Test::check('add() ignores a column that is not a counter', $fresh->alias_name === 'Escaper');
IH_Player::add($p, ['ore' => IH_DB::INT_MAX]);
IH_Test::check('add() pins at the INT limit', (int) $h()->ore === IH_DB::INT_MAX, $h()->ore);
$ids = array_map('intval', IH_DB::col($wpdb->prepare('SELECT id FROM %i ORDER BY id LIMIT 3', IH_DB::t('sectors'))));
$rows = IH_DB::results($wpdb->prepare(
    'SELECT id FROM %i WHERE id IN (' . implode(',', array_fill(0, count($ids), '%d')) . ')',
    array_merge([IH_DB::t('sectors')], $ids)
));
IH_Test::check('an IN list built from placeholders finds its rows', count($rows) === count($ids) && count($ids) === 3);
IH_Test::check('%i quotes a table name, so a hostile one cannot inject', strpos($wpdb->prepare('SELECT 1 FROM %i', 'x`; DROP TABLE y; --'), '`x``; DROP TABLE y; --`') !== false);
IH_DB::delete(IH_DB::t('explored'), ['player_id' => (int) $h()->id], ['%d']);
IH_Test::check('the charting insert adds only new subnets', IH_Player::chart($h()->id, [$ids[0], $ids[1], $ids[1]]) === 2
    && IH_Player::chart($h()->id, [$ids[0], $ids[2]]) === 1);

echo "Random numbers\n";
$seen = [];
$in_range = true;
for ($i = 0; $i < 600; $i++) { $r = IH_Game::rand(1, 3); $seen[$r] = true; if ($r < 1 || $r > 3) $in_range = false; }
IH_Test::check('rand() stays in its range', $in_range);
IH_Test::check('rand() reaches every value in it', count($seen) === 3);
IH_Test::check('rand() of an empty or reversed range gives its minimum', IH_Game::rand(5, 5) === 5 && IH_Game::rand(7, 2) === 7 && IH_Game::rand(0, 0) === 0);
$ok = true;
for ($i = 0; $i < 200; $i++) { $c = IH_Game::chance(); if ($c < 0 || $c >= 1) $ok = false; }
IH_Test::check('chance() is a fraction from 0 up to 1', $ok);
mt_srand(42); $a = mt_rand(); mt_srand(42); IH_Game::rand(1, 100); $b = mt_rand();
IH_Test::check('rand() does not draw from the seeded generator', $a === $b);
mt_srand(123);
(new IH_Universe_Forge())->generate(['sectors' => 100, 'seed' => 9]);
mt_srand(123); $expected = mt_rand();
mt_srand(123);
(new IH_Universe_Forge())->generate(['sectors' => 100, 'seed' => 9]);
IH_Test::check('the forge leaves the seeded generator reseeded at random', mt_rand() !== $expected);
$forge = function () { (new IH_Universe_Forge())->generate(['sectors' => 100, 'seed' => 77]); global $wpdb;
    return IH_DB::col($wpdb->prepare('SELECT CONCAT(id, ":", x, ":", y) FROM %i ORDER BY id', IH_DB::t('sectors'))); };
IH_Test::check('the same seed still forges the same universe', $forge() === $forge());

echo "Install health: .github\n";
$dir = IH_PATH . IH_Health::GITHUB_DIR;
$made = false;
if (!is_dir($dir)) {
    $made = wp_mkdir_p($dir . '/workflows');
    file_put_contents($dir . '/workflows/ci.yml', "name: CI\njobs:\n  x: {}\n");
}
delete_transient('ih_github_reachable');
delete_transient('ih_unexpected_files');
$issues = IH_Health::issues();
$gh = array_values(array_filter($issues, function ($i) { return stripos($i['title'], 'GitHub workflow') !== false; }));
IH_Test::check('a .github folder is reported', count($gh) === 1, json_encode(array_column($issues, 'title')));
IH_Test::check('the report names the workflow files', $gh && strpos($gh[0]['body'], '<code>ci.yml</code>') !== false);
IH_Test::check('the report is safe HTML', $gh && $gh[0]['body'] === wp_kses_post($gh[0]['body']));
IH_Test::check('it is not also listed as an unexpected file', !in_array('.github/', IH_Health::unexpected_entries(true), true));
IH_Test::check('workflow names are listed only when they look like workflow files',
    !array_filter(IH_Health::github_workflows(), function ($f) { return !preg_match('/^[A-Za-z0-9._-]+\.ya?ml$/D', $f); }));
if ($made) {
    unlink($dir . '/workflows/ci.yml');
    rmdir($dir . '/workflows');
    rmdir($dir);
    delete_transient('ih_unexpected_files');
    IH_Test::check('without the folder there is no report', !array_filter(IH_Health::issues(), function ($i) { return stripos($i['title'], 'GitHub workflow') !== false; }));
}
delete_transient('ih_github_reachable');
delete_transient('ih_unexpected_files');
