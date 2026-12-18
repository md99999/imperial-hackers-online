<?php
/**
 * The nearest charted systems, with their class, distance and route risk, each one click away.
 * Shown under the building list so a hacker can see where to go next without going to the
 * Systems or Scanner page.
 *
 * @var object $p
 * @var int    $ih_nearby_limit how many to list; 8 by default
 */
if (!defined('ABSPATH')) exit;

$ih_limit = isset($ih_nearby_limit) ? max(1, (int) $ih_nearby_limit) : 8;
$ih_move = (int) IH_Settings::get('move_turn_cost');
$ih_dock = (int) IH_Settings::get('dock_turn_cost');

$ih_nearby = [];
foreach (IH_Ports::charted($p) as $ih_entry) {
    list($ih_port, $ih_hops) = $ih_entry;
    if ((int) $ih_port->sector_id === (int) $p->sector_id) continue;
    $ih_nearby[] = [$ih_port, $ih_hops];
    if (count($ih_nearby) >= $ih_limit) break;
}
?>
<div class="ih-panel">
    <h3>Nearest systems</h3>
    <?php if (!$ih_nearby) : ?>
        <p class="ih-dim">You have not charted a system yet. Explore, or buy a network chart.</p>
    <?php else : ?>
        <div class="ih-table-wrap">
        <table class="ih-table">
            <thead><tr><th>Subnet</th><th>System</th><th>Type</th><th>Class</th><th>Hops</th><th>Turns</th><th>Risk</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($ih_nearby as $ih_row) :
                list($ih_port, $ih_hops) = $ih_row;
                $ih_turns = $ih_hops * $ih_move + $ih_dock;
                $ih_reachable = (int) $p->turns_remaining >= $ih_turns;
                $ih_risk = IH_Pathfinder::route_risk($p, IH_Pathfinder::shortestPath(null, (int) $p->sector_id, (int) $ih_port->sector_id)); ?>
                <tr<?php echo $ih_reachable ? '' : ' class="ih-dim"'; ?>>
                    <td><?php echo wp_kses(IH_UI::fly_to($p, $ih_port->sector_id, $ih_turns, null, true), IH_UI::allowed_html()); ?></td>
                    <td><?php echo esc_html($ih_port->port_name); ?></td>
                    <td><?php echo wp_kses(IH_UI::kind_cell($ih_port), IH_UI::allowed_html()); ?></td>
                    <td><?php echo wp_kses(IH_UI::pattern($ih_port), IH_UI::allowed_html()); ?></td>
                    <td><?php echo (int) $ih_hops; ?></td>
                    <td><?php echo (int) $ih_turns; ?></td>
                    <td><?php echo wp_kses(IH_UI::risk_badge($ih_risk), IH_UI::allowed_html()); ?></td>
                    <td><?php if ($ih_reachable) {
                            echo wp_kses(IH_UI::button('fly', IH_UI::connect_label($ih_port, true), ['target' => (int) $ih_port->sector_id, 'dock' => 1], 'ih-btn-small'), IH_UI::allowed_html());
                        } else {
                            echo '<span class="ih-small ih-bad">not enough turns</span>';
                        } ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <p class="ih-small ih-dim">Nearest first. The three letters are what the system does with Data Classes 1, 2 and 3,
            <span class="ih-buy">B</span> where it buys and <span class="ih-sell">S</span> where it sells, and
            <span class="ih-spec-chip ih-sell">+R</span> marks one dealing in Crypto Vaults. Turns counts the hops plus connecting.
            <a href="<?php echo esc_url(IH_UI::url('port')); ?>">The Systems page</a> ranks them by what your data would fetch.</p>
    <?php endif; ?>
</div>
