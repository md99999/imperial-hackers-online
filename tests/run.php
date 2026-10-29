<?php
/** Runs every tests/test-*.php in its own process and sums up. Usage: php tests/run.php */
if (PHP_SAPI !== 'cli') exit("CLI only.\n");
$failed = [];
foreach (glob(__DIR__ . '/test-*.php') as $file) {
    echo '== ' . basename($file) . "\n";
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file), $code);
    if ($code !== 0) $failed[] = basename($file);
}
echo $failed ? "\nFAILED: " . implode(', ', $failed) . "\n" : "\nAll test files passed.\n";
exit($failed ? 1 : 0);
