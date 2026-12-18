<?php
if (!defined('ABSPATH')) exit;
global $wpdb;
$class = isset($_GET['class']) && is_scalar($_GET['class']) && $_GET['class'] !== '' ? (int) $_GET['class'] : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only view parameter from a link or GET form; it changes nothing, and it is validated here.
$paged = max(1, isset($_GET['paged']) && is_scalar($_GET['paged']) ? (int) $_GET['paged'] : 1); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only view parameter from a link or GET form; it changes nothing, and it is validated here.
$per = 100;
if ($class === null) {
    $total = (int) IH_DB::value($wpdb->prepare('SELECT COUNT(*) FROM %i', IH_DB::t('ports')));
    $ports = IH_DB::results($wpdb->prepare('SELECT * FROM %i ORDER BY sector_id LIMIT %d OFFSET %d', IH_DB::t('ports'), $per, ($paged - 1) * $per));
} else {
    $total = (int) IH_DB::value($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE port_class = %d', IH_DB::t('ports'), $class));
    $ports = IH_DB::results($wpdb->prepare(
        'SELECT * FROM %i WHERE port_class = %d ORDER BY sector_id LIMIT %d OFFSET %d', IH_DB::t('ports'), $class, $per, ($paged - 1) * $per
    ));
}
$base = admin_url('admin.php?page=ih_ports');
?>
<form method="get" style="margin:12px 0">
    <input type="hidden" name="page" value="ih_ports">
    <label>Class
        <select name="class">
            <option value="">All</option>
            <?php foreach ([0 => 'Imperial Store', 1 => 'BBS', 2 => 'BSB', 3 => 'SBB', 4 => 'SS- DataHouse', 5 => 'S-S DataHouse', 6 => '-SS DataHouse', 7 => 'SSS DataHouse', 8 => 'BBB', 9 => 'Network Building'] as $c => $label) : ?>
                <option value="<?php echo esc_attr($c); ?>" <?php selected($class, $c); ?>><?php echo esc_html($c) . ' - ' . esc_html($label); ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <button class="button">Filter</button>
</form>

<?php IH_Admin::print_form_open('ports_restock', '', 'margin-bottom:12px'); ?>
    <button class="button">Restock all systems to capacity</button>
</form>

<p><?php echo esc_html(IH_Game::fmt($total)); ?> systems.</p>
<table class="widefat striped">
    <thead><tr><th>Subnet</th><th>Name</th><th>Class</th><th>Private Data</th><th>Consortium Secrets</th><th>Imperial Data</th><th>Crypto Vaults</th></tr></thead>
    <tbody>
    <?php foreach ($ports as $port) : ?>
        <tr>
            <td><?php echo esc_html(IH_Game::subnet($port->sector_id)); ?></td>
            <td><?php echo esc_html($port->port_name); ?></td>
            <td><?php echo (int) $port->port_class; ?> (<?php echo esc_html(IH_Ports::class_code($port->port_class)); ?>) <?php echo esc_html(IH_Ports::kind($port)); ?></td>
            <?php foreach (IH_Game::commodities() as $key) : ?>
                <td><?php if (IH_Ports::is_trading_port($port) && IH_Ports::mode($port, $key)) : ?>
                    <?php echo IH_Ports::mode($port, $key) === 'selling' ? 'S' : 'B'; ?>
                    <?php echo esc_html(IH_Game::fmt(IH_Ports::qty($port, $key))); ?>/<?php echo esc_html(IH_Game::fmt(IH_Ports::max($port, $key))); ?>
                    @ <?php echo esc_html(IH_Ports::price($port, $key)); ?>
                <?php else : ?>&mdash;<?php endif; ?></td>
            <?php endforeach; ?>
            <td><?php $spec = IH_Ports::specialty($port);
                if ($spec) {
                    echo (IH_Ports::mode($port, $spec) === 'selling' ? 'S' : 'B') . ' '
                        . esc_html(IH_Game::fmt(IH_Ports::qty($port, $spec))) . '/' . esc_html(IH_Game::fmt(IH_Ports::max($port, $spec)))
                        . ' @ ' . esc_html(IH_Ports::price($port, $spec));
                } else { echo '&mdash;'; } ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php if ($total > $per) : ?>
    <p>
        <?php for ($i = 1; $i <= ceil($total / $per); $i++) : ?>
            <?php if ($i === $paged) : ?><strong><?php echo esc_html($i); ?></strong><?php else : ?>
                <a href="<?php echo esc_url(add_query_arg(['paged' => $i, 'class' => $class], $base)); ?>"><?php echo esc_html($i); ?></a><?php endif; ?>
        <?php endfor; ?>
    </p>
<?php endif; ?>
