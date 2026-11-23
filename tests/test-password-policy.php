<?php
/**
 * The crew password rule (IH_Teams::password_problem) on its own. Pure PHP: no WordPress or
 * database needed, so it runs anywhere with `php tests/test-password-policy.php`.
 */
if (PHP_SAPI !== 'cli') exit("CLI only.\n");
if (!defined('ABSPATH')) define('ABSPATH', __DIR__ . '/');
require_once dirname(__DIR__) . '/includes/class-ih-core.php';
require_once dirname(__DIR__) . '/includes/services/class-team-service.php';

$pass = 0; $fail = 0;
$check = function ($name, $ok, $detail = '') use (&$pass, &$fail) {
    if ($ok) { $pass++; echo "  ok   $name\n"; } else { $fail++; echo "  FAIL $name" . ($detail !== '' ? " ($detail)" : '') . "\n"; }
};
$ok = function ($pw, $ctx = []) { return IH_Teams::password_problem($pw, $ctx) === ''; };

echo "Accepted\n";
$check('a 10-character password', $ok('k7#vB2mQx9'));
$check('a passphrase with spaces', $ok('orbit lantern 42'));
$check('exactly 64 characters', $ok(str_repeat('ab', 32)));
$check('multibyte characters count as one each', $ok('ñandú-ñandú'));
$check('no composition rules: all lower-case letters', $ok('copperkettlerain'));

echo "Refused\n";
$check('9 characters', !$ok('k7#vB2mQx'));
$check('65 characters', !$ok(str_repeat('a', 30) . str_repeat('b', 35)));
$check('100,000 characters', !$ok(str_repeat('x', 100000)));
$check('empty', !$ok(''));
$check('not a string (array)', !$ok(['password1234']));
$check('not a string (null)', !$ok(null));
$check('a common password', !$ok('password123'));
$check('a common password in another case', !$ok('PassWord123'));
$check('a keyboard run', !$ok('qwertyuiop'));
$check('one repeated character', !$ok('zzzzzzzzzzzz'));
$check('a control character', !$ok("good pass\x00word"));
$check('a newline', !$ok("good pass\nword"));
$check('invalid UTF-8', !$ok("good pass\xC3\x28word"));
$check('contains the crew name', !$ok('Night Owls forever', ['Night Owls', 'Zed']));
$check('contains the hacker name, any case', !$ok('ZEROCOOL-rules-2026', ['Crew', 'ZeroCool']));
$check('a 2-letter name is not used as a context word', $ok('ox-bright-lantern', ['Ox', 'Crew']));

echo "Messages\n";
$msg = IH_Teams::password_problem('short');
$check('the length message names the limits', strpos($msg, (string) IH_Teams::PASSWORD_MIN) !== false && strpos($msg, (string) IH_Teams::PASSWORD_MAX) !== false, $msg);
$check('the message never echoes the password back', strpos(IH_Teams::password_problem('password123'), 'password123') === false);

echo sprintf("  -- %d passed, %d failed\n", $pass, $fail);
exit($fail ? 1 : 0);
