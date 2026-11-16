<?php
/**
 * Seized Funds: every detection fine the Colonial Counter Hack Team collects goes into one pot,
 * kept in the team's vault, hidden in a secret subnet (only its region is known). Any hacker who
 * finds it can try to crack it: it costs turns and the odds of being caught are high, and getting caught adds another
 * fine to the pot. A hacker who gets in takes a share of the pot, never all of it, so it keeps
 * growing for the next one.
 */
if (!defined('ABSPATH')) exit;

class IH_Seized {
    const OPTION = 'ih_seized_funds';
    // Renamed in 0.9.5, when the vault went into hiding: the old public location is simply dropped.
    const VAULT_OPTION = 'ih_cht_hidden_vault';

    /**
     * The seed: the Imperium keeps at least this much in the vault, so there is always something
     * to win, from the day a network is founded. A payout never leaves less than this inside.
     */
    public static function seed() {
        return max(0, (int) IH_Settings::get('vault_seed'));
    }

    public static function pot() {
        return max(self::seed(), (int) get_option(self::OPTION, 0));
    }

    public static function add($credits) {
        $credits = (int) $credits;
        if ($credits <= 0) return;
        // Kept in a BIGINT-sized PHP int; capped well below anything that could overflow.
        update_option(self::OPTION, (string) min(PHP_INT_MAX >> 1, self::pot() + $credits), false);
    }

    /**
     * When the Federal Security Forces or a Colonial Counter Hack Team group take a computer down,
     * they also confiscate a share of the credits on hand, which goes into the vault.
     * @return int credits seized
     */
    public static function confiscate($p) {
        $take = (int) floor((int) $p->credits * min(100, max(0, (int) IH_Settings::get('takedown_seize_percent'))) / 100);
        if ($take <= 0) return 0;
        IH_Player::add($p, ['credits' => -$take]);
        self::add($take);
        return $take;
    }

    /** The line to add to a takedown report, or '' when nothing was taken. */
    public static function confiscate_message($taken) {
        return $taken > 0 ? sprintf('They also confiscate %s of your credits, which go into the Seized Funds.', IH_Game::fmt($taken)) : '';
    }

    /** Called when a new network is founded: the pot and the vault start over. */
    public static function reset() {
        delete_option(self::OPTION);
        delete_option(self::VAULT_OPTION);
        delete_option('ih_cht_vault');
    }

    /**
     * The subnet holding the vault: a random subnet outside the Imperial Core, kept secret. Hackers
     * find it by routing in; only its region is given away. It moves each time it is cracked.
     */
    public static function vault_sector() {
        $id = (int) get_option(self::VAULT_OPTION, 0);
        return $id > 0 ? $id : self::relocate();
    }

    /** Hides the vault in a new random subnet outside the Core (never the one it was in). */
    public static function relocate() {
        global $wpdb;
        $old = (int) get_option(self::VAULT_OPTION, 0);
        $id = (int) $wpdb->get_var($wpdb->prepare(
            'SELECT id FROM ' . IH_DB::t('sectors') . ' WHERE is_core = 0 AND id <> %d ORDER BY RAND() LIMIT 1', $old
        ));
        if ($id) update_option(self::VAULT_OPTION, $id, false);
        return $id;
    }

    /** The region the vault is hidden in: the only clue the game gives. */
    public static function region() {
        global $wpdb;
        $id = self::vault_sector();
        return $id ? (string) $wpdb->get_var($wpdb->prepare('SELECT nebula FROM ' . IH_DB::t('sectors') . ' WHERE id = %d', $id)) : '';
    }

    public static function is_vault_sector($sector_id) {
        return (int) $sector_id > 0 && (int) $sector_id === self::vault_sector();
    }

    /**
     * Tries to crack the vault. Throws when the attempt is not possible (no turns are spent then).
     * @return string what happened
     */
    public static function crack($p) {
        if (!self::is_vault_sector($p->sector_id)) throw new IH_Game_Exception('The Colonial Counter Hack Team vault is not in this subnet.');
        if ((int) $p->landed_planet_id || (int) $p->docked_port_id) throw new IH_Game_Exception('Leave the building or system first.');
        $pot = self::pot();
        if ($pot <= 0) throw new IH_Game_Exception('The vault is empty. It is not worth the risk yet.');
        IH_Player::spend_turns($p, max(1, (int) IH_Settings::get('vault_turn_cost')));

        if (mt_rand(1, 100) <= min(95, max(0, (int) IH_Settings::get('vault_detect_chance')))) {
            $fine = min((int) $p->credits, max(25, (int) round((int) $p->credits * max(0, (int) IH_Settings::get('vault_fine_percent')) / 100)));
            if ($fine > 0) IH_Player::add($p, ['credits' => -$fine]);
            self::add($fine);
            $pot_burned = (int) $p->shield_points > 1;
            if ($pot_burned) IH_Player::add($p, ['shield_points' => -1]);
            IH_Log::news('caught', sprintf('%s was caught trying to crack the Colonial Counter Hack Team vault. Their %s credit fine went into the Seized Funds, now %s.',
                $p->alias_name, IH_Game::fmt($fine), IH_Game::fmt(self::pot())));
            return sprintf('The vault\'s defences caught you. You were kicked off and fined %s credits%s, which went straight into the Seized Funds (now %s credits). Better luck next time.',
                IH_Game::fmt($fine), $pot_burned ? ' and a honeypot' : '', IH_Game::fmt(self::pot()));
        }

        $take = (int) floor($pot * min(100, max(1, (int) IH_Settings::get('vault_payout_percent'))) / 100);
        update_option(self::OPTION, (string) max(self::seed(), $pot - $take), false);
        IH_Player::add($p, ['credits' => $take, 'experience' => 25]);
        self::relocate();
        IH_Log::news('hack', sprintf('%s cracked the Colonial Counter Hack Team vault and walked off with %s credits of Seized Funds! The team has moved the vault, with %s credits still inside, to a new hiding place somewhere in %s.',
            $p->alias_name, IH_Game::fmt($take), IH_Game::fmt(self::pot()), self::region()));
        return sprintf('You cracked the Colonial Counter Hack Team vault and took %s credits of Seized Funds! (+25 experience) The team is already moving the vault and its last %s credits to a new hiding place.',
            IH_Game::fmt($take), IH_Game::fmt(self::pot()));
    }
}
