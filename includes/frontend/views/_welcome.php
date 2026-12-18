<?php
/**
 * What visitors see on the home page before signing in: the pitch, how to sign in,
 * the full "How to play" guide and the current standings.
 */
if (!defined('ABSPATH')) exit;
global $wpdb;
$has_universe = IH_Game::universe_exists();
?>
<?php if (IH_Shortcodes::att('logo', '1') !== '0') { $ih_logo_small = (bool) IH_Shortcodes::att('compact', false); include IH_PATH . 'includes/frontend/views/_logo.php'; } ?>
<div class="ih-panel">
    <h2>Welcome, would-be hacker</h2>
    <p>The Imperium Hackers Group has opened its frontier to novice hackers on the colony planet Cryptara Prime. Its
        systems are networked through hubs and routes, and every one of them holds data worth stealing. Hack it, sell it,
        build a criminal empire, and climb from humble Vagrant to Imperial Hacker.</p>
    <p><?php echo esc_html(IH_GAME_NAME); ?> is played right here in your browser, a few turns each day. You need an
        account on this site to play: your hacker name is all other players ever see.</p>
    <p>
        <a class="ih-btn" href="<?php echo esc_url(wp_login_url(get_permalink())); ?>">Sign in</a>
        <?php if (get_option('users_can_register')) : ?>
            <a class="ih-btn ih-btn-alt" href="<?php echo esc_url(wp_registration_url()); ?>">Create an account</a>
        <?php endif; ?>
    </p>
    <?php if (!$has_universe) : ?>
        <p class="ih-dim">The network has not been founded yet, so the game is not open to hackers just now.</p>
    <?php endif; ?>
</div>

<?php $ih_help_open = true; include IH_PATH . 'includes/frontend/views/_how-to-play.php'; ?>

<?php if ($has_universe) :
    $players = IH_DB::results($wpdb->prepare('SELECT * FROM %i', IH_DB::t('players')));
    foreach ($players as $pl) $pl->worth = IH_Player::net_worth($pl);
    usort($players, function ($a, $b) { return $b->worth <=> $a->worth; });
    $leaders = array_slice($players, 0, 10);
    $news = IH_Messages::news(6);
    ?>
    <div class="ih-grid">
        <div class="ih-panel">
            <h3>Leading hackers</h3>
            <?php if (!$leaders) : ?>
                <p class="ih-dim">No hackers have logged on yet. The first name on this board could be yours.</p>
            <?php else : ?>
                <table class="ih-table">
                    <thead><tr><th>#</th><th>Hacker</th><th>Rank</th><th>Experience</th><th>Net worth</th></tr></thead>
                    <tbody>
                    <?php foreach ($leaders as $i => $pl) : ?>
                        <tr>
                            <td><?php echo esc_html($i + 1); ?></td>
                            <td><?php echo esc_html($pl->alias_name); ?></td>
                            <td><?php echo esc_html(IH_Game::rank_title($pl->experience)); ?></td>
                            <td><?php echo esc_html(IH_Game::fmt($pl->experience)); ?></td>
                            <td><?php echo esc_html(IH_Game::fmt($pl->worth)); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <p class="ih-small ih-dim"><?php echo esc_html(IH_Game::fmt(count($players))); ?> hackers are working a net of
                    <?php echo esc_html(IH_Game::fmt((int) IH_DB::value($wpdb->prepare('SELECT COUNT(*) FROM %i', IH_DB::t('sectors'))))); ?> subnets.</p>
            <?php endif; ?>
        </div>
        <?php
        $ih_crews = IH_Teams::all();
        foreach ($ih_crews as $t) $t->worth = IH_Teams::net_worth($t->id);
        usort($ih_crews, function ($a, $b) { return $b->worth <=> $a->worth; });
        if ($ih_crews) : ?>
        <div class="ih-panel">
            <h3>Leading crews</h3>
            <table class="ih-table">
                <thead><tr><th>#</th><th>Crew</th><th>Members</th><th>Net worth</th></tr></thead>
                <tbody>
                <?php foreach (array_slice($ih_crews, 0, 10) as $i => $t) : ?>
                    <tr><td><?php echo esc_html($i + 1); ?></td><td><?php echo esc_html($t->team_name); ?></td>
                        <td><?php echo (int) $t->members; ?></td><td><?php echo esc_html(IH_Game::fmt($t->worth)); ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
        <?php if ($news) : ?>
            <div class="ih-panel">
                <h3><?php echo esc_html(IH_GAZETTE_NAME); ?></h3>
                <ul class="ih-news">
                    <?php foreach ($news as $n) : ?>
                        <li><span class="ih-dim"><?php echo esc_html(IH_UI::time_ago($n->created_at)); ?></span> <?php echo esc_html($n->message); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>
