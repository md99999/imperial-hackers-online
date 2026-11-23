<?php
if (!defined('ABSPATH')) exit;

/**
 * Scheduled upkeep. Runs from WP-Cron, from the admin Maintenance page,
 * or from the scripts in /maintenance for a real system cron.
 */
class IH_Maintenance {
    const HOURLY_HOOK = 'ih_hourly_maintenance';
    const DAILY_HOOK = 'ih_daily_maintenance';

    /** The Cron Maintenance Log: one line per job per day, the most recent LOG_DAYS days. */
    const LOG_OPTION = 'ih_cron_log';
    const LOG_DAYS = 10;

    public static function regenerateVraxori(int $current, int $regen): int {
        return min(IH_Factions::VRAXORI_MAX_FIGHTERS, $current + $regen);
    }

    public static function schedule() {
        if (!wp_next_scheduled(self::HOURLY_HOOK)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'hourly', self::HOURLY_HOOK);
        }
        if (!wp_next_scheduled(self::DAILY_HOOK)) {
            // First run at the next local midnight.
            $midnight = new DateTime('tomorrow', wp_timezone());
            wp_schedule_event($midnight->getTimestamp(), 'daily', self::DAILY_HOOK);
        }
    }

    /** WP-Cron entry points, so the log can say what started a run. */
    public static function cron_daily() {
        self::daily(false, 'wpcron');
    }

    public static function cron_hourly() {
        self::hourly(false, 'wpcron');
    }

    public static function unschedule() {
        wp_clear_scheduled_hook(self::HOURLY_HOOK);
        wp_clear_scheduled_hook(self::DAILY_HOOK);
    }

    /*
     * Running WP-Cron and a real cron job side by side is safe. Each tick takes a database lock
     * before doing anything, so only one run of a kind happens at a time whatever started it, and
     * a run that arrives while another is working stands down instead of repeating the work. Each
     * job also refuses to run twice in the same period. There is no need to disable WP-Cron, which
     * many shared hosts do not allow anyway.
     */

    /** Lock name, scoped to this database and table prefix so sites on shared hosting don't collide. */
    private static function lock_name($job) {
        global $wpdb;
        return 'ih_' . $job . '_' . substr(md5((defined('DB_NAME') ? DB_NAME : '') . $wpdb->prefix), 0, 16);
    }

    /**
     * Takes the named lock without waiting.
     * @return bool true if this process may proceed (also true where the database has no
     *              advisory locks, so maintenance still runs rather than never running)
     */
    private static function lock($job) {
        global $wpdb;
        $got = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', self::lock_name($job)));
        return $got === null ? true : (int) $got === 1;
    }

    private static function unlock($job) {
        global $wpdb;
        $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', self::lock_name($job)));
    }

    private static function ran_within($option, $seconds) {
        $last = strtotime((string) get_option($option));
        return $last && current_time('timestamp') - $last < $seconds;
    }

    /**
     * Systems restock, buildings earn, the Colonial Counter Hack Team regenerates and roams.
     * Skips itself if it ran within the last 50 minutes; $force (the admin "Run now" button)
     * overrides that, but still waits for the lock rather than running alongside another tick.
     * Every start is written to the Cron Maintenance Log, whether it did the work or stood down.
     */
    public static function hourly($force = false, $source = null) {
        $source = self::source($source);
        $today = IH_Game::today();
        if (!IH_Game::universe_exists()) return self::log_run('hourly', $today, $source, 'No network.', false);
        if (!$force && self::ran_within('ih_last_hourly', 50 * MINUTE_IN_SECONDS)) {
            return self::log_run('hourly', $today, $source,
                'Hourly maintenance skipped: it already ran at ' . get_option('ih_last_hourly') . '.', false);
        }
        if (!self::lock('hourly')) {
            return self::log_run('hourly', $today, $source,
                'Hourly maintenance is already running elsewhere; this run stood down.', false);
        }
        try {
            // Re-check inside the lock: the run we queued behind may have just finished this period.
            if (!$force && self::ran_within('ih_last_hourly', 50 * MINUTE_IN_SECONDS)) {
                return self::log_run('hourly', $today, $source,
                    'Hourly maintenance skipped: another run just completed it at ' . get_option('ih_last_hourly') . '.', false);
            }
            $ports = IH_Ports::regenerate();
            $planets = IH_Planets::produce();
            $moved = IH_Factions::tick();
            update_option('ih_last_hourly', current_time('mysql'), false);
            return self::log_run('hourly', $today, $source, sprintf(
                'Hourly maintenance: %d systems restocked, %d buildings earned, %d Colonial Counter Hack Team groups moved.',
                (int) $ports, $planets, $moved), true);
        } finally {
            self::unlock('hourly');
        }
    }

    /**
     * Turns reset, scammer crews grow, old news and read mail are cleaned up.
     * Runs at most once per calendar day (site timezone) unless $force is set.
     * Every start is written to the Cron Maintenance Log, whether it did the work or stood down.
     *
     * @param bool        $force  true from the admin "Run now" button
     * @param string|null $source what started this run: wpcron, admin, cli, or null to work it out
     */
    public static function daily($force = false, $source = null) {
        $source = self::source($source);
        $today = IH_Game::today();
        if (!IH_Game::universe_exists()) return self::log_run('daily', $today, $source, 'No network.', false);
        if (!$force && substr((string) get_option('ih_last_daily'), 0, 10) === $today) {
            return self::log_run('daily', $today, $source,
                'Daily maintenance skipped: it already ran today at ' . get_option('ih_last_daily') . '.', false);
        }
        if (!self::lock('daily')) {
            return self::log_run('daily', $today, $source,
                'Daily maintenance is already running elsewhere; this run stood down.', false);
        }
        try {
            if (!$force && substr((string) get_option('ih_last_daily'), 0, 10) === $today) {
                return self::log_run('daily', $today, $source,
                    'Daily maintenance skipped: another run just completed it at ' . get_option('ih_last_daily') . '.', false);
            }
            return self::log_run('daily', $today, $source, self::run_daily($today), true);
        } finally {
            self::unlock('daily');
        }
    }

    /** Works out what started a run when the caller did not say. */
    private static function source($source) {
        if ($source) return $source;
        if (PHP_SAPI === 'cli') return 'cli';
        if (defined('DOING_CRON') && DOING_CRON) return 'wpcron';
        return 'other';
    }

    /**
     * Records one start in the Cron Maintenance Log and hands back the message unchanged.
     *
     * A job and a day make one line. The line belongs to the run that did the work: a start that
     * skips, because the period is already done or another run holds the lock, only adds to the
     * count and never overwrites it. Until a run does the work the line shows the latest start,
     * so a day that only ever stood down still says so.
     */
    private static function log_run($job, $day, $source, $result, $worked) {
        $log = get_option(self::LOG_OPTION, []);
        if (!is_array($log)) $log = [];
        $key = $day . '|' . $job;
        $entry = isset($log[$key]) && is_array($log[$key]) ? $log[$key] : [];
        $entry += ['job' => $job, 'day' => $day, 'starts' => 0, 'runs' => 0, 'worked' => false,
                   'time' => '', 'source' => '', 'who' => '', 'result' => ''];
        $entry['starts']++;
        if ($worked) $entry['runs']++;
        if ($worked || empty($entry['worked'])) {
            $user = $source === 'admin' && function_exists('wp_get_current_user') ? wp_get_current_user() : null;
            $entry['time'] = current_time('mysql');
            $entry['source'] = $source;
            $entry['who'] = $user && $user->exists() ? $user->user_login : '';
            $entry['result'] = $result;
            $entry['worked'] = $worked;
        }
        $log[$key] = $entry;
        self::trim_log($log);
        update_option(self::LOG_OPTION, $log, false);
        return $result;
    }

    /** Keeps the most recent LOG_DAYS days, newest first, with both jobs inside them. */
    private static function trim_log(&$log) {
        krsort($log);
        $days = [];
        foreach ($log as $key => $entry) {
            $day = isset($entry['day']) ? $entry['day'] : substr((string) $key, 0, 10);
            if (!in_array($day, $days, true)) $days[] = $day;
            if (count($days) > self::LOG_DAYS) unset($log[$key]);
        }
    }

    /** The Cron Maintenance Log, newest day first and the daily job above the hourly one. */
    public static function cron_log() {
        $log = get_option(self::LOG_OPTION, []);
        if (!is_array($log)) return [];
        self::trim_log($log);
        uasort($log, function ($a, $b) {
            $day = strcmp((string) $b['day'], (string) $a['day']);
            return $day ?: strcmp((string) $a['job'], (string) $b['job']);
        });
        return $log;
    }

    /** "WP-Cron", "Run now by alice", "Server cron" - what started the run on a log line. */
    public static function source_label($entry) {
        switch (isset($entry['source']) ? $entry['source'] : '') {
            case 'wpcron': return 'WP-Cron';
            case 'cli': return 'Server cron';
            case 'admin': return !empty($entry['who']) ? 'Run now by ' . $entry['who'] : 'Run now';
            default: return 'Unknown';
        }
    }

    private static function run_daily($today) {
        global $wpdb;
        $wpdb->query($wpdb->prepare(
            'UPDATE ' . IH_DB::t('players') . ' SET turns_remaining = %d, last_turn_reset = %s WHERE last_turn_reset IS NULL OR last_turn_reset <> %s',
            (int) IH_Settings::get('turns_per_day'), $today, $today
        ));
        $syndicate = self::syndicate_payment($today);
        IH_Planets::daily_report();
        IH_Planets::vending_daily();
        IH_Planets::grow();
        IH_Bounty::grow();
        $cutoff = date('Y-m-d H:i:s', current_time('timestamp') - (int) IH_Settings::get('news_retention_days') * DAY_IN_SECONDS);
        $wpdb->query($wpdb->prepare('DELETE FROM ' . IH_DB::t('news') . ' WHERE created_at < %s', $cutoff));
        $mail_cutoff = date('Y-m-d H:i:s', current_time('timestamp') - 30 * DAY_IN_SECONDS);
        $wpdb->query($wpdb->prepare('DELETE FROM ' . IH_DB::t('messages') . ' WHERE is_read = 1 AND created_at < %s', $mail_cutoff));
        IH_Throttle::purge();
        IH_Log::purge_security();
        update_option('ih_last_daily', current_time('mysql'), false);
        return 'Daily maintenance: turns reset, ' . $syndicate['summary'] . ', building earnings reported, scammer crews grew, the Bug Bounty grew, old news, mail, rate-limit counters and security events older than ' . IH_Log::SECURITY_KEEP_DAYS . ' days purged.';
    }

    /**
     * The Imperial Syndicate Payment: syndicate_payment credits to every hacker, once a night.
     *
     * Paid at most once per hacker per day, whatever happens. Each hacker's last_syndicate_payment
     * holds the day they were last paid, and one UPDATE both pays and stamps the row only where it
     * is not already stamped today, so the check and the payment cannot be separated. A second
     * daily run, the admin "Run now" button, a retry after a failure, or two cron sources racing
     * each other therefore pay nobody twice, and a retry pays only the hackers that were missed.
     *
     * @param string $today Y-m-d in the site timezone
     * @return array ['paid' => hackers paid, 'amount' => credits each, 'ok' => false on a database
     *               error, 'summary' => text for the Cron Maintenance Log]
     */
    public static function syndicate_payment($today) {
        global $wpdb;
        $amount = IH_Settings::parse_count(IH_Settings::get('syndicate_payment'));
        if ($amount === null) {
            // Only possible if the stored option was edited outside the Settings page. Fail closed:
            // pay nothing rather than guess, and say so in the log.
            error_log('Imperial Hackers Online: the Imperial Syndicate Payment setting is not a whole number; nothing was paid.');
            return ['paid' => 0, 'amount' => 0, 'ok' => false,
                    'summary' => 'no Imperial Syndicate Payment (the setting is not a valid number; re-save Settings)'];
        }
        $amount = min($amount, (int) IH_Settings::MAX['syndicate_payment']);
        if ($amount === 0) {
            return ['paid' => 0, 'amount' => 0, 'ok' => true, 'summary' => 'no Imperial Syndicate Payment (turned off)'];
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string) $today)) {
            error_log('Imperial Hackers Online: the Imperial Syndicate Payment was given a bad date; nothing was paid.');
            return ['paid' => 0, 'amount' => $amount, 'ok' => false, 'summary' => 'no Imperial Syndicate Payment (bad date)'];
        }
        $paid = $wpdb->query($wpdb->prepare(
            'UPDATE ' . IH_DB::t('players') . ' SET credits = credits + %d, last_syndicate_payment = %s
             WHERE last_syndicate_payment IS NULL OR last_syndicate_payment <> %s',
            $amount, $today, $today
        ));
        if ($paid === false) {
            // Nothing is paid when the statement fails, and nobody is stamped, so the next run pays everyone.
            error_log('Imperial Hackers Online: the Imperial Syndicate Payment failed: ' . $wpdb->last_error);
            return ['paid' => 0, 'amount' => $amount, 'ok' => false,
                    'summary' => 'the Imperial Syndicate Payment FAILED (database error; Run now will retry, and nobody is paid twice)'];
        }
        $paid = (int) $paid;
        if ($paid > 0) {
            IH_Log::news('syndicate', sprintf('The Imperial Syndicate paid %s credits to %s.',
                IH_Game::fmt($amount), $paid === 1 ? '1 hacker' : IH_Game::fmt($paid) . ' hackers'));
        }
        return ['paid' => $paid, 'amount' => $amount, 'ok' => true,
                'summary' => sprintf('the Imperial Syndicate Payment of %s credits paid to %s', IH_Game::fmt($amount),
                    $paid === 1 ? '1 hacker' : IH_Game::fmt($paid) . ' hackers')];
    }
}
