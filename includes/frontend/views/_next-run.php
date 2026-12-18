<?php
/**
 * "Where next": the systems that will buy what is in storage, or, when storage is empty, where to
 * hack (DataHouses) or buy (Syndicates) the next load, including the system in this subnet. Each
 * row routes there and connects in a single click, which is the whole data run without leaving
 * the page.
 *
 * @var object $p
 */
if (!defined('ABSPATH')) exit;

$ih_carrying = IH_Player::holds_used($p) > 0;
try {
    $ih_runs = IH_Ports::runs_for($p, 8);
} catch (Throwable $e) {
    // A suggestion list must never take the Systems page down with it. Tell the sysop in the admin
    // log, at most once an hour, rather than once per page view.
    if (!get_transient('ih_next_run_failed')) {
        set_transient('ih_next_run_failed', 1, HOUR_IN_SECONDS);
        IH_Log::admin('error', 'Where-next suggestions failed: ' . $e->getMessage());
    }
    $ih_runs = null;
}
$ih_verbs = ['sell' => 'Sell', 'hack' => 'Hack', 'buy' => 'Buy'];
?>
<div class="ih-panel">
    <h3><?php echo esc_html($ih_carrying ? 'Where to sell this data' : 'Where to hack or buy next'); ?></h3>

    <?php if ($ih_runs === null) : ?>
        <p class="ih-dim">Suggestions are unavailable right now. Use the scanner below to search.</p>
    <?php elseif (!$ih_runs) : ?>
        <p class="ih-dim"><?php echo esc_html($ih_carrying
            ? 'No charted system is buying what you hold. Explore further, or use the scanner below to search.'
            : 'No charted DataHouse or Syndicate has data you can take or afford. Explore further, or buy a network chart.'); ?></p>
    <?php else : ?>
        <div class="ih-table-wrap">
        <table class="ih-table">
            <thead><tr>
                <th><?php echo esc_html($ih_carrying ? 'Sell' : 'Hack / Buy'); ?></th>
                <th>System</th><th>Type</th><th>Subnet</th><th>Price</th><th>Datacrons</th>
                <th><?php echo esc_html($ih_carrying ? 'Pays' : 'Costs'); ?></th><th>Turns</th><th></th>
            </tr></thead>
            <tbody>
            <?php foreach ($ih_runs as $run) :
                $ih_port = $run['port'];
                $ih_here = !empty($run['here']);
                $ih_hops = (int) $run['hops'];
                $ih_verb = isset($ih_verbs[$run['action']]) ? $ih_verbs[$run['action']] : '';
                $ih_connected = $ih_here && (int) $p->docked_port_id === (int) $ih_port->id;
                ?>
                <tr<?php echo $run['reachable'] ? '' : ' class="ih-dim"'; ?>>
                    <td><?php if (!$ih_carrying && $ih_verb !== '') : ?><span class="ih-dim ih-small"><?php echo esc_html($ih_verb); ?></span> <?php endif; ?>
                        <?php echo esc_html(IH_Game::label($run['commodity'])); ?>
                        <?php if (IH_Game::is_specialist($run['commodity'])) : ?><span class="ih-special" title="Rare find">+R</span><?php endif; ?></td>
                    <td><?php echo esc_html($ih_port->port_name); ?> <?php echo wp_kses(IH_UI::pattern($ih_port), IH_UI::allowed_html()); ?></td>
                    <td><?php echo wp_kses(IH_UI::kind_cell($ih_port), IH_UI::allowed_html()); ?></td>
                    <td><?php echo wp_kses(IH_UI::fly_to($p, $ih_port->sector_id, $run['turns'], null, true), IH_UI::allowed_html()); ?></td>
                    <td><?php echo esc_html(IH_Game::fmt($run['price'])); ?></td>
                    <td><?php echo esc_html(IH_Game::fmt($run['units'])); ?></td>
                    <td><?php echo esc_html(IH_Game::fmt($run['value'])); ?></td>
                    <td><?php echo (int) $run['turns']; ?> <span class="ih-dim ih-small">(<?php
                        if ($ih_connected) {
                            echo 'this subnet, connected';
                        } elseif ($ih_here) {
                            echo 'this subnet, connect';
                        } else {
                            echo esc_html(sprintf('%d hop%s + connect', $ih_hops, $ih_hops === 1 ? '' : 's'));
                        } ?>)</span></td>
                    <td><?php if ($ih_connected) {
                            echo '<span class="ih-small ih-good">' . esc_html($ih_verb === 'Hack' ? 'Take it above' : 'Trade above') . '</span>';
                        } elseif (!$run['reachable']) {
                            echo '<span class="ih-small ih-bad">not enough turns</span>';
                        } elseif ($ih_here) {
                            echo wp_kses(IH_UI::button('dock', IH_UI::connect_label($ih_port), [], 'ih-btn-small'), IH_UI::allowed_html());
                        } else {
                            echo wp_kses(IH_UI::button('fly', IH_UI::connect_label($ih_port, true), ['target' => (int) $ih_port->sector_id, 'dock' => 1], 'ih-btn-small'), IH_UI::allowed_html());
                        } ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <p class="ih-small ih-dim"><?php echo $ih_carrying
            ? 'Best payout first, counting only what each system can actually take and what you can reach today.'
            : 'What this subnet offers first, then DataHouses to hack and Syndicates to buy from in turn, cheapest first, sized to your free storage and credits.'; ?>
            <strong>Route &amp; Connect</strong> routes you there and connects when you arrive; it stops early
            on hostile contact, a raid, or when the turns run out.</p>
    <?php endif; ?>
</div>
