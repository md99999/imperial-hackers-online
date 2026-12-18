<?php
if (!defined('ABSPATH')) exit;

/**
 * Registers the game shortcodes. Each renders a shared frame (status bar, navigation, notices)
 * around a view from includes/frontend/views. They work in posts and pages alike; the home page
 * and the How to Play guide also render for visitors who are not signed in.
 */
class IH_Shortcodes {
    /** Pages readable without signing in or having a hacker. */
    const PUBLIC_PAGES = ['dashboard', 'howto', 'gazette', 'faq'];

    /** Attributes the current shortcode was called with; views read them through atts(). */
    private static $atts = [];

    public static function register() {
        foreach (IH_UI::PAGES as $key => $def) {
            add_shortcode($def[2], function ($atts) use ($key) {
                return IH_Shortcodes::render($key, is_array($atts) ? $atts : []);
            });
        }
    }

    /**
     * A shortcode attribute, for views that accept them.
     * The Gazette takes limit="20" and compact="1", which suits a sidebar widget.
     */
    public static function att($name, $default = '') {
        return isset(self::$atts[$name]) ? self::$atts[$name] : $default;
    }

    public static function render($key, $atts = []) {
        self::$atts = $atts;
        // The old Subnet page shows the Scanner page, which now includes the subnet.
        if ($key === 'sector') $key = 'computer';
        // $key picks the view file to include below, so it must be one of the game's own page keys
        // (and a plain word): never anything a request could supply.
        if (!is_string($key) || !isset(IH_UI::PAGES[$key]) || !preg_match('/^[a-z_]+$/', $key)) return '';
        // Shortcodes can run in admin/REST contexts (block editor previews); keep those cheap.
        if (is_admin() || (defined('REST_REQUEST') && REST_REQUEST)) {
            return '<p>[Imperial Hackers Online: ' . esc_html(IH_UI::PAGES[$key][0]) . ']</p>';
        }
        wp_enqueue_style('imperial-hackers-online');
        wp_enqueue_script('imperial-hackers-online');

        ob_start();

        // Compact is for a widget: the panel and nothing else. No game title, status bar, turn bar,
        // navigation, notices or footer, whether or not the reader is signed in.
        if (!empty($atts['compact'])) {
            echo '<div class="ih-game ih-page-' . esc_attr($key) . ' ih-compact">';
            $p = is_user_logged_in() ? IH_Player::current() : null;
            if ((in_array($key, self::PUBLIC_PAGES, true) || $key === 'rankings') && IH_Game::universe_exists()) {
                include IH_PATH . 'includes/frontend/views/' . ($key === 'dashboard' ? '_welcome' : $key) . '.php';
            } else {
                echo '<div class="ih-panel"><p class="ih-small"><a href="' . esc_url(IH_UI::url('dashboard')) . '">'
                    . esc_html(IH_GAME_NAME) . '</a></p></div>';
            }
            echo '</div>';
            return ob_get_clean();
        }

        echo '<div class="ih-game ih-page-' . esc_attr($key) . '">';
        echo '<div class="ih-title">' . esc_html(IH_GAME_NAME) . '</div>';

        if (!is_user_logged_in()) {
            // The home page doubles as the shop window: the guide and the standings are public,
            // so visitors can see what the game is before they sign up.
            if (in_array($key, self::PUBLIC_PAGES, true)) {
                include IH_PATH . 'includes/frontend/views/' . ($key === 'dashboard' ? '_welcome' : $key) . '.php';
                echo wp_kses(IH_UI::footer_bar(null), IH_UI::allowed_html());
            } else {
                echo '<div class="ih-panel"><p>Hackers must sign in to play.</p><p><a class="ih-btn" href="' . esc_url(wp_login_url(get_permalink())) . '">Sign in</a>';
                if (get_option('users_can_register')) echo ' <a class="ih-btn ih-btn-alt" href="' . esc_url(wp_registration_url()) . '">Create an account</a>';
                echo ' <a class="ih-btn ih-btn-alt" href="' . esc_url(IH_UI::url('dashboard')) . '">How to play</a></p></div>';
            }
        } elseif (!IH_Game::universe_exists()) {
            echo '<div class="ih-panel"><p>The network has not been founded yet.</p>';
            if (current_user_can('manage_options')) {
                echo '<p><a class="ih-btn" href="' . esc_url(admin_url('admin.php?page=ih_universe')) . '">Found the network</a></p>';
            }
            echo '</div>';
        } else {
            $p = IH_Player::current();
            if ($p) {
                echo wp_kses(IH_UI::status_bar($p), IH_UI::allowed_html());
                echo wp_kses(IH_UI::turn_bar($p), IH_UI::allowed_html());
                echo wp_kses(IH_UI::nav($key, $p), IH_UI::allowed_html());
            }
            // The Scanner, Systems, My Computer and Buildings pages add the targets panel to the System Notifications.
            echo wp_kses(IH_UI::render_flashes(($p && in_array($key, ['computer', 'port', 'ship', 'planet'], true)) ? IH_UI::targets_alert($p, $key === 'computer') : ''), IH_UI::allowed_html());
            if (!$p && !in_array($key, self::PUBLIC_PAGES, true)) {
                echo '<div class="ih-panel"><p>You need a hacker before you can play.</p><p><a class="ih-btn" href="' . esc_url(IH_UI::url('dashboard')) . '">Create a hacker</a></p></div>';
            } else {
                include IH_PATH . 'includes/frontend/views/' . $key . '.php';
            }
            echo wp_kses(IH_UI::footer_bar($p), IH_UI::allowed_html());
        }
        echo '</div>';
        return ob_get_clean();
    }
}
