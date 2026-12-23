<?php
/**
 * Loads WordPress for the CLI maintenance scripts, after checking it is safe to.
 *
 * Only ever included by those scripts, on the command line, before WordPress is loaded. Over the
 * web it stops at once, and once WordPress is loaded it has nothing to do. (Kept at file scope,
 * not in a function, because WordPress must be loaded in the global scope.)
 *
 * The checks, and the options that control them (--wp-path, --owner, --allow-root), are in
 * class-ih-cli-preflight.php. They run before a single line of WordPress does.
 */
if (!defined('ABSPATH')) {
    if (PHP_SAPI !== 'cli') exit;
    require_once __DIR__ . '/class-ih-cli-preflight.php';
    $ih_preflight = IH_CLI_Preflight::run(
        array_slice(isset($argv) && is_array($argv) ? $argv : [], 1),
        __DIR__,
        [(string) realpath((string) get_included_files()[0]), __FILE__, __DIR__ . '/class-ih-cli-preflight.php']
    );
    if (isset($ih_preflight['error'])) {
        fwrite(STDERR, $ih_preflight['error'] . "\n"); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- an error message to the terminal; WordPress is not loaded yet.
        exit((int) $ih_preflight['code']);
    }
    $ih_dir = dirname($ih_preflight['wp_load']);
    unset($ih_preflight);
    require_once $ih_dir . '/wp-load.php';
    if (!class_exists('IH_Maintenance')) {
        fwrite(STDERR, "The Imperial Hackers Online plugin is not active.\n"); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- an error message to the terminal (STDERR), not a file.
        exit(1);
    }
}
