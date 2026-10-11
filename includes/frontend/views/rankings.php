<?php
/** @var object $p */
if (!defined('ABSPATH')) exit;
global $wpdb;
$tabs = ['networth' => 'Net Worth', 'experience' => 'Experience', 'kills' => 'Combat'];
$by = isset($_GET['by']) && is_string($_GET['by']) ? sanitize_key($_GET['by']) : '';
if (!isset($tabs[$by])) $by = 'networth';
?>
<div class="ih-panel">
    <h2>Rankings</h2>
    <nav class="ih-tabs" aria-label="Ranking type">
        <?php foreach ($tabs as $key => $label) : ?>
            <a href="<?php echo esc_url(IH_UI::url('rankings', ['by' => $key])); ?>"<?php echo $key === $by ? ' class="ih-active" aria-current="page"' : ''; ?>><?php echo esc_html($label); ?></a>
        <?php endforeach; ?>
    </nav>

<?php
    $players = $wpdb->get_results('SELECT * FROM ' . IH_DB::t('players'));
    foreach ($players as $pl) $pl->worth = IH_Player::net_worth($pl);
    $sorters = [
        'networth' => function ($a, $b) { return $b->worth <=> $a->worth; },
        'experience' => function ($a, $b) { return $b->experience <=> $a->experience; },
        'kills' => function ($a, $b) { return [$b->kills, $a->deaths] <=> [$a->kills, $b->deaths]; },
    ];
    usort($players, $sorters[$by]); ?>
    <div class="ih-table-wrap">
    <table class="ih-table">
        <thead><tr><th>#</th><th>Hacker</th><th>Rank</th><th>Computer</th><th>Experience</th><th>Alignment</th><th>Kills</th><th>Net worth</th></tr></thead>
        <tbody>
        <?php foreach (array_slice($players, 0, 100) as $i => $pl) : ?>
            <tr<?php echo (int) $pl->id === (int) $p->id ? ' class="ih-current"' : ''; ?>>
                <td><?php echo $i + 1; ?></td>
                <td><?php echo esc_html($pl->alias_name); ?></td>
                <td><?php echo esc_html(IH_Game::rank_title($pl->experience)); ?></td>
                <td><?php echo esc_html(IH_Ships::get($pl->ship_type)['name']); ?></td>
                <td><?php echo IH_Game::fmt($pl->experience); ?></td>
                <td><?php echo esc_html(IH_Game::alignment_label($pl->alignment)); ?></td>
                <td><?php echo (int) $pl->kills; ?></td>
                <td><?php echo IH_Game::fmt($pl->worth); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
