<?php
/**
 * Reads the plugin's own PHP source (no WordPress needed) and fails on patterns that should never
 * appear: unsafe functions, includes built from unchecked variables, files a browser could run.
 */
if (PHP_SAPI !== 'cli') exit("CLI only.\n");
$root = dirname(__DIR__);
$pass = 0; $fail = 0;
$check = function ($name, $ok, $detail = '') use (&$pass, &$fail) {
    if ($ok) { $pass++; echo "  ok   $name\n"; } else { $fail++; echo "  FAIL $name" . ($detail !== '' ? " ($detail)" : '') . "\n"; }
};

// Only what ships: the same folders the zip builder leaves out are skipped here.
$files = [];
$it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
    function ($f) use ($root) {
        $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1));
        return !preg_match('#^(\.git|\.github|\.idea|\.vscode|node_modules|vendor|tools|tests)(/|$)#', $rel);
    }));
foreach ($it as $f) if ($f->isFile() && substr($f->getFilename(), -4) === '.php') {
    $files[str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1))] = file_get_contents($f->getPathname());
}
ksort($files);
echo count($files) . " PHP files\n";

/** Code only: comments and string contents removed, so words in text or docs do not trip a check. */
$code = function ($src) {
    $out = '';
    foreach (token_get_all($src) as $t) {
        if (is_array($t)) {
            if (in_array($t[0], [T_COMMENT, T_DOC_COMMENT, T_INLINE_HTML], true)) continue;
            $out .= $t[0] === T_CONSTANT_ENCAPSED_STRING ? "''" : $t[1];
        } else $out .= $t;
    }
    return $out;
};

echo "Unsafe functions\n";
$banned = ['unserialize', 'maybe_unserialize', 'eval', 'assert', 'create_function', 'base64_decode', 'exec', 'shell_exec',
           'system', 'passthru', 'proc_open', 'popen', 'extract', 'parse_str', 'move_uploaded_file', 'call_user_func', 'call_user_func_array'];
$hits = [];
foreach ($files as $rel => $src) {
    $tokens = token_get_all($src);
    foreach ($tokens as $i => $t) {
        if (!is_array($t) || !in_array($t[0], [T_STRING, T_EVAL], true) || !in_array(strtolower($t[1]), $banned, true)) continue;
        // A call, not a method (->system) or static (::system) of the same name.
        $prev = $tokens[$i - 1] ?? null; $prev2 = $tokens[$i - 2] ?? null;
        $before = is_array($prev) && $prev[0] === T_WHITESPACE ? $prev2 : $prev;
        if (is_array($before) && in_array($before[0], [T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NULLSAFE_OBJECT_OPERATOR], true)) continue;
        $name = strtolower($t[1]);
        // Known safe uses: parse_str into a named array (never into variables), and a call on
        // this class's own method names from a constant table.
        if ($name === 'parse_str' && preg_match('/parse_str\(\s*\$\w+\s*,\s*\$\w+\s*\)/', $src)) continue;
        if ($name === 'call_user_func' && $rel === 'includes/services/class-discovery-service.php' && strpos($src, "call_user_func([__CLASS__, 'find_' . \$kind]") !== false) continue;
        $hits[] = "$rel:{$t[2]} {$t[1]}";
    }
}
$check('no unserialize, eval, exec, extract or similar', !$hits, implode(', ', $hits));
$check('no backtick shell commands', !array_filter($files, function ($s) use ($code) { return strpos($code($s), '`') !== false; }));
$check('no variable functions from input', !array_filter($files, function ($s) { return preg_match('/\$_(GET|POST|REQUEST|COOKIE)\[[^\]]+\]\s*\(/', $s); }));

echo "Includes\n";
// Every include must be a fixed path, except these, whose variable is whitelisted just above it.
$allowed = [
    'admin/class-ih-admin.php'                 => '$view',
    'includes/frontend/class-ih-shortcodes.php' => '$key',
    'maintenance/bootstrap.php'                => '$ih_dir',
];
$bad = [];
foreach ($files as $rel => $src) {
    if (!preg_match_all('/\b(?:require|include)(?:_once)?\b\s*\(?([^;]*);/', $code($src), $m)) continue;
    foreach ($m[1] as $arg) {
        $rest = preg_replace('/\b(IH_PATH|ABSPATH|__DIR__)\b|\'\'|[\s.()]/', '', $arg);
        if ($rest === '') continue;
        $var = $allowed[$rel] ?? null;
        // Allowed only if the whitelisted variable is the one and only variable in the path.
        if ($var !== null && preg_match_all('/\$\w+/', $rest, $vars) && array_values(array_unique($vars[0])) === [$var]) continue;
        $bad[] = "$rel: $arg";
    }
}
$check('every include is a fixed path or a whitelisted view', !$bad, implode(' | ', $bad));
$check('the shortcode include is whitelisted against IH_UI::PAGES', strpos($files['includes/frontend/class-ih-shortcodes.php'], 'IH_UI::PAGES') !== false);
$check('the admin include is whitelisted', strpos($files['admin/class-ih-admin.php'], "if (!preg_match('/^[a-z_]+$/', \$view)) \$view = 'dashboard';") !== false);

echo "Direct access\n";
$open = [];
foreach ($files as $rel => $src) {
    if (trim($code($src)) === '<?php') continue;                                      // "silence is golden" index files
    if (preg_match("/defined\(\s*'(ABSPATH|WP_UNINSTALL_PLUGIN)'\s*\)/", $src)) continue;
    if (strpos($src, "PHP_SAPI !== 'cli'") !== false) continue;                       // command-line only
    if (preg_match("#require_once __DIR__ \. '/bootstrap\.php'#", $src) && strpos($files[dirname($rel) . '/bootstrap.php'] ?? '', "PHP_SAPI !== 'cli'") !== false) continue;
    $open[] = $rel;
}
$check('every PHP file refuses to run when opened in a browser', !$open, implode(', ', $open));
$dirs = [];
foreach (array_keys($files) as $rel) for ($d = dirname($rel); $d !== '.'; $d = dirname($d)) $dirs[$d] = true;
$dirs['.'] = true;
$missing = array_filter(array_keys($dirs), function ($d) use ($root) { return !file_exists($root . '/' . ($d === '.' ? '' : "$d/") . 'index.php'); });
$check('every folder with code has an index.php', !$missing, implode(', ', $missing));

echo "Input handling\n";
$raw = [];
foreach ($files as $rel => $src) {
    if (strpos($rel, 'admin/') !== 0 && strpos($rel, 'includes/') !== 0) continue;
    foreach (explode("\n", $src) as $n => $line) {
        // Superglobals are read only through helpers that sanitize, or wrapped in a sanitizer on the spot.
        if (preg_match('/\$_(POST|GET|REQUEST)\[/', $line) && !preg_match('/sanitize_|absint|intval|\(int\)|isset|wp_unslash|is_scalar|empty\(|check_admin_referer|wp_verify_nonce|unset/', $line)) {
            $raw[] = "$rel:" . ($n + 1);
        }
    }
}
$check('no raw request input used without a sanitizer', !$raw, implode(', ', $raw));
$check('front-end actions check a nonce', (bool) preg_match('/wp_verify_nonce|check_admin_referer/', $files['includes/frontend/class-ih-actions.php']));
$check('admin actions check capability and referer', strpos($files['admin/class-ih-admin.php'], 'current_user_can') !== false && strpos($files['admin/class-ih-admin.php'], 'check_admin_referer') !== false);

echo "Syntax\n";
$broken = [];
foreach (array_keys($files) as $rel) {
    exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg("$root/$rel") . ' 2>&1', $o, $code_);
    if ($code_ !== 0) $broken[] = $rel;
    $o = [];
}
$check('every file parses', !$broken, implode(', ', $broken));

echo sprintf("  -- %d passed, %d failed\n", $pass, $fail);
exit($fail ? 1 : 0);
