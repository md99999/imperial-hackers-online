<?php
if (!defined('ABSPATH')) exit;

/**
 * Handles every game form (POST -> redirect -> GET). Services throw IH_Game_Exception
 * on failure; the message becomes a flash notice on the next page.
 */
class IH_Actions {

    public static function handle() {
        $method = isset($_SERVER['REQUEST_METHOD']) && is_string($_SERVER['REQUEST_METHOD']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- only checks whether this is a game form at all; the nonce is verified below before anything is done.
        if ($method !== 'POST' || empty($_POST['ih_action']) || !is_user_logged_in()) return;

        // Where to go afterwards for actions that keep the player on the same page: the page the
        // form was submitted from. wp_get_referer() is no help here, as it returns false when the
        // referring page is the same URL as the request, which these self-posting forms always are.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- needed to send a failed-nonce request back where it came from; it only ever goes through wp_validate_redirect().
        $return = isset($_POST['ih_return']) && is_string($_POST['ih_return']) ? esc_url_raw(wp_unslash($_POST['ih_return'])) : '';
        $redirect = $return
            ? wp_validate_redirect($return, IH_UI::url('dashboard'))
            : (wp_get_raw_referer() ?: IH_UI::url('dashboard'));
        if (!isset($_POST['ih_nonce']) || !is_string($_POST['ih_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ih_nonce'])), 'ih_action')) {
            // Usually a form left open past the nonce's lifetime, sometimes a forged cross-site post.
            // Only the action's name is recorded (a key, cut short), never the posted values.
            $attempted = is_string($_POST['ih_action']) ? substr(sanitize_key(wp_unslash($_POST['ih_action'])), 0, 40) : '';
            IH_Log::security('nonce_failed', sprintf('A game form (%s) arrived without a valid security token.', $attempted !== '' ? $attempted : 'unknown action'));
            IH_UI::flash('error', 'Your session expired. Please try again.');
            wp_safe_redirect($redirect);
            exit;
        }

        $action = sanitize_key(wp_unslash($_POST['ih_action']));
        $p = IH_Player::current();
        try {
            if (!$p && $action !== 'register') throw new IH_Game_Exception('Create a hacker first.');
            list($messages, $goto) = self::dispatch($action, $p);
            foreach ((array) $messages as $m) {
                if (is_array($m)) IH_UI::flash($m[0], $m[1]); else IH_UI::flash('success', $m);
            }
            if ($goto) $redirect = IH_UI::url($goto);
        } catch (IH_Game_Exception $e) {
            IH_UI::flash($e->type, $e->getMessage());
        }
        wp_safe_redirect($redirect);
        exit;
    }

    /**
     * A posted field as a string. Anything that is not a scalar (an array posted where a string
     * is expected, say) is discarded rather than passed on, so the sanitisers below always get
     * the type they expect.
     */
    private static function field($name, $default = '') {
        // Only called from dispatch(), which handle() reaches after wp_verify_nonce() has passed.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in handle() before dispatch().
        if (!isset($_POST[$name]) || !is_scalar($_POST[$name])) return $default;
        // Raw on purpose: each caller applies the sanitiser its field needs (int(), sanitize_key(),
        // sanitize_text_field(), the message cleaners), and a message body must keep its line breaks.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- see above.
        return wp_unslash((string) $_POST[$name]);
    }

    /**
     * A posted whole number, clamped to what the game's database columns hold. Without the clamp a
     * quantity of 99999999999999999999 becomes PHP_INT_MAX, and arithmetic on it overflows.
     */
    private static function int($name) {
        $raw = self::field($name, 0);
        if (!is_numeric($raw)) return 0;
        return (int) max(-self::MAX_INT, min(self::MAX_INT, (float) $raw));
    }

    /** The largest value a signed 32-bit INT column holds. */
    const MAX_INT = 2147483647;

    private static function text($name) {
        return sanitize_text_field(self::field($name));
    }

    /** @return array [messages, page key to redirect to or null for "back"] */
    private static function dispatch($action, $p) {
        switch ($action) {
            case 'register':
                IH_Player::create(get_current_user_id(), self::text('alias'), self::text('ship_name'));
                return [['Your hacker is registered. Welcome to Cryptara Prime!'], 'sector'];

            // Navigation
            case 'move':
                $events = IH_Player::move($p, self::int('to'));
                return [$events ?: [sprintf('Routed into subnet %s.', IH_Game::subnet($p->sector_id))], 'sector'];
            case 'autopilot':
                return [IH_Player::autopilot($p, self::int('target')), 'sector'];
            case 'fly':
                // Route & Connect or Route & Enter in one go: the whole "where next" loop as a
                // single click, whether next is a system or one of your own buildings.
                return IH_Player::fly($p, self::int('target'), self::int('dock') === 1, self::int('planet'));

            // Systems
            case 'dock':
                $port = IH_Ports::dock($p);
                $msgs = array_map(function ($m) { return ['warning', $m]; }, $p->raid_messages);
                if (!empty($p->destroyed)) return [$msgs, 'dashboard'];
                if (!empty($p->kicked)) return [$msgs, 'sector'];
                $msgs[] = ['success', IH_Ports::tool_message($p, $port)];
                return [$msgs, 'port'];
            case 'undock':
                IH_Player::update($p, ['docked_port_id' => 0]);
                return [['You disconnect and drop back to the subnet.'], 'sector'];
            case 'trade':
                return [[IH_Ports::trade($p, sanitize_key(self::field('commodity')), self::int('qty'), self::int('offer'))], null];
            case 'buy_hardware':
                return [[IH_Ports::buy_hardware($p, sanitize_key(self::field('item')), self::int('qty'))], null];
            case 'buy_ship':
                return [[IH_Ports::buy_ship($p, sanitize_key(self::field('ship_type')))], null];
            case 'buy_chart':
                return [[IH_Discovery::buy_nebula_chart($p, self::text('nebula'))], null];

            // Buildings
            case 'land':
                $planet = IH_Planets::land($p, self::int('planet_id'));
                return [[sprintf('You enter %s.', $planet->planet_name)], 'planet'];
            case 'leave_planet':
                IH_Planets::leave($p);
                return [['You step back out onto the street.'], 'sector'];
            case 'claim_planet':
                return [[IH_Planets::claim($p)], null];
            case 'planet_transfer':
                return [[IH_Planets::transfer($p, sanitize_key(self::field('what')), sanitize_key(self::field('dir')), self::int('qty'))], null];
            case 'build_bastion':
                return [[IH_Planets::build_bastion($p)], null];
            // Crews
            case 'team_create':
                return [[IH_Teams::create($p, self::text('team_name'), (string) self::field('password'))], null];
            case 'team_join':
                return [[IH_Teams::join($p, self::int('team_id'), (string) self::field('password'))], null];
            case 'team_leave':
                return [[IH_Teams::leave($p)], null];
            case 'team_kick':
                return [[IH_Teams::kick($p, self::int('member_id'))], null];
            case 'team_captain':
                return [[IH_Teams::make_captain($p, self::int('member_id'))], null];
            case 'team_password':
                return [[IH_Teams::change_password($p, (string) self::field('current_password'), (string) self::field('new_password'))], null];
            case 'team_disband':
                return [[IH_Teams::disband($p)], null];
            case 'team_post':
                return [[IH_Teams::post($p, self::field('message'))], null];

            case 'remote_withdraw':
                return [[IH_Planets::remote_withdraw($p, self::int('planet_id'), self::int('amount'))], null];
            case 'crack_vault':
                return [[IH_Seized::crack($p)], 'sector'];
            case 'remote_withdraw_all':
                return [[IH_Planets::remote_withdraw_all($p)], null];
            case 'vending_fund':
                return [[IH_Planets::vending_contribute($p, self::int('amount'), self::int('planet_id'))], null];
            case 'set_fence':
                return [[IH_Planets::set_fence($p, self::int('on') === 1)], null];
            case 'vault':
                return [[IH_Planets::vault($p, sanitize_key(self::field('dir')), self::int('amount'))], null];
            case 'rename_planet':
                return [[IH_Planets::rename($p, self::text('name'))], null];
            case 'buy_colonists':
                return [[IH_Planets::buy_colonists($p, self::int('qty'))], null];
            case 'launch_worldseed':
                return [[IH_Planets::launch_worldseed($p, self::text('name'))], 'planet'];

            // Combat
            case 'attack_player':
                return [[['warning', IH_Combat::attack_player($p, self::int('target_id'), self::int('fighters'))]], 'sector'];
            case 'attack_fleet':
                return [[['warning', IH_Combat::attack_fleet($p, self::int('fleet_id'), self::int('fighters'))]], 'sector'];
            case 'attack_planet':
                return [[['warning', IH_Combat::attack_planet($p, self::int('planet_id'), self::int('fighters'))]], null];
            case 'deploy':
                return [[IH_Combat::deploy($p, self::int('qty'), sanitize_key(self::field('mode')))], 'sector'];
            case 'recall':
                return [[IH_Combat::recall($p, self::int('fleet_id'), self::int('qty'))], 'sector'];

            // Computer
            case 'rename_ship':
                return [[IH_Player::rename_ship($p, self::text('name'))], null];
            case 'jettison':
                return [[IH_Player::jettison($p, sanitize_key(self::field('commodity')), self::int('qty'))], null];

            // Messages
            case 'send_message':
                return [[IH_Messages::send($p, self::int('recipient_id'), self::text('subject'), self::field('message'))], null];
            case 'delete_message':
                return [[IH_Messages::delete($p, self::int('message_id'))], null];
            case 'delete_read':
                return [[IH_Messages::delete_read($p)], null];
            case 'post_news':
                return [[IH_Messages::post_news(self::field('news'))], null];
            case 'broadcast':
                $n = IH_Messages::broadcast(self::text('subject'), self::field('message'));
                return [[sprintf('Announcement sent to %s hacker%s.', IH_Game::fmt($n), $n === 1 ? '' : 's')], null];
        }
        throw new IH_Game_Exception('Unknown command.');
    }
}
