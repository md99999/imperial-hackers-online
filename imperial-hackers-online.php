<?php
/*
Plugin Name: Imperial Hackers Online
Plugin URI: https://maddogproductions.online/
Author: Bill Mantz
Author URI: https://maddogproductions.online/
Description: Imperial Hackers Online: a turn-based hacking, data-trading and conquest game on the colony planet Cryptara Prime. Hack data, sell it, build a criminal empire and fight your way from Vagrant to Imperial Hacker, played through WordPress pages using shortcodes.
Version: 0.9.10
Requires PHP: 7.4
Requires at least: 5.8
Text Domain: imperial-hackers-online
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Copyright (C) 2026 Bill Mantz

Imperial Hackers Online is free software: you can redistribute it and/or modify it under the
terms of the GNU General Public License as published by the Free Software Foundation, either
version 2 of the License, or (at your option) any later version.

This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY;
without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
See the GNU General Public License for more details. A copy is included in LICENSE.

DISCLAIMER: you install and run this plugin at your own risk, and the author accepts no
responsibility or liability for any loss, damage or compromise arising from its use. Every
effort has been made to write it safely, but new vulnerabilities appear in software of every
kind every day and no website can be guaranteed secure. Test on a staging site, keep backups,
and keep WordPress, PHP, your theme and your plugins up to date. See README.md. Report security
problems privately to sysop@maddogproductions.online; see SECURITY.md.
*/
if (!defined('ABSPATH')) exit;

define('IH_GAME_NAME', 'Imperial Hackers Online');
define('IH_GAZETTE_NAME', 'Imperial Hacker News');
define('IH_SOURCE_URL', 'https://github.com/md99999/Imperial-Hackers-Online');
define('IH_VERSION', '0.9.10');
define('IH_DB_VERSION', '13');
define('IH_FILE', __FILE__);
define('IH_PATH', plugin_dir_path(__FILE__));
define('IH_URL', plugin_dir_url(__FILE__));

require_once IH_PATH . 'includes/class-ih-core.php';
require_once IH_PATH . 'includes/class-ih-installer.php';
require_once IH_PATH . 'includes/class-ih-health.php';
require_once IH_PATH . 'includes/data/class-ih-ships.php';
require_once IH_PATH . 'includes/services/class-factions.php';
require_once IH_PATH . 'includes/services/class-pathfinder.php';
require_once IH_PATH . 'includes/services/class-player-service.php';
require_once IH_PATH . 'includes/services/class-port-service.php';
require_once IH_PATH . 'includes/services/class-planet-service.php';
require_once IH_PATH . 'includes/services/class-combat-service.php';
require_once IH_PATH . 'includes/services/class-message-service.php';
require_once IH_PATH . 'includes/services/class-team-service.php';
require_once IH_PATH . 'includes/services/class-universe-forge.php';
require_once IH_PATH . 'includes/services/class-discovery-service.php';
require_once IH_PATH . 'includes/services/class-maintenance-service.php';
require_once IH_PATH . 'includes/services/class-seized-service.php';
require_once IH_PATH . 'includes/services/class-bounty-service.php';
require_once IH_PATH . 'includes/frontend/class-ih-ui.php';
require_once IH_PATH . 'includes/frontend/class-ih-actions.php';
require_once IH_PATH . 'includes/frontend/class-ih-shortcodes.php';

register_activation_hook(__FILE__, ['IH_Installer', 'activate']);
register_deactivation_hook(__FILE__, ['IH_Installer', 'deactivate']);

add_action('plugins_loaded', ['IH_Installer', 'maybe_upgrade']);
add_action('init', ['IH_Shortcodes', 'register']);
add_action('init', ['IH_Installer', 'ensure_pages'], 20);
add_action('template_redirect', ['IH_Actions', 'handle']);
add_action('wp_enqueue_scripts', ['IH_UI', 'enqueue_assets']);
add_action(IH_Maintenance::HOURLY_HOOK, ['IH_Maintenance', 'cron_hourly']);
add_action(IH_Maintenance::DAILY_HOOK, ['IH_Maintenance', 'cron_daily']);

if (is_admin()) {
    require_once IH_PATH . 'admin/class-ih-admin.php';
    IH_Admin::init();
}
