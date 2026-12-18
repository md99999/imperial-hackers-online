<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 * Removes every Imperial Hackers Online table and option.
 */
if (!defined('WP_UNINSTALL_PLUGIN')) exit;

global $wpdb;
$tables = ['players', 'sectors', 'warps', 'ports', 'planets', 'teams', 'messages', 'fleets', 'explored', 'news', 'admin_log', 'throttle'];
// The plugin's own classes are not loaded during uninstall, so $wpdb is used directly here: these are
// the plugin's own tables, which no WordPress API covers, and they are being dropped, so there is
// nothing to cache. Table names go in through %i.
foreach ($tables as $table) {
    $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $wpdb->prefix . 'ih_' . $table)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing the plugin's own tables on uninstall.
}
foreach (['ih_settings', 'ih_db_version', 'ih_universe', 'ih_page_ids', 'ih_nav_post_id', 'ih_last_hourly', 'ih_last_daily', 'ih_cron_log', 'ih_seized_funds', 'ih_cht_vault', 'ih_cht_hidden_vault', 'ih_bug_bounty', 'ih_bug_bounty_sector'] as $option) {
    delete_option($option);
}
// The game's transients (flash notices, the security log's per-user caps, the .git probe...).
$wpdb->query($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- no API deletes transients by prefix; runs once, on uninstall.
    'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s',
    $wpdb->options, $wpdb->esc_like('_transient_ih_') . '%', $wpdb->esc_like('_transient_timeout_ih_') . '%'
));
wp_clear_scheduled_hook('ih_hourly_maintenance');
wp_clear_scheduled_hook('ih_daily_maintenance');
