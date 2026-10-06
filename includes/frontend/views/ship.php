<?php
/** @var object $p */
if (!defined('ABSPATH')) exit;
$ship = IH_Player::ship($p);
$cargo = [];
foreach (IH_Game::COMMODITIES as $key => $c) $cargo[$key] = $c['label'];
$cargo['colonists'] = 'Colonists';
?>
<div class="ih-grid">
    <div class="ih-panel">
        <h2><?php echo esc_html($p->ship_name); ?></h2>
        <p class="ih-dim"><?php echo esc_html($ship['name']); ?> &middot; <?php echo esc_html($ship['desc']); ?></p>
        <table class="ih-table ih-kv">
            <tr><th>Cargo holds</th><td><?php echo (int) $p->cargo_holds; ?> of <?php echo (int) $ship['max_holds']; ?> max (<?php echo IH_Player::holds_free($p); ?> empty)</td></tr>
            <?php $col_holds = (int) IH_Player::colonist_holds($p->colonists); ?>
            <tr><th>Colonist berths</th><td><?php echo (int) IH_Player::colonists_per_hold(); ?> per hold &middot;
                carrying <?php echo IH_Game::fmt($p->colonists); ?> in <?php echo $col_holds; ?> hold<?php echo $col_holds === 1 ? '' : 's'; ?>,
                room for <?php echo IH_Game::fmt(IH_Player::colonist_room($p)); ?> more</td></tr>
            <tr><th>Fighters</th><td><?php echo IH_Game::fmt($p->fighters); ?> of <?php echo IH_Game::fmt($ship['max_fighters']); ?></td></tr>
            <tr><th>Shields</th><td><?php echo IH_Game::fmt($p->shield_points); ?> of <?php echo IH_Game::fmt($ship['max_shields']); ?></td></tr>
            <tr><th>Combat odds</th><td>Offense <?php echo esc_html($ship['off']); ?> &middot; Defense <?php echo esc_html($ship['def']); ?></td></tr>
            <tr><th>Worldseeds</th><td><?php echo (int) $p->worldseeds; ?></td></tr>
            <tr><th>Survey drones</th><td><?php echo (int) $p->survey_drones; ?> of <?php echo IH_Discovery::MAX_DRONES; ?></td></tr>
            <tr><th>Credits</th><td><?php echo IH_Game::fmt($p->credits); ?></td></tr>
        </table>
        <?php echo IH_UI::form_open('rename_ship', 'ih-inline'); ?>
            <input type="text" name="name" maxlength="41" value="<?php echo esc_attr($p->ship_name); ?>" aria-label="Ship name">
            <button type="submit" class="ih-btn ih-btn-alt">Rename ship</button>
        </form>
    </div>

    <div class="ih-panel">
        <h2>Pilot record</h2>
        <table class="ih-table ih-kv">
            <tr><th>Rank</th><td><?php echo esc_html(IH_Game::rank_title($p->experience)); ?></td></tr>
            <tr><th>Experience</th><td><?php echo IH_Game::fmt($p->experience); ?></td></tr>
            <tr><th>Alignment</th><td><?php echo esc_html(IH_Game::alignment_label($p->alignment)); ?> (<?php echo (int) $p->alignment; ?>)</td></tr>
            <tr><th>Ships destroyed</th><td><?php echo (int) $p->kills; ?></td></tr>
            <tr><th>Times destroyed</th><td><?php echo (int) $p->deaths; ?></td></tr>
            <tr><th>Net worth</th><td><?php echo IH_Game::fmt(IH_Player::net_worth($p)); ?></td></tr>
            <tr><th>Turns left today</th><td><?php echo (int) $p->turns_remaining; ?></td></tr>
            <tr><th>Flying since</th><td><?php echo esc_html(mysql2date(get_option('date_format'), $p->created_at)); ?></td></tr>
        </table>
    </div>
</div>

<div class="ih-panel">
    <h3>Cargo manifest</h3>
    <table class="ih-table">
        <thead><tr><th>Cargo</th><th>Units</th><th>Jettison</th></tr></thead>
        <tbody>
        <?php foreach ($cargo as $key => $label) : ?>
            <tr>
                <td><?php echo esc_html($label); ?></td>
                <td><?php echo IH_Game::fmt($p->$key); ?></td>
                <td>
                    <?php if ((int) $p->$key > 0) : ?>
                        <?php echo IH_UI::form_open('jettison', 'ih-inline'); ?>
                            <input type="hidden" name="commodity" value="<?php echo esc_attr($key); ?>">
                            <input type="number" name="qty" min="1" max="<?php echo (int) $p->$key; ?>" value="<?php echo (int) $p->$key; ?>" class="ih-num" aria-label="Units to jettison">
                            <button type="submit" class="ih-btn ih-btn-small ih-btn-danger" data-confirm="Jettison this cargo into space?">Jettison</button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <tr><th>Total</th><th><?php echo IH_Player::holds_used($p); ?> / <?php echo (int) $p->cargo_holds; ?></th><td></td></tr>
        </tbody>
    </table>
    <p class="ih-small ih-dim">Buy more holds at the Aurelian Armory or the Imperial Drydock. New ships are sold at the Imperial Drydock.</p>
</div>
