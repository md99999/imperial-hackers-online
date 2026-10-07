<?php
/**
 * "Where to get storage, security forces and honeypots": the shops this hacker has charted, with
 * what each sells, the prices and the trip. Only shops on the hacker's own map are listed, so the
 * Imperial Network Building stays hidden until it has been found or charted.
 *
 * @var object $p
 */
if (!defined('ABSPATH')) exit;

$ih_s = IH_Settings::all();
$ih_move = (int) $ih_s['move_turn_cost'];
$ih_dock = (int) $ih_s['dock_turn_cost'];
$ih_shops = [];
foreach (IH_Ports::charted($p) as $ih_entry) {
    list($ih_port, $ih_hops) = $ih_entry;
    if (in_array((int) $ih_port->port_class, [IH_Ports::ARMORY, IH_Ports::SHIPYARD], true)) $ih_shops[] = [$ih_port, $ih_hops];
}
?>
<div class="ih-panel">
    <h3>Where to get storage, security forces and honeypots</h3>
    <?php if (!$ih_shops) : ?>
        <p class="ih-dim">You have not charted a shop yet. The Computer Store is in Aurelia, subnet 001.</p>
    <?php else : ?>
        <div class="ih-table-wrap">
        <table class="ih-table">
            <thead><tr><th>Shop</th><th>Subnet</th><th>Storage</th><th>Security forces</th><th>Honeypots</th><th>Also sells</th><th>Turns</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($ih_shops as $ih_row) :
                list($ih_port, $ih_hops) = $ih_row;
                $ih_here = (int) $ih_port->sector_id === (int) $p->sector_id;
                $ih_connected = $ih_here && (int) $p->docked_port_id === (int) $ih_port->id;
                $ih_turns = $ih_here ? ($ih_connected ? 0 : $ih_dock) : $ih_hops * $ih_move + $ih_dock;
                $ih_reachable = (int) $p->turns_remaining >= $ih_turns;
                $ih_room = max(0, (int) IH_Player::ship($p)['max_holds'] - (int) $p->cargo_holds);
                $ih_network = (int) $ih_port->port_class === IH_Ports::SHIPYARD; ?>
                <tr<?php echo ($ih_reachable || $ih_connected) ? '' : ' class="ih-dim"'; ?>>
                    <td><?php echo esc_html($ih_port->port_name); ?></td>
                    <td><?php echo IH_UI::fly_to($p, $ih_port->sector_id, $ih_turns, null, true); ?></td>
                    <td><?php echo $ih_room > 0
                            ? IH_Game::fmt(IH_Ports::hold_cost($p->cargo_holds, 1)) . ' cr <span class="ih-dim ih-small">(rising; room for ' . IH_Game::fmt($ih_room) . ')</span>'
                            : '<span class="ih-dim ih-small">at your computer\'s limit</span>'; ?></td>
                    <td><?php echo IH_Game::fmt($ih_s['price_fighter']); ?> cr</td>
                    <td><?php echo IH_Game::fmt($ih_s['price_shield']); ?> cr</td>
                    <td class="ih-small"><?php echo $ih_network ? 'Computers, Shell Companies, network charts' : 'Scammers, network charts'; ?></td>
                    <td><?php echo $ih_connected ? '<span class="ih-good">connected</span>' : (int) $ih_turns; ?></td>
                    <td><?php if ($ih_connected) {
                            echo '<span class="ih-small ih-good">buy above</span>';
                        } elseif ($ih_here && $ih_reachable) {
                            echo IH_UI::button('dock', 'Connect', [], 'ih-btn-small');
                        } elseif ($ih_reachable) {
                            echo IH_UI::button('fly', 'Route & Connect', ['target' => (int) $ih_port->sector_id, 'dock' => 1], 'ih-btn-small');
                        } else {
                            echo '<span class="ih-small ih-bad">not enough turns</span>';
                        } ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <p class="ih-small ih-dim">Only shops on your map are listed. Prices are per unit; storage costs a little more for each
            unit your computer already has. Security forces and honeypots go into your Room at Aurelia Prime.</p>
    <?php endif; ?>
</div>
