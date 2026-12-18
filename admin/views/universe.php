<?php
if (!defined('ABSPATH')) exit;
$universe = get_option('ih_universe');
$d = IH_Universe_Forge::defaults();
$validate = !empty($_GET['validate']); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only view parameter from a link or GET form; it changes nothing, and it is validated here.
?>
<?php if ($universe) : ?>
    <div class="ih-box">
        <h2>Current network</h2>
        <table class="widefat striped" style="max-width:600px">
            <tr><th>Founded</th><td><?php echo esc_html($universe['generated_at']); ?></td></tr>
            <tr><th>Subnets</th><td><?php echo esc_html(IH_Game::fmt($universe['sectors'])); ?> (Imperial Core 001-<?php echo esc_html(IH_Game::subnet($universe['core'])); ?>)</td></tr>
            <tr><th>Routes</th><td><?php echo esc_html(IH_Game::fmt($universe['warps'])); ?> (<?php echo (int) $universe['one_way']; ?> one-way)</td></tr>
            <tr><th>Systems</th><td><?php echo esc_html(IH_Game::fmt($universe['ports'])); ?> (<?php echo (int) $universe['specialist_ports']; ?> dealing in Crypto Vaults)</td></tr>
            <tr><th>Buildings</th><td><?php echo esc_html(IH_Game::fmt($universe['planets'])); ?></td></tr>
            <tr><th>Imperial Network Building</th><td>Subnet <?php echo esc_html(IH_Game::subnet($universe['drydock'])); ?></td></tr>
            <tr><th>Cobalt Wardens home</th><td>Subnet <?php echo esc_html(IH_Game::subnet($universe['vraxori_home'])); ?></td></tr>
            <tr><th>Seed</th><td><?php echo (int) $universe['seed']; ?></td></tr>
        </table>
        <p>
            <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=ih_universe&validate=1')); ?>">Validate network</a>
            <?php IH_Admin::print_form_open('export', '', 'display:inline'); ?>
                <?php submit_button('Export network (JSON)', 'secondary', 'submit', false); ?>
            </form>
        </p>
        <?php if ($validate) : ?>
            <h3>Validation report</h3>
            <ul>
                <?php foreach (IH_Universe_Forge::validate() as $row) : ?>
                    <li class="ih-<?php echo esc_attr($row[0]); ?>"><strong><?php echo esc_html(strtoupper($row[0])); ?></strong> &mdash; <?php echo esc_html($row[1]); ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
<?php endif; ?>

<div class="ih-box">
    <h2>Found the network of Cryptara Prime</h2>
    <p>Creates a new random network: subnets linked by 1-6 routes, the Imperial Store and the Crown building Aurelia Prime in subnet 001,
        the Imperial Core around it, DataHouses and Syndicates (system classes 1-8) with a random mix of data, the Imperial Network
        Building, unclaimed buildings and Colonial Counter Hack Team defence groups.</p>
    <div class="ih-danger">
        <strong>Warning:</strong> founding the network permanently erases the existing network <em>and all hacker data</em>: hackers, buildings, messages and news.
        Hackers must create new characters afterwards. There is no undo: take a database backup first if the current
        network matters. You run this plugin at your own risk; the author accepts no responsibility for data loss.
    </div>
    <?php IH_Admin::print_form_open('forge'); ?>
        <table class="form-table" role="presentation">
            <tr><th><label for="ih-sectors">Subnets</label></th>
                <td><input id="ih-sectors" type="number" name="sectors" value="<?php echo (int) $d['sectors']; ?>" min="<?php echo esc_attr(IH_Universe_Forge::MIN_SECTORS); ?>" max="<?php echo esc_attr(IH_Universe_Forge::MAX_SECTORS); ?>" class="small-text">
                    <p class="description"><?php echo esc_html(IH_Universe_Forge::MIN_SECTORS); ?>-<?php echo esc_html(IH_Universe_Forge::MAX_SECTORS); ?>. The default 500 suits 25 turns a day; go larger if you raise turns per day. Subnets are shown as three digits (001-500).</p></td></tr>
            <tr><th><label for="ih-pd">System density %</label></th>
                <td><input id="ih-pd" type="number" name="port_density" value="<?php echo (int) $d['port_density']; ?>" min="5" max="90" class="small-text">
                    <p class="description">Share of subnets with a DataHouse or Syndicate.</p></td></tr>
            <tr><th><label for="ih-pl">Building density %</label></th>
                <td><input id="ih-pl" type="number" name="planet_density" value="<?php echo (int) $d['planet_density']; ?>" min="0" max="50" class="small-text">
                    <p class="description">Share of subnets with an unclaimed building.</p></td></tr>
            <tr><th><label for="ih-fs">Colonial Counter Hack Team strength %</label></th>
                <td><input id="ih-fs" type="number" name="faction_strength" value="<?php echo (int) $d['faction_strength']; ?>" min="0" max="500" class="small-text">
                    <p class="description">Scales how many Colonial Counter Hack Team groups are seeded. 0 disables most of them.</p></td></tr>
            <tr><th><label for="ih-ow">One-way routes %</label></th>
                <td><input id="ih-ow" type="number" name="oneway_percent" value="<?php echo (int) $d['oneway_percent']; ?>" min="0" max="20" class="small-text">
                    <p class="description">Routes made one-way. Every subnet always keeps a way to and from Aurelia.</p></td></tr>
            <tr><th><label for="ih-seed">Random seed</label></th>
                <td><input id="ih-seed" type="number" name="seed" value="" min="0" class="regular-text" placeholder="blank = random">
                    <p class="description">Reuse a seed to found an identical network.</p></td></tr>
            <tr><th>Confirm</th>
                <td><label><input type="checkbox" name="confirm_warning" value="1" required> I understand this erases the current network and every hacker.</label><br><br>
                    <label>Type <code>FOUND</code> to confirm: <input type="text" name="confirm_text" required autocomplete="off"></label></td></tr>
        </table>
        <?php submit_button('Found the network', 'primary'); ?>
    </form>
</div>

<?php if ($universe) : ?>
<div class="ih-box">
    <h2>Reset network</h2>
    <p>Erases the network and all hacker data without founding a new one, taking the game offline until the network is founded again.</p>
    <?php IH_Admin::print_form_open('reset_universe'); ?>
        <p><label><input type="checkbox" name="confirm_warning" value="1" required> I understand this erases everything.</label></p>
        <p><label>Type <code>RESET</code> to confirm: <input type="text" name="confirm_text" required autocomplete="off"></label></p>
        <?php submit_button('Reset network', 'delete', 'submit', false); ?>
    </form>
</div>
<?php endif; ?>
