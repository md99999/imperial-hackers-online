<?php
/** @var object $p */
if (!defined('ABSPATH')) exit;
global $wpdb;
$show_all = current_user_can('manage_options') && !empty($_GET['all']); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only view parameter from a link or GET form; it changes nothing, and it is validated here.
$graph = IH_Pathfinder::graph();
// "Explored" here means charted: the hacker knows the subnet's contents, from a visit or a scan.
$explored = array_flip(IH_Player::charted_ids($p->id));
$visited = array_flip(IH_Player::visited_ids($p->id));
if ($show_all) {
    $explored = array_flip(array_map('intval', IH_DB::col($wpdb->prepare('SELECT id FROM %i', IH_DB::t('sectors')))));
    $visited = $explored;
}

// Known subnets = charted ones plus anything a route from them leads to.
$known = $explored;
foreach (array_keys($explored) as $sid) {
    foreach ($graph[$sid] ?? [] as $to) $known[$to] = true;
}
$ids = array_map('intval', array_keys($known));
$sectors = [];
foreach (array_chunk($ids, 1000) as $chunk) {
    $rows = IH_DB::results($wpdb->prepare(
        'SELECT id, x, y, is_core FROM %i WHERE id IN (' . implode(',', array_fill(0, count($chunk), '%d')) . ')',
        array_merge([IH_DB::t('sectors')], $chunk)
    ));
    foreach ($rows as $r) $sectors[(int) $r->id] = $r;
}
$ports = [];
foreach (IH_DB::results($wpdb->prepare('SELECT sector_id, port_class FROM %i', IH_DB::t('ports'))) as $r) $ports[(int) $r->sector_id] = (int) $r->port_class;
$planets = [];
foreach (IH_DB::results($wpdb->prepare('SELECT sector_id, owner_player_id, team_id FROM %i', IH_DB::t('planets'))) as $r) {
    $mine = (int) $r->owner_player_id === (int) $p->id || ((int) $p->team_id && (int) $r->owner_player_id && (int) $r->team_id === (int) $p->team_id);
    $already_mine = ($planets[(int) $r->sector_id] ?? '') === 'mine';
    $planets[(int) $r->sector_id] = ($mine || $already_mine) ? 'mine' : 'other';
}

$edges = '';
$drawn = [];
foreach (array_keys($explored) as $a) {
    if (!isset($sectors[$a])) continue;
    foreach ($graph[$a] ?? [] as $b) {
        if (!isset($sectors[$b])) continue;
        $key = min($a, $b) . '-' . max($a, $b);
        if (isset($drawn[$key])) continue;
        $drawn[$key] = true;
        $two_way = in_array($a, $graph[$b] ?? [], true);
        // A route only counts as one-way once both ends are explored.
        $one_way = !$two_way && isset($explored[$b]);
        $edges .= sprintf('<line x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f" class="%s"%s/>',
            $sectors[$a]->x, $sectors[$a]->y, $sectors[$b]->x, $sectors[$b]->y,
            $one_way ? 'ih-e-oneway' : 'ih-e', $one_way ? ' marker-end="url(#ih-arrow)"' : '');
    }
}

$nodes = '';
foreach ($sectors as $id => $s) {
    $is_explored = isset($explored[$id]);
    $classes = ['ih-n'];
    $title = 'Subnet ' . IH_Game::subnet($id);
    if (!$is_explored) {
        $classes[] = 'ih-n-unexplored';
        $title .= ' (uncharted)';
    } else {
        if ($s->is_core) $classes[] = 'ih-n-fed';
        if (!isset($visited[$id])) {
            $classes[] = 'ih-n-charted';
            $title .= ' (charted, not visited)';
        }
        if (isset($ports[$id])) {
            $classes[] = in_array($ports[$id], [IH_Ports::ARMORY, IH_Ports::SHIPYARD], true) ? 'ih-n-special' : 'ih-n-port';
            $title .= ' - system ' . IH_Ports::class_code($ports[$id]);
        }
        if (isset($planets[$id])) $title .= $planets[$id] === 'mine' ? ' - your building' : ' - building';
    }
    if ($id === (int) $p->sector_id) {
        $classes[] = 'ih-n-current';
        $title .= ' - YOU ARE HERE';
    }
    $ring = ($is_explored && isset($planets[$id]))
        ? sprintf('<circle cx="%.1f" cy="%.1f" r="7" class="ih-ring ih-ring-%s"/>', $s->x, $s->y, $planets[$id]) : '';
    $nodes .= sprintf(
        '<a href="%s">%s<circle cx="%.1f" cy="%.1f" r="%d" class="%s"><title>%s</title></circle><text x="%.1f" y="%.1f" class="ih-lbl">%s</text></a>',
        esc_url(IH_UI::url('computer', ['target' => $id])), $ring, $s->x, $s->y, $id === (int) $p->sector_id ? 6 : 4,
        esc_attr(implode(' ', $classes)), esc_html($title), $s->x + 6, $s->y - 6, esc_html(IH_Game::subnet($id))
    );
}
$here = $sectors[(int) $p->sector_id] ?? (object) ['x' => 500, 'y' => 500];
?>
<div class="ih-panel">
    <h2>Network Map</h2>
    <p class="ih-small ih-dim">
        <?php echo $show_all ? 'Administrator view: the whole network.' : sprintf('%s subnets charted, %s visited.', esc_html(IH_Game::fmt(count($explored))), esc_html(IH_Game::fmt(count($visited)))); ?>
        Drag to pan, scroll or use the buttons to zoom. Click a subnet to route there.
    </p>
    <div class="ih-map-controls">
        <button type="button" class="ih-btn ih-btn-small" data-map="in" aria-label="Zoom in">+</button>
        <button type="button" class="ih-btn ih-btn-small" data-map="out" aria-label="Zoom out">&minus;</button>
        <button type="button" class="ih-btn ih-btn-small" data-map="home">Center on me</button>
        <button type="button" class="ih-btn ih-btn-small" data-map="all">Whole network</button>
        <?php if (current_user_can('manage_options')) : ?>
            <a class="ih-btn ih-btn-small ih-btn-alt" href="<?php echo esc_url(IH_UI::url('map', $show_all ? [] : ['all' => 1])); ?>"><?php echo $show_all ? 'My explored map' : 'Admin: reveal all'; ?></a>
        <?php endif; ?>
    </div>
    <div class="ih-map-wrap">
        <svg class="ih-map" viewBox="<?php echo esc_attr(sprintf('%.1f %.1f 250 250', $here->x - 125, $here->y - 125)); ?>"
             data-cx="<?php echo esc_attr($here->x); ?>" data-cy="<?php echo esc_attr($here->y); ?>"
             role="img" aria-label="Map of charted subnets" xmlns="http://www.w3.org/2000/svg">
            <defs>
                <marker id="ih-arrow" viewBox="0 0 10 10" refX="16" refY="5" markerWidth="5" markerHeight="5" orient="auto-start-reverse">
                    <path d="M0,0 L10,5 L0,10 z" class="ih-arrow"/>
                </marker>
            </defs>
            <g class="ih-edges"><?php echo esc_html($edges); ?></g>
            <g class="ih-nodes"><?php echo esc_html($nodes); ?></g>
        </svg>
    </div>
    <ul class="ih-legend">
        <li><span class="ih-key ih-n-current"></span> You</li>
        <li><span class="ih-key ih-n-fed"></span> Imperial Core</li>
        <li><span class="ih-key ih-n-port"></span> System</li>
        <li><span class="ih-key ih-n-special"></span> Imperial Store / Network Building</li>
        <li><span class="ih-key ih-ring-mine"></span> Your building</li>
        <li><span class="ih-key ih-ring-other"></span> Other building</li>
        <li><span class="ih-key ih-n-charted"></span> Charted, not visited</li>
        <li><span class="ih-key ih-n-unexplored"></span> Uncharted</li>
        <li><span class="ih-key-line"></span> One-way route</li>
    </ul>
</div>
