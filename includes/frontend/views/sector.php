<?php
/** @var object $p */
if (!defined('ABSPATH')) exit;
global $wpdb;
$sid = (int) $p->sector_id;
$sector = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . IH_DB::t('sectors') . ' WHERE id = %d', $sid));
$warps = IH_Player::warps_from($sid);
$visited = array_flip(IH_Player::visited_ids($p->id));

// Sensor sweep: live readings for every sector one warp away.
$scan = [];
foreach ($warps as $to) {
    $hostile = 0;
    foreach (IH_Combat::fleets_in_sector($to) as $f) {
        if (!IH_Combat::fleet_is_friendly($p, $f)) $hostile += (int) $f->fighter_count;
    }
    $scan[$to] = [
        'sector' => $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . IH_DB::t('sectors') . ' WHERE id = %d', $to)),
        'port' => IH_Ports::in_sector($to),
        'planets' => count(IH_Planets::in_sector($to)),
        'hostile' => $hostile,
    ];
}
$port = IH_Ports::in_sector($sid);
$planets = IH_Planets::in_sector($sid);
$ships = IH_Player::in_sector($sid, $p->id);
$fleets = IH_Combat::fleets_in_sector($sid);
$fed = (bool) $sector->is_core;
$move_cost = (int) IH_Settings::get('move_turn_cost');
$dock_cost = (int) IH_Settings::get('dock_turn_cost');
$can_move = (int) $p->turns_remaining >= $move_cost;
$hostile_fleets = array_filter($fleets, function ($f) use ($p) { return !IH_Combat::fleet_is_friendly($p, $f); });
?>
<div class="ih-panel ih-sector-head">
    <h2>Sector <?php echo $sid; ?> <span class="ih-dim">in <?php echo esc_html($sector->nebula); ?></span></h2>
    <?php if ($sector->beacon) : ?><p class="ih-beacon">Beacon: <?php echo esc_html($sector->beacon); ?></p><?php endif; ?>
    <?php if ((int) $p->landed_planet_id) : ?>
        <p>You are landed on a planet. <a href="<?php echo esc_url(IH_UI::url('planet')); ?>">Go to planet</a></p>
    <?php elseif ((int) $p->docked_port_id) : ?>
        <p>You are docked at the port. <a href="<?php echo esc_url(IH_UI::url('port')); ?>">Go to port</a></p>
    <?php endif; ?>
</div>

<div class="ih-panel">
    <h3>Warp lanes</h3>
    <div class="ih-warps">
        <?php foreach ($warps as $to) {
            $label = 'Sector ' . $to . (isset($visited[$to]) ? '' : ' *');
            echo IH_UI::button('move', $label, ['to' => $to], isset($visited[$to]) ? '' : 'ih-btn-alt');
        } ?>
    </div>
    <p class="ih-dim ih-small">* not yet visited: first visits may turn up salvage, caches or survey data. Each warp costs <?php echo (int) IH_Settings::get('move_turn_cost'); ?> turn.
        <?php if (!$can_move) : ?><span class="ih-bad">You are out of turns.</span><?php endif; ?></p>
</div>

<div class="ih-panel">
    <h3>Sensor sweep</h3>
    <div class="ih-table-wrap">
    <table class="ih-table">
        <thead><tr><th>Jump to</th><th>Nebula</th><th>Port</th><th>Planets</th><th>Hostile fighters</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($scan as $to => $s) : ?>
            <tr>
                <td><?php echo IH_UI::button('move', (string) (int) $to, ['to' => $to], 'ih-btn-small' . (isset($visited[$to]) ? ' ih-btn-alt' : ''),
                        $s['hostile'] ? sprintf('Sector %d holds %s hostile fighters. Jump anyway?', $to, IH_Game::fmt($s['hostile'])) : ''); ?></td>
                <td><?php echo $s['sector'] ? esc_html($s['sector']->nebula) : ''; ?></td>
                <td><?php echo $s['port']
                        ? IH_UI::fly_to($p, $to, $move_cost + $dock_cost, IH_Ports::class_code((int) $s['port']->port_class), true)
                            . IH_UI::specialist_chip($s['port'])
                        : '<span class="ih-dim">none</span>'; ?></td>
                <td><?php echo $s['planets'] ?: '<span class="ih-dim">0</span>'; ?></td>
                <td><?php echo $s['hostile'] ? '<span class="ih-bad">' . IH_Game::fmt($s['hostile']) . '</span>' : '<span class="ih-dim">none</span>'; ?></td>
                <td><?php echo isset($visited[$to]) ? 'Visited' : '<span class="ih-special">Unvisited</span>'; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <p class="ih-small ih-dim">Tap a sector number to warp straight there (<?php echo $move_cost; ?> turn), or a port's
        class code to warp and dock in one go (<?php echo $move_cost + $dock_cost; ?> turns).
        Unvisited sectors are highlighted; a jump into hostile fighters asks first.
        A port's three letters are what it does with the staples &mdash; ferrium ore, biostock, machinery, in that order,
        <span class="ih-buy">B</span> where it buys and <span class="ih-sell">S</span> where it sells.
        <span class="ih-spec-chip ih-sell">&#9670;I</span> <span class="ih-spec-chip ih-sell">&#9670;M</span>
        <span class="ih-spec-chip ih-sell">&#9670;L</span> mark a port that also deals in Rare Isotopes,
        Medicine or Luxuries, in the same colours.</p>
    <?php if ((int) $p->survey_drones > 0) : ?>
        <?php echo IH_UI::button('launch_drone', sprintf('Launch survey drone (%d left): chart everything within %d warps', (int) $p->survey_drones, IH_Discovery::DRONE_RADIUS), [], 'ih-btn-alt'); ?>
    <?php else : ?>
        <p class="ih-dim ih-small">Survey drones and nebula charts, sold at the Aurelian Armory and the Imperial Drydock, chart sectors beyond sensor range.</p>
    <?php endif; ?>
</div>

<div class="ih-grid">
    <div class="ih-panel">
        <h3>Port</h3>
        <?php if ($port) : ?>
            <p><?php echo esc_html($port->port_name); ?> <?php echo IH_UI::pattern($port); ?></p>
            <?php if ((int) $p->docked_port_id === (int) $port->id) : ?>
                <a class="ih-btn" href="<?php echo esc_url(IH_UI::url('port')); ?>">Trade</a>
            <?php else : ?>
                <?php echo IH_UI::button('dock', 'Dock (' . (int) IH_Settings::get('dock_turn_cost') . ' turn)'); ?>
            <?php endif; ?>
        <?php else : ?>
            <p class="ih-dim">No port in this sector.</p>
        <?php endif; ?>
    </div>

    <div class="ih-panel">
        <h3>Planets</h3>
        <?php if (!$planets) : ?><p class="ih-dim">No planets.</p><?php endif; ?>
        <?php foreach ($planets as $pl) :
            $hostile = IH_Planets::is_hostile($p, $pl); ?>
            <div class="ih-row">
                <div>
                    <strong><?php echo esc_html($pl->planet_name); ?></strong>
                    <span class="ih-dim">(<?php echo esc_html(IH_Planets::class_name($pl->planet_class)); ?>)</span><br>
                    <span class="ih-small">Owner: <?php echo esc_html(IH_Planets::owner_label($pl)); ?>
                        <?php if ($hostile) : ?> &middot; <span class="ih-bad"><?php echo IH_Game::fmt($pl->fighters); ?> fighters</span><?php endif; ?>
                        <?php if ((int) $pl->bastion_level) : ?> &middot; Bastion L<?php echo (int) $pl->bastion_level; ?><?php endif; ?>
                    </span>
                </div>
                <div>
                    <?php echo IH_UI::button('land', 'Land', ['planet_id' => $pl->id]); ?>
                    <?php if ($hostile && (int) $pl->fighters > 0 && !$fed) : ?>
                        <?php echo IH_UI::form_open('attack_planet', 'ih-inline'); ?>
                            <input type="hidden" name="planet_id" value="<?php echo (int) $pl->id; ?>">
                            <input type="number" name="fighters" min="1" max="<?php echo (int) $p->fighters; ?>" value="<?php echo (int) $p->fighters; ?>" class="ih-num" aria-label="Fighters to commit">
                            <button type="submit" class="ih-btn ih-btn-danger" data-confirm="Attack this planet?">Attack</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<div class="ih-panel">
    <h3>Ships in sector</h3>
    <?php if (!$ships) : ?><p class="ih-dim">No other ships detected.</p><?php endif; ?>
    <?php foreach ($ships as $s) :
        $mate = (int) $p->team_id && (int) $s->team_id === (int) $p->team_id;
        $team = (int) $s->team_id ? IH_Teams::get($s->team_id) : null; ?>
        <div class="ih-row">
            <div>
                <strong><?php echo esc_html(IH_Game::rank_title($s->experience) . ' ' . $s->alias_name); ?></strong>
                <span class="ih-dim">aboard the <?php echo esc_html($s->ship_name); ?> (<?php echo esc_html(IH_Ships::get($s->ship_type)['name']); ?>)</span><br>
                <span class="ih-small"><?php echo IH_Game::fmt($s->fighters); ?> fighters
                    <?php if ($team) : ?> &middot; Team <?php echo esc_html($team->team_name); ?><?php endif; ?>
                    <?php if ($mate) : ?> <span class="ih-good">(teammate)</span><?php endif; ?></span>
            </div>
            <div>
                <a class="ih-btn ih-btn-alt" href="<?php echo esc_url(IH_UI::url('messages', ['to' => $s->id])); ?>">Hail</a>
                <?php if (!$mate && !$fed) : ?>
                    <?php echo IH_UI::form_open('attack_player', 'ih-inline'); ?>
                        <input type="hidden" name="target_id" value="<?php echo (int) $s->id; ?>">
                        <input type="number" name="fighters" min="1" max="<?php echo (int) $p->fighters; ?>" value="<?php echo (int) $p->fighters; ?>" class="ih-num" aria-label="Fighters to commit">
                        <button type="submit" class="ih-btn ih-btn-danger" data-confirm="Attack <?php echo esc_attr($s->alias_name); ?>?">Attack</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="ih-panel">
    <h3>Deployed fighters</h3>
    <?php if (!$fleets) : ?><p class="ih-dim">No fighters in this sector.</p><?php endif; ?>
    <?php foreach ($fleets as $f) :
        $friendly = IH_Combat::fleet_is_friendly($p, $f);
        $faction = (int) $f->owner_player_id ? null : IH_Factions::get($f->faction); ?>
        <div class="ih-row">
            <div>
                <strong class="<?php echo $friendly ? 'ih-good' : 'ih-bad'; ?>"><?php echo IH_Game::fmt($f->fighter_count); ?> fighters</strong>
                belonging to <?php echo esc_html(IH_Combat::fleet_owner_label($f)); ?>
                <span class="ih-dim">(<?php echo esc_html($f->fleet_mode); ?>)</span>
                <?php if ($faction) : ?><br><span class="ih-small ih-dim"><?php echo esc_html($faction['desc']); ?></span><?php endif; ?>
            </div>
            <div>
                <?php if ($friendly) : ?>
                    <?php echo IH_UI::form_open('recall', 'ih-inline'); ?>
                        <input type="hidden" name="fleet_id" value="<?php echo (int) $f->id; ?>">
                        <input type="number" name="qty" min="1" max="<?php echo (int) $f->fighter_count; ?>" value="<?php echo (int) $f->fighter_count; ?>" class="ih-num" aria-label="Fighters to recall">
                        <button type="submit" class="ih-btn ih-btn-alt">Recall</button>
                    </form>
                <?php elseif (!$fed) : ?>
                    <?php echo IH_UI::form_open('attack_fleet', 'ih-inline'); ?>
                        <input type="hidden" name="fleet_id" value="<?php echo (int) $f->id; ?>">
                        <input type="number" name="fighters" min="1" max="<?php echo (int) $p->fighters; ?>" value="<?php echo (int) $p->fighters; ?>" class="ih-num" aria-label="Fighters to commit">
                        <button type="submit" class="ih-btn ih-btn-danger" data-confirm="Attack these fighters?">Attack</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>

    <?php if (!$fed && (int) $p->fighters > 0 && !$hostile_fleets) : ?>
        <?php echo IH_UI::form_open('deploy', 'ih-inline ih-deploy'); ?>
            <label>Deploy <input type="number" name="qty" min="1" max="<?php echo (int) $p->fighters; ?>" value="<?php echo min(50, (int) $p->fighters); ?>" class="ih-num"> fighters as</label>
            <select name="mode" aria-label="Fighter mode">
                <option value="defensive">Defensive (guard only)</option>
                <option value="offensive">Offensive (attack intruders)</option>
            </select>
            <button type="submit" class="ih-btn">Deploy</button>
        </form>
    <?php elseif ($fed) : ?>
        <p class="ih-dim ih-small">Fighters cannot be deployed in the Imperial Core.</p>
    <?php endif; ?>
</div>
