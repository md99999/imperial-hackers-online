<?php
/** The Buildings page. @var object $p */
if (!defined('ABSPATH')) exit;
$planet = (int) $p->landed_planet_id ? IH_Planets::get($p->landed_planet_id) : null;
if ($planet && (int) $planet->sector_id !== (int) $p->sector_id) $planet = null;
?>

<?php if (!$planet) :
    $planets = IH_Planets::in_sector($p->sector_id);
    $mine = IH_Planets::owned_by($p->id); ?>
    <div class="ih-panel">
        <h2>Buildings in subnet <?php echo esc_html(IH_Game::subnet($p->sector_id)); ?></h2>
        <?php if (!$planets) : ?><p class="ih-dim">There are no buildings here.</p><?php endif; ?>
        <?php foreach ($planets as $pl) : ?>
            <div class="ih-row">
                <div><strong><?php echo esc_html($pl->planet_name); ?></strong>
                    <span class="ih-dim">(<?php echo esc_html(IH_Planets::class_name($pl->planet_class)); ?>) owned by <?php echo esc_html(IH_Planets::owner_label($pl)); ?></span></div>
                <div><?php echo wp_kses(IH_UI::button('land', 'Enter', ['planet_id' => $pl->id]), IH_UI::allowed_html()); ?></div>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if ((int) $p->worldseeds > 0) : ?>
    <div class="ih-panel">
        <h3>Shell Company</h3>
        <p>Your Room holds <?php echo (int) $p->worldseeds; ?> Shell Compan<?php echo (int) $p->worldseeds === 1 ? 'y' : 'ies'; ?>.
            <strong>Route to a strategic subnet first, then open the building there</strong>: a building can never be moved.
            A good spot is outside the Imperial Core, close to the DataHouses and Syndicates you use (so its data and your runs are near
            each other), away from hostile defences, and with room to spare (a subnet holds <?php echo (int) IH_Planets::MAX_PER_SECTOR; ?> buildings).
            Use the <a href="<?php echo esc_url(IH_UI::url('computer')); ?>">Scanner</a> to find one, then come back here.</p>
        <?php if (IH_Game::is_core($p->sector_id)) : ?>
            <p class="ih-dim">You are in the Imperial Core, where Shell Companies may not be set up.</p>
        <?php else : ?>
            <p>You are in subnet <?php echo esc_html(IH_Game::subnet($p->sector_id)); ?>. If this is the spot, name your building and set it up here.</p>
            <?php echo wp_kses(IH_UI::form_open('launch_worldseed', 'ih-inline'), IH_UI::allowed_html()); ?>
                <label>Building name <input type="text" name="name" maxlength="100" required></label>
                <button type="submit" class="ih-btn" data-confirm="Set up a Shell Company here?">Set up a Shell Company</button>
            </form>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="ih-panel">
        <h3>Your buildings</h3>
        <?php if (!$mine) : ?>
            <p class="ih-dim">You don't own any buildings yet. Claim an unowned building or buy a Shell Company at the Imperial Network Building.</p>
        <?php else :
            // One search of the route map answers "how far is each of my buildings?" for the whole table.
            $dist = IH_Pathfinder::distances(null, (int) $p->sector_id);
            $move_cost = (int) IH_Settings::get('move_turn_cost'); ?>
            <div class="ih-table-wrap">
            <table class="ih-table">
                <thead><tr><th>Building</th><th>Subnet</th><th>Hops</th><th>Turns</th><th>Risk</th><th>Scammers</th><th>Vending</th><th>Security</th><th>Honeypots</th><th>Defence</th><th>Earned yesterday</th><th>Vault</th><th>Security Stack</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($mine as $pl) :
                    $here = (int) $pl->sector_id === (int) $p->sector_id;
                    $hops = isset($dist[(int) $pl->sector_id]) ? (int) $dist[(int) $pl->sector_id] : null;
                    $turns = $hops === null ? null : $hops * $move_cost;
                    $reachable = $turns !== null && (int) $p->turns_remaining >= $turns;
                    $risk = ($here || $hops === null)
                        ? null
                        : IH_Pathfinder::route_risk($p, IH_Pathfinder::shortestPath(null, (int) $p->sector_id, (int) $pl->sector_id)); ?>
                    <tr<?php echo ($here || $reachable) ? '' : ' class="ih-dim"'; ?>>
                        <td><?php echo esc_html($pl->planet_name); ?>
                            <span class="ih-dim ih-small">(<?php echo esc_html(IH_Planets::class_name($pl->planet_class)); ?>)</span>
                            <?php if (IH_Planets::siege_active($pl)) : ?><br><span class="ih-bad ih-small">Under siege: claimable from <?php echo esc_html(date_i18n('M j, g:i a', IH_Planets::siege_ends($pl))); ?></span>
                            <?php elseif ((int) $pl->fighters === 0) : ?><br><span class="ih-bad ih-small">No security bots: a rival can start a siege</span><?php endif; ?></td>
                        <td><?php echo wp_kses(IH_UI::fly_to_planet($p, $pl, $turns), IH_UI::allowed_html()); ?></td>
                        <td><?php echo $here ? '<span class="ih-good">here</span>' : ($hops === null ? '<span class="ih-dim">no route</span>' : esc_html($hops)); ?></td>
                        <td><?php echo $here ? '0' : ($turns === null ? '-' : (int) $turns); ?></td>
                        <td><?php echo $risk ? wp_kses(IH_UI::risk_badge($risk), IH_UI::allowed_html()) : '<span class="ih-dim">-</span>'; ?></td>
                        <td><?php echo esc_html(IH_Game::fmt($pl->colonists)); ?></td>
                        <td><?php $ih_vn = IH_Planets::vending_needed($pl); $ih_vd = IH_Planets::vending_days_left($pl); $ih_vw = (int) IH_Settings::get('vending_warn_days');
                            echo '<span class="' . ((int) $pl->vending_short_days || (int) $pl->vending_machines < $ih_vn ? 'ih-bad' : 'ih-good') . '">'
                                . esc_html(IH_Game::fmt($pl->vending_machines)) . ' / ' . esc_html(IH_Game::fmt($ih_vn)) . '</span>';
                            if ($ih_vd !== null) echo '<br><span class="ih-small ' . ($ih_vw && $ih_vd < $ih_vw ? 'ih-bad' : 'ih-dim') . '">fund: ' . esc_html(IH_Game::fmt($ih_vd)) . ($ih_vd === 1 ? ' day' : ' days') . '</span>';
                            $ih_vc = IH_Planets::vending_cost($pl);
                            if ($ih_vc > 0 && (int) $p->credits > 0) : ?>
                                <?php echo wp_kses(IH_UI::form_open('vending_fund', 'ih-inline'), IH_UI::allowed_html()); ?>
                                    <input type="hidden" name="planet_id" value="<?php echo (int) $pl->id; ?>">
                                    <input type="number" name="amount" min="1" max="<?php echo (int) $p->credits; ?>" value="<?php echo (int) min((int) $p->credits, $ih_vc * 7); ?>" class="ih-num" aria-label="<?php echo esc_attr('Add to the vending supply fund at ' . $pl->planet_name); ?>" title="A week of restocking is <?php echo (int) ($ih_vc * 7); ?> credits">
                                    <button type="submit" class="ih-btn ih-btn-small">Fund</button>
                                </form>
                            <?php endif; ?></td>
                        <td><?php echo esc_html(IH_Game::fmt($pl->fighters)); ?></td>
                        <td><?php echo esc_html(IH_Game::fmt($pl->shield_points)); ?></td>
                        <td><?php echo wp_kses(IH_UI::rating_badge(IH_Combat::building_rating($pl), sprintf('Holds off an attack of up to %s', IH_Game::fmt(IH_Combat::building_holds($pl)))), IH_UI::allowed_html()); ?></td>
                        <td><?php echo esc_html(IH_Game::fmt($pl->earned_yesterday)); ?></td>
                        <td><?php echo esc_html(IH_Game::fmt($pl->bastion_vault)); ?></td>
                        <td><?php echo (int) $pl->bastion_level; ?></td>
                        <td><?php if ($here) {
                                echo wp_kses(IH_UI::button('land', 'Enter', ['planet_id' => $pl->id], 'ih-btn-small'), IH_UI::allowed_html());
                            } elseif ($reachable) {
                                echo wp_kses(IH_UI::button('fly', 'Route & Enter', ['target' => (int) $pl->sector_id, 'planet' => (int) $pl->id], 'ih-btn-small'), IH_UI::allowed_html());
                            } elseif ($hops === null) {
                                echo '<span class="ih-small ih-dim">no charted route</span>';
                            } else {
                                echo '<span class="ih-small ih-bad">not enough turns</span>';
                            } ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <p><strong>Your buildings earned <?php echo esc_html(IH_Game::fmt(array_sum(array_map(function ($b) { return (int) $b->earned_yesterday; }, $mine)))); ?> credits yesterday</strong>
                and hold <?php echo esc_html(IH_Game::fmt(array_sum(array_map(function ($b) { return (int) $b->bastion_vault; }, $mine)))); ?> in their vaults.
                <span class="ih-small ih-dim">Withdraw from any of them, from anywhere, on the My Computer page. <strong>Fund</strong> in the Vending column tops up a building's vending supply fund from here (it suggests a week of restocking).</span></p>
            <p class="ih-small ih-dim">Turns counts the hops there; entering is free, as are Assign and Remove once you
                are inside. <strong>Route &amp; Enter</strong> routes you there and takes you inside with one click, and so
                does the subnet number. Auto-Route stops early on hostile contact, a raid, or when the turns run out.<br>
                <strong>Risk</strong> is a reading of the route ahead &mdash; how much of it runs outside the Imperial Core,
                how much of it you have never charted, and what is deployed along the way. It will not tell you what is
                out there.</p>
        <?php endif; ?>
    </div>

    <?php $ih_s = IH_Settings::all(); ?>
    <details class="ih-panel ih-help"<?php echo $mine ? '' : ' open'; ?>>
        <summary>Building guide</summary>
        <ul>
            <li><strong>Getting a building.</strong> Buy a Shell Company at the Imperial Network Building (<?php echo esc_html(IH_Game::fmt($ih_s['price_worldseed'])); ?> credits) and set it up in any subnet outside the Imperial Core, or enter an unclaimed building and claim it. A subnet holds up to <?php echo (int) IH_Planets::MAX_PER_SECTOR; ?> buildings, and each type earns differently.</li>
            <li><strong>Scammers do the work.</strong> Recruit them at the Imperial Store or Aurelia Prime (<?php echo esc_html(IH_Game::fmt($ih_s['price_colonist'])); ?> credits each) and assign them to your building. They earn nothing while they wait in your Room. Every hour, the scammers in a building pay credits into its vault, turn up data you can download and sell, recruit security bots and set up honeypots (one a day per 1,000 scammers). A crew grows <?php echo (int) IH_Settings::get('crew_growth_percent'); ?>% a day by itself, up to the building's capacity.</li>
            <li><strong>The Security Stack.</strong> Your scammers build it up a level at a time. Each level needs credits from you and enough scammers in the building, makes its security bots count for more, and adds 10% to its output.
                <ul>
                <?php foreach (IH_Planets::BASTION as $ih_l => $ih_b) : ?>
                    <li>Level <?php echo (int) $ih_l; ?>, <?php echo esc_html($ih_b['name']); ?>: <?php echo esc_html(IH_Game::fmt($ih_b['credits'])); ?> credits and <?php echo esc_html(IH_Game::fmt($ih_b['colonists'])); ?> scammers.<?php
                        echo $ih_l === 1 ? ' Opens the vault for your own credits.' : ($ih_l === 3 ? ' Adds a hack-back system that hits rival computers routing into the subnet for 100, plus 100 for each level above.' : ''); ?></li>
                <?php endforeach; ?>
                </ul></li>
            <li><strong>Vending machines.</strong> Scammers need snacks and beer. A building needs <?php echo (int) $ih_s['vending_per_1000']; ?> vending machine for every 1,000 scammers (<?php echo esc_html(IH_Game::fmt($ih_s['price_vending'])); ?> credits each at the Imperial Store or the Network Building), and each one is restocked every day for <?php echo esc_html(IH_Game::fmt($ih_s['vending_restock'])); ?> credits (<?php echo (int) $ih_s['vending_stack_percent']; ?>% more per Security Stack level), from the building's supply fund<?php echo (int) $ih_s['vending_vault_pays'] === 1 ? ' or else its vault' : ' only'; ?>. A crew only grows as far as its machines can feed, so add machines to make room to grow. A building short of stocked machines stops growing, and after <?php echo (int) $ih_s['vending_grace_days']; ?> days its hungry scammers start to walk out. Keep a few days' restocking in the fund: you are warned when it covers fewer than <?php echo (int) $ih_s['vending_warn_days']; ?> days.</li>
            <li><strong>The data fence.</strong> Data piling up in a building is only worth something once it is sold, and hauling it uses your storage and turns. With the fence on (the default), each building sells its new data every hour at <?php echo (int) $ih_s['fence_percent']; ?>% of its base price, straight into the vault. Turn it off on the building's page to keep the data and sell it yourself for full price.</li>
            <li><strong>The vault.</strong> You can withdraw from any of your vaults from anywhere, on the My Computer page, without making the trip (credits on hand can be looted, so take only what you need); a message each day tells you what your buildings earned. Credits in a vault are safe from raids, detection fines and losing your computer. They are only as safe as the building, though: a rival who takes it over gets the vault too.</li>
            <li><strong>Defending it.</strong> Only security bots keep a building yours. An attacker has to burn through its honeypots, then defeat every security bot before they can claim it. The <em>Defence</em> column rates each building from Exposed to Fortified; aim for <em>Solid</em> (holds off a full Scrapdeck 386) as soon as you can, and <em>Hardened</em> once rivals have bigger computers. The Defence guide in How to Play has the numbers for every Security Stack level.</li>
            <li><strong>Sieges.</strong> A rival cannot take your building in one day. The first attack, or an attempt to claim it undefended, starts a siege, and they can only claim it <?php echo (int) $ih_s['siege_hours']; ?> hours later and on a later day. You get a message the moment it starts: route back, assign more security bots, and they have to break it all over again.</li>
            <li><strong>A good routine.</strong> Download the data and bank the credits on each visit, keep the crew near capacity (the security bots and honeypots it makes join the building's defences by themselves), and build the next Security Stack level when you can afford it.</li>
        </ul>
    </details>

    <?php include IH_PATH . 'includes/frontend/views/_nearby-ports.php'; ?>

<?php elseif ($planet->planet_class === IH_Planets::CROWN_WORLD) :
    $price = (int) IH_Settings::get('price_colonist');
    $afford = (int) floor((int) $p->credits / max(1, $price)); ?>
    <div class="ih-panel">
        <h2>Aurelia Prime, the Crown building</h2>
        <p>Headquarters of the Imperium Hackers Group. The lobby is full of scammers looking for work, and your Room is kept
            in the basement: every security bot, honeypot, scammer and Shell Company you have not placed waits here.</p>
        <table class="ih-table ih-kv">
            <tr><th>Scammers in your Room</th><td><?php echo esc_html(IH_Game::fmt($p->colonists)); ?></td></tr>
            <tr><th>Security bots in your Room</th><td><?php echo esc_html(IH_Game::fmt($p->fighters)); ?></td></tr>
            <tr><th>Honeypots in your Room</th><td><?php echo esc_html(IH_Game::fmt($p->shield_points)); ?></td></tr>
            <tr><th>Shell Companies in your Room</th><td><?php echo (int) $p->worldseeds; ?></td></tr>
        </table>
        <p>Scammers sign on for <?php echo esc_html($price); ?> credits each and go straight into your Room.</p>
        <?php if ($afford > 0) : ?>
            <?php echo wp_kses(IH_UI::form_open('buy_colonists', 'ih-inline'), IH_UI::allowed_html()); ?>
                <input type="number" name="qty" min="1" max="<?php echo esc_attr($afford); ?>" value="<?php echo esc_attr(min($afford, 1000)); ?>" class="ih-num" aria-label="Scammers">
                <button type="submit" class="ih-btn">Recruit scammers</button>
            </form>
        <?php endif; ?>
        <p><?php echo wp_kses(IH_UI::button('leave_planet', 'Leave the building', [], 'ih-btn-alt'), IH_UI::allowed_html()); ?></p>
    </div>
    <?php include IH_PATH . 'includes/frontend/views/_remote-vaults.php'; ?>

<?php else :
    $friendly = IH_Planets::is_friendly($p, $planet);
    $def = IH_Planets::CLASSES[$planet->planet_class];
    $level = (int) $planet->bastion_level;
    $next = IH_Planets::BASTION[$level + 1] ?? null;
    $rates = IH_Planets::output_rates($planet); ?>
    <div class="ih-panel">
        <h2><?php echo esc_html($planet->planet_name); ?> <span class="ih-dim">(<?php echo esc_html($def['name']); ?>)</span></h2>
        <table class="ih-table ih-kv">
            <tr><th>Owner</th><td><?php echo esc_html(IH_Planets::owner_label($planet)); ?></td></tr>
            <tr><th>Scammers</th><td><?php echo esc_html(IH_Game::fmt($planet->colonists)); ?> / <?php echo esc_html(IH_Game::fmt($def['max_colonists'])); ?></td></tr>
            <tr><th>Defences</th><td><?php echo esc_html(IH_Game::fmt($planet->fighters)); ?> security bots, <?php echo esc_html(IH_Game::fmt($planet->shield_points)); ?> honeypots</td></tr>
            <?php if ($friendly) : $holds = IH_Combat::building_holds($planet); ?>
                <tr><th>Defence rating</th><td><?php echo wp_kses(IH_UI::rating_badge(IH_Combat::building_rating($planet), sprintf('Holds off an attack of up to %s', IH_Game::fmt($holds))), IH_UI::allowed_html()); ?></td></tr>
                <tr><th>Holds off</th><td>an attack of up to <strong><?php echo esc_html(IH_Game::fmt($holds)); ?></strong> strength
                    <span class="ih-dim ih-small">(a Scrapdeck 386 attacks at full strength, a Quantum Throne at 1.5 times its security bots; a full Quantum Throne attack is <?php echo esc_html(IH_Game::fmt(30000)); ?>)</span></td></tr>
            <?php endif; ?>
            <tr><th>Security Stack</th><td><?php echo $level ? 'Level ' . esc_html($level) . ' - ' . esc_html(IH_Planets::BASTION[$level]['name']) : 'None'; ?></td></tr>
            <?php if ($friendly) : ?><tr><th>Vault</th><td><?php echo esc_html(IH_Game::fmt($planet->bastion_vault)); ?> cr</td></tr><?php endif; ?>
            <tr><th>Data stored here</th><td><?php printf('%s Private Data, %s Consortium Secrets, %s Imperial Data (datacrons)',
                    esc_html(IH_Game::fmt($planet->ore)), esc_html(IH_Game::fmt($planet->organics)), esc_html(IH_Game::fmt($planet->equipment))); ?></td></tr>
            <tr><th>Daily take per 1,000 scammers</th><td><?php printf('%s credits; %s Private Data, %s Consortium Secrets, %s Imperial Data; %s security bots; %s honeypot',
                    esc_html(IH_Game::fmt(round($rates['credits']))), esc_html(IH_Game::fmt(round($rates['ore'], 1))), esc_html(IH_Game::fmt(round($rates['organics'], 1))),
                    esc_html(IH_Game::fmt(round($rates['equipment'], 1))), esc_html(IH_Game::fmt(round($rates['fighters'], 1))), esc_html(IH_Game::fmt($rates['shield_points']))); ?>
                <?php if ($level) : ?>
                    <span class="ih-good ih-small">includes +<?php echo 10 * esc_html($level); ?>% from the Security Stack</span>
                <?php endif; ?>
                <span class="ih-dim ih-small">(base rate for a <?php echo esc_html($def['name']); ?>:
                    <?php echo esc_html(IH_Game::fmt($def['credits'])); ?> credits, <?php echo (int) $def['ore']; ?>/<?php echo (int) $def['organics']; ?>/<?php echo (int) $def['equipment']; ?> data,
                    <?php echo (int) $def['fighters']; ?> security bots; the honeypot is the same for every building)</span></td></tr>
            <?php if ((int) $planet->colonists > 0) :
                $share = $planet->colonists / 1000; ?>
                <tr><th>At this crew's size</th><td><?php printf('%s credits, %s datacrons of data, %s security bots and %s honeypots a day',
                    esc_html(IH_Game::fmt(round($rates['credits'] * $share))),
                    esc_html(IH_Game::fmt(round(($rates['ore'] + $rates['organics'] + $rates['equipment']) * $share, 1))),
                    esc_html(IH_Game::fmt(round($rates['fighters'] * $share, 1))),
                    esc_html(IH_Game::fmt(round($rates['shield_points'] * $share, 1)))); ?>
                    <span class="ih-dim">(the crew also grows <?php echo (int) IH_Settings::get('crew_growth_percent'); ?>% a day on its own; earnings go into the vault)</span></td></tr>
            <?php endif; ?>
        </table>

        <?php if (!$friendly) : ?>
            <?php if ((int) $planet->owner_player_id && IH_Planets::siege_active($planet)) : ?>
                <p class="ih-bad">Under siege: this building cannot be claimed before <?php echo esc_html(date_i18n('M j, g:i a', IH_Planets::siege_ends($planet))); ?>.</p>
            <?php endif; ?>
            <?php if ((int) $planet->fighters === 0) : ?>
                <p><?php echo wp_kses(IH_UI::button('claim_planet', 'Claim this building'), IH_UI::allowed_html()); ?></p>
            <?php endif; ?>
        <?php elseif (IH_Planets::siege_active($planet)) : ?>
            <p class="ih-bad">Under siege since <?php echo esc_html(date_i18n('M j, g:i a', strtotime($planet->siege_started_at))); ?>.
                Attackers can claim it from <?php echo esc_html(date_i18n('M j, g:i a', IH_Planets::siege_ends($planet))); ?> if its security bots are down, so assign more now.</p>
        <?php endif; ?>
        <p><?php echo wp_kses(IH_UI::button('leave_planet', 'Leave the building', [], 'ih-btn-alt'), IH_UI::allowed_html()); ?></p>
    </div>

    <?php if ($friendly) : $ih_owner = (int) $planet->owner_player_id === (int) $p->id; ?>
    <div class="ih-panel">
        <h3>Assign and Remove</h3>
        <?php if (!$ih_owner) : ?><p class="ih-small">This is a crewmate's building: you can assign and upload to it, but only <?php echo esc_html(IH_Player::name($planet->owner_player_id)); ?> can remove, download or withdraw.</p><?php endif; ?>
        <p class="ih-small ih-dim"><strong>Assign</strong> sends scammers, security bots or honeypots from your Room at Aurelia
            Prime to this building. <strong>Remove</strong> sends them back to your Room. Data your scammers turn up is stored
            here until you <strong>Download</strong> it into your computer's storage to sell; <strong>Upload</strong> puts data back.</p>
        <div class="ih-table-wrap">
        <table class="ih-table">
            <thead><tr><th>Item</th><th>In building</th><th>In your Room / storage</th><th>To you</th><th>To the building</th></tr></thead>
            <tbody>
            <?php foreach (IH_Planets::TRANSFERABLE as $what) : $ih_data = in_array($what, IH_Planets::DATA, true); ?>
                <tr>
                    <td><?php echo esc_html(IH_Game::label($what)); ?></td>
                    <td><?php echo esc_html(IH_Game::fmt($planet->$what)); ?></td>
                    <td><?php echo esc_html(IH_Game::fmt($p->$what)); ?></td>
                    <td>
                        <?php if ($ih_owner) : ?>
                        <?php echo wp_kses(IH_UI::form_open('planet_transfer', 'ih-inline'), IH_UI::allowed_html()); ?>
                            <input type="hidden" name="what" value="<?php echo esc_attr($what); ?>">
                            <input type="hidden" name="dir" value="take">
                            <?php $ih_in = (int) $planet->$what; ?>
                            <input type="number" name="qty" min="<?php echo $ih_in ? 1 : 0; ?>" max="<?php echo esc_attr($ih_in); ?>" value="<?php echo esc_attr($ih_in); ?>" class="ih-num" aria-label="<?php echo esc_attr(($ih_data ? 'Download ' : 'Remove ') . IH_Game::label($what)); ?>"<?php echo $ih_in ? '' : ' disabled'; ?>>
                            <button type="submit" class="ih-btn ih-btn-small"<?php echo $ih_in ? '' : ' disabled'; ?>><?php echo $ih_data ? 'Download' : 'Remove'; ?></button>
                        </form>
                        <?php else : ?><span class="ih-dim ih-small">owner only</span><?php endif; ?>
                    </td>
                    <td>
                        <?php echo wp_kses(IH_UI::form_open('planet_transfer', 'ih-inline'), IH_UI::allowed_html()); ?>
                            <input type="hidden" name="what" value="<?php echo esc_attr($what); ?>">
                            <input type="hidden" name="dir" value="leave">
                            <?php $ih_room = (int) $p->$what; ?>
                            <input type="number" name="qty" min="<?php echo $ih_room ? 1 : 0; ?>" max="<?php echo esc_attr($ih_room); ?>" value="<?php echo esc_attr($ih_room); ?>" class="ih-num" aria-label="<?php echo esc_attr(($ih_data ? 'Upload ' : 'Assign ') . IH_Game::label($what)); ?>"<?php echo $ih_room ? '' : ' disabled'; ?>>
                            <button type="submit" class="ih-btn ih-btn-small"<?php echo $ih_room ? '' : ' disabled'; ?>><?php echo $ih_data ? 'Upload' : 'Assign'; ?></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>

    <div class="ih-grid">
        <div class="ih-panel">
            <h3>Security Stack</h3>
            <?php if ($next) : ?>
                <p>Next: <strong>Level <?php echo esc_html($level + 1); ?> - <?php echo esc_html($next['name']); ?></strong></p>
                <p class="ih-small">Costs <?php echo esc_html(IH_Game::fmt($next['credits'])); ?> credits from you, and needs
                    <?php echo esc_html(IH_Game::fmt($next['colonists'])); ?> scammers in the building to build it.</p>
                <?php echo wp_kses(IH_UI::button('build_bastion', 'Build'), IH_UI::allowed_html()); ?>
            <?php else : ?>
                <p>The Security Stack is fully built.</p>
            <?php endif; ?>
            <p class="ih-small ih-dim">Level 1 adds a vault you can deposit credits in. Each level makes the building's security
                bots fight harder and raises scammer earnings by 10%. Level 3+ adds a hack-back system that strikes hostile
                computers entering the subnet.</p>
        </div>
        <?php if ((int) IH_Settings::get('vending_per_1000') > 0) :
            $ih_need = IH_Planets::vending_needed($planet);
            $ih_have = (int) $planet->vending_machines;
            $ih_cost = IH_Planets::vending_cost($planet);
            $ih_fund = (int) $planet->vending_fund;
            $ih_grace = (int) IH_Settings::get('vending_grace_days');
            $ih_short = (int) $planet->vending_short_days;
            $ih_vault_pays = (int) IH_Settings::get('vending_vault_pays') === 1;
            $ih_days = IH_Planets::vending_days_left($planet);
            $ih_warn = (int) IH_Settings::get('vending_warn_days'); ?>
        <div class="ih-panel">
            <h3>Vending machines</h3>
            <p class="ih-small">Scammers need snacks and beer: every 1,000 of them need <?php echo (int) IH_Settings::get('vending_per_1000'); ?> stocked
                vending machine<?php echo (int) IH_Settings::get('vending_per_1000') === 1 ? '' : 's'; ?>. Buy machines at the Imperial Store or the Network Building
                (<?php echo esc_html(IH_Game::fmt(IH_Settings::get('price_vending'))); ?> credits each) and assign them above. Each machine in use is restocked at
                daily maintenance for <?php echo esc_html(IH_Game::fmt(IH_Planets::vending_unit_cost($planet))); ?> credits<?php echo (int) $planet->bastion_level ? ' (more at higher Security Stack levels)' : ''; ?>,
                paid from the supply fund<?php echo $ih_vault_pays ? ', then the vault' : ' only, so keep it topped up'; ?>.</p>
            <table class="ih-table ih-kv">
                <tr><th>Machines</th><td><span class="<?php echo $ih_have >= $ih_need ? 'ih-good' : 'ih-bad'; ?>"><?php echo esc_html(IH_Game::fmt($ih_have)); ?> installed, <?php echo esc_html(IH_Game::fmt($ih_need)); ?> needed</span>
                    <?php if ($ih_have < $ih_need) : ?><span class="ih-small"> (<?php echo esc_html(IH_Game::fmt(($ih_need - $ih_have) * 1000 / max(1, (int) IH_Settings::get('vending_per_1000')))); ?> scammers have none)</span><?php endif; ?></td></tr>
                <tr><th>Daily restock</th><td><?php echo esc_html(IH_Game::fmt($ih_cost)); ?> credits</td></tr>
                <tr><th>Supply fund</th><td><?php echo esc_html(IH_Game::fmt($ih_fund)); ?> credits<?php if ($ih_days !== null) : ?>
                    <span class="<?php echo $ih_warn && $ih_days < $ih_warn ? 'ih-bad' : 'ih-good'; ?>">(covers <?php echo esc_html(IH_Game::fmt($ih_days)); ?> day<?php echo $ih_days === 1 ? '' : 's'; ?>)</span>
                    <span class="ih-dim ih-small"><?php echo $ih_vault_pays ? 'after that the vault pays' : 'after that the scammers go hungry'; ?></span><?php endif; ?></td></tr>
                <?php if ($ih_short) : ?>
                    <tr><th>Status</th><td class="ih-bad">Short for <?php echo esc_html($ih_short); ?> day<?php echo $ih_short === 1 ? '' : 's'; ?>.
                        <?php echo $ih_short > $ih_grace ? 'Scammers are walking out every day.' : sprintf('Scammers start walking out after %d days.', esc_html($ih_grace)); ?> The crew is not growing.</td></tr>
                <?php endif; ?>
            </table>
            <?php echo wp_kses(IH_UI::form_open('vending_fund', 'ih-inline'), IH_UI::allowed_html()); ?>
                <label>Add to the supply fund <input type="number" name="amount" min="1" max="<?php echo esc_attr(max(1, (int) $p->credits)); ?>" value="<?php echo (int) min((int) $p->credits, max($ih_cost * 7, 1)); ?>" class="ih-num"> credits</label>
                <button type="submit" class="ih-btn ih-btn-small">Contribute</button>
            </form>
            <p class="ih-small ih-dim">The fund only pays for restocking, and crewmates can contribute too.<?php echo $ih_vault_pays ? ' If the fund runs dry the vault keeps the machines stocked.' : ''; ?>
                Scammers only start to walk out after <?php echo esc_html($ih_grace); ?> days short.</p>
        </div>
        <?php endif; ?>
        <div class="ih-panel">
            <h3>Vault</h3>
            <p class="ih-small">Scammer earnings are paid in here. Credits in a vault are safe if your computer is lost.
                Earned yesterday: <strong><?php echo esc_html(IH_Game::fmt($planet->earned_yesterday)); ?></strong> credits<?php if ((int) $planet->fenced_yesterday) : ?> (<?php echo esc_html(IH_Game::fmt($planet->fenced_yesterday)); ?> from the data fence)<?php endif; ?>; so far today: <?php echo esc_html(IH_Game::fmt($planet->earned_today)); ?>.
                You can also withdraw from anywhere on the My Computer page.</p>
            <?php $ih_fence = (int) $planet->fence_data; ?>
            <p class="ih-small"><strong>Data fence: <?php echo $ih_fence ? '<span class="ih-good">on</span>' : '<span class="ih-dim">off</span>'; ?>.</strong>
                <?php echo $ih_fence
                    ? sprintf('The data your scammers turn up is sold every hour at %d%% of its base price, straight into the vault: no turns or storage needed.', (int) IH_Settings::get('fence_percent'))
                    : 'The data your scammers turn up is kept here for you to download and sell yourself, for full market price.'; ?>
                <?php if ($ih_owner) echo wp_kses(IH_UI::button('set_fence', $ih_fence ? 'Keep the data instead' : 'Turn the fence on', ['on' => $ih_fence ? 0 : 1], 'ih-btn-small ih-btn-alt'), IH_UI::allowed_html()); ?></p>
            <?php if ((int) $planet->bastion_vault > 0 && $ih_owner) : ?>
                <?php echo wp_kses(IH_UI::form_open('vault', 'ih-inline'), IH_UI::allowed_html()); ?>
                    <input type="hidden" name="dir" value="withdraw">
                    <input type="number" name="amount" min="1" max="<?php echo (int) $planet->bastion_vault; ?>" value="<?php echo (int) $planet->bastion_vault; ?>" class="ih-num" aria-label="Withdraw amount">
                    <button type="submit" class="ih-btn ih-btn-alt">Withdraw</button>
                </form>
            <?php endif; ?>
            <?php if ($level && (int) $p->credits > 0) : ?>
                <?php echo wp_kses(IH_UI::form_open('vault', 'ih-inline'), IH_UI::allowed_html()); ?>
                    <input type="hidden" name="dir" value="deposit">
                    <input type="number" name="amount" min="1" max="<?php echo (int) $p->credits; ?>" value="<?php echo (int) $p->credits; ?>" class="ih-num" aria-label="Deposit amount">
                    <button type="submit" class="ih-btn">Deposit</button>
                </form>
            <?php elseif (!$level) : ?>
                <p class="ih-dim ih-small">Build Security Stack level 1 to deposit your own credits here.</p>
            <?php endif; ?>
            <?php if ((int) $planet->owner_player_id === (int) $p->id) : ?>
                <h3>Rename</h3>
                <?php echo wp_kses(IH_UI::form_open('rename_planet', 'ih-inline'), IH_UI::allowed_html()); ?>
                    <input type="text" name="name" maxlength="100" value="<?php echo esc_attr($planet->planet_name); ?>" aria-label="Building name">
                    <button type="submit" class="ih-btn ih-btn-alt">Rename</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
<?php endif; ?>
