<?php
/**
 * Optional: run from a system cron instead of relying on WP-Cron.
 *   0 * * * * php /path/to/wp-content/plugins/imperial-hackers-online/maintenance/hourly_maintenance.php
 *
 * Never over the web: outside the command line this file stops before doing anything. On the
 * command line, WordPress is not loaded yet, so bootstrap.php finds and loads it.
 */
if (!defined('ABSPATH')) {
    if (PHP_SAPI !== 'cli') exit;
    require_once __DIR__ . '/bootstrap.php';
}
echo IH_Maintenance::hourly(false, 'cli') . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- command-line output to a terminal, not HTML; this script refuses to run over the web.
