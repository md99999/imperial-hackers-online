<?php
/** The Scanner page. @var object $p */
if (!defined('ABSPATH')) exit;
global $wpdb;
$here = (int) $p->sector_id;
$target = isset($_GET['target']) && is_scalar($_GET['target']) ? absint($_GET['target']) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only view parameter from a link or GET form; it changes nothing, and it is validated here.
$find = isset($_GET['find']) && is_string($_GET['find']) ? sanitize_key(wp_unslash($_GET['find'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only view parameter from a link or GET form; it changes nothing, and it is validated here.
$want = isset($_GET['want']) && $_GET['want'] === 'sell' ? 'sell' : 'buy'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only view parameter from a link or GET form; it changes nothing, and it is validated here.
// Systems are known in every charted subnet (visited, scanned, or charted).
$explored = array_flip(IH_Player::charted_ids($p->id));
$visited = array_flip(IH_Player::visited_ids($p->id));
$dist = IH_Pathfinder::distances(null, $here);
$move_cost = (int) IH_Settings::get('move_turn_cost');

// Systems in charted subnets, nearest first.
$known_ports = [];
foreach (IH_DB::results($wpdb->prepare('SELECT * FROM %i', IH_DB::t('ports'))) as $port) {
    if (isset($explored[(int) $port->sector_id]) && isset($dist[(int) $port->sector_id])) {
        $port->distance = $dist[(int) $port->sector_id];
        $known_ports[] = $port;
    }
}
usort($known_ports, function ($a, $b) { return $a->distance <=> $b->distance; });
?>
<?php
// The subnet you are in comes first: its routes, scan, system, buildings, computers and defences.
include IH_PATH . 'includes/frontend/views/sector.php';
?>
<div class="ih-panel">
    <h2>Route planner</h2>
    <?php echo wp_kses(IH_UI::get_form_open('computer'), IH_UI::allowed_html()); ?>
        <label>Route to subnet <input type="number" name="target" min="1" value="<?php echo esc_attr($target ?: ''); ?>" class="ih-num" required></label>
        <button type="submit" class="ih-btn">Route</button>
    </form>

    <?php if ($target) :
        $path = IH_Pathfinder::shortestPath(null, $here, $target); ?>
        <?php if (!$path) : ?>
            <p class="ih-bad">No route to subnet <?php echo esc_html(IH_Game::subnet($target)); ?> could be found.</p>
        <?php elseif (count($path) === 1) : ?>
            <p>You are already in subnet <?php echo esc_html(IH_Game::subnet($target)); ?>.</p>
        <?php else :
            $hops = count($path) - 1; ?>
            <p>Route: <?php echo esc_html($hops); ?> hop<?php echo $hops > 1 ? 's' : ''; ?>, <?php echo esc_html($hops * $move_cost); ?> turn(s).
                You have <?php echo (int) $p->turns_remaining; ?>.
                Risk: <?php echo wp_kses(IH_UI::risk_badge(IH_Pathfinder::route_risk($p, $path)), IH_UI::allowed_html()); ?></p>
            <?php $pots_needed = IH_Combat::honeypots_for_route($p, $path);
            if ($pots_needed > 0) :
                $pots_have = IH_Player::honeypots($p);
                $pots_max = (int) IH_Player::ship($p)['max_shields']; ?>
                <p class="ih-small">Defence: <?php echo wp_kses(IH_UI::rating_badge(IH_Combat::defence_rating($pots_have), sprintf('%s honeypots on board', IH_Game::fmt($pots_have))), IH_UI::allowed_html()); ?>,
                    this route calls for <?php echo wp_kses(IH_UI::rating_badge(IH_Combat::defence_rating($pots_needed), sprintf('%s honeypots', IH_Game::fmt($pots_needed))), IH_UI::allowed_html()); ?>.
                    Honeypots recommended: <strong><?php echo esc_html(IH_Game::fmt($pots_needed)); ?></strong>.
                    <span class="<?php echo $pots_have >= $pots_needed ? 'ih-good' : 'ih-bad'; ?>">Your computer carries <?php echo esc_html(IH_Game::fmt($pots_have)); ?>.</span>
                    <?php if ($pots_needed > $pots_max) : ?><span class="ih-bad">That is more than a <?php echo esc_html(IH_Player::ship($p)['name']); ?> can carry (<?php echo esc_html(IH_Game::fmt($pots_max)); ?>).</span><?php endif; ?>
                </p>
            <?php endif; ?>
            <ol class="ih-path">
                <?php foreach ($path as $sid) :
                    $port = isset($explored[$sid]) ? IH_Ports::in_sector($sid) : null; ?>
                    <li class="<?php echo $sid === $here ? 'ih-current' : ''; ?>">
                        <?php echo $port ? wp_kses(IH_UI::fly_to($p, $sid, null, null, true), IH_UI::allowed_html()) : esc_html(IH_Game::subnet($sid)); ?><?php echo isset($visited[$sid]) ? '' : '<span class="ih-dim">*</span>'; ?>
                        <?php echo $port ? wp_kses(IH_UI::pattern($port), IH_UI::allowed_html()) : ''; ?>
                    </li>
                <?php endforeach; ?>
            </ol>
            <?php echo wp_kses(IH_UI::button('autopilot', 'Auto-Route', ['target' => $target]), IH_UI::allowed_html()); ?>
            <?php if (IH_Ports::in_sector($target)) : ?>
                <?php echo wp_kses(IH_UI::button('fly', IH_UI::connect_label(IH_Ports::in_sector($target), true), ['target' => $target, 'dock' => 1], 'ih-btn-alt'), IH_UI::allowed_html()); ?>
            <?php endif; ?>
            <p class="ih-small ih-dim">Auto-Route stops early if you run out of turns or meet trouble.
                <strong>Route &amp; Connect</strong> does the same and connects to the system when you arrive,
                for <?php echo (int) IH_Settings::get('dock_turn_cost'); ?> turn more. * = not yet visited.</p>
        <?php endif; ?>
    <?php endif; ?>
</div>

<div class="ih-panel">
    <h3>System finder</h3>
    <?php echo wp_kses(IH_UI::get_form_open('computer'), IH_UI::allowed_html()); ?>
        <label>Where can I
            <select name="want">
                <option value="buy" <?php selected($want, 'buy'); ?>>find (hack)</option>
                <option value="sell" <?php selected($want, 'sell'); ?>>sell</option>
            </select>
        </label>
        <select name="find" aria-label="Data class">
            <?php foreach (IH_Game::COMMODITIES as $key => $c) : ?>
                <option value="<?php echo esc_attr($key); ?>" <?php selected($find, $key); ?>><?php echo esc_html($c['short'] . ': ' . $c['label']); ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="ih-btn">Scan</button>
    </form>
    <?php if (isset(IH_Game::COMMODITIES[$find])) :
        $matches = IH_Ports::search($p, $find, $want, 10); ?>
        <?php if (!$matches) : ?>
            <p class="ih-dim">No charted system matches. Explore further, or buy a network chart.</p>
        <?php else : ?>
            <div class="ih-table-wrap">
            <table class="ih-table">
                <thead><tr><th>Subnet</th><th>System</th><th>Type</th><th>Class</th><th>Datacrons</th><th>Price</th><th>Hops</th><th>Turns</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($matches as $m) : $port = $m['port']; ?>
                    <tr<?php echo $m['reachable'] ? '' : ' class="ih-dim"'; ?>>
                        <td><?php echo wp_kses(IH_UI::fly_to($p, $port->sector_id, $m['turns'], null, true), IH_UI::allowed_html()); ?></td>
                        <td><?php echo esc_html($port->port_name); ?></td>
                        <td><?php echo wp_kses(IH_UI::kind_cell($port), IH_UI::allowed_html()); ?></td>
                        <td><?php echo wp_kses(IH_UI::pattern($port), IH_UI::allowed_html()); ?></td>
                        <td><?php echo esc_html(IH_Game::fmt($m['units'])); ?></td>
                        <td><?php echo esc_html(IH_Game::fmt($m['price'])); ?></td>
                        <td><?php echo (int) $m['hops']; ?></td>
                        <td><?php echo (int) $m['turns']; ?></td>
                        <td>
                            <a href="<?php echo esc_url(IH_UI::url('computer', ['target' => $port->sector_id])); ?>">Route</a>
                            <?php if ($m['reachable']) {
                                echo ' ' . wp_kses(IH_UI::button('fly', IH_UI::connect_label($port, true), ['target' => (int) $port->sector_id, 'dock' => 1], 'ih-btn-small'), IH_UI::allowed_html());
                            } ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <p class="ih-small ih-dim"><strong>Route</strong> shows the route first; <strong>Route &amp; Connect</strong>
                follows it and connects on arrival. Turns counts the hops plus connecting.</p>
        <?php endif; ?>
    <?php endif; ?>
</div>

<div class="ih-panel">
    <h3>Known systems <span class="ih-dim ih-small">(<?php echo count($known_ports); ?> in charted net)</span></h3>
    <?php if (!$known_ports) : ?>
        <p class="ih-dim">You haven't found any systems yet.</p>
    <?php else : ?>
        <div class="ih-table-wrap">
        <table class="ih-table">
            <thead><tr><th>Subnet</th><th>System</th><th>Type</th><th>Class</th><th>Class 1</th><th>Class 2</th><th>Class 3</th><th>Crypto Vaults</th><th>Hops</th></tr></thead>
            <tbody>
            <?php foreach (array_slice($known_ports, 0, 60) as $port) : ?>
                <tr>
                    <td><?php echo wp_kses(IH_UI::fly_to($p, $port->sector_id, (int) $port->distance * $move_cost + (int) IH_Settings::get('dock_turn_cost'), null, true), IH_UI::allowed_html()); ?>
                        <a class="ih-small ih-dim" href="<?php echo esc_url(IH_UI::url('computer', ['target' => $port->sector_id])); ?>">route</a></td>
                    <td><?php echo esc_html($port->port_name); ?></td>
                        <td><?php echo wp_kses(IH_UI::kind_cell($port), IH_UI::allowed_html()); ?></td>
                    <td><?php echo wp_kses(IH_UI::pattern($port), IH_UI::allowed_html()); ?></td>
                    <?php foreach (IH_Game::commodities() as $key) : ?>
                        <td><?php echo IH_Ports::is_trading_port($port) ? esc_html(IH_Game::fmt(IH_Ports::price($port, $key))) : '-'; ?></td>
                    <?php endforeach; ?>
                    <td><?php $spec = IH_Ports::specialty($port);
                        if ($spec) {
                            printf('<span class="ih-special">%s</span> @ %s', IH_Ports::mode($port, $spec) === 'selling' ? 'sells' : 'buys',
                                esc_html(IH_Game::fmt(IH_Ports::price($port, $spec))));
                        } else { echo '<span class="ih-dim">-</span>'; } ?></td>
                    <td><?php echo (int) $port->distance; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <p class="ih-small ih-dim">Prices shown are what the system currently charges or pays per unit.
        A subnet number you can reach routes you there and connects; <em>route</em> shows the route first.</p>
    <?php endif; ?>
</div>

<div class="ih-panel">
    <h3>Deployed honeypots</h3>
    <?php $deployed = IH_Combat::deployed_by($p->id); ?>
    <?php if (!$deployed) : ?>
        <p class="ih-dim">You have no honeypots deployed.</p>
    <?php else : ?>
        <table class="ih-table">
            <thead><tr><th>Subnet</th><th>Honeypots</th><th>Mode</th></tr></thead>
            <tbody>
            <?php foreach ($deployed as $f) : ?>
                <tr>
                    <td><a href="<?php echo esc_url(IH_UI::url('computer', ['target' => $f->sector_id])); ?>"><?php echo esc_html(IH_Game::subnet($f->sector_id)); ?></a></td>
                    <td><?php echo esc_html(IH_Game::fmt($f->fighter_count)); ?></td>
                    <td><?php echo esc_html($f->fleet_mode); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
    <p class="ih-small">Charted subnets: <?php echo esc_html(IH_Game::fmt(count($explored))); ?> (visited <?php echo esc_html(IH_Game::fmt(count($visited))); ?>) of <?php echo esc_html(IH_Game::fmt((int) IH_DB::value($wpdb->prepare('SELECT COUNT(*) FROM %i', IH_DB::t('sectors'))))); ?>.</p>
</div>

<?php include IH_PATH . 'includes/frontend/views/_shops.php'; ?>
