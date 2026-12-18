<?php
/**
 * "Your vaults": withdraw from any building you own without travelling to it. Shown on the
 * My Computer page, and at the Imperial Store and inside Aurelia Prime.
 *
 * @var object $p
 */
if (!defined('ABSPATH')) exit;
$ih_mine = IH_Planets::owned_by($p->id);
if (!$ih_mine) return;
$ih_total = array_sum(array_map(function ($pl) { return (int) $pl->bastion_vault; }, $ih_mine));
?>
<div class="ih-panel">
    <h3>Your vaults</h3>
    <p class="ih-small">The Imperium's bank keeps a line to every vault on the net, so you can draw on your buildings' earnings from anywhere. Credits you take out are on hand, where a rival who takes your computer down can loot them, so leave what you don't need in the vaults.</p>
    <div class="ih-table-wrap">
    <table class="ih-table">
        <thead><tr><th>Building</th><th>Subnet</th><th>Earned yesterday</th><th>In the vault</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($ih_mine as $ih_pl) : ?>
            <tr>
                <td><?php echo esc_html($ih_pl->planet_name); ?></td>
                <td><?php echo esc_html(IH_Game::subnet($ih_pl->sector_id)); ?></td>
                <td><?php echo esc_html(IH_Game::fmt($ih_pl->earned_yesterday)); ?></td>
                <td><?php echo esc_html(IH_Game::fmt($ih_pl->bastion_vault)); ?></td>
                <td><?php if ((int) $ih_pl->bastion_vault > 0) : ?>
                    <?php echo wp_kses(IH_UI::form_open('remote_withdraw', 'ih-inline'), IH_UI::allowed_html()); ?>
                        <input type="hidden" name="planet_id" value="<?php echo (int) $ih_pl->id; ?>">
                        <input type="number" name="amount" min="1" max="<?php echo (int) $ih_pl->bastion_vault; ?>" value="<?php echo (int) $ih_pl->bastion_vault; ?>" class="ih-num" aria-label="Withdraw amount">
                        <button type="submit" class="ih-btn ih-btn-alt ih-btn-small">Withdraw</button>
                    </form>
                <?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php if ($ih_total > 0) : ?>
        <p><?php echo wp_kses(IH_UI::button('remote_withdraw_all', sprintf('Withdraw all %s credits', IH_Game::fmt($ih_total))), IH_UI::allowed_html()); ?></p>
    <?php endif; ?>
</div>
