<?php
/** @var object|null $p */
if (!defined('ABSPATH')) exit;
global $wpdb;
$news = IH_Messages::news(12);
?>
<?php if (!$p) : ?>
    <div class="ih-panel">
        <h2>Pilot Registration</h2>
        <p>The galaxy is vast, lawless beyond the Imperial Core, and full of profit for a trader with nerve.
            Choose the alias other pilots will know you by and name your first ship.</p>
        <?php echo IH_UI::form_open('register', 'ih-stack'); ?>
            <label>Pilot alias <input type="text" name="alias" maxlength="41" required></label>
            <label>Ship name <input type="text" name="ship_name" maxlength="41" placeholder="Optional"></label>
            <button type="submit" class="ih-btn">Launch my career</button>
        </form>
    </div>
<?php else :
    $port = IH_Ports::in_sector($p->sector_id);
    $sector = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . IH_DB::t('sectors') . ' WHERE id = %d', $p->sector_id));
    $unread = IH_Messages::unread_count($p->id);
    $team = (int) $p->team_id ? IH_Teams::get($p->team_id) : null;
    ?>
    <div class="ih-grid">
        <div class="ih-panel">
            <h2>Captain's Log</h2>
            <table class="ih-table ih-kv">
                <tr><th>Pilot</th><td><?php echo esc_html(IH_Game::rank_title($p->experience) . ' ' . $p->alias_name); ?></td></tr>
                <tr><th>Ship</th><td><?php echo esc_html($p->ship_name); ?> <span class="ih-dim">(<?php echo esc_html(IH_Player::ship($p)['name']); ?>)</span></td></tr>
                <tr><th>Experience</th><td><?php echo IH_Game::fmt($p->experience); ?></td></tr>
                <tr><th>Alignment</th><td><?php echo esc_html(IH_Game::alignment_label($p->alignment)); ?> (<?php echo (int) $p->alignment; ?>)</td></tr>
                <tr><th>Net worth</th><td><?php echo IH_Game::fmt(IH_Player::net_worth($p)); ?> cr</td></tr>
                <tr><th>Team</th><td><?php echo $team ? esc_html($team->team_name) : '<span class="ih-dim">None</span>'; ?></td></tr>
                <tr><th>Turns today</th><td><?php echo (int) $p->turns_remaining; ?> of <?php echo (int) IH_Settings::get('turns_per_day'); ?></td></tr>
            </table>
            <?php if ($unread) : ?>
                <p><a class="ih-btn ih-btn-alt" href="<?php echo esc_url(IH_UI::url('messages')); ?>">You have <?php echo $unread; ?> unread message<?php echo $unread > 1 ? 's' : ''; ?></a></p>
            <?php endif; ?>
        </div>
        <div class="ih-panel">
            <h2>Current Position</h2>
            <p class="ih-big">Sector <?php echo (int) $p->sector_id; ?></p>
            <p class="ih-dim"><?php echo esc_html($sector ? $sector->nebula : ''); ?></p>
            <?php if ($port) : ?>
                <p>Port: <?php echo esc_html($port->port_name); ?> <?php echo IH_UI::pattern($port); ?></p>
            <?php endif; ?>
            <p>
                <a class="ih-btn" href="<?php echo esc_url(IH_UI::url('sector')); ?>">View sector</a>
                <a class="ih-btn ih-btn-alt" href="<?php echo esc_url(IH_UI::url('computer')); ?>">Computer</a>
            </p>
            <?php if (!(int) $p->turns_remaining) : ?>
                <p class="ih-bad">You are out of turns for today. You can still trade while docked, manage planets and talk to other pilots.</p>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<div class="ih-panel">
    <h2><?php echo esc_html(IH_GAZETTE_NAME); ?></h2>
    <?php if (!$news) : ?>
        <p class="ih-dim">All quiet across the galaxy.</p>
    <?php else : ?>
        <ul class="ih-news">
            <?php foreach ($news as $n) : ?>
                <li><span class="ih-dim"><?php echo esc_html(IH_UI::time_ago($n->created_at)); ?></span> <?php echo esc_html($n->message); ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</div>

<?php include IH_PATH . 'includes/frontend/views/_how-to-play.php'; ?>
