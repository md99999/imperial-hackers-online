<?php
/** @var object $p */
if (!defined('ABSPATH')) exit;
global $wpdb;
$here = (int) $p->sector_id;
$target = isset($_GET['target']) && is_scalar($_GET['target']) ? absint($_GET['target']) : 0;
$find = isset($_GET['find']) && is_string($_GET['find']) ? sanitize_key(wp_unslash($_GET['find'])) : '';
$want = isset($_GET['want']) && $_GET['want'] === 'sell' ? 'sell' : 'buy';
// Ports are known in every charted sector (visited, swept by sensors, or surveyed).
$explored = array_flip(IH_Player::charted_ids($p->id));
$visited = array_flip(IH_Player::visited_ids($p->id));
$dist = IH_Pathfinder::distances(null, $here);
$move_cost = (int) IH_Settings::get('move_turn_cost');

// Ports in explored sectors, nearest first.
$known_ports = [];
foreach ($wpdb->get_results('SELECT * FROM ' . IH_DB::t('ports')) as $port) {
    if (isset($explored[(int) $port->sector_id]) && isset($dist[(int) $port->sector_id])) {
        $port->distance = $dist[(int) $port->sector_id];
        $known_ports[] = $port;
    }
}
usort($known_ports, function ($a, $b) { return $a->distance <=> $b->distance; });
?>
<div class="ih-panel">
    <h2>Ship's Computer</h2>
    <?php echo IH_UI::get_form_open('computer'); ?>
        <label>Plot course to sector <input type="number" name="target" min="1" value="<?php echo $target ?: ''; ?>" class="ih-num" required></label>
        <button type="submit" class="ih-btn">Plot</button>
    </form>

    <?php if ($target) :
        $path = IH_Pathfinder::shortestPath(null, $here, $target); ?>
        <?php if (!$path) : ?>
            <p class="ih-bad">No route to sector <?php echo $target; ?> could be found.</p>
        <?php elseif (count($path) === 1) : ?>
            <p>You are already in sector <?php echo $target; ?>.</p>
        <?php else :
            $hops = count($path) - 1; ?>
            <p>Course: <?php echo $hops; ?> warp<?php echo $hops > 1 ? 's' : ''; ?>, <?php echo $hops * $move_cost; ?> turn(s).
                You have <?php echo (int) $p->turns_remaining; ?>.</p>
            <ol class="ih-path">
                <?php foreach ($path as $sid) :
                    $port = isset($explored[$sid]) ? IH_Ports::in_sector($sid) : null; ?>
                    <li class="<?php echo $sid === $here ? 'ih-current' : ''; ?>">
                        <?php echo $port ? IH_UI::fly_to($p, $sid, null, null, true) : (int) $sid; ?><?php echo isset($visited[$sid]) ? '' : '<span class="ih-dim">*</span>'; ?>
                        <?php echo $port ? IH_UI::pattern($port) : ''; ?>
                    </li>
                <?php endforeach; ?>
            </ol>
            <?php echo IH_UI::button('autopilot', 'Engage autopilot', ['target' => $target]); ?>
            <?php if (IH_Ports::in_sector($target)) : ?>
                <?php echo IH_UI::button('fly', 'Fly & dock', ['target' => $target, 'dock' => 1], 'ih-btn-alt'); ?>
            <?php endif; ?>
            <p class="ih-small ih-dim">Autopilot stops early if you run out of turns or meet trouble.
                <strong>Fly &amp; dock</strong> does the same and docks at the port when you arrive,
                for <?php echo (int) IH_Settings::get('dock_turn_cost'); ?> turn more. * = not yet visited.</p>
        <?php endif; ?>
    <?php endif; ?>
</div>

<div class="ih-panel">
    <h3>Port finder</h3>
    <?php echo IH_UI::get_form_open('computer'); ?>
        <label>Where can I
            <select name="want">
                <option value="buy" <?php selected($want, 'buy'); ?>>buy</option>
                <option value="sell" <?php selected($want, 'sell'); ?>>sell</option>
            </select>
        </label>
        <select name="find" aria-label="Commodity">
            <?php foreach (IH_Game::COMMODITIES as $key => $c) : ?>
                <option value="<?php echo esc_attr($key); ?>" <?php selected($find, $key); ?>><?php echo esc_html($c['label']); ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="ih-btn">Search</button>
    </form>
    <?php if (isset(IH_Game::COMMODITIES[$find])) :
        $matches = IH_Ports::search($p, $find, $want, 10); ?>
        <?php if (!$matches) : ?>
            <p class="ih-dim">No charted port matches. Explore further, or buy a survey drone or nebula chart.</p>
        <?php else : ?>
            <div class="ih-table-wrap">
            <table class="ih-table">
                <thead><tr><th>Sector</th><th>Port</th><th>Class</th><th>Units</th><th>Price</th><th>Warps</th><th>Turns</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($matches as $m) : $port = $m['port']; ?>
                    <tr<?php echo $m['reachable'] ? '' : ' class="ih-dim"'; ?>>
                        <td><?php echo IH_UI::fly_to($p, $port->sector_id, $m['turns'], null, true); ?></td>
                        <td><?php echo esc_html($port->port_name); ?></td>
                        <td><?php echo IH_UI::pattern($port); ?></td>
                        <td><?php echo IH_Game::fmt($m['units']); ?></td>
                        <td><?php echo IH_Game::fmt($m['price']); ?></td>
                        <td><?php echo (int) $m['hops']; ?></td>
                        <td><?php echo (int) $m['turns']; ?></td>
                        <td>
                            <a href="<?php echo esc_url(IH_UI::url('computer', ['target' => $port->sector_id])); ?>">Plot</a>
                            <?php if ($m['reachable']) {
                                echo ' ' . IH_UI::button('fly', 'Fly & dock', ['target' => (int) $port->sector_id, 'dock' => 1], 'ih-btn-small');
                            } ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <p class="ih-small ih-dim"><strong>Plot</strong> shows the course first; <strong>Fly &amp; dock</strong>
                flies it and docks on arrival. Turns counts the warps plus docking.</p>
        <?php endif; ?>
    <?php endif; ?>
</div>

<div class="ih-panel">
    <h3>Known ports <span class="ih-dim ih-small">(<?php echo count($known_ports); ?> in charted space)</span></h3>
    <?php if (!$known_ports) : ?>
        <p class="ih-dim">You haven't found any ports yet.</p>
    <?php else : ?>
        <div class="ih-table-wrap">
        <table class="ih-table">
            <thead><tr><th>Sector</th><th>Port</th><th>Class</th><th>Ore</th><th>Bio</th><th>Mach</th><th>Specialist</th><th>Warps</th></tr></thead>
            <tbody>
            <?php foreach (array_slice($known_ports, 0, 60) as $port) : ?>
                <tr>
                    <td><?php echo IH_UI::fly_to($p, $port->sector_id, (int) $port->distance * $move_cost + (int) IH_Settings::get('dock_turn_cost'), null, true); ?>
                        <a class="ih-small ih-dim" href="<?php echo esc_url(IH_UI::url('computer', ['target' => $port->sector_id])); ?>">plot</a></td>
                    <td><?php echo esc_html($port->port_name); ?></td>
                    <td><?php echo IH_UI::pattern($port); ?></td>
                    <?php foreach (IH_Game::commodities() as $key) : ?>
                        <td><?php echo IH_Ports::is_trading_port($port) ? IH_Game::fmt(IH_Ports::price($port, $key)) : '-'; ?></td>
                    <?php endforeach; ?>
                    <td><?php $spec = IH_Ports::specialty($port);
                        if ($spec) {
                            printf('<span class="ih-special">%s</span> %s @ %s', esc_html(IH_Game::label($spec)),
                                IH_Ports::mode($port, $spec) === 'selling' ? 'sells' : 'buys', IH_Game::fmt(IH_Ports::price($port, $spec)));
                        } else { echo '<span class="ih-dim">-</span>'; } ?></td>
                    <td><?php echo (int) $port->distance; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <p class="ih-small ih-dim">Prices shown are what the port currently charges or pays per unit.
        A sector number you can reach flies you there and docks; <em>plot</em> shows the course first.
        A <span class="ih-spec-chip ih-sell">&#9670;I</span>, <span class="ih-spec-chip ih-sell">&#9670;M</span> or
        <span class="ih-spec-chip ih-sell">&#9670;L</span> on the class code marks a port dealing in Rare Isotopes,
        Medicine or Luxuries.</p>
    <?php endif; ?>
</div>

<div class="ih-panel">
    <h3>Deployed fighters</h3>
    <?php $deployed = IH_Combat::deployed_by($p->id); ?>
    <?php if (!$deployed) : ?>
        <p class="ih-dim">You have no fighters deployed.</p>
    <?php else : ?>
        <table class="ih-table">
            <thead><tr><th>Sector</th><th>Fighters</th><th>Mode</th></tr></thead>
            <tbody>
            <?php foreach ($deployed as $f) : ?>
                <tr>
                    <td><a href="<?php echo esc_url(IH_UI::url('computer', ['target' => $f->sector_id])); ?>"><?php echo (int) $f->sector_id; ?></a></td>
                    <td><?php echo IH_Game::fmt($f->fighter_count); ?></td>
                    <td><?php echo esc_html($f->fleet_mode); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
    <p class="ih-small">Charted sectors: <?php echo IH_Game::fmt(count($explored)); ?> (visited <?php echo IH_Game::fmt(count($visited)); ?>) of <?php echo IH_Game::fmt((int) $wpdb->get_var('SELECT COUNT(*) FROM ' . IH_DB::t('sectors'))); ?>.</p>
</div>
