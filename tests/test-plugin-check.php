<?php
/**
 * Keeps the WordPress Plugin Check findings fixed. Reads the plugin's own source (no WordPress
 * needed) and fails if any of the patterns Plugin Check reported, or the rules put in their place,
 * come back:
 *
 * - SQL: table names concatenated or interpolated into queries; game-table queries that bypass
 *   IH_DB; an IH_DB read or write given anything but a $wpdb->prepare() call; the INT clamp
 *   written with the wrong limits.
 * - Randomness and dates: mt_rand() outside the seeded universe forge; date().
 * - Debug output: error_log(), trigger_error(), var_dump(), print_r().
 * - Suppressions: every phpcs:ignore names the rule it silences and says why; no file-wide
 *   phpcs:disable.
 * - Files: the CLI scripts stop over the web; readme.txt agrees with the plugin header; .htaccess
 *   and .github stay out of the release.
 */
if (PHP_SAPI !== 'cli') exit("CLI only.\n");
$root = dirname(__DIR__);
$pass = 0; $fail = 0;
$check = function ($name, $ok, $detail = '') use (&$pass, &$fail) {
    if ($ok) { $pass++; echo "  ok   $name\n"; } else { $fail++; echo "  FAIL $name" . ($detail !== '' ? " ($detail)" : '') . "\n"; }
};

// What ships, as in test-static.php.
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

/** Code without comments (string contents kept: SQL lives in strings). */
$nocomments = function ($src) {
    $out = '';
    foreach (token_get_all($src) as $t) {
        if (is_array($t)) {
            if (in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true)) { $out .= str_repeat("\n", substr_count($t[1], "\n")); continue; }
            $out .= $t[1];
        } else $out .= $t;
    }
    return $out;
};

/**
 * Every call to $fn as [file:line, the call's argument text], found with the tokenizer so nested
 * parentheses and strings are handled. $fn is 'IH_DB::row', '$wpdb->get_var', 'mt_rand' and so on.
 */
$calls = function ($fn) use ($files) {
    $found = [];
    foreach ($files as $rel => $src) {
        $tokens = token_get_all($src);
        $n = count($tokens);
        for ($i = 0; $i < $n; $i++) {
            $t = $tokens[$i];
            if (!is_array($t)) continue;
            $head = null;
            if (strpos($fn, '::') !== false) {
                list($cls, $meth) = explode('::', $fn);
                if ($t[0] === T_STRING && $t[1] === $cls && ($tokens[$i + 1][0] ?? null) === T_DOUBLE_COLON
                    && ($tokens[$i + 2][1] ?? null) === $meth) $head = $i + 3;
            } elseif (strpos($fn, '->') !== false) {
                list($var, $meth) = explode('->', $fn);
                if ($t[0] === T_VARIABLE && $t[1] === $var && ($tokens[$i + 1][0] ?? null) === T_OBJECT_OPERATOR
                    && ($tokens[$i + 2][1] ?? null) === $meth) $head = $i + 3;
            } elseif ($t[0] === T_STRING && $t[1] === $fn) {
                $prev = $i - 1;
                while ($prev >= 0 && is_array($tokens[$prev]) && $tokens[$prev][0] === T_WHITESPACE) $prev--;
                $p = $tokens[$prev] ?? null;
                if (is_array($p) && in_array($p[0], [T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW], true)) continue;
                $head = $i + 1;
            }
            if ($head === null) continue;
            while (is_array($tokens[$head] ?? null) && $tokens[$head][0] === T_WHITESPACE) $head++;
            if (($tokens[$head] ?? null) !== '(') continue;
            $depth = 0; $args = '';
            for ($j = $head; $j < $n; $j++) {
                $s = is_array($tokens[$j]) ? $tokens[$j][1] : $tokens[$j];
                if (!is_array($tokens[$j]) && $s === '(') $depth++;
                if (!is_array($tokens[$j]) && $s === ')') { $depth--; if ($depth === 0) break; }
                if ($j > $head) $args .= $s;
            }
            $found[] = ["$rel:{$t[2]}", $args];
        }
    }
    return $found;
};

echo "SQL\n";
// Table names only ever reach SQL as %i arguments: never concatenated, never interpolated. Looks
// at PHP string tokens only, so HTML in the views does not count.
$sqlword = '/\b(SELECT|UPDATE|INSERT|DELETE|FROM|INTO|JOIN|WHERE|SET|TABLE)\b/';
$concat = [];
foreach ($files as $rel => $src) {
    $tokens = array_values(array_filter(token_get_all($src), function ($t) {
        return !is_array($t) || !in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true);
    }));
    $n = count($tokens);
    for ($i = 0; $i < $n; $i++) {
        $t = $tokens[$i];
        // "... FROM $table ..." : a double-quoted string with SQL in it and a variable inside.
        if ($t === '"') {
            $text = ''; $vars = false; $line = 0;
            for ($j = $i + 1; $j < $n && $tokens[$j] !== '"'; $j++) {
                if (is_array($tokens[$j])) {
                    $line = $line ?: $tokens[$j][2];
                    if ($tokens[$j][0] === T_ENCAPSED_AND_WHITESPACE) $text .= $tokens[$j][1];
                    elseif ($tokens[$j][0] === T_VARIABLE && $tokens[$j][1] !== '$wpdb') $vars = true;
                }
            }
            if ($vars && preg_match($sqlword, $text)) $concat[] = "$rel:$line";
            $i = $j;
            continue;
        }
        // 'SELECT ... FROM ' . IH_DB::t(...)  or  IH_DB::t(...) . ' WHERE ...'  (or $wpdb->prefix)
        if (is_array($t) && $t[0] === T_CONSTANT_ENCAPSED_STRING && preg_match($sqlword, $t[1])) {
            $next = $tokens[$i + 1] ?? null; $after = $tokens[$i + 2] ?? null;
            $prev = $tokens[$i - 1] ?? null;
            $is_table = function ($k) use ($tokens) {
                $a = $tokens[$k] ?? null;
                return (is_array($a) && $a[0] === T_STRING && $a[1] === 'IH_DB' && ($tokens[$k + 2][1] ?? '') === 't')
                    || (is_array($a) && $a[0] === T_VARIABLE && $a[1] === '$wpdb' && ($tokens[$k + 2][1] ?? '') === 'prefix');
            };
            if (($next === '.' && $is_table($i + 2)) || ($prev === '.' && ($tokens[$i - 2] ?? null) === ')' )) {
                if ($next === '.' && $is_table($i + 2)) $concat[] = "$rel:{$t[2]}";
            }
        }
    }
}
$check('no table name or variable is concatenated or interpolated into SQL', !$concat, implode(', ', $concat));

// Queries on the game's tables go through IH_DB; only IH_DB itself and uninstall.php (which runs
// without the plugin's classes) touch $wpdb's query methods.
$direct = [];
foreach (['get_row', 'get_results', 'get_var', 'get_col', 'query', 'insert', 'update', 'delete', 'replace'] as $m) {
    foreach ($calls('$wpdb->' . $m) as list($where, $args)) {
        if (strpos($where, 'includes/class-ih-core.php:') === 0 || strpos($where, 'uninstall.php:') === 0) continue;
        $direct[] = "$where $m";
    }
}
$check('no query bypasses IH_DB', !$direct, implode(', ', $direct));

// Every read or write through IH_DB is handed a $wpdb->prepare() call written right there, so
// Plugin Check sees each query's SQL where it is written.
$unprepared = [];
foreach (['row', 'results', 'value', 'col', 'query'] as $m) {
    foreach ($calls('IH_DB::' . $m) as list($where, $args)) {
        if (!preg_match('/^\s*\$wpdb->prepare\(/', $args)) $unprepared[] = "$where IH_DB::$m";
    }
}
$check('every IH_DB read and write is given a $wpdb->prepare() call', !$unprepared, implode(', ', $unprepared));

// And every prepare() is given a literal SQL string (pieces joined with implode/array_fill are
// allowed: they repeat literal placeholders), never a variable holding SQL.
$varsql = [];
foreach ($calls('$wpdb->prepare') as list($where, $args)) {
    if (preg_match('/^\s*\$\w+\s*[,)]?/', $args) && !preg_match('/^\s*[\'"]/', $args)) $varsql[] = $where;
}
$check('every prepare() starts from a literal SQL string', !$varsql, implode(', ', $varsql));

// The INT clamp keeps scores and counts inside an INT(11); its limits must be the real ones.
$core = $files['includes/class-ih-core.php'];
preg_match('/const INT_MIN = (-?\d+);/', $core, $mn);
preg_match('/const INT_MAX = (-?\d+);/', $core, $mx);
$wrong = [];
foreach ($files as $rel => $src) {
    if (preg_match_all('/LEAST\(GREATEST\(CAST\((?:%i|\w+) AS SIGNED\) \+ (?:%d|\d+), (-?\d+)\), (-?\d+)\)/', $src, $m, PREG_SET_ORDER)) {
        foreach ($m as $hit) if ($hit[1] !== ($mn[1] ?? '') || $hit[2] !== ($mx[1] ?? '')) $wrong[] = $rel;
    }
}
$check('the INT clamp in SQL uses IH_DB::INT_MIN and INT_MAX', isset($mn[1], $mx[1]) && !$wrong, implode(', ', array_unique($wrong)));
$check('the old add_int() SQL builder is gone', !preg_grep('/IH_DB::add_int\(/', $files));

echo "Randomness, dates and debug output\n";
$mt = [];
foreach (['mt_rand', 'mt_srand', 'rand', 'srand', 'mt_getrandmax'] as $fn) {
    foreach ($calls($fn) as list($where)) {
        $rel = strtok($where, ':');
        // The forge (and the faction placement it calls) draw from the seeded generator on purpose.
        if ($rel === 'includes/services/class-universe-forge.php') continue;
        if ($rel === 'includes/services/class-factions.php' && in_array($fn, ['mt_rand'], true)) {
            $line = explode("\n", $files[$rel])[(int) substr($where, strlen($rel) + 1) - 1];
            if (strpos($line, 'seeded forge') !== false || strpos($line, 'part of the seeded forge') !== false) continue;
        }
        $mt[] = "$where $fn";
    }
}
$check('gameplay draws from wp_rand() (IH_Game::rand), not mt_rand()', !$mt, implode(', ', $mt));
$dates = array_map(function ($c) { return $c[0]; }, $calls('date'));
$check('no date(): times are formatted with gmdate() or wp_date()', !$dates, implode(', ', $dates));
$debug = [];
foreach (['error_log', 'trigger_error', 'var_dump', 'print_r', 'var_export', 'debug_print_backtrace'] as $fn) {
    foreach ($calls($fn) as list($where)) $debug[] = "$where $fn";
}
$check('no debug output functions', !$debug, implode(', ', $debug));

echo "Suppressions\n";
$bare = [];
$disable = [];
foreach ($files as $rel => $src) {
    foreach (explode("\n", $src) as $n => $line) {
        if (preg_match('#phpcs:disable#', $line)) $disable[] = "$rel:" . ($n + 1);
        if (preg_match('#phpcs:ignore(.*)$#', $line, $m)) {
            // Must name at least one sniff (Standard.Category.Sniff...) and give a reason after " -- ".
            if (!preg_match('/^\s+[A-Z]\w+\.\w+\.\w+/', $m[1]) || !preg_match('/\s--\s+\S.{8,}/', $m[1])) $bare[] = "$rel:" . ($n + 1);
        }
    }
}
$check('no file-wide phpcs:disable', !$disable, implode(', ', $disable));
$check('every phpcs:ignore names its rule and gives a reason', !$bare, implode(', ', $bare));

echo "Files\n";
foreach (['maintenance/hourly_maintenance.php', 'maintenance/daily_maintenance.php', 'maintenance/bootstrap.php'] as $rel) {
    $src = $files[$rel] ?? '';
    $check("$rel stops unless WordPress loaded it or it runs on the command line",
        (bool) preg_match("/^<\?php\s*(?:\/\*\*.*?\*\/\s*)?if \(!defined\('ABSPATH'\)\) \{\s*if \(PHP_SAPI !== 'cli'\) exit;/s", $src));
}

$readme = (string) @file_get_contents("$root/readme.txt");
$header = (string) @file_get_contents("$root/imperial-hackers-online.php");
$field = function ($text, $name) { return preg_match('/^[ \t\/*#@]*' . preg_quote($name, '/') . ':\s*(.+)$/mi', $text, $m) ? trim($m[1]) : null; };
$check('readme.txt exists', $readme !== '');
$check('readme.txt Stable tag matches the plugin Version', $field($readme, 'Stable tag') !== null && $field($readme, 'Stable tag') === $field($header, 'Version'),
    $field($readme, 'Stable tag') . ' vs ' . $field($header, 'Version'));
$check('readme.txt Requires at least matches the plugin header', $field($readme, 'Requires at least') === $field($header, 'Requires at least'));
$check('readme.txt Requires PHP matches the plugin header', $field($readme, 'Requires PHP') === $field($header, 'Requires PHP'));
$check('%i placeholders need WordPress 6.2, and the header says so', version_compare((string) $field($header, 'Requires at least'), '6.2', '>='));
$check('readme.txt has Tested up to', (bool) preg_match('/^\d+\.\d+/', (string) $field($readme, 'Tested up to')));
$check('readme.txt has a GPL-compatible License', (bool) preg_match('/GPL/i', (string) $field($readme, 'License')));
$check('readme.txt names Contributors', (string) $field($readme, 'Contributors') !== '');
$short = '';
if (preg_match('/^===[^\n]*===\s*\n(?:[^\n]*:[^\n]*\n)+\s*\n([^\n=][^\n]*)/', $readme, $m)) $short = trim($m[1]);
$check('readme.txt short description is 150 characters or fewer', $short !== '' && strlen($short) <= 150, strlen($short));

$attrs = (string) @file_get_contents("$root/.gitattributes");
$check('.htaccess is left out of the release (WordPress.org allows no hidden files)', (bool) preg_match('#^/\.htaccess\s+export-ignore#m', $attrs));
$check('.github is left out of the release', (bool) preg_match('#^/\.github\s+export-ignore#m', $attrs));
$zip = (string) @file_get_contents("$root/tools/build-zip.php");
$check('the PHP zip builder leaves out .htaccess and .github too', strpos($zip, "'.htaccess'") !== false && strpos($zip, "'.github'") !== false);
$health = $files['includes/class-ih-health.php'] ?? '';
$check('the install health manifest has no hidden files', !preg_match("/const MANIFEST = \[[^\]]*'\./s", $health));

echo sprintf("  -- %d passed, %d failed\n", $pass, $fail);
exit($fail ? 1 : 0);
