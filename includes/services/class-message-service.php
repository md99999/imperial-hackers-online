<?php
if (!defined('ABSPATH')) exit;

/**
 * Private encrypted messages between hackers, plus system notices (sender 0).
 */
class IH_Messages {
    /** The longest message body accepted; the compose box enforces the same limit. */
    const MAX_LENGTH = 5000;

    /** "Whole crew" on the Messages page: the same message to every crewmate's inbox. */
    const TO_CREW = -1;

    public static function send_crew($p, $subject, $text) {
        global $wpdb;
        if (!(int) $p->team_id) throw new IH_Game_Exception('You are not in a crew.');
        $mates = array_filter(IH_Teams::members($p->team_id), function ($m) use ($p) { return (int) $m->id !== (int) $p->id; });
        if (!$mates) throw new IH_Game_Exception('Your crew has no other members yet.');
        $subject = trim(sanitize_text_field($subject));
        $text = trim(sanitize_textarea_field($text));
        if ($text === '') throw new IH_Game_Exception('Write a message first.');
        if (strlen($text) > self::MAX_LENGTH) throw new IH_Game_Exception(sprintf('Keep messages under %s characters.', IH_Game::fmt(self::MAX_LENGTH)));
        $subject = mb_substr('[Crew] ' . ($subject !== '' ? $subject : '(no subject)'), 0, 120);
        $sent = 0;
        foreach ($mates as $m) {
            $sent += (int) $wpdb->insert(IH_DB::t('messages'), [
                'sender_player_id' => $p->id, 'recipient_player_id' => $m->id,
                'subject' => $subject, 'message_text' => $text, 'created_at' => current_time('mysql'),
            ]);
        }
        if (!$sent) throw new IH_Game_Exception('Your message could not be delivered. Please try again.');
        return sprintf('Message transmitted to your crew (%d hacker%s).', $sent, $sent === 1 ? '' : 's');
    }

    public static function send($p, $recipient_id, $subject, $text) {
        global $wpdb;
        if ((int) $recipient_id === self::TO_CREW) return self::send_crew($p, $subject, $text);
        $recipient = IH_Player::get($recipient_id);
        if (!$recipient) throw new IH_Game_Exception('Choose a hacker to send to.');
        if ((int) $recipient->id === (int) $p->id) throw new IH_Game_Exception('Talking to yourself again?');
        $subject = trim(sanitize_text_field($subject));
        $text = trim(sanitize_textarea_field($text));
        if ($text === '') throw new IH_Game_Exception('Write a message first.');
        if (strlen($text) > self::MAX_LENGTH) throw new IH_Game_Exception(sprintf('Keep messages under %s characters.', IH_Game::fmt(self::MAX_LENGTH)));
        $ok = $wpdb->insert(IH_DB::t('messages'), [
            'sender_player_id' => $p->id, 'recipient_player_id' => $recipient->id,
            'subject' => mb_substr($subject !== '' ? $subject : '(no subject)', 0, 120),
            'message_text' => $text, 'created_at' => current_time('mysql'),
        ]);
        if (!$ok) throw new IH_Game_Exception('Your message could not be delivered. Please try again.');
        return sprintf('Message transmitted to %s.', $recipient->alias_name);
    }

    /**
     * A site administrator's announcement, delivered to every hacker's inbox in one statement.
     * The caller must already have checked manage_options; this checks again so it can never be
     * reached by an ordinary player.
     *
     * @return int how many hackers it was sent to
     */
    public static function broadcast($subject, $text) {
        global $wpdb;
        if (!current_user_can('manage_options')) throw new IH_Game_Exception('Only a site administrator can message every hacker.');
        $subject = trim(sanitize_text_field($subject));
        $text = trim(sanitize_textarea_field($text));
        if ($text === '') throw new IH_Game_Exception('Write a message first.');
        if (strlen($text) > self::MAX_LENGTH) throw new IH_Game_Exception(sprintf('Keep messages under %s characters.', IH_Game::fmt(self::MAX_LENGTH)));
        $subject = mb_substr('Sysop announcement: ' . ($subject !== '' ? $subject : 'news for all hackers'), 0, 120);
        $sent = (int) $wpdb->query($wpdb->prepare(
            'INSERT INTO ' . IH_DB::t('messages') . ' (sender_player_id, recipient_player_id, subject, message_text, is_read, created_at)
             SELECT 0, id, %s, %s, 0, %s FROM ' . IH_DB::t('players'),
            $subject, $text, current_time('mysql')
        ));
        IH_Log::admin('broadcast', sprintf('Sent "%s" to %d hackers.', $subject, $sent));
        return $sent;
    }

    /** A sysop's own entry in Imperial Hacker News. Administrators only, checked here as well. */
    public static function post_news($text) {
        if (!current_user_can('manage_options')) throw new IH_Game_Exception('Only a site administrator can post to the news.');
        $text = trim(preg_replace('/\s+/', ' ', sanitize_textarea_field((string) $text)));
        if ($text === '') throw new IH_Game_Exception('Write the news entry first.');
        if (strlen($text) > 1000) throw new IH_Game_Exception('Keep news entries under 1,000 characters.');
        IH_Log::news('sysop', $text);
        IH_Log::admin('news', sprintf('Posted to the news: %s', $text));
        return 'Posted to Imperial Hacker News.';
    }

    public static function system($recipient_id, $subject, $text) {
        global $wpdb;
        $wpdb->insert(IH_DB::t('messages'), [
            'sender_player_id' => 0, 'recipient_player_id' => $recipient_id,
            'subject' => mb_substr($subject, 0, 120), 'message_text' => $text, 'created_at' => current_time('mysql'),
        ]);
    }

    public static function inbox($player_id, $limit = 100) {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM ' . IH_DB::t('messages') . ' WHERE recipient_player_id = %d ORDER BY id DESC LIMIT %d', $player_id, $limit
        ));
    }

    public static function unread_count($player_id) {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM ' . IH_DB::t('messages') . ' WHERE recipient_player_id = %d AND is_read = 0', $player_id
        ));
    }

    public static function mark_all_read($player_id) {
        global $wpdb;
        $wpdb->update(IH_DB::t('messages'), ['is_read' => 1], ['recipient_player_id' => $player_id, 'is_read' => 0]);
    }

    public static function delete($p, $message_id) {
        global $wpdb;
        $deleted = $wpdb->delete(IH_DB::t('messages'), ['id' => (int) $message_id, 'recipient_player_id' => $p->id]);
        if (!$deleted) throw new IH_Game_Exception('That message is not in your inbox.');
        return 'Message deleted.';
    }

    public static function delete_read($p) {
        global $wpdb;
        $wpdb->delete(IH_DB::t('messages'), ['recipient_player_id' => $p->id, 'is_read' => 1]);
        return 'All read messages deleted.';
    }

    public static function sender_label($msg) {
        return (int) $msg->sender_player_id ? IH_Player::name($msg->sender_player_id) : 'The Imperium Hackers Group';
    }

    /** News items since a moment (site time), counted by kind: [event_type => count]. */
    public static function news_counts_since($since) {
        global $wpdb;
        $out = [];
        foreach ($wpdb->get_results($wpdb->prepare(
            'SELECT event_type, COUNT(*) n FROM ' . IH_DB::t('news') . ' WHERE created_at >= %s GROUP BY event_type', $since
        )) as $r) $out[$r->event_type] = (int) $r->n;
        return $out;
    }

    public static function news($limit = 15) {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . IH_DB::t('news') . ' ORDER BY created_at DESC, id DESC LIMIT %d', $limit));
    }
}
