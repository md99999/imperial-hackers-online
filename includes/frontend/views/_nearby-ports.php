<?php
/**
 * The nearest charted ports, with their class, distance and route risk, each one click away.
 * Shown under the planet list so a pilot who has just filled the holds from a colony can see
 * where to take it without going to the Port or Computer page.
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
    <h3>Nearest ports</h3>
    <?php if (!$ih_nearby) : ?>
        <p class="ih-dim">You have not charted a port yet. Explore, or launch a survey drone.</p>
    <?php else : ?>
        <div class="ih-table-wrap">
        <table class="ih-table">
            <thead><tr><th>Sector</th><th>Port</th><th>Class</th><th>Warps</th><th>Turns</th><th>Risk</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($ih_nearby as $ih_row) :
                list($ih_port, $ih_hops) = $ih_row;
                $ih_turns = $ih_hops * $ih_move + $ih_dock;
                $ih_reachable = (int) $p->turns_remaining >= $ih_turns;
                $ih_risk = IH_Pathfinder::route_risk($p, IH_Pathfinder::shortestPath(null, (int) $p->sector_id, (int) $ih_port->sector_id)); ?>
                <tr<?php echo $ih_reachable ? '' : ' class="ih-dim"'; ?>>
                    <td><?php echo IH_UI::fly_to($p, $ih_port->sector_id, $ih_turns, null, true); ?></td>
                    <td><?php echo esc_html($ih_port->port_name); ?></td>
                    <td><?php echo IH_UI::pattern($ih_port); ?></td>
                    <td><?php echo (int) $ih_hops; ?></td>
                    <td><?php echo (int) $ih_turns; ?></td>
                    <td><?php echo IH_UI::risk_badge($ih_risk); ?></td>
                    <td><?php if ($ih_reachable) {
                            echo IH_UI::button('fly', 'Fly & dock', ['target' => (int) $ih_port->sector_id, 'dock' => 1], 'ih-btn-small');
                        } else {
                            echo '<span class="ih-small ih-bad">not enough turns</span>';
                        } ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <p class="ih-small ih-dim">Nearest first. The three letters are what the port does with the staples &mdash;
            ferrium ore, biostock, machinery, in that order, <span class="ih-buy">B</span> where it buys and
            <span class="ih-sell">S</span> where it sells &mdash; and a <span class="ih-spec-chip ih-sell">&#9670;I</span>,
            <span class="ih-spec-chip ih-sell">&#9670;M</span> or <span class="ih-spec-chip ih-sell">&#9670;L</span> marks
            one dealing in Rare Isotopes, Medicine or Luxuries. Turns counts the warps plus docking.
            <a href="<?php echo esc_url(IH_UI::url('port')); ?>">The Port page</a> ranks them by what your cargo would fetch.</p>
    <?php endif; ?>
</div>
