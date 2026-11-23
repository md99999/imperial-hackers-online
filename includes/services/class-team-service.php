<?php
if (!defined('ABSPATH')) exit;

/**
 * Crews (the engine's teams). Crewmates share buildings and honeypot fields, cannot attack each
 * other, chat on a private crew channel and rank together. Each crew has one leader, who can
 * remove members, hand over the lead or disband the crew.
 */
class IH_Teams {

    public static function get($id) {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . IH_DB::t('teams') . ' WHERE id = %d', $id));
    }

    public static function all() {
        global $wpdb;
        return $wpdb->get_results(
            'SELECT t.*, COUNT(p.id) AS members FROM ' . IH_DB::t('teams') . ' t LEFT JOIN ' . IH_DB::t('players') . ' p ON p.team_id = t.id
             GROUP BY t.id ORDER BY t.team_name'
        );
    }

    public static function members($team_id) {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . IH_DB::t('players') . ' WHERE team_id = %d ORDER BY alias_name', $team_id));
    }

    public static function name($team_id) {
        $team = (int) $team_id ? self::get($team_id) : null;
        return $team ? $team->team_name : '';
    }

    /** Whether two hackers are on the same crew. */
    public static function mates($a, $b) {
        return (int) $a->team_id > 0 && (int) $a->team_id === (int) $b->team_id;
    }

    /**
     * The safeguard against crews forming before there is anyone to compete with: hackers who have
     * played in the last few days (team_active_days, 7 by default).
     */
    public static function active_count() {
        global $wpdb;
        $days = max(1, (int) IH_Settings::get('team_active_days'));
        return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . IH_DB::t('players') . ' WHERE last_seen >= %s',
            date('Y-m-d H:i:s', current_time('timestamp') - $days * DAY_IN_SECONDS)));
    }

    /** New crews can be formed once enough hackers are active (team_min_active, 0 = always). */
    public static function unlocked() {
        $min = (int) IH_Settings::get('team_min_active');
        return $min <= 0 || self::active_count() >= $min;
    }

    /**
     * How many hackers a crew may hold: the Max crew size setting and, while the safeguard is on,
     * no more than a third of the active hackers (at least 2), so one crew can never be everyone.
     * 0 means no limit.
     */
    public static function size_limit() {
        $max = max(0, (int) IH_Settings::get('team_max_members'));
        if ((int) IH_Settings::get('team_min_active') <= 0) return $max;
        $third = max(2, (int) floor(self::active_count() / 3));
        return $max ? min($max, $third) : $third;
    }

    public static function is_captain($p) {
        if (!(int) $p->team_id) return false;
        $team = self::get($p->team_id);
        return $team && (int) $team->captain_player_id === (int) $p->id;
    }

    /** Keeps a hacker's buildings and honeypot fields in step with their crew membership. */
    private static function set_player_team($player_id, $team_id) {
        global $wpdb;
        $wpdb->update(IH_DB::t('players'), ['team_id' => $team_id], ['id' => $player_id]);
        $wpdb->update(IH_DB::t('planets'), ['team_id' => $team_id], ['owner_player_id' => $player_id]);
        $wpdb->update(IH_DB::t('fleets'), ['team_id' => $team_id], ['owner_player_id' => $player_id]);
    }

    public static function create($p, $name, $password) {
        global $wpdb;
        if ((int) $p->team_id) throw new IH_Game_Exception('Leave your current crew first.');
        $name = trim(sanitize_text_field($name));
        if (strlen($name) < 3 || strlen($name) > 41) throw new IH_Game_Exception('Crew names must be 3 to 41 characters.');
        if (strlen($password) < 4 || strlen($password) > 64) throw new IH_Game_Exception('Choose a crew password of 4 to 64 characters.');
        if (!self::unlocked()) {
            throw new IH_Game_Exception(sprintf('Crews open once %d hackers are active on the net; there are %d now.',
                (int) IH_Settings::get('team_min_active'), self::active_count()));
        }
        if ($wpdb->get_var($wpdb->prepare('SELECT id FROM ' . IH_DB::t('teams') . ' WHERE team_name = %s', $name))) {
            throw new IH_Game_Exception('A crew with that name already exists.');
        }
        $ok = $wpdb->insert(IH_DB::t('teams'), [
            'team_name' => $name, 'password_hash' => wp_hash_password($password),
            'captain_player_id' => $p->id, 'created_at' => current_time('mysql'),
        ]);
        // team_name is UNIQUE: if another hacker formed a crew of that name a moment ago, the insert
        // fails, and carrying on would put this hacker in "crew 0" with a message saying it worked.
        $team_id = $ok ? (int) $wpdb->insert_id : 0;
        if (!$team_id) throw new IH_Game_Exception('A crew with that name already exists.');
        self::set_player_team($p->id, $team_id);
        $p->team_id = $team_id;
        IH_Log::news('team', sprintf('%s formed a new hacker crew, %s.', $p->alias_name, $name));
        return sprintf('Crew %s formed. Share the password with hackers you trust.', $name);
    }

    public static function join($p, $team_id, $password) {
        if ((int) $p->team_id) throw new IH_Game_Exception('Leave your current crew first.');
        $team = self::get($team_id);
        if (!$team) throw new IH_Game_Exception('That crew no longer exists.');
        // Guessing is throttled: five wrong passwords an hour per hacker, then the door stays shut.
        $tries_key = 'ih_crew_tries_' . (int) $p->id;
        $tries = (int) get_transient($tries_key);
        if ($tries >= 5) throw new IH_Game_Exception('Too many wrong crew passwords. Try again in an hour.');
        if (strlen((string) $password) > 64 || !wp_check_password((string) $password, $team->password_hash)) {
            set_transient($tries_key, $tries + 1, HOUR_IN_SECONDS);
            throw new IH_Game_Exception('Incorrect crew password.');
        }
        delete_transient($tries_key);
        $max = self::size_limit();
        if ($max && count(self::members($team->id)) >= $max) throw new IH_Game_Exception(sprintf('That crew is full (%d hackers).', $max));
        self::set_player_team($p->id, $team->id);
        $p->team_id = $team->id;
        self::broadcast($team->id, 0, 'New member', sprintf('%s has joined the crew.', $p->alias_name));
        IH_Log::news('team', sprintf('%s has joined the hacker crew %s.', $p->alias_name, $team->team_name));
        return sprintf('Welcome to %s!', $team->team_name);
    }

    public static function leave($p) {
        global $wpdb;
        $team = (int) $p->team_id ? self::get($p->team_id) : null;
        if (!$team) throw new IH_Game_Exception('You are not in a crew.');
        self::set_player_team($p->id, 0);
        $p->team_id = 0;
        $remaining = self::members($team->id);
        if (!$remaining) {
            self::delete($team->id);
            return sprintf('You left %s. With no members left, the crew has broken up.', $team->team_name);
        }
        if ((int) $team->captain_player_id === (int) $p->id) {
            $wpdb->update(IH_DB::t('teams'), ['captain_player_id' => $remaining[0]->id], ['id' => $team->id]);
            self::broadcast($team->id, 0, 'New leader', sprintf('%s left the crew. %s is the new leader.', $p->alias_name, $remaining[0]->alias_name));
        } else {
            self::broadcast($team->id, 0, 'Member left', sprintf('%s left the crew.', $p->alias_name));
        }
        return sprintf('You left %s.', $team->team_name);
    }

    private static function require_captain($p) {
        if (!self::is_captain($p)) throw new IH_Game_Exception('Only the crew leader can do that.');
        return self::get($p->team_id);
    }

    public static function kick($p, $member_id) {
        $team = self::require_captain($p);
        $member = IH_Player::get($member_id);
        if (!$member || (int) $member->team_id !== (int) $team->id || (int) $member->id === (int) $p->id) {
            throw new IH_Game_Exception('That hacker is not a member you can remove.');
        }
        self::set_player_team($member->id, 0);
        IH_Messages::system($member->id, 'Removed from crew', sprintf('You were removed from %s by its leader.', $team->team_name));
        self::broadcast($team->id, 0, 'Member removed', sprintf('%s was removed from the crew.', $member->alias_name));
        return sprintf('%s has been removed from the crew.', $member->alias_name);
    }

    public static function make_captain($p, $member_id) {
        global $wpdb;
        $team = self::require_captain($p);
        $member = IH_Player::get($member_id);
        if (!$member || (int) $member->team_id !== (int) $team->id) throw new IH_Game_Exception('That hacker is not in your crew.');
        $wpdb->update(IH_DB::t('teams'), ['captain_player_id' => $member->id], ['id' => $team->id]);
        self::broadcast($team->id, 0, 'New leader', sprintf('%s now leads the crew.', $member->alias_name));
        return sprintf('%s now leads the crew.', $member->alias_name);
    }

    public static function disband($p) {
        $team = self::require_captain($p);
        foreach (self::members($team->id) as $m) {
            if ((int) $m->id !== (int) $p->id) IH_Messages::system($m->id, 'Crew disbanded', sprintf('%s has been disbanded by its leader.', $team->team_name));
        }
        self::delete($team->id);
        $p->team_id = 0;
        IH_Log::news('team', sprintf('The hacker crew %s has disbanded.', $team->team_name));
        return 'Crew disbanded.';
    }

    public static function delete($team_id) {
        global $wpdb;
        foreach (['players', 'planets', 'fleets'] as $table) {
            $wpdb->update(IH_DB::t($table), ['team_id' => 0], ['team_id' => $team_id]);
        }
        $wpdb->delete(IH_DB::t('messages'), ['team_id' => $team_id]);
        $wpdb->delete(IH_DB::t('teams'), ['id' => $team_id]);
    }

    /** A message on the crew channel. Sender 0 is the channel itself announcing a change. */
    public static function broadcast($team_id, $sender_id, $subject, $text) {
        global $wpdb;
        $wpdb->insert(IH_DB::t('messages'), [
            'sender_player_id' => $sender_id, 'recipient_player_id' => 0, 'team_id' => $team_id,
            'subject' => mb_substr($subject, 0, 120), 'message_text' => $text, 'created_at' => current_time('mysql'),
        ]);
    }

    public static function post($p, $text) {
        if (!(int) $p->team_id) throw new IH_Game_Exception('You are not in a crew.');
        $text = trim(sanitize_textarea_field((string) $text));
        if ($text === '') throw new IH_Game_Exception('Write a message first.');
        if (strlen($text) > IH_Messages::MAX_LENGTH) throw new IH_Game_Exception(sprintf('Keep crew messages under %s characters.', IH_Game::fmt(IH_Messages::MAX_LENGTH)));
        self::broadcast($p->team_id, $p->id, 'Crew channel', $text);
        return 'Message posted to your crew.';
    }

    public static function board($team_id, $limit = 30) {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM ' . IH_DB::t('messages') . ' WHERE team_id = %d ORDER BY id DESC LIMIT %d', $team_id, $limit
        ));
    }

    /** A takedown: a crew member took down a rival's computer. */
    public static function award_medal($team_id) {
        global $wpdb;
        $wpdb->query($wpdb->prepare('UPDATE ' . IH_DB::t('teams') . ' SET ' . str_replace('%d', '1', IH_DB::add_int('combat_medals')) . ' WHERE id = %d', $team_id));
    }

    /** A crew's net worth is the sum of its members' net worth. */
    public static function net_worth($team_id) {
        $total = 0;
        foreach (self::members($team_id) as $m) $total += IH_Player::net_worth($m);
        return $total;
    }
}
