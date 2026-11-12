<?php
/**
 * The How to Play page: the guide on its own, readable by anyone.
 * @var object|null $p the hacker, when one is signed in
 */
if (!defined('ABSPATH')) exit;
$ih_help_open = true;
?>
<?php if (empty($p)) : ?>
    <div class="ih-panel">
        <h2>How to play <?php echo esc_html(IH_GAME_NAME); ?></h2>
        <p>Everything below explains the game. You need an account on this site to play, and your hacker name is all
            other players ever see.</p>
        <p>
            <a class="ih-btn" href="<?php echo esc_url(wp_login_url(get_permalink())); ?>">Sign in</a>
            <?php if (get_option('users_can_register')) : ?>
                <a class="ih-btn ih-btn-alt" href="<?php echo esc_url(wp_registration_url()); ?>">Create an account</a>
            <?php endif; ?>
            <a class="ih-btn ih-btn-alt" href="<?php echo esc_url(IH_UI::url('dashboard')); ?>">Home &amp; standings</a>
        </p>
    </div>
<?php endif; ?>

<?php if (IH_Shortcodes::att('logo', '1') !== '0') { $ih_logo_small = !empty($p) || IH_Shortcodes::att('compact', false); include IH_PATH . 'includes/frontend/views/_logo.php'; } ?>

<?php include IH_PATH . 'includes/frontend/views/_how-to-play.php'; ?>
