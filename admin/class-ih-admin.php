<?php
if (!defined('ABSPATH')) exit;

/**
 * wp-admin screens: dashboard, network founding, settings, hackers, systems, buildings,
 * maintenance and logs. (The screen slugs keep the engine's names.)
 */
class IH_Admin {
    const CAP = 'manage_options';

    const SCREENS = [
        'ih_dashboard'   => ['Dashboard', 'dashboard'],
        'ih_universe'    => ['Network Founding', 'universe'],
        'ih_settings'    => ['Settings', 'settings'],
        'ih_players'     => ['Hackers', 'players'],
        'ih_ports'       => ['Systems', 'ports'],
        'ih_planets'     => ['Buildings', 'planets'],
        'ih_teams'       => ['Crews', 'teams'],
        'ih_maintenance' => ['Maintenance', 'maintenance'],
        'ih_logs'        => ['Logs', 'logs'],
    ];

    const POST_ACTIONS = ['setup_pages', 'forge', 'reset_universe', 'export', 'save_settings', 'player_update',
                          'player_delete', 'ports_restock', 'run_maintenance', 'broadcast', 'team_disband'];

    public static function init() {
        add_action('admin_menu', [__CLASS__, 'menu']);
        add_action('admin_notices', ['IH_Health', 'notice']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'assets']);
        foreach (self::POST_ACTIONS as $action) {
            add_action('admin_post_ih_' . $action, function () use ($action) {
                IH_Admin::handle($action);
            });
        }
    }

    public static function menu() {
        add_menu_page('Imperial Hackers Online', 'Imperial Hackers Online', self::CAP, 'ih_dashboard', [__CLASS__, 'render'], 'dashicons-desktop', 58);
        foreach (self::SCREENS as $slug => $def) {
            add_submenu_page('ih_dashboard', 'Imperial Hackers Online ' . $def[0], $def[0], self::CAP, $slug, [__CLASS__, 'render']);
        }
    }

    public static function assets($hook) {
        if (strpos($hook, 'ih_') === false) return;
        wp_add_inline_style('common', '
            .ih-admin .ih-cards{display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:12px;margin:16px 0}
            .ih-admin .ih-card{background:#fff;border:1px solid #c3c4c7;padding:12px 16px}
            .ih-admin .ih-card strong{display:block;font-size:24px;line-height:1.3}
            .ih-admin .ih-danger{border-left:4px solid #d63638;background:#fff;padding:12px 16px;margin:16px 0}
            .ih-admin .ih-ok{color:#008a20}.ih-admin .ih-warning{color:#996800}.ih-admin .ih-error{color:#d63638}
            .ih-admin .ih-box{background:#fff;border:1px solid #c3c4c7;padding:12px 16px;margin:16px 0}
            .ih-admin input.small-text{width:90px}
        ');
    }

    public static function render() {
        if (!current_user_can(self::CAP)) wp_die('Not allowed.');
        // is_scalar first: sanitize_key() throws a TypeError on an array, and ?page[]=x is
        // the sort of thing a scanner tries. Everything else here reads a posted field through
        // post(), which already discards non-scalars.
        $page = isset($_GET['page']) && is_scalar($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : 'ih_dashboard'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which admin screen to show; changes nothing.
        // The view file comes only from the fixed SCREENS list, never from the request itself.
        $view = isset(self::SCREENS[$page]) ? self::SCREENS[$page][1] : 'dashboard';
        if (!preg_match('/^[a-z_]+$/', $view)) $view = 'dashboard';
        echo '<div class="wrap ih-admin"><h1>Imperial Hackers Online &mdash; ' . esc_html(self::SCREENS[$page][0] ?? 'Dashboard') . '</h1>';
        self::render_notices();
        include IH_PATH . 'admin/views/' . $view . '.php';
        echo '</div>';
    }

    /** Opens an admin-post form for $action with nonce. */
    /**
     * Prints the opening of an admin-post form for one of the game's admin actions, with its nonce.
     *
     * @param string $action  the handler, without the ih_ prefix
     * @param string $confirm a question the browser asks before submitting, if any (plain text)
     * @param string $style   inline CSS for the form, if any
     */
    public static function print_form_open($action, $confirm = '', $style = '') {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"'
            . ($confirm !== '' ? ' onsubmit="' . esc_attr('return confirm(' . wp_json_encode($confirm) . ');') . '"' : '')
            . ($style !== '' ? ' style="' . esc_attr($style) . '"' : '')
            . '><input type="hidden" name="action" value="ih_' . esc_attr($action) . '">';
        wp_nonce_field('ih_admin_' . $action, '_ihnonce');
    }

    public static function notice($type, $message) {
        $key = 'ih_admin_notice_' . get_current_user_id();
        $list = get_transient($key) ?: [];
        $list[] = [$type, $message];
        set_transient($key, $list, 5 * MINUTE_IN_SECONDS);
    }

    private static function render_notices() {
        $key = 'ih_admin_notice_' . get_current_user_id();
        $list = get_transient($key);
        if (!$list) return;
        delete_transient($key);
        foreach ($list as $n) {
            echo '<div class="notice notice-' . esc_attr($n[0]) . ' is-dismissible"><p>' . wp_kses($n[1], []) . '</p></div>';
        }
    }

    public static function handle($action) {
        if (!current_user_can(self::CAP)) {
            IH_Log::security('admin_refused', sprintf('A signed-in user without administrator rights tried the admin action %s.', $action));
            wp_die('Not allowed.', 403);
        }
        check_admin_referer('ih_admin_' . $action, '_ihnonce');
        $back = wp_get_referer() ?: admin_url('admin.php?page=ih_dashboard');
        try {
            $method = 'do_' . $action;
            self::$method();
        } catch (IH_Game_Exception $e) {
            self::notice('error', $e->getMessage());
        }
        wp_safe_redirect($back);
        exit;
    }

    /** A posted field as a string; non-scalars are discarded so sanitisers get what they expect. */
    private static function post($name, $default = '') {
        // Only called from the do_* handlers, which handle() reaches after check_admin_referer().
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in handle().
        if (!isset($_POST[$name]) || !is_scalar($_POST[$name])) return $default;
        // Raw on purpose: each handler applies the sanitiser its field needs (int casts,
        // sanitize_key(), sanitize_text_field(), IH_Settings::update()'s per-key checks).
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- see above.
        return wp_unslash((string) $_POST[$name]);
    }

    /** A posted array of settings, keys and values reduced to strings. */
    private static function post_array($name) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in handle() before any handler runs.
        if (empty($_POST[$name]) || !is_array($_POST[$name])) return [];
        $out = [];
        // Keys are reduced with sanitize_key() and values to strings here; IH_Settings::update()
        // then checks each value against its own key's rules.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- see above.
        foreach (wp_unslash($_POST[$name]) as $key => $value) {
            if (is_scalar($value)) $out[sanitize_key($key)] = (string) $value;
        }
        return $out;
    }

    // ----- Handlers -----

    private static function do_setup_pages() {
        $ids = get_option('ih_page_ids', []);
        $created = 0;
        $renamed = 0;
        foreach (IH_UI::PAGES as $key => $def) {
            list($title, $slug, $shortcode) = $def;
            $existing = get_page_by_path($slug);
            if ($existing && $existing->post_status !== 'trash') {
                $ids[$key] = $existing->ID;
                // Bring pages from earlier versions up to the current "Imperial Hackers - ..." titles so the
                // game's pages are easy to pick out in the Pages list. Slugs are left alone.
                if ($existing->post_title !== $title) {
                    wp_update_post(['ID' => $existing->ID, 'post_title' => $title]);
                    $renamed++;
                }
                continue;
            }
            $ids[$key] = wp_insert_post([
                'post_title' => $title, 'post_name' => $slug, 'post_content' => '[' . $shortcode . ']',
                'post_status' => 'publish', 'post_type' => 'page', 'comment_status' => 'closed', 'ping_status' => 'closed',
            ]);
            $created++;
        }
        update_option('ih_page_ids', $ids);

        // The site menu is a single link to the home page; the in-game navigation bar on every
        // game page covers the rest. Any other items in this menu (e.g. from an earlier version
        // that listed every page) are removed.
        $menu = wp_get_nav_menu_object('Imperial Hackers Online');
        $menu_id = $menu ? $menu->term_id : wp_create_nav_menu('Imperial Hackers Online');
        if (is_wp_error($menu_id)) throw new IH_Game_Exception('Could not create the menu: ' . esc_html($menu_id->get_error_message()));
        $home_item = 0;
        foreach ((array) wp_get_nav_menu_items($menu_id) as $item) {
            if (!$item) continue;
            if (!$home_item && $item->object === 'page' && (int) $item->object_id === (int) $ids['dashboard']) {
                $home_item = (int) $item->db_id;
            } else {
                wp_delete_post($item->db_id, true);
            }
        }
        $item_id = wp_update_nav_menu_item($menu_id, $home_item, [
            'menu-item-title' => IH_GAME_NAME, 'menu-item-object' => 'page',
            'menu-item-object-id' => $ids['dashboard'], 'menu-item-type' => 'post_type',
            'menu-item-status' => 'publish', 'menu-item-parent-id' => 0, 'menu-item-position' => 1,
        ]);
        if (is_wp_error($item_id)) throw new IH_Game_Exception('Could not add the menu item: ' . esc_html($item_id->get_error_message()));

        $msg = sprintf('%d page(s) created, %d renamed to the "Imperial Hackers - ..." titles; the "Imperial Hackers Online" menu (a single home page link) is ready.', $created, $renamed);

        // Where the link should appear is the admin's choice: nowhere (the default), a block
        // theme's header, or one of the theme's classic menu locations.
        $location = sanitize_key(self::post('menu_location'));
        if ($location === 'block_header') {
            self::build_block_navigation($ids);
            $msg .= ' A block navigation menu was created for your theme\'s header.'
                . ' If the header still shows a different menu, choose "Imperial Hackers Online" in its Navigation block in the Site Editor.';
        } elseif ($location) {
            $locations = get_theme_mod('nav_menu_locations', []);
            $locations[$location] = $menu_id;
            set_theme_mod('nav_menu_locations', $locations);
            $msg .= ' It has been assigned to the "' . $location . '" menu location.';
        } else {
            $msg .= ' It was not assigned to a theme location; add it wherever you like under Appearance.';
        }
        IH_Log::admin('setup', $msg);
        self::notice('success', $msg);
    }

    /**
     * Block themes ignore classic menus: their header Navigation block shows a wp_navigation
     * post, and when none is chosen explicitly it falls back to the most recently published one.
     * This creates (or refreshes) such a post holding a single link to the home page.
     */
    private static function build_block_navigation(array $ids) {
        $content = get_comment_delimited_block_content('core/navigation-link', [
            'label' => IH_GAME_NAME, 'type' => 'page', 'id' => (int) $ids['dashboard'],
            'url' => get_permalink($ids['dashboard']), 'kind' => 'post-type',
        ], '');

        $post_id = (int) get_option('ih_nav_post_id');
        $post = [
            'post_type' => 'wp_navigation', 'post_status' => 'publish',
            'post_title' => 'Imperial Hackers Online', 'post_content' => wp_slash($content),
        ];
        if ($post_id && get_post_type($post_id) === 'wp_navigation') {
            $post['ID'] = $post_id;
            $result = wp_update_post($post, true);
        } else {
            $result = wp_insert_post($post, true);
        }
        if (is_wp_error($result)) throw new IH_Game_Exception('Could not create the block navigation menu: ' . esc_html($result->get_error_message()));
        update_option('ih_nav_post_id', (int) $result, false);
    }

    private static function do_forge() {
        if (!self::post('confirm_warning') || trim(self::post('confirm_text')) !== 'FOUND') {
            throw new IH_Game_Exception('Network founding cancelled: tick the warning box and type FOUND to confirm.');
        }
        $gen = new IH_Universe_Forge();
        $summary = $gen->generate([
            'sectors' => (int) self::post('sectors', 500),
            'port_density' => (int) self::post('port_density', 40),
            'planet_density' => (int) self::post('planet_density', 12),
            'faction_strength' => (int) self::post('faction_strength', 100),
            'oneway_percent' => (float) self::post('oneway_percent', 4),
            'seed' => (int) self::post('seed', 0),
        ]);
        self::notice('success', sprintf(
            'Cryptara Prime is online: %s subnets, %s routes (%d one-way), %d systems, %d buildings, %d Colonial Counter Hack Team groups. Imperial Network Building in subnet %s. Took %ss.',
            IH_Game::fmt($summary['sectors']), IH_Game::fmt($summary['warps']), $summary['one_way'], $summary['ports'],
            $summary['planets'], $summary['fleets'], IH_Game::subnet($summary['drydock']), $summary['seconds']
        ));
    }

    private static function do_reset_universe() {
        if (!self::post('confirm_warning') || trim(self::post('confirm_text')) !== 'RESET') {
            throw new IH_Game_Exception('Reset cancelled: tick the warning box and type RESET to confirm.');
        }
        IH_Universe_Forge::wipe();
        IH_Log::admin('reset', 'Network and all hacker data erased.');
        self::notice('success', 'The network has been erased. Found the network to start a new game.');
    }

    private static function do_export() {
        IH_Log::admin('export', 'Network exported.');
        nocache_headers();
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="imperial-hackers-online-network-' . gmdate('Ymd-His') . '.json"');
        echo wp_json_encode(IH_Universe_Forge::export());
        exit;
    }

    private static function do_save_settings() {
        IH_Settings::update(self::post_array('ih'));
        IH_Log::admin('settings', 'Settings updated.');
        $label = function ($key) { return ucfirst(str_replace('_', ' ', $key)); };
        $warnings = [];
        if (IH_Settings::$capped) {
            $list = [];
            foreach (IH_Settings::$capped as $key => $max) {
                $list[] = IH_Settings::is_percent($key)
                    ? sprintf('%s (%d%%)', $label($key), $max)
                    : sprintf('%s (%s)', $label($key), IH_Game::fmt($max));
            }
            $warnings[] = 'These were above their ceiling and were saved at the ceiling: ' . implode(', ', $list) . '.';
        }
        if (IH_Settings::$rejected) {
            $warnings[] = 'These were not whole numbers of 0 or more and kept their previous value: '
                . implode(', ', array_map($label, IH_Settings::$rejected)) . '.';
        }
        if ($warnings) {
            self::notice('warning', 'Settings saved. ' . implode(' ', $warnings));
        } else {
            self::notice('success', 'Settings saved.');
        }
    }

    private static function do_player_update() {
        global $wpdb;
        $id = (int) self::post('player_id');
        $sector = (int) self::post('sector_id');
        if (!IH_DB::value($wpdb->prepare('SELECT id FROM %i WHERE id = %d', IH_DB::t('sectors'), $sector))) {
            throw new IH_Game_Exception('That subnet does not exist.');
        }
        IH_DB::update(IH_DB::t('players'), [
            'turns_remaining' => max(0, (int) self::post('turns_remaining')),
            'credits' => max(0, (int) self::post('credits')),
            'fighters' => max(0, (int) self::post('fighters')),
            'sector_id' => $sector, 'docked_port_id' => 0, 'landed_planet_id' => 0,
        ], ['id' => $id]);
        IH_Log::admin('player', sprintf('Edited hacker #%d (%s).', $id, IH_Player::name($id)));
        self::notice('success', 'Hacker updated.');
    }

    private static function do_player_delete() {
        global $wpdb;
        $p = IH_Player::get((int) self::post('player_id'));
        if (!$p) throw new IH_Game_Exception('Hacker not found.');
        if ((int) $p->team_id) IH_Teams::leave($p);
        IH_DB::update(IH_DB::t('planets'), ['owner_player_id' => 0, 'team_id' => 0], ['owner_player_id' => $p->id]);
        IH_DB::delete(IH_DB::t('fleets'), ['owner_player_id' => $p->id]);
        IH_DB::delete(IH_DB::t('explored'), ['player_id' => $p->id]);
        IH_DB::delete(IH_DB::t('messages'), ['recipient_player_id' => $p->id]);
        IH_DB::delete(IH_DB::t('players'), ['id' => $p->id]);
        IH_Log::admin('player', sprintf('Deleted hacker %s (#%d).', $p->alias_name, $p->id));
        self::notice('success', sprintf('Deleted %s. Their buildings are now unclaimed.', $p->alias_name));
    }

    private static function do_team_disband() {
        $team = IH_Teams::get((int) self::post('team_id'));
        if (!$team) throw new IH_Game_Exception('Crew not found.');
        foreach (IH_Teams::members($team->id) as $m) {
            IH_Messages::system($m->id, 'Crew disbanded', sprintf('%s has been disbanded by the sysop.', $team->team_name));
        }
        IH_Teams::delete($team->id);
        IH_Log::admin('team', sprintf('Disbanded crew %s.', $team->team_name));
        self::notice('success', 'Crew disbanded.');
    }

    private static function do_broadcast() {
        $n = IH_Messages::broadcast(self::post('subject'), self::post('message'));
        self::notice('success', sprintf('Announcement sent to %d hacker(s).', $n));
    }

    private static function do_ports_restock() {
        global $wpdb;
        IH_DB::query($wpdb->prepare('UPDATE %i SET ore_qty = ore_max, org_qty = org_max, equ_qty = equ_max, spec_qty = spec_max', IH_DB::t('ports')));
        IH_Log::admin('ports', 'All systems fully restocked.');
        self::notice('success', 'All systems restocked to capacity.');
    }

    private static function do_run_maintenance() {
        $which = self::post('which') === 'daily' ? 'daily' : 'hourly';
        $result = $which === 'daily' ? IH_Maintenance::daily(true, 'admin') : IH_Maintenance::hourly(true, 'admin');
        IH_Log::admin('maintenance', 'Manual run: ' . $result);
        self::notice('success', $result);
    }
}
