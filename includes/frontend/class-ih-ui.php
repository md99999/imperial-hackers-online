<?php
if (!defined('ABSPATH')) exit;

/**
 * Front-end helpers: page URLs, navigation, flash messages and form scaffolding.
 */
class IH_UI {
    /**
     * key => [page title, slug, shortcode, nav label]
     * Order is the in-game navigation order, following the flow of play: move and trade,
     * then navigation, then your holdings, then the social pages. The keys are the engine's
     * page names; the titles, slugs and labels are what players see.
     */
    const PAGES = [
        'dashboard' => ['Imperial Hackers', 'imperial-hackers-online', 'ih_dashboard', 'Home'],
        'sector'    => ['Imperial Hackers - Subnet', 'imperial-hackers-online-subnet', 'ih_subnet', 'Subnet'],
        'computer'  => ['Imperial Hackers - Scanner', 'imperial-hackers-online-scanner', 'ih_scanner', 'Scanner'],
        'port'      => ['Imperial Hackers - Systems', 'imperial-hackers-online-systems', 'ih_systems', 'Systems'],
        'map'       => ['Imperial Hackers - Map', 'imperial-hackers-online-map', 'ih_map', 'Map'],
        'planet'    => ['Imperial Hackers - Buildings', 'imperial-hackers-online-buildings', 'ih_buildings', 'Buildings'],
        'ship'      => ['Imperial Hackers - My Computer', 'imperial-hackers-online-computer', 'ih_computer', 'My Computer'],
        'team'      => ['Imperial Hackers - Crew', 'imperial-hackers-online-crew', 'ih_crew', 'Crew'],
        'messages'  => ['Imperial Hackers - Messages', 'imperial-hackers-online-messages', 'ih_messages', 'Messages'],
        'rankings'  => ['Imperial Hackers - Rankings', 'imperial-hackers-online-rankings', 'ih_rankings', 'Rankings'],
        'gazette'   => ['Imperial Hackers - Imperial Hacker News', 'imperial-hackers-online-news', 'ih_news', 'News'],
        'howto'     => ['Imperial Hackers - How to Play', 'imperial-hackers-online-how-to-play', 'ih_howto', 'How to Play'],
        'faq'       => ['Imperial Hackers - FAQ', 'imperial-hackers-online-faq', 'ih_faq', 'FAQ'],
    ];

    public static function url($key, $args = []) {
        static $cache = [];
        // The Subnet page lives on the Scanner page now; links and redirects to it land there.
        if ($key === 'sector') $key = 'computer';
        if (!isset($cache[$key])) {
            $ids = get_option('ih_page_ids', []);
            $url = '';
            if (!empty($ids[$key]) && get_post_status($ids[$key]) === 'publish') $url = get_permalink($ids[$key]);
            if (!$url && isset(self::PAGES[$key])) {
                $page = get_page_by_path(self::PAGES[$key][1]);
                $url = $page ? get_permalink($page) : home_url('/' . self::PAGES[$key][1] . '/');
            }
            $cache[$key] = $url;
        }
        return $args ? add_query_arg($args, $cache[$key]) : $cache[$key];
    }

    public static function enqueue_assets() {
        wp_register_style('imperial-hackers-online', IH_URL . 'assets/css/imperial-hackers-online.css', [], IH_VERSION);
        wp_register_script('imperial-hackers-online', IH_URL . 'assets/js/imperial-hackers-online.js', [], IH_VERSION, true);
        global $post;
        if (!is_singular() || !$post) return;
        foreach (self::PAGES as $def) {
            if (has_shortcode($post->post_content, $def[2])) {
                wp_enqueue_style('imperial-hackers-online');
                wp_enqueue_script('imperial-hackers-online');
                return;
            }
        }
    }

    /**
     * The tags and attributes the game's HTML helpers (form_open, button, fly_to, the badges and
     * bars) produce. Their output is printed through wp_kses() with this list, so whatever reaches
     * a helper, only these can come out of it.
     */
    public static function allowed_html() {
        static $allowed = null;
        if ($allowed !== null) return $allowed;
        $common = ['class' => true, 'id' => true, 'title' => true, 'aria-label' => true, 'aria-current' => true, 'aria-hidden' => true];
        $allowed = [
            'form'    => $common + ['method' => true, 'action' => true],
            'input'   => $common + ['type' => true, 'name' => true, 'value' => true, 'maxlength' => true, 'min' => true, 'max' => true,
                                    'step' => true, 'size' => true, 'placeholder' => true, 'required' => true, 'checked' => true,
                                    'disabled' => true, 'autocomplete' => true],
            'button'  => $common + ['type' => true, 'name' => true, 'value' => true, 'disabled' => true, 'data-confirm' => true],
            'a'       => $common + ['href' => true, 'target' => true, 'rel' => true],
            'span'    => $common, 'div' => $common, 'nav' => $common, 'section' => $common, 'p' => $common,
            'h1'      => $common, 'h2' => $common, 'h3' => $common, 'h4' => $common,
            'strong'  => $common, 'em' => $common, 'small' => $common, 'code' => $common, 'br' => [],
            'ul'      => $common, 'ol' => $common, 'li' => $common,
            'table'   => $common, 'thead' => $common, 'tbody' => $common, 'tr' => $common,
            'th'      => $common + ['colspan' => true, 'scope' => true], 'td' => $common + ['colspan' => true],
        ];
        return $allowed;
    }

    public static function flash($type, $message) {
        $key = 'ih_flash_' . get_current_user_id();
        $list = get_transient($key);
        if (!is_array($list)) $list = [];
        $list[] = [$type, $message];
        set_transient($key, $list, 5 * MINUTE_IN_SECONDS);
    }

    /**
     * The System Notifications and Reconnaissance block under the menu: the game's messages from the last action
     * (arrived at a subnet, found an exploit, raids, attacks...) and, given $extra, the targets
     * panel. Nothing is shown when there is nothing to say.
     */
    public static function render_flashes($extra = '') {
        $key = 'ih_flash_' . get_current_user_id();
        $list = get_transient($key);
        if ($list) delete_transient($key);
        $list = is_array($list) ? $list : [];
        // Building news that happened while the hacker was away (scammers starving, walk-outs).
        $p = IH_Player::current();
        if ($p) $list = array_merge(IH_Planets::take_notices($p->id), $list);
        $out = '';
        foreach ($list as $f) {
            // Plain text, which may already carry entities: a game exception escapes the values it
            // puts in its message when it is thrown. wp_kses() with no tags allowed strips any markup
            // and encodes stray < > & without encoding an existing entity a second time.
            $out .= '<div class="ih-flash ih-flash-' . esc_attr($f[0]) . '">' . nl2br(wp_kses($f[1], [])) . '</div>';
        }
        $out .= $extra;
        if ($out === '') return '';
        return '<section class="ih-notify" aria-label="System Notifications and Reconnaissance"><h3 class="ih-notify-title">System Notifications and Reconnaissance</h3>'
            . $out . '</section>';
    }

    /** The targets panel (see _targets-alert.php) as HTML, for the System Notifications block. */
    public static function targets_alert($p, $on_scanner = false) {
        if (!$p) return '';
        $ih_on_scanner = $on_scanner;
        ob_start();
        include IH_PATH . 'includes/frontend/views/_targets-alert.php';
        return trim(ob_get_clean());
    }

    /**
     * Opens a POST form for a game action; close it with </form>.
     * The form carries the page it was submitted from, so actions that stay put return here.
     * (wp_get_referer() cannot be used for that: it returns false when the referring page is
     * the same URL as the request, which is exactly the case for these self-posting forms.)
     */
    public static function form_open($action, $class = '') {
        // sanitize_key() lowercases the action on the way back in, so a name with a capital in it
        // would never match its handler. Catch that while developing rather than in play.
        if (defined('WP_DEBUG') && WP_DEBUG && $action !== sanitize_key($action)) {
            _doing_it_wrong(__METHOD__, esc_html(sprintf('The action name "%s" must be lowercase.', $action)), esc_html(IH_VERSION));
        }
        return '<form method="post" class="ih-form ' . esc_attr($class) . '">'
            . '<input type="hidden" name="ih_action" value="' . esc_attr($action) . '">'
            . '<input type="hidden" name="ih_return" value="' . esc_url(self::current_url()) . '">'
            . wp_nonce_field('ih_action', 'ih_nonce', true, false);
    }

    /** The URL of the page being viewed, including its query string. */
    public static function current_url() {
        $url = home_url(add_query_arg([]));
        return remove_query_arg(['ih_action', 'ih_nonce', '_wp_http_referer'], $url);
    }

    /** Opens a GET form targeting a game page, preserving query args such as ?page_id= on plain permalinks. */
    public static function get_form_open($key, $class = 'ih-inline') {
        $url = self::url($key);
        $html = '<form method="get" class="' . esc_attr($class) . '" action="' . esc_url(strtok($url, '?')) . '">';
        $query = wp_parse_url($url, PHP_URL_QUERY);
        if ($query) {
            parse_str($query, $args);
            foreach ($args as $name => $value) {
                $html .= '<input type="hidden" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '">';
            }
        }
        return $html;
    }

    /** A one-button form, optionally with hidden fields and a confirmation prompt. */
    public static function button($action, $label, $fields = [], $class = '', $confirm = '') {
        $html = self::form_open($action, 'ih-inline');
        foreach ($fields as $name => $value) {
            $html .= '<input type="hidden" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '">';
        }
        $attr = $confirm ? ' data-confirm="' . esc_attr($confirm) . '"' : '';
        return $html . '<button type="submit" class="ih-btn ' . esc_attr($class) . '"' . $attr . '>' . esc_html($label) . '</button></form>';
    }

    /**
     * An action that looks like a link rather than a button: used for the subnet numbers beside
     * systems, which route you there and connect. It stays a POST with its nonce, because clicking it
     * spends turns, and a link that changes the game on a GET would be both wrong and unsafe.
     */
    public static function link_button($action, $label, $fields = [], $title = '', $confirm = '') {
        $html = self::form_open($action, 'ih-inline');
        foreach ($fields as $name => $value) {
            $html .= '<input type="hidden" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '">';
        }
        $attr = ($title ? ' title="' . esc_attr($title) . '"' : '')
            . ($confirm ? ' data-confirm="' . esc_attr($confirm) . '"' : '');
        return $html . '<button type="submit" class="ih-linkish"' . $attr . '>' . esc_html($label) . '</button></form>';
    }

    /**
     * The label for connecting to a system: you hack in to a DataHouse, and connect to a Syndicate
     * or a shop. With $route, the Route & ... version.
     */
    public static function connect_label($port, $route = false) {
        $verb = ($port && IH_Ports::is_datahouse($port)) ? 'Hack In' : 'Connect';
        return $route ? 'Route & ' . $verb : $verb;
    }

    /**
     * A subnet number that routes you there and connects (Route & Connect), when that is possible:
     * there is a system, you are not already in it, and you have the turns. Otherwise it is plain
     * text, with the reason.
     *
     * @param object      $p
     * @param int         $sector
     * @param int|null    $turns  the turns the trip costs, when already worked out
     * @param string|null $label  what to show; the subnet number by default
     * @param bool|null   $has_port whether a system is there, when the caller already knows; saves
     *                              a query per row in the system tables, which run to sixty rows
     */
    public static function fly_to($p, $sector, $turns = null, $label = null, $has_port = null) {
        $sector = (int) $sector;
        $label = $label === null ? IH_Game::subnet($sector) : $label;
        if ($sector === (int) $p->sector_id) {
            return '<span title="You are here">' . esc_html($label) . '</span>';
        }
        if (!($has_port === null ? IH_Ports::in_sector($sector) : $has_port)) {
            return '<span title="No system in this subnet">' . esc_html($label) . '</span>';
        }
        if ($turns !== null && (int) $p->turns_remaining < (int) $turns) {
            return '<span class="ih-dim" title="' . esc_attr(sprintf('%d turns needed, you have %d', (int) $turns, (int) $p->turns_remaining))
                . '">' . esc_html($label) . '</span>';
        }
        $title = $turns !== null
            ? sprintf('Route to subnet %s and connect (%d turns)', IH_Game::subnet($sector), (int) $turns)
            : sprintf('Route to subnet %s and connect', IH_Game::subnet($sector));
        return self::link_button('fly', $label, ['target' => $sector, 'dock' => 1], $title);
    }

    /**
     * A building's subnet number that routes you there and enters (Route & Enter), when you can
     * reach it. Entering itself is free, so the cost is purely the route hops.
     *
     * @param object      $p
     * @param object      $planet
     * @param int|null    $turns the turns the trip costs, when already worked out
     * @param string|null $label what to show; the subnet number by default
     */
    public static function fly_to_planet($p, $planet, $turns = null, $label = null) {
        $sector = (int) $planet->sector_id;
        $label = $label === null ? IH_Game::subnet($sector) : $label;
        if ($sector === (int) $p->sector_id) {
            return '<span title="You are here">' . esc_html($label) . '</span>';
        }
        if ($turns !== null && (int) $p->turns_remaining < (int) $turns) {
            return '<span class="ih-dim" title="' . esc_attr(sprintf('%d turns needed, you have %d', (int) $turns, (int) $p->turns_remaining))
                . '">' . esc_html($label) . '</span>';
        }
        return self::link_button('fly', $label, ['target' => $sector, 'planet' => (int) $planet->id],
            $turns !== null
                ? sprintf('Route to %s and enter (%d turns)', $planet->planet_name, (int) $turns)
                : sprintf('Route to %s and enter', $planet->planet_name));
    }

    /**
     * A route's risk as pips and a word: how the Buildings page shows that a route looks dangerous
     * without saying what is waiting on it.
     */
    public static function risk_badge($risk) {
        $level = max(0, min(4, (int) $risk['level']));
        $class = $level >= 3 ? 'ih-bad' : ($level === 2 ? 'ih-special' : 'ih-good');
        $pips = str_repeat('&#9679;', $level) . str_repeat('&#9675;', 4 - $level);
        return '<span class="ih-risk ' . $class . '" title="' . esc_attr(sprintf('Route risk: %s', $risk['label'])) . '">'
            . $pips . ' <span class="ih-small">' . esc_html($risk['label']) . '</span></span>';
    }

    /**
     * A rating badge in the route risk's style, the other way round: more pips is better. $max is
     * the top level (4, or 3 for a matchup); $title is the tooltip carrying the figure behind it.
     */
    public static function rating_badge($rating, $title, $max = 4) {
        $level = max(0, min($max, (int) $rating['level']));
        $class = $level >= $max - 1 ? 'ih-good' : ($level >= 2 || ($max === 3 && $level === 1) ? 'ih-special' : 'ih-bad');
        $pips = str_repeat('&#9679;', $level) . str_repeat('&#9675;', $max - $level);
        return '<span class="ih-risk ' . $class . '" title="' . esc_attr($title) . '">'
            . $pips . ' <span class="ih-small">' . esc_html($rating['label']) . '</span></span>';
    }

    public static function status_bar($p) {
        $ship = IH_Player::ship($p);
        $items = [
            'Hacker' => esc_html($p->alias_name),
            'Subnet' => '<a href="' . esc_url(self::url('sector')) . '">' . IH_Game::subnet($p->sector_id) . '</a>',
            'Turns' => '<span class="' . ((int) $p->turns_remaining ? 'ih-good' : 'ih-bad') . '">' . (int) $p->turns_remaining
                . '</span> of ' . (int) IH_Settings::get('turns_per_day'),
            'Credits' => IH_Game::fmt($p->credits),
            'Storage' => IH_Player::holds_used($p) . '/' . (int) $p->cargo_holds,
            'Security' => IH_Game::fmt($p->fighters),
            'Honeypots' => IH_Game::fmt($p->shield_points),
            'Computer' => esc_html($ship['name']),
        ];
        $html = '<div class="ih-status">';
        foreach ($items as $label => $value) {
            $html .= '<span class="ih-stat"><span class="ih-label">' . esc_html($label) . '</span> ' . $value . '</span>';
        }
        return $html . '</div>';
    }

    /**
     * A one-line reminder of what a turn is: what each action costs, what is free,
     * and when turns come back. Shown on every game page under the status bar.
     */
    public static function turn_bar($p) {
        $s = IH_Settings::all();
        $left = (int) $p->turns_remaining;
        $reset = new DateTime('tomorrow', wp_timezone());
        // Both sides real Unix time: current_time('timestamp') is shifted by the site's UTC offset.
        $in = human_time_diff(time(), $reset->getTimestamp());

        $costs = [
            sprintf('route to another subnet %s', self::turns($s['move_turn_cost'])),
            sprintf('connect to a system %s', self::turns($s['dock_turn_cost'])),
            sprintf('attack %s', self::turns($s['attack_turn_cost'])),
        ];
        $html = '<div class="ih-turnbar' . ($left ? '' : ' ih-turnbar-empty') . '">';
        $html .= $left
            ? sprintf('<strong>%d of %d turns left today.</strong>', $left, (int) $s['turns_per_day'])
            : '<strong>No turns left today.</strong> You can still trade while connected, manage buildings, and use the Scanner, Map and Messages.';
        $html .= ' <span class="ih-dim">Costs a turn:</span> ' . implode(', ', $costs) . '.';
        $html .= ' <span class="ih-dim">Free:</span> spending and selling while connected, haggling, disconnecting, entering buildings,'
            . ' Assign and Remove, Shell Companies, the Scanner, messages and rankings.';
        if ((int) $p->docked_port_id) {
            $html .= ' <span class="ih-good">You are connected: trade as often as you like, for no turns, until you route away.</span>';
        }
        $html .= sprintf(' <span class="ih-dim">Turns reset in %s (midnight site time); unused turns do not carry over.</span>', esc_html($in));
        return $html . '</div>';
    }

    private static function turns($n) {
        $n = (int) $n;
        return $n === 1 ? '1 turn' : $n . ' turns';
    }

    public static function nav($current, $p) {
        $unread = $p ? IH_Messages::unread_count($p->id) : 0;
        $html = '<nav class="ih-nav" aria-label="Imperial Hackers Online">';
        foreach (self::PAGES as $key => $def) {
            if ($key === 'sector') continue;   // shown as part of the Scanner page
            $label = esc_html($def[3]);
            if ($key === 'messages' && $unread) $label .= ' <span class="ih-badge">' . $unread . '</span>';
            $html .= '<a href="' . esc_url(self::url($key)) . '"' . ($key === $current ? ' class="ih-active" aria-current="page"' : '') . '>' . $label . '</a>';
        }
        return $html . '</nav>';
    }

    /** Footer status bar: a quick recap of the hacker's standing, plus the site credit. */
    public static function footer_bar($p) {
        $items = [];
        if ($p) {
            $items['Hacker'] = esc_html($p->alias_name);
            $items['Rank'] = esc_html(IH_Game::rank_title($p->experience));
            $items['Subnet'] = IH_Game::subnet($p->sector_id);
            $items['Turns'] = (int) $p->turns_remaining . ' of ' . (int) IH_Settings::get('turns_per_day');
            $items['Credits'] = IH_Game::fmt($p->credits);
            $items['Net worth'] = IH_Game::fmt(IH_Player::net_worth($p));
        }
        $html = '<div class="ih-footer"><span class="ih-footer-stats">';
        foreach ($items as $label => $value) {
            $html .= '<span class="ih-stat"><span class="ih-label">' . esc_html($label) . '</span> ' . $value . '</span> ';
        }
        $html .= '</span><span class="ih-stat">' . esc_html(IH_GAME_NAME) . ' v' . esc_html(IH_VERSION)
            . ' &middot; <a href="' . esc_url(IH_SOURCE_URL) . '" target="_blank" rel="noopener">source on GitHub</a></span>';
        return $html . '</div>';
    }

    public static function port_badge($port) {
        if (!$port) return '';
        $code = IH_Ports::class_code($port->port_class);
        $cls = in_array((int) $port->port_class, [IH_Ports::ARMORY, IH_Ports::SHIPYARD], true) ? 'ih-special' : 'ih-port-code';
        return '<span class="' . $cls . '">' . esc_html($code) . '</span>';
    }

    /**
     * Renders a system's "B S B" class with colour per letter, followed by "+R" when it deals in
     * Crypto Vaults.
     *
     * The three letters are the system's class, and say what it does with Data Classes 1, 2 and 3
     * in order. Crypto Vaults are not part of the class, so they hang off the end as a marked chip,
     * green where the system buys and cyan where it sells, like the letters.
     */
    public static function pattern($port) {
        if (!IH_Ports::is_trading_port($port)) return self::port_badge($port);
        $out = '';
        $datahouse = IH_Ports::kind($port) === 'DataHouse';
        foreach (str_split(IH_Ports::CLASSES[(int) $port->port_class]) as $ch) {
            if ($ch === 'B' && $datahouse) {
                // A DataHouse buys nothing: a class it does not have is shown as a dash.
                $out .= '<span class="ih-dim" title="Not available here">-</span>';
                continue;
            }
            $out .= '<span class="' . ($ch === 'B' ? 'ih-buy' : 'ih-sell') . '">' . $ch . '</span>';
        }
        return '<span class="ih-port-code">' . $out . '</span>' . self::specialist_chip($port);
    }

    /** "+R" after a system's class code: it deals in Crypto Vaults, and which way round. */
    public static function specialist_chip($port) {
        $key = IH_Ports::specialty($port);
        if (!$key) return '';
        $buying = IH_Ports::mode($port, $key) === 'buying';
        return ' <span class="ih-spec-chip ' . ($buying ? 'ih-buy' : 'ih-sell') . '" title="'
            . esc_attr(sprintf('%s %s', $buying ? 'Buys' : 'Sells', IH_Game::label($key)))
            . '">+R</span>';
    }

    /** A table cell's worth: the DataHouse/Syndicate tag, or the shop's name for the two shops. */
    public static function kind_cell($port) {
        $badge = self::kind_badge($port);
        return $badge !== '' ? $badge : '<span class="ih-dim">' . esc_html(IH_Ports::kind($port)) . '</span>';
    }

    /** "DataHouse" or "Syndicate", for a system name. */
    public static function kind_badge($port) {
        if (!$port || !IH_Ports::is_trading_port($port)) return '';
        $kind = IH_Ports::kind($port);
        return '<span class="ih-kind ih-kind-' . esc_attr(strtolower($kind)) . '">' . esc_html($kind) . '</span>';
    }

    public static function time_ago($mysql) {
        $ts = strtotime($mysql);
        return $ts ? human_time_diff($ts, current_time('timestamp')) . ' ago' : '';
    }
}
