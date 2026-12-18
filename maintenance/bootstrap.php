<?php
/**
 * Loads WordPress for the CLI maintenance scripts by walking up to wp-load.php.
 */
if (PHP_SAPI !== 'cli') exit("CLI only.\n");
$dir = __DIR__;
while ($dir !== dirname($dir) && !file_exists($dir . '/wp-load.php')) {
    $dir = dirname($dir);
}
if (!file_exists($dir . '/wp-load.php')) {
    fwrite(STDERR, "Could not locate wp-load.php.\n"); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- an error message to the terminal; WordPress is not loaded yet.
    exit(1);
}
require_once $dir . '/wp-load.php';
if (!class_exists('IH_Maintenance')) {
    fwrite(STDERR, "The Imperial Hackers Online plugin is not active.\n"); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- an error message to the terminal (STDERR), not a file.
    exit(1);
}
