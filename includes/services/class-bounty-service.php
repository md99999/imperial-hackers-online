<?php
/**
 * The Bug Bounty: a pot hidden in a secret subnet outside the Imperial Core, with no clue to
 * where. The first hacker to route into that subnet discovers it and takes the whole pot. It then
 * moves to a new subnet and starts again from the seed. Daily maintenance grows it by a
 * percentage, so the longer it goes unfound, the more it is worth.
 */
if (!defined('ABSPATH')) exit;

class IH_Bounty {
    const OPTION = 'ih_bug_bounty';
    const SECTOR_OPTION = 'ih_bug_bounty_sector';

    public static function seed() {
        return max(0, (int) IH_Settings::get('bounty_seed'));
    }

    public static function pot() {
        $saved = get_option(self::OPTION, false);
        return $saved === false ? self::seed() : max(0, (int) $saved);
    }

    public static function sector() {
        $id = (int) get_option(self::SECTOR_OPTION, 0);
        return $id > 0 ? $id : self::relocate();
    }

    /** Hides the bounty in a new random subnet outside the Core, never where it was or the vault's subnet. */
    public static function relocate() {
        global $wpdb;
        $old = (int) get_option(self::SECTOR_OPTION, 0);
        $vault = (int) get_option(IH_Seized::VAULT_OPTION, 0);
        $id = (int) $wpdb->get_var($wpdb->prepare(
            'SELECT id FROM ' . IH_DB::t('sectors') . ' WHERE is_core = 0 AND id NOT IN (%d, %d) ORDER BY RAND() LIMIT 1', $old, $vault
        ));
        if ($id) update_option(self::SECTOR_OPTION, $id, false);
        return $id;
    }

    /** Daily growth, compounding. */
    public static function grow() {
        $pot = self::pot();
        $grown = (int) floor($pot * (100 + max(0, (int) IH_Settings::get('bounty_growth_percent'))) / 100);
        update_option(self::OPTION, (string) min(PHP_INT_MAX >> 1, $grown), false);
        return $grown;
    }

    /**
     * Called when a hacker arrives in a subnet. If the bounty is hidden there, they take all of it.
     * @return string the message to show, or ''
     */
    public static function check($p) {
        if (!empty($p->destroyed) || (int) $p->sector_id !== self::sector()) return '';
        $pot = self::pot();
        if ($pot <= 0) return '';
        IH_Player::add($p, ['credits' => $pot]);
        update_option(self::OPTION, (string) self::seed(), false);
        self::relocate();
        IH_Log::news('discovery', sprintf('%s discovered a Bug Bounty in subnet %s and took %s credits! A new bounty of %s credits is already hidden somewhere else.',
            $p->alias_name, IH_Game::subnet($p->sector_id), IH_Game::fmt($pot), IH_Game::fmt(self::seed())));
        return sprintf('You discovered a Bug Bounty and took %s credits!', IH_Game::fmt($pot));
    }

    /** Called when a new network is founded. */
    public static function reset() {
        delete_option(self::OPTION);
        delete_option(self::SECTOR_OPTION);
    }
}
