<?php
if (!defined('ABSPATH')) exit;

/**
 * Crews (the engine's teams). Crewmates share buildings and honeypot fields, cannot attack each
 * other, chat on a private crew channel and rank together. Each crew has one leader, who can
 * remove members, hand over the lead or disband the crew.
 */
class IH_Teams {

    /**
     * Crew password rules, applied whenever a password is set or changed (crews formed before this
     * rule keep the password they have until their leader changes it). A crew password is shared and
     * sits behind a join form anyone signed in can reach, so length is what protects it: NIST SP
     * 800-63B asks for length and a check against known-bad choices, and advises against composition
     * rules (a digit, a symbol...), which make passwords harder to remember and no harder to guess.
     */
    const PASSWORD_MIN = 10;
    const PASSWORD_MAX = 64;

    /** Join attempts allowed per hacker an hour, right or wrong. */
    const JOIN_TRIES_PER_HOUR = 5;

    /** Password change attempts allowed per leader an hour. */
    const CHANGE_TRIES_PER_HOUR = 5;

    /**
     * Passwords that are among the first anyone would try: common choices of 10 or more characters,
     * keyboard runs, and the game's own words. Compared in lower case.
     */
    const COMMON_PASSWORDS = [
        '1234567890', '0123456789', '0987654321', '12345678910', '1234567891', '1122334455', '1111111111',
        'qwertyuiop', 'qwerty1234', 'qwerty12345', 'qwerty123456', '1q2w3e4r5t', '1q2w3e4r5t6y', '1qaz2wsx3edc',
        'qazwsxedcrfv', 'asdfghjkl1', 'asdfghjkl;', 'zxcvbnm123', 'zaq12wsxcde3', 'abcdefghij', 'abc1234567', 'a1b2c3d4e5',
        'password12', 'password123', 'password1!', 'password1234', 'passw0rd123', 'p@ssw0rd123', 'p@ssword123',
        'iloveyou12', 'iloveyou123', 'letmein123', 'welcome123', 'welcome1234', 'trustno1234', 'changeme123',
        'football123', 'baseball123', 'sunshine123', 'princess123', 'dragon1234', 'monkey12345', 'superman123',
        'starwars123', 'administrator', 'admin12345', 'secret1234', 'crewpassword', 'teampassword', 'mypassword1',
        'hacker1234', 'hackerman1', 'hackers1234', 'imperialhackers', 'imperial123', 'imperium123', 'cryptara123',
        'cryptaraprime', 'scriptkiddie', 'netrunner1', 'netrunner123',
    ];

    /**
     * Why a new crew password is not acceptable, or '' when it is. Pure: no database, so it can be
     * tested on its own.
     *
     * @param mixed    $password the password as posted (anything that is not a string is refused)
     * @param string[] $context  words the password must not contain: the crew name, the hacker name
     */
    public static function password_problem($password, array $context = []) {
        if (!is_string($password)) return 'Choose a crew password.';
        if (!mb_check_encoding($password, 'UTF-8') || preg_match('/[\x00-\x1F\x7F]/', $password)) {
            return 'Crew passwords cannot contain control characters.';
        }
        $len = mb_strlen($password, 'UTF-8');
        if ($len < self::PASSWORD_MIN || $len > self::PASSWORD_MAX) {
            return sprintf('Crew passwords must be %d to %d characters. A short phrase is easy to share and hard to guess.', self::PASSWORD_MIN, self::PASSWORD_MAX);
        }
        $lower = mb_strtolower($password, 'UTF-8');
        if (in_array($lower, self::COMMON_PASSWORDS, true)) return 'That password is one of the first anyone would try. Choose another.';
        if (preg_match('/^(.)\1*$/u', $password)) return 'A password of one repeated character is too easy to guess.';
        foreach ($context as $word) {
            $word = mb_strtolower(trim((string) $word), 'UTF-8');
            if (mb_strlen($word, 'UTF-8') >= 3 && strpos($lower, $word) !== false) {
                return 'A crew password should not contain the crew name or your hacker name.';
            }
        }
        return '';
    }

    public static function get($id) {
        global $wpdb;
        return IH_DB::row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', IH_DB::t('teams'), $id));
    }

    public static function all() {
        global $wpdb;
        return IH_DB::results($wpdb->prepare('SELECT t.*, COUNT(p.id) AS members FROM %i t LEFT JOIN %i p ON p.team_id = t.id
             GROUP BY t.id ORDER BY t.team_name', IH_DB::t('teams'), IH_DB::t('players')));
    }

    public static function members($team_id) {
        global $wpdb;
        return IH_DB::results($wpdb->prepare('SELECT * FROM %i WHERE team_id = %d ORDER BY alias_name', IH_DB::t('players'), $team_id));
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
        return (int) IH_DB::value($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE last_seen >= %s', IH_DB::t('players'),
            gmdate('Y-m-d H:i:s', current_time('timestamp') - $days * DAY_IN_SECONDS)));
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
        IH_DB::update(IH_DB::t('players'), ['team_id' => $team_id], ['id' => $player_id]);
        IH_DB::update(IH_DB::t('planets'), ['team_id' => $team_id], ['owner_player_id' => $player_id]);
        IH_DB::update(IH_DB::t('fleets'), ['team_id' => $team_id], ['owner_player_id' => $player_id]);
    }

    public static function create($p, $name, $password) {
        global $wpdb;
        if ((int) $p->team_id) throw new IH_Game_Exception('Leave your current crew first.');
        $name = trim(sanitize_text_field($name));
        if (strlen($name) < 3 || strlen($name) > 41) throw new IH_Game_Exception('Crew names must be 3 to 41 characters.');
        $problem = self::password_problem($password, [$name, $p->alias_name]);
        if ($problem !== '') throw new IH_Game_Exception(esc_html($problem));
        if (!self::unlocked()) {
            throw new IH_Game_Exception(sprintf('Crews open once %d hackers are active on the net; there are %d now.',
                (int) IH_Settings::get('team_min_active'), esc_html(self::active_count())));
        }
        if (IH_DB::value($wpdb->prepare('SELECT id FROM %i WHERE team_name = %s', IH_DB::t('teams'), $name))) {
            throw new IH_Game_Exception('A crew with that name already exists.');
        }
        $ok = IH_DB::insert(IH_DB::t('teams'), [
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
        // Guessing is throttled: JOIN_TRIES_PER_HOUR attempts an hour per hacker. Every attempt is
        // counted before the password is looked at, in one guarded statement, so firing guesses in
        // parallel gets no more tries than sending them one at a time.
        if (!IH_Throttle::hit('crew_join:' . (int) $p->id, HOUR_IN_SECONDS, self::JOIN_TRIES_PER_HOUR)) {
            IH_Log::security('crew_join_throttled', sprintf('Hacker #%d hit the crew join limit (last tried crew #%d).', (int) $p->id, (int) $team->id));
            throw new IH_Game_Exception(sprintf('Too many crew join attempts. Try again after %s.',
                esc_html(wp_date(get_option('time_format'), IH_Throttle::window_ends(HOUR_IN_SECONDS)))));
        }
        if (!is_string($password) || strlen($password) > self::PASSWORD_MAX * 4 || !wp_check_password($password, $team->password_hash)) {
            IH_Log::security('crew_password_failed', sprintf('Hacker #%d gave a wrong password for crew #%d.', (int) $p->id, (int) $team->id));
            throw new IH_Game_Exception('Incorrect crew password.');
        }
        $max = self::size_limit();
        if ($max && count(self::members($team->id)) >= $max) throw new IH_Game_Exception(sprintf('That crew is full (%d hackers).', esc_html($max)));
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
            IH_DB::update(IH_DB::t('teams'), ['captain_player_id' => $remaining[0]->id], ['id' => $team->id]);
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
        IH_DB::update(IH_DB::t('teams'), ['captain_player_id' => $member->id], ['id' => $team->id]);
        self::broadcast($team->id, 0, 'New leader', sprintf('%s now leads the crew.', $member->alias_name));
        return sprintf('%s now leads the crew.', $member->alias_name);
    }

    /**
     * The leader sets a new crew password. The current one is asked for as well, so a session left
     * open on a shared computer is not enough to lock the crew's members out of rejoining.
     * Members already in the crew are unaffected; the new password is for hackers joining from now on.
     */
    public static function change_password($p, $current, $new) {
        global $wpdb;
        $team = self::require_captain($p);
        if (!IH_Throttle::hit('crew_pw_change:' . (int) $p->id, HOUR_IN_SECONDS, self::CHANGE_TRIES_PER_HOUR)) {
            IH_Log::security('crew_password_change_throttled', sprintf('Hacker #%d hit the crew password change limit for crew #%d.', (int) $p->id, (int) $team->id));
            throw new IH_Game_Exception('Too many password changes. Try again in an hour.');
        }
        if (!is_string($current) || strlen($current) > self::PASSWORD_MAX * 4 || !wp_check_password($current, $team->password_hash)) {
            IH_Log::security('crew_password_change_failed', sprintf('Hacker #%d gave a wrong current password for crew #%d.', (int) $p->id, (int) $team->id));
            throw new IH_Game_Exception('The current crew password is not right.');
        }
        $problem = self::password_problem($new, [$team->team_name, $p->alias_name]);
        if ($problem !== '') throw new IH_Game_Exception(esc_html($problem));
        if (hash_equals((string) $current, (string) $new)) throw new IH_Game_Exception('The new password is the same as the current one.');
        $ok = IH_DB::update(IH_DB::t('teams'), ['password_hash' => wp_hash_password($new)], ['id' => $team->id]);
        if ($ok === false) throw new IH_Game_Exception('The password could not be saved. Please try again.');
        IH_Log::security('crew_password_changed', sprintf('Hacker #%d changed the password of crew #%d.', (int) $p->id, (int) $team->id));
        self::broadcast($team->id, 0, 'Password changed', sprintf('%s changed the crew password. Members stay in the crew; ask the leader for the new one before inviting anyone.', $p->alias_name));
        return 'Crew password changed.';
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
            IH_DB::update(IH_DB::t($table), ['team_id' => 0], ['team_id' => $team_id]);
        }
        IH_DB::delete(IH_DB::t('messages'), ['team_id' => $team_id]);
        IH_DB::delete(IH_DB::t('teams'), ['id' => $team_id]);
    }

    /** A message on the crew channel. Sender 0 is the channel itself announcing a change. */
    public static function broadcast($team_id, $sender_id, $subject, $text) {
        global $wpdb;
        IH_DB::insert(IH_DB::t('messages'), [
            'sender_player_id' => $sender_id, 'recipient_player_id' => 0, 'team_id' => $team_id,
            'subject' => mb_substr($subject, 0, 120), 'message_text' => $text, 'created_at' => current_time('mysql'),
        ]);
    }

    public static function post($p, $text) {
        if (!(int) $p->team_id) throw new IH_Game_Exception('You are not in a crew.');
        $text = trim(sanitize_textarea_field((string) $text));
        if ($text === '') throw new IH_Game_Exception('Write a message first.');
        if (strlen($text) > IH_Messages::MAX_LENGTH) throw new IH_Game_Exception(sprintf('Keep crew messages under %s characters.', esc_html(IH_Game::fmt(IH_Messages::MAX_LENGTH))));
        IH_Messages::throttle($p, 1);
        self::broadcast($p->team_id, $p->id, 'Crew channel', $text);
        return 'Message posted to your crew.';
    }

    public static function board($team_id, $limit = 30) {
        global $wpdb;
        return IH_DB::results($wpdb->prepare(
            'SELECT * FROM %i WHERE team_id = %d ORDER BY id DESC LIMIT %d', IH_DB::t('messages'), $team_id, $limit
        ));
    }

    /** A takedown: a crew member took down a rival's computer. */
    public static function award_medal($team_id) {
        global $wpdb;
        IH_DB::query($wpdb->prepare(
            'UPDATE %i SET combat_medals = LEAST(GREATEST(CAST(combat_medals AS SIGNED) + 1, -2147483648), 2147483647) WHERE id = %d',
            IH_DB::t('teams'), $team_id
        ));
    }

    /** A crew's net worth is the sum of its members' net worth. */
    public static function net_worth($team_id) {
        $total = 0;
        foreach (self::members($team_id) as $m) $total += IH_Player::net_worth($m);
        return $total;
    }
}
