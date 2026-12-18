<?php
/**
 * Imperial Hacker News: the net's news, readable by anyone, signed in or not.
 *
 * Shortcode attributes, for putting the feed elsewhere (a sidebar widget, say):
 *   [ih_news limit="20" compact="1"]
 * limit   how many dispatches to show; 60 by default on a page, 20 when compact, 200 at most
 * compact "1" for a plain list with no table or buttons, which suits a narrow column
 * logo    "0" to leave the game logo off the compact list
 *
 * @var object|null $p the hacker, when one is signed in
 */
if (!defined('ABSPATH')) exit;

$compact = (bool) IH_Shortcodes::att('compact', false);
$limit = (int) IH_Shortcodes::att('limit', $compact ? 20 : 60);
$limit = max(1, min(200, $limit));
$news = IH_Messages::news($limit);

$labels = [
    'forge' => 'Founding', 'new_player' => 'New hacker', 'destroyed' => 'Computer lost',
    'planet' => 'Buildings', 'worldseed' => 'Shell Company', 'ship' => 'Computers',
    'turns_spent' => 'Turns', 'discovery' => 'Frontier', 'promotion' => 'Promotion', 'raid' => 'Raid', 'hack' => 'Hack', 'caught' => 'Caught',
    'sysop' => 'Sysop', 'vending' => 'Walkout', 'team' => 'Crews', 'trade' => 'Trade', 'bastion' => 'Security Stack', 'combat' => 'Combat', 'explore' => 'Exploration',
    'syndicate' => 'Syndicate',
];
?>
<?php if ($compact) : ?>
    <?php if (IH_Shortcodes::att('logo', '1') !== '0') { $ih_logo_small = true; include IH_PATH . 'includes/frontend/views/_logo.php'; } ?>
    <div class="ih-panel ih-gazette-compact">
        <h3><?php echo esc_html(IH_GAZETTE_NAME); ?></h3>
        <?php if (!$news) : ?>
            <p class="ih-dim ih-small">No dispatches yet.</p>
        <?php else : ?>
            <ul class="ih-news">
                <?php foreach ($news as $n) : ?>
                    <li class="ih-small"><span class="ih-dim"><?php echo esc_html(IH_UI::time_ago($n->created_at)); ?></span>
                        <?php echo esc_html($n->message); ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <p class="ih-small"><a href="<?php echo esc_url(IH_UI::url('gazette')); ?>">All the news</a></p>
    </div>
<?php return; endif; ?>

<div class="ih-panel">
    <h2><?php echo esc_html(IH_GAZETTE_NAME); ?></h2>
    <p class="ih-small ih-dim">Dispatches from across the net: hackers logging on and using their last turn of the day,
        buildings claimed, raised and fortified, big scores hacked and sold, computers bought and lost, raids fought off,
        the Colonial Counter Hack Team broken, titles won, DataHouses hacked and hackers caught, and what befalls hackers out on the frontier.
        Showing the last <?php echo (int) $limit; ?> dispatches;
        <?php echo (int) IH_Settings::get('news_retention_days'); ?> days of news are kept.</p>

    <?php
    // Today at a glance: what the net has been up to since midnight (site time).
    global $wpdb;
    $ih_today = IH_Messages::news_counts_since(current_time('Y-m-d') . ' 00:00:00');
    $ih_glance = [
        'hack' => ['DataHouse hacks reported', 'DataHouse hack reported'],
        'caught' => ['hackers caught', 'hacker caught'],
        'raid' => ['raids fought off', 'raid fought off'],
        'trade' => ['big trades', 'big trade'],
        'destroyed' => ['computers lost', 'computer lost'],
        'combat' => ['fights', 'fight'],
        'planet' => ['buildings claimed or taken', 'building claimed or taken'],
        'promotion' => ['promotions', 'promotion'],
        'new_player' => ['new hackers', 'new hacker'],
    ];
    $ih_parts = [];
    foreach ($ih_glance as $type => $words) {
        $n = (int) ($ih_today[$type] ?? 0);
        if ($n) $ih_parts[] = IH_Game::fmt($n) . ' ' . ($n === 1 ? $words[1] : $words[0]);
    }
    ?>
    <div class="ih-today">
        <h3>Today on the net</h3>
        <p><?php echo $ih_parts ? esc_html(implode(' · ', $ih_parts) . '.') : 'A quiet day so far. The first big score of the day could be yours.'; ?></p>
    </div>

    <?php if (!$news) : ?>
        <p class="ih-dim">Nothing to report yet.</p>
    <?php else : ?>
        <div class="ih-table-wrap">
        <table class="ih-table">
            <thead><tr><th>Time</th><th>Dispatch</th><th>Kind</th></tr></thead>
            <tbody>
            <?php
            $ih_day = '';
            $ih_today_ymd = current_time('Y-m-d');
            $ih_yesterday = gmdate('Y-m-d', current_time('timestamp') - DAY_IN_SECONDS);
            foreach ($news as $n) :
                $ymd = substr((string) $n->created_at, 0, 10);
                if ($ymd !== $ih_day) :
                    $ih_day = $ymd;
                    $heading = $ymd === $ih_today_ymd ? 'Today' : ($ymd === $ih_yesterday ? 'Yesterday' : mysql2date('l j F', $n->created_at)); ?>
                    <tr class="ih-day"><th colspan="3"><?php echo esc_html($heading); ?></th></tr>
                <?php endif; ?>
                <tr>
                    <td class="ih-dim" style="white-space:nowrap"><?php echo esc_html(mysql2date(get_option('time_format'), $n->created_at)); ?></td>
                    <td><?php echo esc_html($n->message); ?></td>
                    <td class="ih-dim ih-small"><?php echo esc_html($labels[$n->event_type] ?? ucfirst(str_replace('_', ' ', $n->event_type))); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>

    <?php if (empty($p)) : ?>
        <p>
            <a class="ih-btn" href="<?php echo esc_url(wp_login_url(get_permalink())); ?>">Sign in to play</a>
            <?php if (get_option('users_can_register')) : ?>
                <a class="ih-btn ih-btn-alt" href="<?php echo esc_url(wp_registration_url()); ?>">Create an account</a>
            <?php endif; ?>
            <a class="ih-btn ih-btn-alt" href="<?php echo esc_url(IH_UI::url('howto')); ?>">How to play</a>
        </p>
    <?php endif; ?>
</div>
