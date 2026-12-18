<?php
/**
 * The Rankings page.
 *
 *   [ih_rankings compact="1" by="networth" limit="10"]
 *
 * compact "1" for a top-N table with no tabs or game chrome, for a widget or another page; it is
 *         public, so visitors see it too
 * by      networth (default), experience, kills or crews
 * limit   how many to list when compact; 10 by default, 50 at most
 * logo    "0" to leave the game logo off the compact table (it is shown by default)
 *
 * @var object|null $p
 */
if (!defined('ABSPATH')) exit;
global $wpdb;

if (IH_Shortcodes::att('compact', false)) :
    $ih_by = sanitize_key((string) IH_Shortcodes::att('by', 'networth'));
    if ($ih_by === 'teams') $ih_by = 'crews';
    if (!in_array($ih_by, ['networth', 'experience', 'kills', 'crews'], true)) $ih_by = 'networth';
    $ih_limit = max(1, min(50, (int) IH_Shortcodes::att('limit', 10)));
    $ih_titles = ['networth' => 'Leading hackers', 'experience' => 'Most experienced hackers', 'kills' => 'Top pwns', 'crews' => 'Leading crews'];
    $ih_me = isset($p) && $p ? (int) $p->id : 0;
    $ih_my_crew = isset($p) && $p ? (int) $p->team_id : 0;
    $ih_crews = [];
    foreach (IH_Teams::all() as $t) { $t->worth = IH_Teams::net_worth($t->id); $ih_crews[(int) $t->id] = $t; }
    if (IH_Shortcodes::att('logo', '1') !== '0') { $ih_logo_small = true; include IH_PATH . 'includes/frontend/views/_logo.php'; }
    ?>
    <div class="ih-panel ih-rankings-compact">
        <h3><?php echo esc_html($ih_titles[$ih_by]); ?></h3>
    <?php if ($ih_by === 'crews') :
        $ih_rows = array_values($ih_crews);
        usort($ih_rows, function ($a, $b) { return $b->worth <=> $a->worth; }); ?>
        <?php if (!$ih_rows) : ?><p class="ih-dim ih-small">No crews have formed yet.</p><?php else : ?>
        <div class="ih-table-wrap">
        <table class="ih-table ih-small">
            <thead><tr><th>#</th><th>Crew</th><th>Leader</th><th>Members</th><th>Pwns</th><th>Net worth</th></tr></thead>
            <tbody>
            <?php foreach (array_slice($ih_rows, 0, $ih_limit) as $i => $t) : ?>
                <tr<?php echo (int) $t->id === $ih_my_crew ? ' class="ih-current"' : ''; ?>>
                    <td><?php echo esc_html($i + 1); ?></td>
                    <td><?php echo esc_html($t->team_name); ?></td>
                    <td><?php echo esc_html(IH_Player::name($t->captain_player_id)); ?></td>
                    <td><?php echo (int) $t->members; ?></td>
                    <td><?php echo (int) $t->combat_medals; ?></td>
                    <td><?php echo esc_html(IH_Game::fmt($t->worth)); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>
    <?php else :
        $ih_rows = IH_DB::results($wpdb->prepare('SELECT * FROM %i', IH_DB::t('players')));
        foreach ($ih_rows as $pl) $pl->worth = IH_Player::net_worth($pl);
        $ih_sort = [
            'networth' => function ($a, $b) { return $b->worth <=> $a->worth; },
            'experience' => function ($a, $b) { return $b->experience <=> $a->experience; },
            'kills' => function ($a, $b) { return [$b->kills, $a->deaths] <=> [$a->kills, $b->deaths]; },
        ];
        usort($ih_rows, $ih_sort[$ih_by]); ?>
        <?php if (!$ih_rows) : ?><p class="ih-dim ih-small">No hackers yet.</p><?php else : ?>
        <div class="ih-table-wrap">
        <table class="ih-table ih-small">
            <thead><tr><th>#</th><th>Hacker</th><th>Rank</th><th>Crew</th><th>Computer</th><th>Experience</th><th>Alignment</th><th>Pwns</th><th>Net worth</th></tr></thead>
            <tbody>
            <?php foreach (array_slice($ih_rows, 0, $ih_limit) as $i => $pl) : ?>
                <tr<?php echo (int) $pl->id === $ih_me ? ' class="ih-current"' : ''; ?>>
                    <td><?php echo esc_html($i + 1); ?></td>
                    <td><?php echo esc_html($pl->alias_name); ?></td>
                    <td><?php echo esc_html(IH_Game::rank_title($pl->experience)); ?></td>
                    <td><?php echo esc_html(isset($ih_crews[(int) $pl->team_id]) ? $ih_crews[(int) $pl->team_id]->team_name : ''); ?></td>
                    <td><?php echo esc_html(IH_Ships::get($pl->ship_type)['name']); ?></td>
                    <td><?php echo esc_html(IH_Game::fmt($pl->experience)); ?></td>
                    <td><?php echo esc_html(IH_Game::alignment_label($pl->alignment)); ?></td>
                    <td><?php echo (int) $pl->kills; ?></td>
                    <td><?php echo esc_html(IH_Game::fmt($pl->worth)); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>
    <?php endif; ?>
        <?php $ih_region = IH_Seized::region(); if ($ih_region !== '') : ?>
        <p class="ih-small ih-seized">Seized Funds: <strong><?php echo esc_html(IH_Game::fmt(IH_Seized::pot())); ?></strong> credits, in a vault hidden somewhere in <?php echo esc_html($ih_region); ?>.</p>
        <p class="ih-small ih-seized">Bug Bounty: <strong><?php echo esc_html(IH_Game::fmt(IH_Bounty::pot())); ?></strong> credits, hidden in an unknown subnet. The first hacker to route in takes it all.</p>
        <?php endif; ?>
        <p class="ih-small"><a href="<?php echo esc_url(IH_UI::url('rankings', ['by' => $ih_by === 'crews' ? 'teams' : $ih_by])); ?>">Full rankings</a></p>
    </div>
<?php return; endif;
$tabs = ['networth' => 'Net Worth', 'experience' => 'Experience', 'kills' => 'Pwns', 'teams' => 'Crews'];
$by = isset($_GET['by']) && is_string($_GET['by']) ? sanitize_key($_GET['by']) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only view parameter from a link or GET form; it changes nothing, and it is validated here.
if (!isset($tabs[$by])) $by = 'networth';
?>
<?php $ih_logo_small = !empty($p); include IH_PATH . 'includes/frontend/views/_logo.php'; ?>
<div class="ih-panel">
    <h2>Rankings</h2>
    <?php $ih_region = IH_Seized::region(); if ($ih_region !== '') : ?>
    <p class="ih-seized">Seized Funds: <strong><?php echo esc_html(IH_Game::fmt(IH_Seized::pot())); ?></strong> credits in the Colonial Counter Hack Team vault, hidden in a subnet somewhere in <?php echo esc_html($ih_region); ?>. Find it and crack it to take a share.</p>
    <p class="ih-seized">Bug Bounty: <strong><?php echo esc_html(IH_Game::fmt(IH_Bounty::pot())); ?></strong> credits, hidden in a subnet outside the Imperial Core, with no clue to where. The first hacker to route in takes it all, and it grows every day until someone does.</p>
    <?php endif; ?>
    <nav class="ih-tabs" aria-label="Ranking type">
        <?php foreach ($tabs as $key => $label) : ?>
            <a href="<?php echo esc_url(IH_UI::url('rankings', ['by' => $key])); ?>"<?php echo $key === $by ? ' class="ih-active" aria-current="page"' : ''; ?>><?php echo esc_html($label); ?></a>
        <?php endforeach; ?>
    </nav>

<?php if ($by === 'teams') :
    $teams = IH_Teams::all();
    foreach ($teams as $t) $t->worth = IH_Teams::net_worth($t->id);
    usort($teams, function ($a, $b) { return $b->worth <=> $a->worth; }); ?>
    <?php if (!$teams) : ?><p class="ih-dim">No crews have formed yet.</p><?php else : ?>
    <div class="ih-table-wrap">
    <table class="ih-table">
        <thead><tr><th>#</th><th>Crew</th><th>Leader</th><th>Members</th><th>Pwns</th><th>Net worth</th></tr></thead>
        <tbody>
        <?php foreach ($teams as $i => $t) : ?>
            <tr<?php echo (int) $t->id === (int) $p->team_id ? ' class="ih-current"' : ''; ?>>
                <td><?php echo esc_html($i + 1); ?></td>
                <td><?php echo esc_html($t->team_name); ?></td>
                <td><?php echo esc_html(IH_Player::name($t->captain_player_id)); ?></td>
                <td><?php echo (int) $t->members; ?></td>
                <td><?php echo (int) $t->combat_medals; ?></td>
                <td><?php echo esc_html(IH_Game::fmt($t->worth)); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
<?php else :
    $crews = [];
    foreach (IH_Teams::all() as $t) $crews[(int) $t->id] = $t->team_name;
    $players = IH_DB::results($wpdb->prepare('SELECT * FROM %i', IH_DB::t('players')));
    foreach ($players as $pl) $pl->worth = IH_Player::net_worth($pl);
    $sorters = [
        'networth' => function ($a, $b) { return $b->worth <=> $a->worth; },
        'experience' => function ($a, $b) { return $b->experience <=> $a->experience; },
        'kills' => function ($a, $b) { return [$b->kills, $a->deaths] <=> [$a->kills, $b->deaths]; },
    ];
    usort($players, $sorters[$by]); ?>
    <div class="ih-table-wrap">
    <table class="ih-table">
        <thead><tr><th>#</th><th>Hacker</th><th>Rank</th><th>Crew</th><th>Computer</th><th>Experience</th><th>Alignment</th><th>Pwns</th><th>Net worth</th></tr></thead>
        <tbody>
        <?php foreach (array_slice($players, 0, 100) as $i => $pl) : ?>
            <tr<?php echo (int) $pl->id === (int) $p->id ? ' class="ih-current"' : ''; ?>>
                <td><?php echo esc_html($i + 1); ?></td>
                <td><?php echo esc_html($pl->alias_name); ?></td>
                <td><?php echo esc_html(IH_Game::rank_title($pl->experience)); ?></td>
                <td><?php echo esc_html($crews[(int) $pl->team_id] ?? ''); ?></td>
                <td><?php echo esc_html(IH_Ships::get($pl->ship_type)['name']); ?></td>
                <td><?php echo esc_html(IH_Game::fmt($pl->experience)); ?></td>
                <td><?php echo esc_html(IH_Game::alignment_label($pl->alignment)); ?></td>
                <td><?php echo (int) $pl->kills; ?></td>
                <td><?php echo esc_html(IH_Game::fmt($pl->worth)); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
<?php endif; ?>
</div>
