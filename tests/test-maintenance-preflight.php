<?php
/**
 * The checks the CLI maintenance scripts make before loading WordPress (IH_CLI_Preflight), and
 * the release checksums the Health screen compares against. Pure PHP: no WordPress or database,
 * so it runs anywhere with `php tests/test-maintenance-preflight.php`. Builds throwaway WordPress
 * folders under the system temp directory and removes them at the end.
 */
if (PHP_SAPI !== 'cli') exit("CLI only.\n");
require_once dirname(__DIR__) . '/maintenance/class-ih-cli-preflight.php';

$pass = 0; $fail = 0;
$check = function ($name, $ok, $detail = '') use (&$pass, &$fail) {
    if ($ok) { $pass++; echo "  ok   $name\n"; } else { $fail++; echo "  FAIL $name" . ($detail !== '' ? " ($detail)" : '') . "\n"; }
};

echo "Options\n";
$p = IH_CLI_Preflight::parse_args([]);
$check('no options: nothing pinned, root not allowed', $p === ['wp_path' => null, 'owner' => null, 'allow_root' => false]);
$p = IH_CLI_Preflight::parse_args(['--wp-path=/var/www/html', '--owner=deploy', '--allow-root']);
$check('all three options are read', $p === ['wp_path' => '/var/www/html', 'owner' => 'deploy', 'allow_root' => true]);
$check('an unknown option is refused', isset(IH_CLI_Preflight::parse_args(['--force'])['error']));
$check('a bare argument is refused', isset(IH_CLI_Preflight::parse_args(['daily'])['error']));
$check('an empty --wp-path is refused', isset(IH_CLI_Preflight::parse_args(['--wp-path='])['error']));
$check('a NUL byte in --wp-path is refused', isset(IH_CLI_Preflight::parse_args(["--wp-path=/var\0/x"])['error']));
$check('an owner with shell characters is refused', isset(IH_CLI_Preflight::parse_args(['--owner=root;id'])['error']));
$check('an owner with a slash is refused', isset(IH_CLI_Preflight::parse_args(['--owner=../x'])['error']));
$check('an owner starting with a dash is refused', isset(IH_CLI_Preflight::parse_args(['--owner=-x'])['error']));
$check('an unknown option is echoed without escape sequences',
    strpos(IH_CLI_Preflight::parse_args(["--x\x1b[2J"])['error'], "\x1b") === false);

// A throwaway WordPress: root/wp-load.php, root/wp-config.php, root/wp-content/plugins/ih/maintenance/x.php
$base = sys_get_temp_dir() . '/ih-preflight-' . bin2hex(random_bytes(6));
$root = $base . '/wp';
$maint = $root . '/wp-content/plugins/ih/maintenance';
mkdir($maint, 0755, true);
foreach ([$base, $root, "$root/wp-content", "$root/wp-content/plugins", "$root/wp-content/plugins/ih", $maint] as $d) chmod($d, 0755);
foreach (["$root/wp-load.php", "$root/wp-config.php", "$maint/x.php"] as $f) { file_put_contents($f, "<?php\n"); chmod($f, 0644); }
$root = realpath($root);
$maint = realpath($maint);
$me = function_exists('posix_geteuid') ? posix_geteuid() : 0;

echo "Finding WordPress\n";
$r = IH_CLI_Preflight::find_wp_root($maint, null);
$check('found by walking up when not pinned', ($r['root'] ?? '') === $root, json_encode($r));
$r = IH_CLI_Preflight::find_wp_root($maint, $root);
$check('the pinned folder is used', ($r['root'] ?? '') === $root);
$r = IH_CLI_Preflight::find_wp_root($maint, "$root/wp-content");
$check('a pinned folder without wp-load.php is refused', isset($r['error']));
$r = IH_CLI_Preflight::find_wp_root($maint, "$root/nope");
$check('a pinned folder that does not exist is refused', isset($r['error']));
$r = IH_CLI_Preflight::find_wp_root($maint, "$root/wp-load.php");
$check('a pinned file instead of a folder is refused', isset($r['error']));
$files = IH_CLI_Preflight::files_to_check($root, ["$maint/x.php"]);
$check('wp-load.php and wp-config.php are checked along with the script',
    $files === ["$maint/x.php", "$root/wp-load.php", "$root/wp-config.php"], json_encode($files));

echo "Ownership and permissions\n";
$probs = function ($strict = false, $trusted = null) use ($root, $maint, $me) {
    return IH_CLI_Preflight::problems(IH_CLI_Preflight::files_to_check($root, ["$maint/x.php"]), $root, $trusted ?? [$me], $strict);
};
$check('a correctly set up install passes', $probs() === [], implode(' | ', $probs()));
if (DIRECTORY_SEPARATOR === '/') {
    chmod("$maint/x.php", 0666);
    $check('a world-writable script is refused', (bool) preg_grep('/every user.*x\.php/', $probs()));
    chmod("$maint/x.php", 0644);
    chmod("$root/wp-config.php", 0646);
    $check('a world-writable wp-config.php is refused', (bool) preg_grep('/every user.*wp-config\.php/', $probs()));
    chmod("$root/wp-config.php", 0644);
    chmod("$root/wp-content/plugins", 0777);
    $check('a world-writable folder above the script is refused (files in it can be replaced)',
        (bool) preg_grep('/Folder.*every user.*plugins$/', $probs()));
    chmod("$root/wp-content/plugins", 01777);
    $check('a world-writable folder with the sticky bit is allowed', $probs() === []);
    chmod("$root/wp-content/plugins", 0755);
    chmod($base, 0777);
    $check('folders above the WordPress folder are not checked for files inside it', $probs() === []);
    chmod($base, 0755);
    chmod("$maint/x.php", 0664);
    $check('a group-writable script passes by default', $probs() === []);
    $check('a group-writable script is refused with --owner (strict)', (bool) preg_grep('/its group.*x\.php/', $probs(true)));
    chmod("$maint/x.php", 0644);
    $other = $me === 0 ? 4242 : 0;
    $found = $probs(false, [$other]);
    if ($me === 0) {
        $check('files owned by root are always accepted', $found === []);
    } else {
        $check('files owned by an untrusted user are refused', (bool) preg_grep('/unexpected user/', $found));
    }
    $check('a missing file is reported', (bool) preg_grep('/Missing/', IH_CLI_Preflight::problems(["$root/gone.php"], $root, [$me], false)));
}

echo "Running\n";
$run = IH_CLI_Preflight::run(['--bogus'], $maint, ["$maint/x.php"]);
$check('a bad option stops the run with exit code 2 and the usage', ($run['code'] ?? 0) === 2 && strpos($run['error'], '--wp-path') !== false);
$run = IH_CLI_Preflight::run(["--wp-path=$root/nope"], $maint, ["$maint/x.php"]);
$check('a bad --wp-path stops the run', isset($run['error']));
if (function_exists('posix_geteuid')) {
    $run = IH_CLI_Preflight::run(["--wp-path=$root"], $maint, ["$maint/x.php"]);
    if ($me === 0) {
        $check('root is refused without --allow-root', isset($run['error']) && strpos($run['error'], 'root') !== false);
        $run = IH_CLI_Preflight::run(["--wp-path=$root", '--allow-root'], $maint, ["$maint/x.php"]);
        $check('root runs with --allow-root', ($run['wp_load'] ?? '') === "$root/wp-load.php", json_encode($run));
    } else {
        $check('an ordinary user with a sound install runs', ($run['wp_load'] ?? '') === "$root/wp-load.php", json_encode($run));
        $name = posix_getpwuid($me)['name'] ?? '';
        $run = IH_CLI_Preflight::run(["--wp-path=$root", "--owner=$name"], $maint, ["$maint/x.php"]);
        $check('running as the --owner is refused', isset($run['error']) && strpos($run['error'], 'separate user') !== false);
    }
    $run = IH_CLI_Preflight::run(["--wp-path=$root", '--allow-root', '--owner=no-such-user-ih'], $maint, ["$maint/x.php"]);
    $check('an --owner that does not exist is refused', isset($run['error']) && strpos($run['error'], 'No such user') !== false);
}

// Clean up the throwaway install.
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
foreach ($it as $f) { $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname()); }
rmdir($base);

echo "Release checksums\n";
$plugin = dirname(__DIR__);
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("$plugin/tools/checksums.php") . ' --check 2>&1', $out, $code);
$check('includes/data/checksums.php matches the plugin files (run php tools/checksums.php to update it)', $code === 0, implode(' ', $out));

// The Health screen's comparison, with just enough of WordPress stubbed to load IH_Health.
if (!function_exists('get_transient')) {
    if (!defined('ABSPATH')) define('ABSPATH', __DIR__ . '/');
    if (!defined('HOUR_IN_SECONDS')) define('HOUR_IN_SECONDS', 3600);
    $GLOBALS['ih_test_transients'] = [];
    function get_transient($k) { return $GLOBALS['ih_test_transients'][$k] ?? false; }
    function set_transient($k, $v, $ttl) { $GLOBALS['ih_test_transients'][$k] = $v; return true; }
}
if (!defined('IH_PATH')) {
    // A copy of the plugin's code files, so the test can change one without touching the real plugin.
    $copy = sys_get_temp_dir() . '/ih-health-' . bin2hex(random_bytes(6));
    $sums = require $plugin . '/includes/data/checksums.php';
    foreach (array_keys($sums) as $rel) {
        @mkdir(dirname("$copy/$rel"), 0755, true);
        copy("$plugin/$rel", "$copy/$rel");
    }
    copy("$plugin/includes/data/checksums.php", "$copy/includes/data/checksums.php");
    define('IH_PATH', $copy . '/');
    define('IH_VERSION', 'test');
    require_once $plugin . '/includes/class-ih-health.php';
    $check('an unchanged copy reports no changed files', IH_Health::modified_files(true) === [], implode(',', IH_Health::modified_files(true)));
    file_put_contents("$copy/maintenance/bootstrap.php", "\n// added\n", FILE_APPEND);
    unlink("$copy/includes/services/class-pathfinder.php");
    $found = IH_Health::modified_files(true);
    $check('an edited file and a deleted file are reported', $found === ['includes/services/class-pathfinder.php', 'maintenance/bootstrap.php'], implode(',', $found));
    $check('the answer is cached', IH_Health::modified_files() === $found);
    file_put_contents("$copy/includes/data/checksums.php", "<?php\nreturn ['../../wp-config.php' => '" . str_repeat('0', 64) . "'];\n");
    $check('a list naming a path outside the plugin is reported as the list itself changed',
        IH_Health::modified_files(true) === ['includes/data/checksums.php']);
    file_put_contents("$copy/includes/data/checksums.php", "<?php\nreturn 'nonsense';\n");
    $check('a malformed list is reported as changed', IH_Health::modified_files(true) === ['includes/data/checksums.php']);
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($copy, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) { $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname()); }
    rmdir($copy);
}

echo sprintf("  -- %d passed, %d failed\n", $pass, $fail);
exit($fail ? 1 : 0);
