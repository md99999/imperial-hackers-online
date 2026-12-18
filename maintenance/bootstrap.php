<?php
/**
 * Loads WordPress for the CLI maintenance scripts by walking up to wp-load.php.
 *
 * Only ever included by those scripts, on the command line, before WordPress is loaded. Over the
 * web it stops at once, and once WordPress is loaded it has nothing to do. (Kept at file scope,
 * not in a function, because WordPress must be loaded in the global scope.)
 */
if (!defined('ABSPATH')) {
    if (PHP_SAPI !== 'cli') exit;
    $ih_dir = __DIR__;
    while ($ih_dir !== dirname($ih_dir) && !file_exists($ih_dir . '/wp-load.php')) {
        $ih_dir = dirname($ih_dir);
    }
    if (!file_exists($ih_dir . '/wp-load.php')) {
        fwrite(STDERR, "Could not locate wp-load.php.\n"); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- an error message to the terminal; WordPress is not loaded yet.
        exit(1);
    }
    require_once $ih_dir . '/wp-load.php';
    if (!class_exists('IH_Maintenance')) {
        fwrite(STDERR, "The Imperial Hackers Online plugin is not active.\n"); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- an error message to the terminal (STDERR), not a file.
        exit(1);
    }
}
