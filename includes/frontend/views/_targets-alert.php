<?php
/**
 * "Targets nearby": shown on the Systems and My Computer pages when there is something to attack
 * in your subnet (rival computers, rival buildings, honeypot fields, Colonial Counter Hack Team
 * groups) or hostile defences next door, pointing to the Scanner, where attacks are made.
 * Nothing is shown in the Imperial Core, where attacks are forbidden.
 *
 * @var object $p
 */
if (!defined('ABSPATH')) exit;
if (IH_Game::is_core($p->sector_id)) return;

$ih_here = [];
foreach (IH_Player::in_sector($p->sector_id, $p->id) as $ih_rival) {
    if (IH_Teams::mates($p, $ih_rival)) continue;
    $ih_here[] = sprintf('the computer of %s (your attack: %s)', $ih_rival->alias_name, IH_Combat::matchup_rating($p, $ih_rival)['label']);
}
foreach (IH_Planets::in_sector($p->sector_id) as $ih_b) {
    if (!IH_Planets::is_hostile($p, $ih_b)) continue;
    $ih_here[] = (int) $ih_b->fighters > 0
        ? sprintf('the building %s, owned by %s (%s security forces)', $ih_b->planet_name, IH_Planets::owner_label($ih_b), IH_Game::fmt($ih_b->fighters))
        : sprintf('the building %s, owned by %s, with no security forces', $ih_b->planet_name, IH_Planets::owner_label($ih_b));
}
foreach (IH_Combat::fleets_in_sector($p->sector_id) as $ih_f) {
    if (IH_Combat::fleet_is_friendly($p, $ih_f)) continue;
    $ih_here[] = IH_Combat::is_honeypot_field($ih_f)
        ? sprintf('a field of %s %s honeypots belonging to %s', IH_Game::fmt($ih_f->fighter_count), $ih_f->fleet_mode, IH_Combat::fleet_owner_label($ih_f))
        : sprintf('%s %s security forces of the %s', IH_Game::fmt($ih_f->fighter_count), $ih_f->fleet_mode, IH_Combat::fleet_owner_label($ih_f));
}
$ih_next = IH_Combat::hostiles_by_sector($p, IH_Player::warps_from($p->sector_id));
if (!$ih_here && !$ih_next) return;
?>
<div class="ih-flash ih-flash-targets ih-targets-alert">
    <?php if ($ih_here) : ?>
        <p><strong class="ih-bad">Targets in subnet <?php echo esc_html(IH_Game::subnet($p->sector_id)); ?>:</strong>
            <?php echo esc_html(implode('; ', $ih_here)); ?>.</p>
    <?php endif; ?>
    <?php if ($ih_next) : ?>
        <p class="ih-small"><strong class="ih-special">Hostile defences next door:</strong>
            <?php echo esc_html(implode(', ', array_map(function ($sid, $n) { return sprintf('subnet %s (%s)', IH_Game::subnet($sid), IH_Game::fmt($n)); }, array_keys($ih_next), $ih_next))); ?>.
            Routing in may draw an attack, so check your honeypots first.</p>
    <?php endif; ?>
    <?php if (!empty($ih_on_scanner)) : ?>
        <p class="ih-small">Attack them below, from <a href="#ih-targets">Computers in subnet</a>, <a href="#ih-defences">Subnet defences</a>
            and the subnet's buildings.</p>
    <?php else : ?>
        <p class="ih-small">Attacks are made on the <a href="<?php echo esc_url(IH_UI::url('computer')); ?>#ih-targets">Scanner</a> page,
            from its <em>Computers in subnet</em> and <em>Subnet defences</em> panels and the subnet's buildings.</p>
    <?php endif; ?>
</div>
