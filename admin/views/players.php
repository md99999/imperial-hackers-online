<?php
if (!defined('ABSPATH')) exit;
global $wpdb;
$players = IH_DB::results($wpdb->prepare('SELECT * FROM %i ORDER BY alias_name', IH_DB::t('players')));
?>
<div class="ih-box" style="max-width:760px">
    <h2 style="margin-top:0">Send a message to all hackers</h2>
    <p class="description">Delivered to every hacker's in-game inbox, from the Imperium Hackers Group, with "Sysop announcement:" in front of the subject.</p>
    <?php echo IH_Admin::form_open('broadcast', 'onsubmit="return confirm(\'Send this message to every hacker?\')"'); ?>
        <p><label>Subject<br><input type="text" name="subject" maxlength="90" class="regular-text"></label></p>
        <p><label>Message<br><textarea name="message" rows="5" maxlength="5000" class="large-text" required></textarea></label></p>
        <?php submit_button('Send to all hackers', 'primary', 'submit', false); ?>
    </form>
</div>

<?php if (!$players) : ?>
    <p>No hackers have registered yet.</p>
<?php else : ?>
<table class="widefat striped">
    <thead><tr><th>Hacker</th><th>WP user</th><th>Computer</th><th>Exp</th><th>Last seen</th><th>Subnet / Turns / Credits / Security bots</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($players as $pl) :
        $user = get_userdata($pl->user_id); ?>
        <tr>
            <td><strong><?php echo esc_html($pl->alias_name); ?></strong><br><span class="description">#<?php echo (int) $pl->id; ?></span></td>
            <td><?php echo $user ? esc_html($user->user_login) : '<em>deleted</em>'; ?></td>
            <td><?php echo esc_html(IH_Ships::get($pl->ship_type)['name']); ?></td>
            <td><?php echo IH_Game::fmt($pl->experience); ?></td>
            <td><?php echo esc_html($pl->last_seen); ?></td>
            <td>
                <?php echo IH_Admin::form_open('player_update'); ?>
                    <input type="hidden" name="player_id" value="<?php echo (int) $pl->id; ?>">
                    <input type="number" name="sector_id" value="<?php echo (int) $pl->sector_id; ?>" class="small-text" min="1" title="Subnet">
                    <input type="number" name="turns_remaining" value="<?php echo (int) $pl->turns_remaining; ?>" class="small-text" min="0" title="Turns">
                    <input type="number" name="credits" value="<?php echo (int) $pl->credits; ?>" class="small-text" min="0" title="Credits">
                    <input type="number" name="fighters" value="<?php echo (int) $pl->fighters; ?>" class="small-text" min="0" title="Security bots in Room">
                    <button class="button button-small">Save</button>
                </form>
            </td>
            <td>
                <?php echo IH_Admin::form_open('player_delete', 'onsubmit="return confirm(\'Delete this hacker permanently?\')"'); ?>
                    <input type="hidden" name="player_id" value="<?php echo (int) $pl->id; ?>">
                    <button class="button button-small button-link-delete">Delete</button>
                </form>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>
