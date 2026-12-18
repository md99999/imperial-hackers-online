<?php
/** The My Computer page. @var object $p */
if (!defined('ABSPATH')) exit;
$ship = IH_Player::ship($p);
list($forces, $pots) = IH_Player::defense($p);
?>
<div class="ih-grid">
    <div class="ih-panel">
        <h2><?php echo esc_html($p->ship_name); ?></h2>
        <p class="ih-dim"><?php echo esc_html($ship['name']); ?> &middot; <?php echo esc_html($ship['desc']); ?></p>
        <table class="ih-table ih-kv">
            <tr><th>Storage</th><td><?php echo (int) $p->cargo_holds; ?> of <?php echo (int) $ship['max_holds']; ?> max (<?php echo esc_html(IH_Player::holds_free($p)); ?> free)</td></tr>
            <tr><th>Security bots it can command</th><td><?php echo esc_html(IH_Game::fmt($forces)); ?> of <?php echo esc_html(IH_Game::fmt($ship['max_fighters'])); ?></td></tr>
            <tr><th>Honeypots on board</th><td><?php echo esc_html(IH_Game::fmt($pots)); ?> of <?php echo esc_html(IH_Game::fmt($ship['max_shields'])); ?></td></tr>
            <?php $def_r = IH_Combat::defence_rating($pots); $off_r = IH_Combat::offence_rating($p); ?>
            <tr><th>Defence rating</th><td><?php echo wp_kses(IH_UI::rating_badge($def_r, sprintf('%s honeypots on board: they outlast an attack of up to %s', IH_Game::fmt($pots), IH_Game::fmt(floor($pots / IH_Combat::LUCK)))), IH_UI::allowed_html()); ?>
                <span class="ih-dim ih-small">from your honeypots; a <?php echo esc_html($ship['name']); ?> carries up to <?php echo esc_html(IH_Game::fmt($ship['max_shields'])); ?></span></td></tr>
            <tr><th>Offence rating</th><td><?php echo wp_kses(IH_UI::rating_badge($off_r, sprintf('Attack strength %s', IH_Game::fmt($off_r['value']))), IH_UI::allowed_html()); ?>
                <span class="ih-dim ih-small">security bots it directs times its attack rating of <?php echo esc_html($ship['off']); ?></span></td></tr>
            <tr><th>Credits</th><td><?php echo esc_html(IH_Game::fmt($p->credits)); ?></td></tr>
        </table>
        <?php echo wp_kses(IH_UI::form_open('rename_ship', 'ih-inline'), IH_UI::allowed_html()); ?>
            <input type="text" name="name" maxlength="41" value="<?php echo esc_attr($p->ship_name); ?>" aria-label="Computer name">
            <button type="submit" class="ih-btn ih-btn-alt">Rename computer</button>
        </form>
    </div>

    <div class="ih-panel">
        <h2>Hacker record</h2>
        <table class="ih-table ih-kv">
            <tr><th>Rank</th><td><?php echo esc_html(IH_Game::rank_title($p->experience)); ?></td></tr>
            <tr><th>Experience</th><td><?php echo esc_html(IH_Game::fmt($p->experience)); ?></td></tr>
            <tr><th>Alignment</th><td><?php echo esc_html(IH_Game::alignment_label($p->alignment)); ?> (<?php echo (int) $p->alignment; ?>)</td></tr>
            <tr><th>Pwns (computers taken down)</th><td><?php echo (int) $p->kills; ?></td></tr>
            <tr><th>Computers lost</th><td><?php echo (int) $p->deaths; ?></td></tr>
            <tr><th>Net worth</th><td><?php echo esc_html(IH_Game::fmt(IH_Player::net_worth($p))); ?></td></tr>
            <tr><th>Turns left today</th><td><?php echo (int) $p->turns_remaining; ?></td></tr>
            <tr><th>Hacking since</th><td><?php echo esc_html(mysql2date(get_option('date_format'), $p->created_at)); ?></td></tr>
        </table>
    </div>
</div>

<?php include IH_PATH . 'includes/frontend/views/_remote-vaults.php'; ?>

<div class="ih-grid">
    <div class="ih-panel">
        <h3>Storage</h3>
        <table class="ih-table">
            <thead><tr><th>Data class</th><th>Datacrons</th><th>Wipe</th></tr></thead>
            <tbody>
            <?php foreach (IH_Game::COMMODITIES as $key => $c) : ?>
                <tr>
                    <td><span class="ih-dim"><?php echo esc_html($c['short']); ?></span> <?php echo esc_html($c['label']); ?></td>
                    <td><?php echo esc_html(IH_Game::fmt($p->$key)); ?></td>
                    <td>
                        <?php if ((int) $p->$key > 0) : ?>
                            <?php echo wp_kses(IH_UI::form_open('jettison', 'ih-inline'), IH_UI::allowed_html()); ?>
                                <input type="hidden" name="commodity" value="<?php echo esc_attr($key); ?>">
                                <input type="number" name="qty" min="1" max="<?php echo (int) $p->$key; ?>" value="<?php echo (int) $p->$key; ?>" class="ih-num" aria-label="Units to wipe">
                                <button type="submit" class="ih-btn ih-btn-small ih-btn-danger" data-confirm="Wipe this data from storage?">Wipe</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <tr><th>Total</th><th><?php echo esc_html(IH_Player::holds_used($p)); ?> / <?php echo (int) $p->cargo_holds; ?></th><td></td></tr>
            </tbody>
        </table>
        <p class="ih-small ih-dim">Buy more storage at the Imperial Store or the Imperial Network Building. New computers are sold at the Imperial Network Building.</p>
    </div>

    <div class="ih-panel">
        <h3>Your Room at Aurelia Prime</h3>
        <p class="ih-small">Kept at Aurelia Prime. None of it takes up storage; assign it to a building you own.</p>
        <table class="ih-table ih-kv">
            <tr><th>Scammers</th><td><?php echo esc_html(IH_Game::fmt($p->colonists)); ?></td></tr>
            <tr><th>Security bots</th><td><?php echo esc_html(IH_Game::fmt($p->fighters)); ?>
                <?php if ((int) $p->fighters > $forces) : ?><span class="ih-dim ih-small">(your computer runs <?php echo esc_html(IH_Game::fmt($forces)); ?>)</span><?php endif; ?></td></tr>
            <tr><th>Honeypots</th><td><?php echo esc_html(IH_Game::fmt($p->shield_points)); ?>
                <?php if ((int) $p->shield_points > $pots) : ?><span class="ih-dim ih-small">(your computer runs <?php echo esc_html(IH_Game::fmt($pots)); ?>)</span><?php endif; ?></td></tr>
            <tr><th>Shell Companies</th><td><?php echo (int) $p->worldseeds; ?></td></tr>
        </table>
        <p class="ih-small ih-dim">If your computer is lost, so is everything in the Room. Assign what you want to keep to a building.</p>
    </div>
</div>
