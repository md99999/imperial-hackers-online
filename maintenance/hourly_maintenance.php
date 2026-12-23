<?php
/**
 * Optional: run from a system cron instead of relying on WP-Cron.
 *   0 * * * * php /path/to/wp-content/plugins/imperial-hackers-online/maintenance/hourly_maintenance.php --wp-path=/path/to/wordpress
 *
 * Run it from the crontab of an ordinary user, never root. Before loading WordPress it refuses to
 * run if the files it would load could have been changed by someone else: see class-ih-cli-preflight.php
 * and the README for --wp-path, --owner and --allow-root.
 *
 * Never over the web: outside the command line this file stops before doing anything. On the
 * command line, WordPress is not loaded yet, so bootstrap.php finds and loads it.
 */
if (!defined('ABSPATH')) {
    if (PHP_SAPI !== 'cli') exit;
    require_once __DIR__ . '/bootstrap.php';
}
echo IH_Maintenance::hourly(false, 'cli') . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- command-line output to a terminal, not HTML; this script refuses to run over the web.
