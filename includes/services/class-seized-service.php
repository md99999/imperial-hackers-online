<?php
/**
 * Seized Funds: every detection fine the Colonial Counter Hack Team collects goes into one pot,
 * kept in the team's vault in a fixed, far-off subnet. Any hacker can try to crack the vault
 * there: it costs turns and the odds of being caught are high, and getting caught adds another
 * fine to the pot. A hacker who gets in takes a share of the pot, never all of it, so it keeps
 * growing for the next one.
 */
if (!defined('ABSPATH')) exit;

class IH_Seized {
    const OPTION = 'ih_seized_funds';
    const VAULT_OPTION = 'ih_cht_vault';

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
    }

    /**
     * The subnet holding the vault: the one farthest by route from Aurelia Prime (subnet 001),
     * outside the Imperial Core. Picked once per network and remembered.
     */
    public static function vault_sector() {
        $id = (int) get_option(self::VAULT_OPTION, 0);
        if ($id > 0) return $id;
        $dist = IH_Pathfinder::distances(IH_Pathfinder::graph(), 1);
        if (!$dist) return 0;
        global $wpdb;
        $core = array_map('intval', (array) $wpdb->get_col('SELECT id FROM ' . IH_DB::t('sectors') . ' WHERE is_core = 1'));
        $core = array_flip($core);
        $best = 0; $far = -1;
        foreach ($dist as $sid => $d) {
            if (isset($core[$sid])) continue;
            // Farthest wins; on a tie the lower number, so the choice is stable.
            if ($d > $far || ($d === $far && $sid < $best)) { $best = (int) $sid; $far = $d; }
        }
        if ($best) update_option(self::VAULT_OPTION, $best, false);
        return $best;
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
        IH_Log::news('hack', sprintf('%s cracked the Colonial Counter Hack Team vault and walked off with %s credits of Seized Funds! %s credits are left inside.',
            $p->alias_name, IH_Game::fmt($take), IH_Game::fmt(self::pot())));
        return sprintf('You cracked the Colonial Counter Hack Team vault and took %s credits of Seized Funds! (+25 experience) %s credits are left for the next hacker.',
            IH_Game::fmt($take), IH_Game::fmt(self::pot()));
    }
}
