<?php
/**
 * "Where next": the ports that will buy what is in the holds, or, when the holds are empty,
 * the nearest ones selling. Each row flies there and docks in a single click, which is the
 * whole trade loop without leaving the page.
 *
 * @var object $p
 */
if (!defined('ABSPATH')) exit;

$ih_runs = IH_Ports::runs_for($p, 8);
$ih_carrying = IH_Player::holds_used($p) > 0;
?>
<div class="ih-panel">
    <h3><?php echo $ih_carrying ? 'Where to take this cargo' : 'What to pick up next'; ?></h3>

    <?php if (!$ih_runs) : ?>
        <p class="ih-dim"><?php echo $ih_carrying
            ? 'No charted port is buying what you carry. Explore further, or use the computer below to search.'
            : 'No charted port has anything to sell you. Explore further, or launch a survey drone.'; ?></p>
    <?php else : ?>
        <div class="ih-table-wrap">
        <table class="ih-table">
            <thead><tr>
                <th><?php echo $ih_carrying ? 'Sell' : 'Buy'; ?></th>
                <th>Port</th><th>Sector</th><th>Price</th><th>Units</th>
                <th><?php echo $ih_carrying ? 'Pays' : 'Costs'; ?></th><th>Turns</th><th></th>
            </tr></thead>
            <tbody>
            <?php foreach ($ih_runs as $run) : ?>
                <tr<?php echo $run['reachable'] ? '' : ' class="ih-dim"'; ?>>
                    <td><?php echo esc_html(IH_Game::label($run['commodity'])); ?>
                        <?php if (IH_Game::is_specialist($run['commodity'])) : ?><span class="ih-special" title="Specialist good">&#9670;</span><?php endif; ?></td>
                    <td><?php echo esc_html($run['port']->port_name); ?> <?php echo IH_UI::pattern($run['port']); ?></td>
                    <td><?php echo IH_UI::fly_to($p, $run['port']->sector_id, $run['turns'], null, true); ?></td>
                    <td><?php echo IH_Game::fmt($run['price']); ?></td>
                    <td><?php echo IH_Game::fmt($run['units']); ?></td>
                    <td><?php echo IH_Game::fmt($run['value']); ?></td>
                    <td><?php echo (int) $run['turns']; ?> <span class="ih-dim ih-small">(<?php echo (int) $run['hops']; ?> warp<?php echo $run['hops'] === 1 ? '' : 's'; ?> + dock)</span></td>
                    <td><?php if ($run['reachable']) {
                            echo IH_UI::button('fly', 'Fly & dock', ['target' => (int) $run['port']->sector_id, 'dock' => 1], 'ih-btn-small');
                        } else {
                            echo '<span class="ih-small ih-bad">not enough turns</span>';
                        } ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <p class="ih-small ih-dim"><?php echo $ih_carrying
            ? 'Best payout first, counting only what each port can actually take and what you can reach today.'
            : 'Cheapest first, sized to your empty holds and credits.'; ?>
            <strong>Fly &amp; dock</strong> plots the course, flies it and docks when you arrive; it stops early
            on hostile contact or when the turns run out.</p>
    <?php endif; ?>
</div>
