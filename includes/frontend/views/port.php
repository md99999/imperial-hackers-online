<?php
/** The Systems page. @var object $p */
if (!defined('ABSPATH')) exit;
$port = IH_Ports::in_sector($p->sector_id);
?>
<?php if (!$port) : ?>
    <div class="ih-panel">
        <h2>No system</h2>
        <p>There is no system in subnet <?php echo esc_html(IH_Game::subnet($p->sector_id)); ?>. Pick one below and route straight to it.</p>
    </div>
    <?php include IH_PATH . 'includes/frontend/views/_next-run.php'; ?>
    <?php include IH_PATH . 'includes/frontend/views/_shops.php'; ?>
    <?php $ih_panel_page = 'port'; include IH_PATH . 'includes/frontend/views/_computer-panel.php'; ?>
<?php return; endif;

$docked = (int) $p->docked_port_id === (int) $port->id;
$class = (int) $port->port_class;
$kind = IH_Ports::kind($port);
?>
<div class="ih-panel">
    <h2><?php echo IH_Ports::is_trading_port($port) ? 'System ' : ''; ?><?php echo esc_html($port->port_name); ?> <?php echo wp_kses(IH_UI::pattern($port), IH_UI::allowed_html()); ?></h2>
    <?php if ($class === IH_Ports::ARMORY) : ?>
        <p>The Imperial Store: storage, security bots, honeypots and network charts, and a back room where scammers sign on.</p>
    <?php elseif ($class === IH_Ports::SHIPYARD) : ?>
        <p>The Imperial Network Building: computer system types, hardware, network charts and Shell Companies.</p>
    <?php elseif ($kind === 'DataHouse') : ?>
        <p>A <strong>DataHouse</strong>: it does not sell, it has data available to be taken. Connect and Hack, then Take it for a fixed cost effort in credits. No haggling.</p>
        <?php $ih_visits = IH_Ports::recent_visits($p, $port);
        $ih_free = (int) IH_Settings::get('repeat_free_visits');
        if ($ih_visits > $ih_free) : ?>
            <p class="ih-bad ih-small">You have connected here <?php echo (int) $ih_visits; ?> times in the last 24 hours. Its defenders are getting wise to you: every extra visit raises your chance of being caught.</p>
        <?php elseif ($ih_visits > 0) : ?>
            <p class="ih-dim ih-small">Connections here in the last 24 hours: <?php echo (int) $ih_visits; ?>. Hit the same DataHouse more than <?php echo esc_html($ih_free); ?> times a day and its defenders start watching for you.</p>
        <?php endif; ?>
    <?php else : ?>
        <p>A <strong>Syndicate</strong>: the real market. Connect and Sell what you took elsewhere, or buy from it, and haggle over the price.</p>
    <?php endif; ?>

    <?php if (!$docked) : ?>
        <p><?php echo wp_kses(IH_UI::button('dock', IH_UI::connect_label($port) . ' (' . (int) IH_Settings::get('dock_turn_cost') . ' turn)'), IH_UI::allowed_html()); ?></p>
    <?php else : ?>
        <p class="ih-good">Connected. Transactions are free turns while you stay connected. <?php echo wp_kses(IH_UI::button('undock', 'Disconnect', [], 'ih-btn-alt'), IH_UI::allowed_html()); ?></p>
        <?php if ((int) $p->hack_tool && isset(IH_Ports::TOOLS[(int) $p->hack_tool])) : ?>
            <p>Tool: <strong class="ih-special"><?php echo esc_html(IH_Ports::TOOLS[(int) $p->hack_tool]['name']); ?></strong>
                &middot; you can take <?php echo esc_html(IH_Game::fmt($p->hack_left)); ?> more datacrons on this connection.</p>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php if (IH_Ports::is_trading_port($port)) : ?>
<div class="ih-panel">
    <?php $ih_dh = IH_Ports::is_datahouse($port); ?>
    <h3><?php echo $ih_dh ? 'Data available' : 'Data market'; ?></h3>
    <div class="ih-table-wrap">
    <table class="ih-table ih-trade">
        <thead><tr><th>Data class</th><th>Status</th><th>Datacrons</th><th><?php echo $ih_dh ? 'Cost effort/datacron' : 'Price/datacron'; ?></th><th>In storage</th><?php if ($docked && $ih_dh) : ?><th>Hack</th><th>Cost effort</th><th>Take</th><?php elseif ($docked) : ?><th>Trade</th><?php endif; ?></tr></thead>
        <tbody>
        <?php foreach (IH_Ports::goods($port) as $key) :
            $c = IH_Game::COMMODITIES[$key];
            $special = IH_Game::is_specialist($key);
            $mode = IH_Ports::mode($port, $key);
            $qty = IH_Ports::qty($port, $key);
            $max = IH_Ports::max($port, $key);
            $price = IH_Ports::price($port, $key);
            $pct = $max ? round(100 * $qty / $max) : 0;
            if ($mode === 'selling') {
                $suggest = max(0, min($qty, IH_Player::holds_free($p), $ih_dh ? (int) $p->hack_left : PHP_INT_MAX, (int) floor($p->credits / max(1, $price))));
            } else {
                $suggest = max(0, min($qty, (int) $p->$key));
            }
            $counter = IH_Ports::counter_offer($p, $port, $key);
            // Minutes left on a lost-haggle lock; while it runs this class cannot be traded here.
            $ih_locked = $ih_dh ? 0 : IH_Ports::haggle_locked_minutes($p, $port, $key);
            ?>
            <tr>
                <td><span class="ih-dim"><?php echo esc_html($c['short']); ?></span> <?php echo esc_html($c['label']); ?><?php if ($special) : ?> <span class="ih-special" title="Rare find: scarce, valuable and volatile">+R</span><?php endif; ?></td>
                <td class="<?php echo $mode === 'selling' ? 'ih-sell' : 'ih-buy'; ?>"><?php echo $mode === 'selling' ? ($ih_dh ? 'Available' : 'Selling') : 'Buying'; ?></td>
                <td><?php echo esc_html(IH_Game::fmt($qty)); ?> <span class="ih-dim">(<?php echo esc_html($pct); ?>%)</span></td>
                <td><?php echo esc_html(IH_Game::fmt($price)); ?></td>
                <td><?php echo (int) $p->$key; ?></td>
                <?php if ($docked && $ih_dh) :
                    // A DataHouse row spreads one form over three cells: Hack (how much), Cost effort, Take.
                    $ih_form = 'ih-take-' . $key; ?>
                    <?php if ($suggest > 0) : ?>
                        <td><label class="ih-small">Qty <input type="number" name="qty" form="<?php echo esc_attr($ih_form); ?>" min="1" max="<?php echo esc_attr($suggest); ?>" value="<?php echo esc_attr($suggest); ?>" class="ih-num"></label></td>
                        <td class="ih-small">Cost <?php echo esc_html(IH_Game::fmt($price)); ?></td>
                        <td>
                            <?php echo wp_kses(str_replace('<form ', '<form id="' . esc_attr($ih_form) . '" ', IH_UI::form_open('trade', 'ih-inline ih-trade-form')), IH_UI::allowed_html()); ?>
                                <input type="hidden" name="commodity" value="<?php echo esc_attr($key); ?>">
                                <button type="submit" class="ih-btn"><?php echo $mode === 'selling' ? 'Take' : 'Sell'; ?></button>
                            </form>
                        </td>
                    <?php else : ?>
                        <td colspan="3"><span class="ih-dim ih-small"><?php echo $mode === 'selling' ? 'No storage, tool allowance, credits or data left' : 'Nothing to sell'; ?></span></td>
                    <?php endif; ?>
                <?php elseif ($docked) : ?>
                <td>
                    <?php if ($ih_locked > 0) : ?>
                        <?php /* Shown grayed out and disabled; trade() refuses it on the server as well. */ ?>
                        <span class="ih-inline ih-trade-form ih-trade-locked" aria-disabled="true">
                            <label class="ih-small">Qty <input type="number" value="0" class="ih-num" disabled></label>
                            <label class="ih-small">Offer <input type="number" value="<?php echo (int) $price; ?>" class="ih-num" disabled></label>
                            <button type="button" class="ih-btn" disabled><?php echo $mode === 'selling' ? 'Buy' : 'Sell'; ?></button>
                        </span>
                        <br><span class="ih-bad ih-small">Haggle lost: the sysop will not trade this with you for <?php echo (int) $ih_locked; ?> more minute(s).</span>
                    <?php elseif ($suggest > 0) : ?>
                        <?php echo wp_kses(IH_UI::form_open('trade', 'ih-inline ih-trade-form'), IH_UI::allowed_html()); ?>
                            <input type="hidden" name="commodity" value="<?php echo esc_attr($key); ?>">
                            <label class="ih-small">Qty <input type="number" name="qty" min="1" max="<?php echo esc_attr($suggest); ?>" value="<?php echo esc_attr($suggest); ?>" class="ih-num"></label>
                            <label class="ih-small">Offer <input type="number" name="offer" min="1" value="<?php echo esc_attr($counter) ?: $price; ?>" class="ih-num" title="Price per datacron. Haggle for a better deal."></label>
                            <button type="submit" class="ih-btn"><?php echo $mode === 'selling' ? 'Buy' : 'Sell'; ?></button>
                        </form>
                    <?php else : ?>
                        <span class="ih-dim ih-small"><?php echo $mode === 'selling' ? 'No storage, credits or stock' : 'Nothing to sell'; ?></span>
                    <?php endif; ?>
                </td>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <p class="ih-small ih-dim"><span class="ih-special">+R</span> marks Crypto Vaults: scarce and valuable, stocked in small
        quantities and swinging further in price than the three classes. Only some systems deal in them, more often out on the frontier.<br>
        <?php echo $ih_dh
            ? 'A DataHouse does not trade or haggle: its data is there to be taken for a fixed cost effort in credits, and your hacking tool sets how much you can take on this connection.'
            : 'Syndicates are the market: enter a lower offer when buying or a higher one when selling to haggle. Push too hard and the sysop cuts you off from that data class for an hour.'; ?>
        You have <?php echo esc_html(IH_Player::holds_free($p)); ?> datacrons of free storage and <?php echo esc_html(IH_Game::fmt($p->credits)); ?> credits.</p>
</div>
<?php endif; ?>

<?php if ($class === IH_Ports::ARMORY) :
    $colonist_price = (int) IH_Settings::get('price_colonist'); ?>
<div class="ih-panel">
    <h3>The back room: recruit scammers</h3>
    <p class="ih-small">Scammers sign on for <?php echo esc_html(IH_Game::fmt($colonist_price)); ?> credits each. They never take up storage:
        they wait in your Room at Aurelia Prime until you assign them to a building you own, where they earn credits every hour.
        You can also recruit them inside Aurelia Prime itself, the Crown building in this subnet.</p>
    <?php if (!$docked) : ?>
        <p class="ih-dim ih-small">Connect to recruit scammers.</p>
    <?php else :
        $afford = (int) floor((int) $p->credits / max(1, $colonist_price)); ?>
        <?php if ($afford < 1) : ?>
            <p class="ih-dim ih-small">You cannot afford any scammers just now.</p>
        <?php else : ?>
            <?php echo wp_kses(IH_UI::form_open('buy_colonists', 'ih-inline'), IH_UI::allowed_html()); ?>
                <input type="number" name="qty" min="1" max="<?php echo esc_attr($afford); ?>" value="<?php echo esc_attr(min($afford, 1000)); ?>" class="ih-num" aria-label="Scammers">
                <button type="submit" class="ih-btn">Recruit scammers</button>
            </form>
        <?php endif; ?>
        <p class="ih-dim ih-small">Your Room holds <?php echo esc_html(IH_Game::fmt($p->colonists)); ?> scammers.</p>
    <?php endif; ?>
</div>
<?php if ($docked) include IH_PATH . 'includes/frontend/views/_remote-vaults.php'; ?>
<?php endif; ?>

<?php if (in_array($class, [IH_Ports::ARMORY, IH_Ports::SHIPYARD], true)) :
    list($forces, $pots) = IH_Player::defense($p);
    $ship = IH_Player::ship($p); ?>
<div class="ih-panel">
    <h3>Hardware</h3>
    <table class="ih-table">
        <thead><tr><th>Item</th><th>Price</th><th>You can buy</th><?php if ($docked) : ?><th>Buy</th><?php endif; ?></tr></thead>
        <tbody>
        <?php foreach (IH_Ports::hardware_catalog($p, $port) as $item => $row) :
            list($label, $unit, $max) = $row;
            $price_label = $item === 'holds' ? IH_Game::fmt(IH_Ports::hold_cost($p->cargo_holds, 1)) . ' (rising)' : IH_Game::fmt($unit); ?>
            <tr>
                <td><?php echo esc_html($label); ?></td>
                <td><?php echo esc_html($price_label); ?></td>
                <td><?php echo esc_html(IH_Game::fmt($max)); ?></td>
                <?php if ($docked) : ?>
                <td>
                    <?php if ($max > 0) : ?>
                        <?php echo wp_kses(IH_UI::form_open('buy_hardware', 'ih-inline'), IH_UI::allowed_html()); ?>
                            <input type="hidden" name="item" value="<?php echo esc_attr($item); ?>">
                            <input type="number" name="qty" min="1" max="<?php echo (int) $max; ?>" value="1" class="ih-num" aria-label="Quantity">
                            <button type="submit" class="ih-btn">Buy</button>
                        </form>
                    <?php else : ?><span class="ih-dim ih-small"><?php echo $item === 'holds' ? 'At capacity' : 'Not enough credits'; ?></span><?php endif; ?>
                </td>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <p class="ih-small ih-dim">Storage is installed in your computer, up to <?php echo (int) $ship['max_holds']; ?> on a <?php echo esc_html($ship['name']); ?>.
        Security bots, honeypots and Shell Companies go into your Room. Your computer runs up to
        <?php echo esc_html(IH_Game::fmt($ship['max_fighters'])); ?> security bots and <?php echo esc_html(IH_Game::fmt($ship['max_shields'])); ?> honeypots from it
        (now <?php echo esc_html(IH_Game::fmt($forces)); ?> and <?php echo esc_html(IH_Game::fmt($pots)); ?>); the rest wait at Aurelia Prime.</p>
</div>
<?php endif; ?>

<?php if (in_array($class, [IH_Ports::ARMORY, IH_Ports::SHIPYARD], true)) :
    $nebulae = IH_Discovery::nebulae($p); ?>
<div class="ih-panel">
    <h3>Network charts</h3>
    <p class="ih-small">A network chart adds every subnet of one zone to your map: its systems, buildings and routes,
        for <?php echo esc_html(IH_Game::fmt(IH_Settings::get('price_nebula_chart'))); ?> credits.</p>
    <?php if ($docked && $nebulae) : ?>
        <?php echo wp_kses(IH_UI::form_open('buy_chart', 'ih-inline'), IH_UI::allowed_html()); ?>
            <select name="nebula" aria-label="Zone">
                <?php foreach ($nebulae as $name => $n) : ?>
                    <option value="<?php echo esc_attr($name); ?>"<?php disabled($n[1] >= $n[0]); ?>>
                        <?php echo esc_html(sprintf('%s (%d of %d charted)', $name, $n[1], $n[0])); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="ih-btn">Buy chart</button>
        </form>
    <?php elseif (!$docked) : ?>
        <p class="ih-dim ih-small">Connect to buy charts.</p>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($class === IH_Ports::SHIPYARD) :
    $tradein = IH_Ports::trade_in_value($p); ?>
<div class="ih-panel">
    <h3>Computer system types</h3>
    <p class="ih-small">Trade-in value of your <?php echo esc_html(IH_Player::ship($p)['name']); ?>: <?php echo esc_html(IH_Game::fmt($tradein)); ?> credits.
        Your storage carries over up to the new model's limit; data that doesn't fit is wiped. Your Room is not affected.</p>
    <div class="ih-table-wrap">
    <table class="ih-table">
        <thead><tr><th>Computer</th><th>Storage</th><th>Security bots</th><th>Honeypots</th><th>Off/Def</th><th>Price</th><th>You pay</th><?php if ($docked) : ?><th></th><?php endif; ?></tr></thead>
        <tbody>
        <?php foreach (IH_Ships::all() as $type => $s) : ?>
            <tr<?php echo $type === $p->ship_type ? ' class="ih-current"' : ''; ?>>
                <td><strong><?php echo esc_html($s['name']); ?></strong><br><span class="ih-small ih-dim"><?php echo esc_html($s['desc']); ?></span></td>
                <td><?php echo (int) $s['base_holds']; ?>/<?php echo (int) $s['max_holds']; ?></td>
                <td><?php echo esc_html(IH_Game::fmt($s['max_fighters'])); ?></td>
                <td><?php echo esc_html(IH_Game::fmt($s['max_shields'])); ?></td>
                <td><?php echo esc_html($s['off'] . ' / ' . $s['def']); ?></td>
                <td><?php echo esc_html(IH_Game::fmt($s['price'])); ?></td>
                <td><?php echo $type === $p->ship_type ? '-' : esc_html(IH_Game::fmt(max(0, $s['price'] - $tradein))); ?></td>
                <?php if ($docked) : ?>
                <td><?php echo $type === $p->ship_type ? '<span class="ih-dim">Current</span>'
                        : wp_kses(IH_UI::button('buy_ship', 'Buy', ['ship_type' => $type], '', 'Trade in your computer for a ' . $s['name'] . '?'), IH_UI::allowed_html()); ?></td>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
<?php endif; ?>

<?php
/* The loop a hacker actually repeats - sell, choose the next system, route, connect - lives here,
   so it never means a trip to the Scanner and back between runs. */
include IH_PATH . 'includes/frontend/views/_next-run.php';
include IH_PATH . 'includes/frontend/views/_shops.php';
$ih_panel_page = 'port';
include IH_PATH . 'includes/frontend/views/_computer-panel.php';
