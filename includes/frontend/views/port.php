<?php
/** @var object $p */
if (!defined('ABSPATH')) exit;
$port = IH_Ports::in_sector($p->sector_id);
?>
<?php if (!$port) : ?>
    <div class="ih-panel">
        <h2>No port</h2>
        <p>There is no port in sector <?php echo (int) $p->sector_id; ?>. Pick one below and fly straight to it.</p>
    </div>
    <?php include IH_PATH . 'includes/frontend/views/_next-run.php'; ?>
    <?php $ih_panel_page = 'port'; include IH_PATH . 'includes/frontend/views/_computer-panel.php'; ?>
<?php return; endif;

$docked = (int) $p->docked_port_id === (int) $port->id;
$class = (int) $port->port_class;
?>
<div class="ih-panel">
    <h2><?php echo esc_html($port->port_name); ?> <?php echo IH_UI::pattern($port); ?></h2>
    <?php if ($class === IH_Ports::ARMORY) : ?>
        <p>The Aurelian Armory: holds, fighters, shields, survey drones and charts, and the Crown's recruiting office for colonists.</p>
    <?php elseif ($class === IH_Ports::SHIPYARD) : ?>
        <p>The Imperial Drydock: shipwrights, hardware and Worldseeds.</p>
    <?php else : ?>
        <p>Commerce report for a class <?php echo $class; ?> (<?php echo esc_html(IH_Ports::class_code($class)); ?>) port.</p>
    <?php endif; ?>

    <?php if (!$docked) : ?>
        <p><?php echo IH_UI::button('dock', 'Dock (' . (int) IH_Settings::get('dock_turn_cost') . ' turn)'); ?></p>
    <?php else : ?>
        <p class="ih-good">Docked. Trading is free while you stay docked. <?php echo IH_UI::button('undock', 'Undock', [], 'ih-btn-alt'); ?></p>
    <?php endif; ?>
</div>

<?php if (IH_Ports::is_trading_port($port)) : ?>
<div class="ih-panel">
    <h3>Trading</h3>
    <div class="ih-table-wrap">
    <table class="ih-table ih-trade">
        <thead><tr><th>Commodity</th><th>Status</th><th>Units</th><th>Price/unit</th><th>In holds</th><?php if ($docked) : ?><th>Trade</th><?php endif; ?></tr></thead>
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
                $suggest = max(0, min($qty, IH_Player::holds_free($p), (int) floor($p->credits / max(1, $price))));
            } else {
                $suggest = max(0, min($qty, (int) $p->$key));
            }
            $counter = IH_Ports::counter_offer($p, $port, $key);
            ?>
            <tr>
                <td><?php echo esc_html($c['label']); ?><?php if ($special) : ?> <span class="ih-special" title="Specialist good: scarce, valuable and volatile">&#9670;</span><?php endif; ?></td>
                <td class="<?php echo $mode === 'selling' ? 'ih-sell' : 'ih-buy'; ?>"><?php echo $mode === 'selling' ? 'Selling' : 'Buying'; ?></td>
                <td><?php echo IH_Game::fmt($qty); ?> <span class="ih-dim">(<?php echo $pct; ?>%)</span></td>
                <td><?php echo IH_Game::fmt($price); ?></td>
                <td><?php echo (int) $p->$key; ?></td>
                <?php if ($docked) : ?>
                <td>
                    <?php if ($suggest > 0) : ?>
                        <?php echo IH_UI::form_open('trade', 'ih-inline ih-trade-form'); ?>
                            <input type="hidden" name="commodity" value="<?php echo esc_attr($key); ?>">
                            <label class="ih-small">Qty <input type="number" name="qty" min="1" max="<?php echo $suggest; ?>" value="<?php echo $suggest; ?>" class="ih-num"></label>
                            <label class="ih-small">Offer <input type="number" name="offer" min="1" value="<?php echo $counter ?: $price; ?>" class="ih-num" title="Price per unit. Haggle for a better deal."></label>
                            <button type="submit" class="ih-btn"><?php echo $mode === 'selling' ? 'Buy' : 'Sell'; ?></button>
                        </form>
                    <?php else : ?>
                        <span class="ih-dim ih-small"><?php echo $mode === 'selling' ? 'No room, credits or stock' : 'Nothing to sell'; ?></span>
                    <?php endif; ?>
                </td>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <p class="ih-small ih-dim"><span class="ih-special">&#9670;</span> marks a specialist good: scarce and valuable, stocked in small
        quantities and swinging further in price than the staples. Only some ports deal in one, more often out on the frontier.<br>
        Tip: enter a lower offer when buying or a higher one when selling to haggle.
        You have <?php echo IH_Player::holds_free($p); ?> empty holds and <?php echo IH_Game::fmt($p->credits); ?> credits.</p>
</div>
<?php endif; ?>

<?php if ($class === IH_Ports::ARMORY) :
    $free_holds = IH_Player::holds_free($p);
    $berths = IH_Player::colonist_room($p);
    $colonist_price = (int) IH_Settings::get('price_colonist'); ?>
<div class="ih-panel">
    <h3>Colonist recruiting office</h3>
    <p class="ih-small">Settlers bound for the frontier: <?php echo IH_Game::fmt($colonist_price); ?> credits each, travelling
        <?php echo (int) IH_Player::colonists_per_hold(); ?> to a cargo hold.
        Carry them to a planet you own and they will produce goods and fighters every hour. You can also recruit them
        on Aurelia Prime itself, the Crown World in this sector.</p>
    <?php if (!$docked) : ?>
        <p class="ih-dim ih-small">Dock to recruit colonists.</p>
    <?php elseif ($berths < 1) : ?>
        <p class="ih-dim ih-small">Your holds are full.</p>
    <?php else : ?>
        <?php echo IH_UI::form_open('buy_colonists', 'ih-inline'); ?>
            <input type="number" name="qty" min="1" max="<?php echo (int) $berths; ?>" value="<?php echo (int) $berths; ?>" class="ih-num" aria-label="Colonists">
            <button type="submit" class="ih-btn">Take colonists aboard</button>
        </form>
        <p class="ih-dim ih-small">You have <?php echo $free_holds; ?> empty holds, berths for
            <?php echo IH_Game::fmt($berths); ?> more settlers, and carry <?php echo IH_Game::fmt($p->colonists); ?> colonists.</p>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if (in_array($class, [IH_Ports::ARMORY, IH_Ports::SHIPYARD], true)) : ?>
<div class="ih-panel">
    <h3>Hardware</h3>
    <table class="ih-table">
        <thead><tr><th>Item</th><th>Price</th><th>You can add</th><?php if ($docked) : ?><th>Buy</th><?php endif; ?></tr></thead>
        <tbody>
        <?php foreach (IH_Ports::hardware_catalog($p, $port) as $item => $row) :
            list($label, $unit, $max) = $row;
            $price_label = $item === 'holds' ? IH_Game::fmt(IH_Ports::hold_cost($p->cargo_holds, 1)) . ' (rising)' : IH_Game::fmt($unit); ?>
            <tr>
                <td><?php echo esc_html($label); ?></td>
                <td><?php echo esc_html($price_label); ?></td>
                <td><?php echo IH_Game::fmt($max); ?></td>
                <?php if ($docked) : ?>
                <td>
                    <?php if ($max > 0) : ?>
                        <?php echo IH_UI::form_open('buy_hardware', 'ih-inline'); ?>
                            <input type="hidden" name="item" value="<?php echo esc_attr($item); ?>">
                            <input type="number" name="qty" min="1" max="<?php echo (int) $max; ?>" value="1" class="ih-num" aria-label="Quantity">
                            <button type="submit" class="ih-btn">Buy</button>
                        </form>
                    <?php else : ?><span class="ih-dim ih-small">At capacity</span><?php endif; ?>
                </td>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<?php if (in_array($class, [IH_Ports::ARMORY, IH_Ports::SHIPYARD], true)) :
    $nebulae = IH_Discovery::nebulae($p); ?>
<div class="ih-panel">
    <h3>Chancery cartographers</h3>
    <p class="ih-small">A nebula chart adds every sector of one nebula to your map: its ports, planets and warp lanes,
        for <?php echo IH_Game::fmt(IH_Settings::get('price_nebula_chart')); ?> credits. Survey drones, sold above, chart everything within
        <?php echo IH_Discovery::DRONE_RADIUS; ?> warps of wherever you launch them.</p>
    <?php if ($docked && $nebulae) : ?>
        <?php echo IH_UI::form_open('buy_chart', 'ih-inline'); ?>
            <select name="nebula" aria-label="Nebula">
                <?php foreach ($nebulae as $name => $n) : ?>
                    <option value="<?php echo esc_attr($name); ?>"<?php disabled($n[1] >= $n[0]); ?>>
                        <?php echo esc_html(sprintf('%s (%d of %d charted)', $name, $n[1], $n[0])); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="ih-btn">Buy chart</button>
        </form>
    <?php elseif (!$docked) : ?>
        <p class="ih-dim ih-small">Dock to buy charts.</p>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($class === IH_Ports::SHIPYARD) :
    $tradein = IH_Ports::trade_in_value($p); ?>
<div class="ih-panel">
    <h3>Shipyard</h3>
    <p class="ih-small">Trade-in value of your <?php echo esc_html(IH_Player::ship($p)['name']); ?>: <?php echo IH_Game::fmt($tradein); ?> credits.
        Cargo that doesn't fit in the new ship is lost.</p>
    <div class="ih-table-wrap">
    <table class="ih-table">
        <thead><tr><th>Ship</th><th>Holds</th><th>Fighters</th><th>Shields</th><th>Off/Def</th><th>Price</th><th>You pay</th><?php if ($docked) : ?><th></th><?php endif; ?></tr></thead>
        <tbody>
        <?php foreach (IH_Ships::all() as $type => $s) : ?>
            <tr<?php echo $type === $p->ship_type ? ' class="ih-current"' : ''; ?>>
                <td><strong><?php echo esc_html($s['name']); ?></strong><br><span class="ih-small ih-dim"><?php echo esc_html($s['desc']); ?></span></td>
                <td><?php echo (int) $s['base_holds']; ?>/<?php echo (int) $s['max_holds']; ?></td>
                <td><?php echo IH_Game::fmt($s['max_fighters']); ?></td>
                <td><?php echo IH_Game::fmt($s['max_shields']); ?></td>
                <td><?php echo esc_html($s['off'] . ' / ' . $s['def']); ?></td>
                <td><?php echo IH_Game::fmt($s['price']); ?></td>
                <td><?php echo $type === $p->ship_type ? '-' : IH_Game::fmt(max(0, $s['price'] - $tradein)); ?></td>
                <?php if ($docked) : ?>
                <td><?php echo $type === $p->ship_type ? '<span class="ih-dim">Current</span>'
                        : IH_UI::button('buy_ship', 'Buy', ['ship_type' => $type], '', 'Trade in your ship for a ' . $s['name'] . '?'); ?></td>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
<?php endif; ?>

<?php
/* The loop a trader actually repeats - sell, choose the next port, fly, dock - lives here, so it
   no longer means a trip to the Computer page and back between every run. */
include IH_PATH . 'includes/frontend/views/_next-run.php';
$ih_panel_page = 'port';
include IH_PATH . 'includes/frontend/views/_computer-panel.php';
