<?php
/**
 * The Scanner in miniature, for pages other than the Scanner page: route to a subnet, and find
 * a system that buys or sells a given data class. Every result routes and connects in one
 * click. The Scanner page keeps the full set: the planned route, every known system and the
 * charted-net figures.
 *
 * @var object $p
 * @var string $ih_panel_page the page key this panel is rendered on, for its own GET forms
 */
if (!defined('ABSPATH')) exit;
if (empty($ih_panel_page)) $ih_panel_page = 'port';

$ih_find = isset($_GET['find']) && is_string($_GET['find']) ? sanitize_key(wp_unslash($_GET['find'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only view parameter from a link or GET form; it changes nothing, and it is validated here.
$ih_want = isset($_GET['want']) && $_GET['want'] === 'sell' ? 'sell' : 'buy'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only view parameter from a link or GET form; it changes nothing, and it is validated here.
$ih_move = (int) IH_Settings::get('move_turn_cost');
$ih_dock = (int) IH_Settings::get('dock_turn_cost');
?>
<div class="ih-panel">
    <h3>Quick scanner</h3>

    <?php echo wp_kses(IH_UI::form_open('fly', 'ih-inline'), IH_UI::allowed_html()); ?>
        <label>Route to subnet <input type="number" name="target" min="1" class="ih-num" required aria-label="Destination subnet"></label>
        <label class="ih-small"><input type="checkbox" name="dock" value="1" checked> connect on arrival</label>
        <button type="submit" class="ih-btn">Auto-Route</button>
    </form>
    <p class="ih-small ih-dim">Each hop costs <?php echo esc_html($ih_move); ?> turn, connecting <?php echo esc_html($ih_dock); ?>.
        You have <?php echo (int) $p->turns_remaining; ?>.
        <a href="<?php echo esc_url(IH_UI::url('computer')); ?>">Open the full Scanner</a> to see the route first,
        read the known-system table or check your deployed security bots.</p>

    <?php echo wp_kses(IH_UI::get_form_open($ih_panel_page), IH_UI::allowed_html()); ?>
        <label>Where can I
            <select name="want">
                <option value="buy" <?php selected($ih_want, 'buy'); ?>>hack</option>
                <option value="sell" <?php selected($ih_want, 'sell'); ?>>sell</option>
            </select>
        </label>
        <select name="find" aria-label="Data class">
            <?php foreach (IH_Game::COMMODITIES as $key => $c) : ?>
                <option value="<?php echo esc_attr($key); ?>" <?php selected($ih_find, $key); ?>><?php echo esc_html($c['label']); ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="ih-btn ih-btn-alt">Scan</button>
    </form>

    <?php if (isset(IH_Game::COMMODITIES[$ih_find])) :
        $ih_matches = IH_Ports::search($p, $ih_find, $ih_want, 10); ?>
        <?php if (!$ih_matches) : ?>
            <p class="ih-dim ih-small">No charted system <?php echo $ih_want === 'buy' ? 'sells' : 'buys'; ?>
                <?php echo esc_html(IH_Game::label($ih_find)); ?>. Explore further, or buy a network chart.</p>
        <?php else : ?>
            <div class="ih-table-wrap">
            <table class="ih-table">
                <thead><tr><th>Subnet</th><th>System</th><th>Type</th><th>Class</th><th>Datacrons</th><th>Price</th><th>Turns</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($ih_matches as $m) : ?>
                    <tr<?php echo $m['reachable'] ? '' : ' class="ih-dim"'; ?>>
                        <td><?php echo wp_kses(IH_UI::fly_to($p, $m['port']->sector_id, $m['turns'], null, true), IH_UI::allowed_html()); ?></td>
                        <td><?php echo esc_html($m['port']->port_name); ?></td>
                        <td><?php echo wp_kses(IH_UI::kind_cell($m['port']), IH_UI::allowed_html()); ?></td>
                        <td><?php echo wp_kses(IH_UI::pattern($m['port']), IH_UI::allowed_html()); ?></td>
                        <td><?php echo esc_html(IH_Game::fmt($m['units'])); ?></td>
                        <td><?php echo esc_html(IH_Game::fmt($m['price'])); ?></td>
                        <td><?php echo (int) $m['turns']; ?></td>
                        <td><?php if ($m['reachable']) {
                                echo wp_kses(IH_UI::button('fly', IH_UI::connect_label($m['port'], true), ['target' => (int) $m['port']->sector_id, 'dock' => 1], 'ih-btn-small'), IH_UI::allowed_html());
                            } else {
                                echo '<span class="ih-small ih-bad">not enough turns</span>';
                            } ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
