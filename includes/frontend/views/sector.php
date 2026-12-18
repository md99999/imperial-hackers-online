<?php
/** The subnet you are in: the top of the Scanner page. @var object $p */
if (!defined('ABSPATH')) exit;
global $wpdb;
$sid = (int) $p->sector_id;
$sector = IH_DB::row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', IH_DB::t('sectors'), $sid));
$warps = IH_Player::warps_from($sid);
$visited = array_flip(IH_Player::visited_ids($p->id));

// Scan: live readings for every subnet one route away.
$scan = [];
foreach ($warps as $to) {
    $hostile = 0;
    foreach (IH_Combat::fleets_in_sector($to) as $f) {
        if (!IH_Combat::fleet_is_friendly($p, $f)) $hostile += (int) $f->fighter_count;
    }
    $scan[$to] = [
        'sector' => IH_DB::row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', IH_DB::t('sectors'), $to)),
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
list($usable) = IH_Player::defense($p);
?>
<div class="ih-panel ih-sector-head">
    <h2>Subnet <?php echo esc_html(IH_Game::subnet($sid)); ?> <span class="ih-dim">in <?php echo esc_html($sector->nebula); ?></span></h2>
    <?php if ($sector->beacon) : ?><p class="ih-beacon">Banner: <?php echo esc_html($sector->beacon); ?></p><?php endif; ?>
    <?php if ((int) $p->landed_planet_id) : ?>
        <p>You are inside a building. <a href="<?php echo esc_url(IH_UI::url('planet')); ?>">Go to building</a></p>
    <?php elseif ((int) $p->docked_port_id) : ?>
        <p>You are connected to the system. <a href="<?php echo esc_url(IH_UI::url('port')); ?>">Go to system</a></p>
    <?php endif; ?>
</div>

<?php if (IH_Seized::is_vault_sector($sid)) :
    $ih_pot = IH_Seized::pot();
    $ih_vault_turns = max(1, (int) IH_Settings::get('vault_turn_cost')); ?>
<div class="ih-panel ih-vault-panel">
    <h3>Colonial Counter Hack Team vault</h3>
    <p>Every fine the Counter Hack Team collects ends up here. The vault holds <strong><?php echo esc_html(IH_Game::fmt($ih_pot)); ?></strong> credits of Seized Funds.
        Crack it and you take <?php echo (int) IH_Settings::get('vault_payout_percent'); ?>% of them. Get caught (<?php echo (int) min(95, IH_Settings::get('vault_detect_chance')); ?>% of the time)
        and you pay a <?php echo (int) IH_Settings::get('vault_fine_percent'); ?>% fine on the credits you carry, which goes straight into the vault.</p>
    <?php if ((int) $p->landed_planet_id || (int) $p->docked_port_id) : ?>
        <p class="ih-dim ih-small">Leave the building or system to try the vault.</p>
    <?php elseif ($ih_pot <= 0) : ?>
        <p class="ih-dim ih-small">The vault is empty. Not worth the risk yet.</p>
    <?php else : ?>
        <?php echo wp_kses(IH_UI::button('crack_vault', sprintf('Crack the vault (%d turns)', $ih_vault_turns), [], 'ih-btn-danger'), IH_UI::allowed_html()); ?>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="ih-panel">
    <h3>Routes</h3>
    <div class="ih-warps">
        <?php foreach ($warps as $to) {
            $label = 'Subnet ' . IH_Game::subnet($to) . (isset($visited[$to]) ? '' : ' *');
            echo wp_kses(IH_UI::button('move', $label, ['to' => $to], isset($visited[$to]) ? '' : 'ih-btn-alt'), IH_UI::allowed_html());
        } ?>
    </div>
    <p class="ih-dim ih-small">* not yet visited: first visits may turn up data dumps, wallets or old network maps. Each hop costs <?php echo esc_html($move_cost); ?> turn.
        <?php if (!$fed) : ?>Out here the Federal Security Forces may raid you; carry honeypots.<?php endif; ?>
        <?php if (!$can_move) : ?><span class="ih-bad">You are out of turns.</span><?php endif; ?></p>
</div>

<div class="ih-panel">
    <h3>Network scan</h3>
    <div class="ih-table-wrap">
    <table class="ih-table">
        <thead><tr><th>Route to</th><th>Zone</th><th>System</th><th>Buildings</th><th>Hostile defences</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($scan as $to => $s) : ?>
            <tr>
                <td><?php echo wp_kses(IH_UI::button('move', IH_Game::subnet($to), ['to' => $to], 'ih-btn-small' . (isset($visited[$to]) ? ' ih-btn-alt' : ''),
                        $s['hostile'] ? sprintf('Subnet %s holds %s hostile defences (honeypots or security bots). Route there anyway?', IH_Game::subnet($to), IH_Game::fmt($s['hostile'])) : ''), IH_UI::allowed_html()); ?></td>
                <td><?php echo $s['sector'] ? esc_html($s['sector']->nebula) : ''; ?></td>
                <td><?php echo $s['port']
                        ? wp_kses(IH_UI::fly_to($p, $to, $move_cost + $dock_cost, IH_Ports::class_code((int) $s['port']->port_class), true), IH_UI::allowed_html())
                            . wp_kses(IH_UI::specialist_chip($s['port']), IH_UI::allowed_html()) . ' ' . wp_kses(IH_UI::kind_badge($s['port']), IH_UI::allowed_html())
                        : '<span class="ih-dim">none</span>'; ?></td>
                <td><?php echo esc_html($s['planets']) ?: '<span class="ih-dim">0</span>'; ?></td>
                <td><?php echo $s['hostile'] ? '<span class="ih-bad">' . esc_html(IH_Game::fmt($s['hostile'])) . '</span>' : '<span class="ih-dim">none</span>'; ?></td>
                <td><?php echo isset($visited[$to]) ? 'Visited' : '<span class="ih-special">Unvisited</span>'; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <p class="ih-small ih-dim">Tap a subnet number to route straight there (<?php echo esc_html($move_cost); ?> turn), or a system's
        class code to Route &amp; Connect in one go (<?php echo esc_html($move_cost + $dock_cost); ?> turns).
        Unvisited subnets are highlighted; routing into hostile defences asks first.
        A system's three letters are what it does with Data Classes 1, 2 and 3, in that order,
        <span class="ih-buy">B</span> where it buys and <span class="ih-sell">S</span> where it sells;
        <span class="ih-spec-chip ih-sell">+R</span> marks a system that also deals in Crypto Vaults.
        Network charts from the Imperial Store and the Imperial Network Building chart whole zones beyond scanner range.</p>
</div>

<div class="ih-grid">
    <div class="ih-panel">
        <h3>System</h3>
        <?php if ($port) : ?>
            <p><?php echo esc_html($port->port_name); ?> <?php echo wp_kses(IH_UI::pattern($port), IH_UI::allowed_html()); ?> <?php echo wp_kses(IH_UI::kind_badge($port), IH_UI::allowed_html()); ?></p>
            <?php if ((int) $p->docked_port_id === (int) $port->id) : ?>
                <a class="ih-btn" href="<?php echo esc_url(IH_UI::url('port')); ?>">Visit</a>
            <?php else : ?>
                <?php echo wp_kses(IH_UI::button('dock', IH_UI::connect_label($port) . ' (' . $dock_cost . ' turn)'), IH_UI::allowed_html()); ?>
            <?php endif; ?>
        <?php else : ?>
            <p class="ih-dim">No system in this subnet.</p>
        <?php endif; ?>
    </div>

    <div class="ih-panel">
        <h3>Buildings</h3>
        <?php if (!$planets) : ?><p class="ih-dim">No buildings.</p><?php endif; ?>
        <?php foreach ($planets as $pl) :
            $hostile = IH_Planets::is_hostile($p, $pl); ?>
            <div class="ih-row">
                <div>
                    <strong><?php echo esc_html($pl->planet_name); ?></strong>
                    <span class="ih-dim">(<?php echo esc_html(IH_Planets::class_name($pl->planet_class)); ?>)</span><br>
                    <span class="ih-small">Owner: <?php echo esc_html(IH_Planets::owner_label($pl)); ?>
                        <?php if ($hostile) : ?> &middot; <span class="ih-bad"><?php echo esc_html(IH_Game::fmt($pl->fighters)); ?> security bots</span><?php endif; ?>
                        <?php if ((int) $pl->bastion_level) : ?> &middot; Security Stack L<?php echo (int) $pl->bastion_level; ?><?php endif; ?>
                    </span>
                </div>
                <div>
                    <?php echo wp_kses(IH_UI::button('land', 'Enter', ['planet_id' => $pl->id]), IH_UI::allowed_html()); ?>
                    <?php if ($hostile && (int) $pl->fighters > 0 && !$fed) : ?>
                        <?php echo wp_kses(IH_UI::form_open('attack_planet', 'ih-inline'), IH_UI::allowed_html()); ?>
                            <input type="hidden" name="planet_id" value="<?php echo (int) $pl->id; ?>">
                            <input type="number" name="fighters" min="1" max="<?php echo (int) $usable; ?>" value="<?php echo (int) $usable; ?>" class="ih-num" aria-label="Security bots to commit">
                            <button type="submit" class="ih-btn ih-btn-danger" data-confirm="Attack this building?">Attack</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<div class="ih-panel" id="ih-targets">
    <h3>Computers in subnet</h3>
    <?php if (!$ships) : ?><p class="ih-dim">No other computers detected.</p><?php endif; ?>
    <?php foreach ($ships as $s) :
        $their_pots = IH_Player::honeypots($s);
        $mate = IH_Teams::mates($p, $s);
        $crew = IH_Teams::name($s->team_id); ?>
        <div class="ih-row">
            <div>
                <strong><?php echo esc_html($s->alias_name); ?></strong>
                <span class="ih-dim">(<?php echo esc_html(IH_Game::rank_title($s->experience)); ?>)</span>
                <span class="ih-dim">on <?php echo esc_html($s->ship_name); ?> (<?php echo esc_html(IH_Ships::get($s->ship_type)['name']); ?>)</span><br>
                <span class="ih-small">defended by <?php echo esc_html(IH_Game::fmt($their_pots)); ?> honeypots</span>
                <?php if ($crew !== '') : ?><span class="ih-small"> &middot; Crew <?php echo esc_html($crew); ?></span><?php endif; ?>
                <?php if ($mate) : ?><span class="ih-good ih-small"> (crewmate)</span><?php endif; ?>
                <?php if (!$fed && !$mate) : ?><br><span class="ih-small">Your attack: <?php echo wp_kses(IH_UI::rating_badge(IH_Combat::matchup_rating($p, $s),
                    sprintf('Your full attack strength %s against %s honeypots', IH_Game::fmt(IH_Combat::offence_strength($p)), IH_Game::fmt($their_pots)), 3), IH_UI::allowed_html()); ?></span><?php endif; ?>
            </div>
            <div>
                <a class="ih-btn ih-btn-alt" href="<?php echo esc_url(IH_UI::url('messages', ['to' => $s->id])); ?>">Message</a>
                <?php if (!$fed && !$mate) : ?>
                    <?php echo wp_kses(IH_UI::form_open('attack_player', 'ih-inline'), IH_UI::allowed_html()); ?>
                        <input type="hidden" name="target_id" value="<?php echo (int) $s->id; ?>">
                        <input type="number" name="fighters" min="1" max="<?php echo (int) $usable; ?>" value="<?php echo (int) $usable; ?>" class="ih-num" aria-label="Security bots to commit">
                        <button type="submit" class="ih-btn ih-btn-danger" data-confirm="Attack <?php echo esc_attr($s->alias_name); ?>?">Attack</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="ih-panel" id="ih-defences">
    <h3>Subnet defences</h3>
    <?php if (!$fleets) : ?><p class="ih-dim">Nobody holds this subnet.</p><?php endif; ?>
    <?php foreach ($fleets as $f) :
        $friendly = IH_Combat::fleet_is_friendly($p, $f);
        $field = IH_Combat::is_honeypot_field($f);
        $faction = $field ? null : IH_Factions::get($f->faction); ?>
        <div class="ih-row">
            <div>
                <strong class="<?php echo $friendly ? 'ih-good' : 'ih-bad'; ?>"><?php echo esc_html(IH_Game::fmt($f->fighter_count)); ?> <?php echo $field ? 'honeypots' : 'security bots'; ?></strong>
                belonging to <?php echo esc_html(IH_Combat::fleet_owner_label($f)); ?>
                <span class="ih-dim">(<?php echo esc_html($f->fleet_mode); ?>)</span>
                <?php if ($faction) : ?><br><span class="ih-small ih-dim">A Colonial Counter Hack Team division. <?php echo esc_html($faction['desc']); ?></span><?php endif; ?>
            </div>
            <div>
                <?php if ($friendly) : ?>
                    <?php echo wp_kses(IH_UI::form_open('recall', 'ih-inline'), IH_UI::allowed_html()); ?>
                        <input type="hidden" name="fleet_id" value="<?php echo (int) $f->id; ?>">
                        <input type="number" name="qty" min="1" max="<?php echo (int) $f->fighter_count; ?>" value="<?php echo (int) $f->fighter_count; ?>" class="ih-num" aria-label="Honeypots to take back">
                        <button type="submit" class="ih-btn ih-btn-alt">Take back</button>
                    </form>
                <?php elseif (!$fed) : ?>
                    <?php echo wp_kses(IH_UI::form_open('attack_fleet', 'ih-inline'), IH_UI::allowed_html()); ?>
                        <input type="hidden" name="fleet_id" value="<?php echo (int) $f->id; ?>">
                        <input type="number" name="fighters" min="1" max="<?php echo (int) $usable; ?>" value="<?php echo (int) $usable; ?>" class="ih-num" aria-label="Security bots to commit">
                        <button type="submit" class="ih-btn ih-btn-danger" data-confirm="Attack these defences?">Attack</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>

    <?php if (!$fed && (int) $p->shield_points > 0 && !$hostile_fleets) : ?>
        <?php echo wp_kses(IH_UI::form_open('deploy', 'ih-inline'), IH_UI::allowed_html()); ?>
            <label>Deploy <input type="number" name="qty" min="1" max="<?php echo (int) $p->shield_points; ?>" value="<?php echo (int) min(50, (int) $p->shield_points); ?>" class="ih-num"> honeypots</label>
            <select name="mode" aria-label="Mode">
                <option value="defensive">defensive (claim the subnet)</option>
                <option value="offensive">offensive (spring on rivals who route in)</option>
            </select>
            <button type="submit" class="ih-btn">Deploy</button>
        </form>
    <?php endif; ?>
    <p class="ih-dim ih-small">Hackers hold subnets with honeypots: security bots can only be assigned to buildings. Out here, your honeypots are also your computer's only defence, so keep enough on board.</p>
</div>
