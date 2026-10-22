<?php
/**
 * "Where next": the systems that will buy what is in storage, or, when storage is empty, the
 * nearest ones selling. Each row routes there and connects in a single click, which is the
 * whole data run without leaving the page.
 *
 * @var object $p
 */
if (!defined('ABSPATH')) exit;

$ih_runs = IH_Ports::runs_for($p, 8);
$ih_carrying = IH_Player::holds_used($p) > 0;
?>
<div class="ih-panel">
    <h3><?php echo $ih_carrying ? 'Where to sell this data' : 'What to hack or sell next'; ?></h3>

    <?php if (!$ih_runs) : ?>
        <p class="ih-dim"><?php echo $ih_carrying
            ? 'No charted system is buying what you hold. Explore further, or use the scanner below to search.'
            : 'No charted system has anything for you to hack. Explore further, or buy a network chart.'; ?></p>
    <?php else : ?>
        <div class="ih-table-wrap">
        <table class="ih-table">
            <thead><tr>
                <th><?php echo $ih_carrying ? 'Sell' : 'Hack'; ?></th>
                <th>System</th><th>Type</th><th>Subnet</th><th>Price</th><th>Datacrons</th>
                <th><?php echo $ih_carrying ? 'Pays' : 'Costs'; ?></th><th>Turns</th><th></th>
            </tr></thead>
            <tbody>
            <?php foreach ($ih_runs as $run) : ?>
                <tr<?php echo $run['reachable'] ? '' : ' class="ih-dim"'; ?>>
                    <td><?php echo esc_html(IH_Game::label($run['commodity'])); ?>
                        <?php if (IH_Game::is_specialist($run['commodity'])) : ?><span class="ih-special" title="Rare find">+R</span><?php endif; ?></td>
                    <td><?php echo esc_html($run['port']->port_name); ?> <?php echo IH_UI::pattern($run['port']); ?></td>
                    <td><?php echo IH_UI::kind_cell($run['port']); ?></td>
                    <td><?php echo IH_UI::fly_to($p, $run['port']->sector_id, $run['turns'], null, true); ?></td>
                    <td><?php echo IH_Game::fmt($run['price']); ?></td>
                    <td><?php echo IH_Game::fmt($run['units']); ?></td>
                    <td><?php echo IH_Game::fmt($run['value']); ?></td>
                    <td><?php echo (int) $run['turns']; ?> <span class="ih-dim ih-small">(<?php echo (int) $run['hops']; ?> hop<?php echo $run['hops'] === 1 ? '' : 's'; ?> + connect)</span></td>
                    <td><?php if ($run['reachable']) {
                            echo IH_UI::button('fly', IH_UI::connect_label($run['port'], true), ['target' => (int) $run['port']->sector_id, 'dock' => 1], 'ih-btn-small');
                        } else {
                            echo '<span class="ih-small ih-bad">not enough turns</span>';
                        } ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <p class="ih-small ih-dim"><?php echo $ih_carrying
            ? 'Best payout first, counting only what each system can actually take and what you can reach today.'
            : 'Cheapest first, sized to your free storage and credits.'; ?>
            <strong>Route &amp; Connect</strong> routes you there and connects when you arrive; it stops early
            on hostile contact, a raid, or when the turns run out.</p>
    <?php endif; ?>
</div>
