<?php
if (!defined('ABSPATH')) exit;
global $wpdb;
$planets = IH_DB::results($wpdb->prepare('SELECT * FROM %i ORDER BY owner_player_id DESC, sector_id LIMIT 500', IH_DB::t('planets')));
?>
<p>Owned buildings are listed first (up to 500).</p>
<table class="widefat striped">
    <thead><tr><th>Subnet</th><th>Name</th><th>Type</th><th>Owner</th><th>Scammers</th><th>Data (1/2/3)</th><th>Security bots</th><th>Honeypots</th><th>Security Stack</th><th>Vault</th></tr></thead>
    <tbody>
    <?php foreach ($planets as $pl) : ?>
        <tr>
            <td><?php echo esc_html(IH_Game::subnet($pl->sector_id)); ?></td>
            <td><?php echo esc_html($pl->planet_name); ?></td>
            <td><?php echo esc_html(IH_Planets::class_name($pl->planet_class)); ?></td>
            <td><?php echo esc_html(IH_Planets::owner_label($pl)); ?></td>
            <td><?php echo esc_html(IH_Game::fmt($pl->colonists)); ?></td>
            <td><?php echo esc_html(IH_Game::fmt($pl->ore)) . ' / ' . esc_html(IH_Game::fmt($pl->organics)) . ' / ' . esc_html(IH_Game::fmt($pl->equipment)); ?></td>
            <td><?php echo esc_html(IH_Game::fmt($pl->fighters)); ?></td>
            <td><?php echo esc_html(IH_Game::fmt($pl->shield_points)); ?></td>
            <td><?php echo (int) $pl->bastion_level; ?></td>
            <td><?php echo esc_html(IH_Game::fmt($pl->bastion_vault)); ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
