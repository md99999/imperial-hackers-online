<?php
/** @var object|null $p */
if (!defined('ABSPATH')) exit;
global $wpdb;
$news = IH_Messages::news(12);
?>
<?php if (!$p) { $ih_logo_small = false; include IH_PATH . 'includes/frontend/views/_logo.php'; } ?>
<?php if (!$p && !IH_Settings::get('allow_new_players')) : ?>
    <div class="ih-panel">
        <h2>Hacker Registration</h2>
        <p>New hacker registration is closed just now. Check back later.</p>
    </div>
<?php elseif (!$p) : ?>
    <div class="ih-panel">
        <h2>Hacker Registration</h2>
        <p>The Cryptara Prime net is vast, lawless beyond the Imperial Core, and full of profit for a hacker with nerve.
            Choose the hacker name others will know you by, and name your first computer.</p>
        <?php echo wp_kses(IH_UI::form_open('register', 'ih-stack'), IH_UI::allowed_html()); ?>
            <label>Hacker name <input type="text" name="alias" maxlength="41" required></label>
            <label>Computer name <input type="text" name="ship_name" maxlength="41" placeholder="Optional"></label>
            <button type="submit" class="ih-btn">Start hacking</button>
        </form>
    </div>
<?php else :
    $port = IH_Ports::in_sector($p->sector_id);
    $sector = IH_DB::row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', IH_DB::t('sectors'), $p->sector_id));
    $unread = IH_Messages::unread_count($p->id);
    ?>
    <div class="ih-logo-row">
        <?php $ih_logo_small = true; include IH_PATH . 'includes/frontend/views/_logo.php'; ?>
        <div class="ih-panel">
            <h2>Current Position</h2>
            <p class="ih-big">Subnet <?php echo esc_html(IH_Game::subnet($p->sector_id)); ?></p>
            <p class="ih-dim"><?php echo esc_html($sector ? $sector->nebula : ''); ?></p>
            <?php if ($port) : ?>
                <p>System: <?php echo esc_html($port->port_name); ?> <?php echo wp_kses(IH_UI::pattern($port), IH_UI::allowed_html()); ?> <?php echo wp_kses(IH_UI::kind_badge($port), IH_UI::allowed_html()); ?></p>
            <?php endif; ?>
            <p>
                <a class="ih-btn" href="<?php echo esc_url(IH_UI::url('computer')); ?>">Open the Scanner</a>
            </p>
            <?php if (!(int) $p->turns_remaining) : ?>
                <p class="ih-bad">You are out of turns for today. You can still trade while connected, manage buildings and talk to other hackers.</p>
            <?php endif; ?>
        </div>
    </div>
    <div class="ih-grid">
        <div class="ih-panel">
            <h2>Hacker's Log</h2>
            <table class="ih-table ih-kv">
                <tr><th>Hacker</th><td><?php echo esc_html($p->alias_name); ?></td></tr>
                <tr><th>Rank</th><td><?php echo esc_html(IH_Game::rank_title($p->experience)); ?></td></tr>
                <tr><th>Crew</th><td><?php $ih_crew = IH_Teams::name($p->team_id);
                    echo $ih_crew !== '' ? '<a href="' . esc_url(IH_UI::url('team')) . '">' . esc_html($ih_crew) . '</a>'
                        : '<a href="' . esc_url(IH_UI::url('team')) . '" class="ih-dim">None: form or join one</a>'; ?></td></tr>
                <?php $ih_bld = IH_Planets::owned_by($p->id); if ($ih_bld) : ?>
                    <tr><th>Buildings</th><td><?php echo count($ih_bld); ?>, earned <?php echo esc_html(IH_Game::fmt(array_sum(array_map(function ($b) { return (int) $b->earned_yesterday; }, $ih_bld)))); ?> credits yesterday</td></tr>
                <?php endif; ?>
                <tr><th>Computer</th><td><?php echo esc_html($p->ship_name); ?> <span class="ih-dim">(<?php echo esc_html(IH_Player::ship($p)['name']); ?>)</span></td></tr>
                <tr><th>Experience</th><td><?php echo esc_html(IH_Game::fmt($p->experience)); ?></td></tr>
                <tr><th>Alignment</th><td><?php echo esc_html(IH_Game::alignment_label($p->alignment)); ?> (<?php echo (int) $p->alignment; ?>)</td></tr>
                <tr><th>Net worth</th><td><?php echo esc_html(IH_Game::fmt(IH_Player::net_worth($p))); ?> cr</td></tr>
                <tr><th>Turns today</th><td><?php echo (int) $p->turns_remaining; ?> of <?php echo (int) IH_Settings::get('turns_per_day'); ?></td></tr>
            </table>
            <?php if ($unread) : ?>
                <p><a class="ih-btn ih-btn-alt" href="<?php echo esc_url(IH_UI::url('messages')); ?>">You have <?php echo esc_html($unread); ?> unread message<?php echo $unread > 1 ? 's' : ''; ?></a></p>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<div class="ih-panel">
    <h2><?php echo esc_html(IH_GAZETTE_NAME); ?></h2>
    <?php if (!$news) : ?>
        <p class="ih-dim">All quiet across the net.</p>
    <?php else : ?>
        <ul class="ih-news">
            <?php foreach ($news as $n) : ?>
                <li><span class="ih-dim"><?php echo esc_html(IH_UI::time_ago($n->created_at)); ?></span> <?php echo esc_html($n->message); ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</div>

<?php include IH_PATH . 'includes/frontend/views/_how-to-play.php'; ?>
