<?php
/**
 * "Where to get storage, security bots, honeypots, vending machines and Shell Companies": the shops this hacker has
 * charted, with what each sells, the prices and the trip. The Imperial Network Building, the only
 * place that sells Shell Companies and computer types, is always listed, charted or not.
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
$ih_listed = array_map(function ($r) { return (int) $r[0]->port_class; }, $ih_shops);
if (!in_array(IH_Ports::SHIPYARD, $ih_listed, true)) {
    global $wpdb;
    $ih_nb = IH_DB::row($wpdb->prepare('SELECT * FROM %i WHERE port_class = %d LIMIT 1', IH_DB::t('ports'), IH_Ports::SHIPYARD));
    $ih_dist = $ih_nb ? IH_Pathfinder::distances(null, (int) $p->sector_id) : [];
    if ($ih_nb && isset($ih_dist[(int) $ih_nb->sector_id])) $ih_shops[] = [$ih_nb, (int) $ih_dist[(int) $ih_nb->sector_id]];
}
?>
<div class="ih-panel">
    <h3>Where to get storage, security bots, honeypots, vending machines and Shell Companies</h3>
    <?php if (!$ih_shops) : ?>
        <p class="ih-dim">You have not charted a shop yet. The Imperial Store is in Aurelia, subnet 001.</p>
    <?php else : ?>
        <div class="ih-table-wrap">
        <table class="ih-table">
            <thead><tr><th>Shop</th><th>Subnet</th><th>Storage</th><th>Security bots</th><th>Honeypots</th><th>Vending machines</th><th>Also sells</th><th>Turns</th><th></th></tr></thead>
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
                    <td><?php echo wp_kses(IH_UI::fly_to($p, $ih_port->sector_id, $ih_turns, null, true), IH_UI::allowed_html()); ?></td>
                    <td><?php echo $ih_room > 0
                            ? esc_html(IH_Game::fmt(IH_Ports::hold_cost($p->cargo_holds, 1))) . ' cr <span class="ih-dim ih-small">(rising; room for ' . esc_html(IH_Game::fmt($ih_room)) . ')</span>'
                            : '<span class="ih-dim ih-small">at your computer\'s limit</span>'; ?></td>
                    <td><?php echo esc_html(IH_Game::fmt($ih_s['price_fighter'])); ?> cr</td>
                    <td><?php echo esc_html(IH_Game::fmt($ih_s['price_shield'])); ?> cr</td>
                    <td><?php echo ((int) $ih_s['vending_per_1000'] > 0) ? esc_html(IH_Game::fmt($ih_s['price_vending'])) . ' cr' : '<span class="ih-dim">-</span>'; ?></td>
                    <td class="ih-small"><?php echo $ih_network ? 'Computers, Shell Companies, network charts' : 'Scammers, network charts'; ?></td>
                    <td><?php echo $ih_connected ? '<span class="ih-good">connected</span>' : (int) $ih_turns; ?></td>
                    <td><?php if ($ih_connected) {
                            echo '<span class="ih-small ih-good">buy above</span>';
                        } elseif ($ih_here && $ih_reachable) {
                            echo wp_kses(IH_UI::button('dock', 'Connect', [], 'ih-btn-small'), IH_UI::allowed_html());
                        } elseif ($ih_reachable) {
                            echo wp_kses(IH_UI::button('fly', 'Route & Connect', ['target' => (int) $ih_port->sector_id, 'dock' => 1], 'ih-btn-small'), IH_UI::allowed_html());
                        } else {
                            echo '<span class="ih-small ih-bad">not enough turns</span>';
                        } ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <p class="ih-small ih-dim">Shell Companies and computer types are sold only at the Imperial Network Building. Prices are per unit; storage costs a little more for each
            unit your computer already has. Security bots and honeypots go into your Room at Aurelia Prime.</p>
    <?php endif; ?>
</div>
