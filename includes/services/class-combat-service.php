<?php
if (!defined('ABSPATH')) exit;

/**
 * Security-force combat, deployed defences, subnet-entry encounters and Federal Security
 * Forces raids.
 *
 * Deployed defences in a subnet (the fleets table) are of two kinds. A group with an owner is a
 * hacker's honeypot field, and fighter_count is its honeypots: hackers hold subnets with decoys,
 * never with security bots, which go to buildings only. A group without an owner is a Colonial
 * Defenders division, and fighter_count is its security bots.
 *
 * Honeypots (the engine's shield points) are decoys: an attack spends itself on them first,
 * because it is chasing a fake target, before it ever reaches the real security bots.
 */
class IH_Combat {

    /**
     * Resolves one engagement. Attacking security bots first waste themselves on honeypots,
     * then trade blows with the defending security bots. Each side is weighted by its odds and
     * a +/-15% luck roll.
     *
     * @return array att_lost, def_fighters_lost, def_shields_lost, destroyed
     */
    public static function resolve($att, $att_odds, $def_fighters, $def_shields, $def_odds) {
        $att = max(0, (int) $att);
        $def_fighters = max(0, (int) $def_fighters);
        $def_shields = max(0, (int) $def_shields);
        $a_unit = $att_odds * IH_Game::rand(85, 115) / 100;
        $d_unit = $def_odds * IH_Game::rand(85, 115) / 100;

        $strength = $att * $a_unit;
        $shield_hit = min($def_shields, $strength);
        $strength -= $shield_hit;
        $defense = $def_fighters * $d_unit;

        if ($strength > $defense) {
            return [
                'att_lost' => min($att, (int) ceil(($shield_hit + $defense) / $a_unit)),
                'def_fighters_lost' => $def_fighters,
                'def_shields_lost' => $def_shields,
                'destroyed' => true,
            ];
        }
        return [
            'att_lost' => $att,
            'def_fighters_lost' => min($def_fighters, (int) floor($strength / $d_unit)),
            'def_shields_lost' => (int) floor($shield_hit),
            'destroyed' => false,
        ];
    }

    /**
     * Commits security bots from the Room, up to what the computer can run. The bots are taken from
     * the Room atomically here and the survivors are handed back by return_survivors(), so two attacks
     * fired at once can never both commit the same bots.
     */
    private static function prepare_attack($p, $fighters) {
        if (IH_Game::is_core($p->sector_id)) throw new IH_Game_Exception('Attacks are forbidden in the Imperial Core.');
        $fighters = (int) $fighters;
        if ($fighters <= 0) throw new IH_Game_Exception('Commit at least one security bot.');
        list($usable) = IH_Player::defense($p);
        if ($fighters > $usable) {
            throw new IH_Game_Exception(sprintf('Your computer can direct %s security bots (your Room holds %s, and a %s runs up to %s).',
                esc_html(IH_Game::fmt($usable)), esc_html(IH_Game::fmt($p->fighters)), esc_html(IH_Player::ship($p)['name']), esc_html(IH_Game::fmt(IH_Player::ship($p)['max_fighters']))));
        }
        IH_Player::spend_turns($p, (int) IH_Settings::get('attack_turn_cost'));
        try {
            IH_Player::take($p, ['fighters' => $fighters], sprintf('You do not have %s security bots in your Room.', IH_Game::fmt($fighters)));
        } catch (IH_Game_Exception $e) {
            IH_Player::add($p, ['turns_remaining' => (int) IH_Settings::get('attack_turn_cost')]);
            throw $e;
        }
        return $fighters;
    }

    /** The bots committed by prepare_attack() that came through the fight, back to the Room. */
    private static function survivors($committed, $lost) {
        return max(0, (int) $committed - (int) $lost);
    }

    public static function attack_player($p, $target_id, $fighters) {
        $target = IH_Player::get($target_id);
        if (!$target || (int) $target->id === (int) $p->id || (int) $target->sector_id !== (int) $p->sector_id || (int) $target->landed_planet_id) {
            throw new IH_Game_Exception('That computer is not in this subnet.');
        }
        if (IH_Teams::mates($p, $target)) throw new IH_Game_Exception('You cannot attack a crewmate.');
        $fighters = self::prepare_attack($p, $fighters);

        // A computer in a subnet is defended by its honeypots alone.
        $r = self::resolve($fighters, IH_Player::ship($p)['off'], 0, IH_Player::honeypots($target), IH_Player::ship($target)['def']);
        IH_Player::add($p, ['fighters' => self::survivors($fighters, $r['att_lost']), 'experience' => (int) ceil($r['def_shields_lost'] / 10)]);
        IH_Player::add($target, ['shield_points' => -$r['def_shields_lost']]);

        $summary = sprintf('You lost %s security bots. %s lost %s honeypots.',
            IH_Game::fmt($r['att_lost']), $target->alias_name, IH_Game::fmt($r['def_shields_lost']));

        if ($r['destroyed']) {
            if ((int) $p->team_id) IH_Teams::award_medal($p->team_id);
            IH_Player::add($p, [
                'kills' => 1,
                'experience' => 50 + (int) ($target->experience / 20),
                'alignment' => (int) $target->alignment >= 0 ? -25 : 25,
            ]);
            $loot = self::loot($p, $target);
            IH_Player::destroy($target, sprintf('Taken down by %s in subnet %s.%s', $p->alias_name, IH_Game::subnet($p->sector_id),
                $loot ? ' They took ' . $loot . '.' : ''));
            return $summary . sprintf(' %s\'s computer crashes for good. Blue screen!', $target->alias_name)
                . ($loot ? ' You loot ' . $loot . '.' : '');
        }
        IH_Log::news('combat', sprintf('%s attacked %s in subnet %s; both computers survived the exchange.',
            $p->alias_name, $target->alias_name, IH_Game::subnet($p->sector_id)));
        IH_Messages::system($target->id, 'You were attacked', sprintf(
            '%s attacked you in subnet %s. Your honeypots took the hit: you lost %s of them; they lost %s security bots.',
            $p->alias_name, IH_Game::subnet($p->sector_id), IH_Game::fmt($r['def_shields_lost']), IH_Game::fmt($r['att_lost'])
        ));
        return $summary . ' Their computer survived.';
    }

    /**
     * Going further than Barons: the winner of a hacker-against-hacker fight takes a share of the
     * loser's credits on hand and of the data in their storage, as far as the winner's free storage
     * allows. Credits in vaults are out of reach. Called before the loser's computer is destroyed.
     *
     * @return string what was taken, for the messages, or '' for nothing
     */
    private static function loot($p, $target) {
        $pct = max(0, min(100, (int) IH_Settings::get('loot_percent'))) / 100;
        if ($pct <= 0) return '';
        $taken = [];
        $credits = (int) floor((int) $target->credits * $pct);
        $deltas_p = [];
        $deltas_t = [];
        if ($credits > 0) {
            $deltas_p['credits'] = $credits;
            $deltas_t['credits'] = -$credits;
            $taken[] = IH_Game::fmt($credits) . ' credits';
        }
        $room = IH_Player::holds_free($p);
        foreach (array_keys(IH_Game::COMMODITIES) as $key) {
            $n = min($room, (int) floor((int) $target->$key * $pct));
            if ($n < 1) continue;
            $room -= $n;
            $deltas_p[$key] = $n;
            $deltas_t[$key] = -$n;
            $taken[] = IH_Game::fmt($n) . ' datacrons of ' . IH_Game::label($key);
        }
        if (!$taken) return '';
        IH_Player::add($target, $deltas_t);
        IH_Player::add($p, $deltas_p);
        return implode(', ', $taken);
    }

    public static function fleets_in_sector($sector_id) {
        global $wpdb;
        return IH_DB::results($wpdb->prepare('SELECT * FROM %i WHERE sector_id = %d AND fighter_count > 0 ORDER BY id', IH_DB::t('fleets'), $sector_id));
    }

    /** Your own honeypots, or your crew's. */
    public static function fleet_is_friendly($p, $fleet) {
        if ((int) $fleet->owner_player_id <= 0) return false;
        if ((int) $fleet->owner_player_id === (int) $p->id) return true;
        return (int) $p->team_id > 0 && (int) $fleet->team_id === (int) $p->team_id;
    }

    public static function fleet_owner_label($fleet) {
        return (int) $fleet->owner_player_id ? IH_Player::name($fleet->owner_player_id) : IH_Factions::name($fleet->faction);
    }

    public static function fleet_odds($fleet) {
        if ((int) $fleet->owner_player_id) return 1.0;
        $f = IH_Factions::get($fleet->faction);
        return $f ? $f['odds'] : 1.0;
    }

    private static function reduce_fleet($fleet, $lost) {
        global $wpdb;
        $left = max(0, (int) $fleet->fighter_count - (int) $lost);
        if ($left === 0) {
            IH_DB::delete(IH_DB::t('fleets'), ['id' => $fleet->id]);
        } else {
            IH_DB::update(IH_DB::t('fleets'), ['fighter_count' => $left], ['id' => $fleet->id]);
        }
        return $left;
    }

    public static function attack_fleet($p, $fleet_id, $fighters) {
        global $wpdb;
        $fleet = IH_DB::row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', IH_DB::t('fleets'), $fleet_id));
        if (!$fleet || (int) $fleet->sector_id !== (int) $p->sector_id) throw new IH_Game_Exception('Those defences are not in this subnet.');
        if (self::fleet_is_friendly($p, $fleet)) throw new IH_Game_Exception('Those honeypots are yours or your crew\'s.');
        $fighters = self::prepare_attack($p, $fighters);

        $owner = self::fleet_owner_label($fleet);
        $pots = self::is_honeypot_field($fleet);
        // A honeypot field soaks up the attack decoy by decoy; a Colonial Counter Hack Team division fights back.
        $r = $pots
            ? self::resolve($fighters, IH_Player::ship($p)['off'], 0, $fleet->fighter_count, 1.0)
            : self::resolve($fighters, IH_Player::ship($p)['off'], $fleet->fighter_count, 0, self::fleet_odds($fleet));
        $killed = $pots ? $r['def_shields_lost'] : $r['def_fighters_lost'];
        $left = self::reduce_fleet($fleet, $killed);
        $deltas = ['fighters' => self::survivors($fighters, $r['att_lost']), 'experience' => (int) ceil($killed / 10)];
        $msg = $pots
            ? sprintf('You lost %s security bots and burned through %s of %s\'s honeypots.', IH_Game::fmt($r['att_lost']), IH_Game::fmt($killed), $owner)
            : sprintf('You lost %s security bots and knocked out %s of %s.', IH_Game::fmt($r['att_lost']), IH_Game::fmt($killed), $owner);

        if (!(int) $fleet->owner_player_id) {
            $faction = IH_Factions::get($fleet->faction);
            if ($faction && $killed > 0) {
                $bounty = $killed * $faction['bounty'];
                $deltas['credits'] = $bounty;
                $deltas['alignment'] = $faction['alignment'] * max(1, (int) round($killed / 50));
                if ($bounty) $msg .= sprintf(' The Imperium Hackers Group pays a bounty of %s credits.', IH_Game::fmt($bounty));
                if ($faction['alignment'] < 0) $msg .= ' The Imperium frowns on attacking harmless researchers.';
            }
        } else {
            IH_Messages::system($fleet->owner_player_id, 'Honeypots attacked', sprintf(
                '%s attacked your honeypots in subnet %s and burned through %s of them. %s remain.',
                $p->alias_name, IH_Game::subnet($p->sector_id), IH_Game::fmt($killed), IH_Game::fmt($left)
            ));
        }
        IH_Player::add($p, $deltas);
        if ($left === 0) {
            $msg .= ' The subnet is clear.';
            if (!(int) $fleet->owner_player_id && $killed >= 50) {
                IH_Log::news('combat', sprintf('%s broke a %s defence group of %s in subnet %s.',
                    $p->alias_name, $owner, IH_Game::fmt($killed), IH_Game::subnet($p->sector_id)));
            }
        }
        return $msg;
    }

    public static function attack_planet($p, $planet_id, $fighters) {
        $planet = IH_Planets::get($planet_id);
        if (!$planet || (int) $planet->sector_id !== (int) $p->sector_id) throw new IH_Game_Exception('That building is not in this subnet.');
        if ($planet->planet_class === IH_Planets::CROWN_WORLD) throw new IH_Game_Exception('Attacking Aurelia Prime would bring the whole Imperium Hackers Group down on you.');
        if (IH_Planets::is_friendly($p, $planet)) throw new IH_Game_Exception('That building is yours.');
        if ((int) $planet->fighters === 0) throw new IH_Game_Exception('The building has no security bots. Enter it and claim it.');
        $fighters = self::prepare_attack($p, $fighters);

        global $wpdb;
        $siege = IH_Planets::siege_start($planet);
        $r = self::resolve($fighters, IH_Player::ship($p)['off'], $planet->fighters, $planet->shield_points, IH_Planets::defense_odds($planet));
        // Relative, not absolute: bots the owner assigns while the fight runs must not be wiped out by
        // a write of numbers read before it began.
        IH_DB::query($wpdb->prepare(
            'UPDATE %i SET fighters = GREATEST(CAST(fighters AS SIGNED) - %d, 0),
             shield_points = GREATEST(CAST(shield_points AS SIGNED) - %d, 0) WHERE id = %d', IH_DB::t('planets'),
            (int) $r['def_fighters_lost'], (int) $r['def_shields_lost'], $planet->id
        ));
        $after = IH_Planets::get($planet->id);
        $left = $after ? (int) $after->fighters : 0;
        $pots = $after ? (int) $after->shield_points : 0;
        IH_Player::add($p, ['fighters' => self::survivors($fighters, $r['att_lost']), 'experience' => (int) ceil($r['def_fighters_lost'] / 10)]);

        $msg = sprintf('You lost %s security bots. The building lost %s honeypots and %s security bots (%s remain).',
            IH_Game::fmt($r['att_lost']), IH_Game::fmt($r['def_shields_lost']), IH_Game::fmt($r['def_fighters_lost']), IH_Game::fmt($left));
        $owned = (int) $planet->owner_player_id;
        $ends = $owned ? IH_Planets::siege_ends($planet) : 0;
        if ($left === 0) {
            $msg .= ($owned && current_time('timestamp') < $ends)
                ? sprintf(' Its defences are down, but the building is under siege: you can enter and claim it from %s if they are still down.', date_i18n('M j, g:i a', $ends))
                : ' Its defences are down. Enter and claim it!';
            IH_Log::news('combat', sprintf('%s broke the defences of %s in subnet %s.',
                $p->alias_name, $planet->planet_name, IH_Game::subnet($planet->sector_id)));
        }
        if ((int) $planet->owner_player_id) {
            IH_Messages::system($planet->owner_player_id, 'Building under attack', sprintf(
                '%s attacked %s in subnet %s. %s security bots and %s honeypots remain.%s', $p->alias_name, $planet->planet_name,
                IH_Game::subnet($planet->sector_id), IH_Game::fmt($left), IH_Game::fmt($pots),
                $siege ? sprintf(' The building is under siege: it cannot be claimed before %s, so you have until then to reinforce it.', date_i18n('M j, g:i a', $ends)) : ''
            ));
        }
        return $msg;
    }

    /**
     * Called after a computer arrives in a subnet: offensive defence groups and counter-hack
     * hack-back systems fire.
     * @return string[] messages; $p->destroyed is set when the computer did not survive.
     */
    public static function sector_entry($p) {
        $p->destroyed = false;
        if (IH_Game::is_core($p->sector_id)) return [];
        $msgs = [];
        $ship = IH_Player::ship($p);

        foreach (self::fleets_in_sector($p->sector_id) as $fleet) {
            if ($fleet->fleet_mode !== 'offensive' || self::fleet_is_friendly($p, $fleet)) continue;
            $owner = self::fleet_owner_label($fleet);
            $field = self::is_honeypot_field($fleet);
            $r = self::resolve($fleet->fighter_count, self::fleet_odds($fleet), 0, IH_Player::honeypots($p), $ship['def']);
            IH_Player::add($p, ['shield_points' => -$r['def_shields_lost']]);
            // A field's decoys burn out one for one with the intruder's honeypots they tangle with.
            if ($field) self::reduce_fleet($fleet, $r['def_shields_lost']);
            $msgs[] = $field
                ? sprintf('You route straight into %s\'s field of %s honeypots! Their decoys tangle with yours, and your honeypots soak up %s of the trap.',
                    $owner, IH_Game::fmt($fleet->fighter_count), IH_Game::fmt($r['def_shields_lost']))
                : sprintf('%s %s security bots attack! Your honeypots soak up %s of the attack.',
                    IH_Game::fmt($fleet->fighter_count), $owner, IH_Game::fmt($r['def_shields_lost']));
            if ($field) {
                IH_Messages::system($fleet->owner_player_id, 'Honeypots sprung', sprintf(
                    '%s routed into your honeypots in subnet %s, which burned through %s of their honeypots.%s',
                    $p->alias_name, IH_Game::subnet($p->sector_id), IH_Game::fmt($r['def_shields_lost']),
                    $r['destroyed'] ? ' Their computer went down.' : ''
                ));
            }
            if ($r['destroyed']) {
                // Only the law and the Counter Hack Team confiscate; a rival's honeypot field does not.
                $seized = $field ? 0 : IH_Seized::confiscate($p);
                if ($seized) $msgs[] = IH_Seized::confiscate_message($seized);
                IH_Player::destroy($p, $field
                    ? sprintf('Taken down by %s\'s honeypots in subnet %s.', $owner, IH_Game::subnet($p->sector_id))
                    : sprintf('Taken down by %s security bots in subnet %s.', $owner, IH_Game::subnet($p->sector_id)));
                $msgs[] = 'Your computer has been taken down! You slip away and head back to Aurelia...';
                $p->destroyed = true;
                return $msgs;
            }
        }

        foreach (IH_Planets::in_sector($p->sector_id) as $planet) {
            if ((int) $planet->bastion_level < 3 || !IH_Planets::is_hostile($p, $planet)) continue;
            $shot = 100 * ((int) $planet->bastion_level - 2);
            $shields = min(IH_Player::honeypots($p), $shot);
            IH_Player::add($p, ['shield_points' => -$shields]);
            $msgs[] = sprintf('The hack-back system at %s fires! Your honeypots soak up %s of the shot.', $planet->planet_name, IH_Game::fmt($shields));
            if ($shot - $shields > 0) {
                IH_Player::destroy($p, sprintf('Taken down by the hack-back system at %s in subnet %s.', $planet->planet_name, IH_Game::subnet($p->sector_id)));
                $msgs[] = 'Your computer has been taken down! You slip away and head back to Aurelia...';
                $p->destroyed = true;
                return $msgs;
            }
        }
        return $msgs;
    }

    /**
     * Federal Security Forces raids. You are the raider now, so the law comes looking for you:
     * outside the Imperial Core, every route hop and every connection can draw a raid, more often
     * the further you are from Aurelia.
     *
     * 1. Honeypots decide whether they find you. Each is a decoy sending the raid after a fake
     *    computer; the more you have against the raid's strength, the better the chance to slip
     *    away untouched. Escaping uses some of them up.
     * 2. If they find you, the remaining honeypots are all that stands between them and your
     *    computer: enough of them and the raid wears itself out on decoys; too few and your
     *    computer is seized, with the same losses as any computer loss. Security bots never
     *    defend a computer in a subnet; they are for buildings.
     *
     * @return string[] messages; $p->destroyed is set when the computer was seized.
     */
    public static function raid($p) {
        $p->destroyed = !empty($p->destroyed);
        if ($p->destroyed || IH_Game::is_core($p->sector_id)) return [];
        $chance = max(0, (int) IH_Settings::get('raid_chance'));
        if ($chance === 0) return [];

        $dist = IH_Pathfinder::distances(null, 1);
        $hops = isset($dist[(int) $p->sector_id]) ? (int) $dist[(int) $p->sector_id] : 10;
        // The base chance at the edge of the Core, rising by a tenth of itself every hop further out.
        $odds = $chance * (1 + 0.1 * max(0, $hops - 1));
        if (IH_Game::rand(1, 1000) > (int) round($odds * 10)) return [];

        $scale = max(0, (int) IH_Settings::get('raid_strength_percent')) / 100;
        $strength = max(5, (int) round(IH_Game::rand(10, 20 + 5 * $hops) * $scale));
        $pots = IH_Player::honeypots($p);
        $where = IH_Game::subnet($p->sector_id);
        $msgs = [sprintf('Federal Security Forces raid! A team of %s agents is tracing you in subnet %s.', IH_Game::fmt($strength), $where)];

        $escape = $pots > 0 ? min(0.9, $pots / ($pots + $strength)) : 0;
        if ($escape > 0 && IH_Game::chance() < $escape) {
            $used = min($pots, max(1, (int) round($strength * IH_Game::rand(10, 30) / 100)));
            IH_Player::add($p, ['shield_points' => -$used, 'experience' => 2]);
            $msgs[] = sprintf('Your honeypots send them chasing ghosts. You slip away untouched, burning %s honeypots. (+2 experience)', IH_Game::fmt($used));
            return $msgs;
        }

        $r = self::resolve($strength, 1.0, 0, $pots, IH_Player::ship($p)['def']);
        IH_Player::add($p, ['shield_points' => -$r['def_shields_lost']]);
        if ($r['destroyed']) {
            $seized = IH_Seized::confiscate($p);
            IH_Player::destroy($p, sprintf('Seized in a Federal Security Forces raid in subnet %s.', $where));
            $msgs[] = $pots > 0
                ? 'They see through your honeypots, burn through the rest and seize your computer!'
                : 'With no honeypots to throw them off, they find you and seize your computer!';
            if ($seized) $msgs[] = IH_Seized::confiscate_message($seized);
            $msgs[] = 'You slip away and head back to Aurelia...';
            // Static string; flashes are escaped with esc_html() in IH_UI::render_flashes().
            $msgs[] = 'How do you expect to be a Imperial Hacker if you get caught!';
            $p->destroyed = true;
            return $msgs;
        }
        $exp = 5 + (int) ceil($strength / 10);
        IH_Player::add($p, ['experience' => $exp]);
        $msgs[] = sprintf('They find you, but the raid wears itself out on your honeypots. You burn %s of them. (+%d experience)',
            IH_Game::fmt($r['def_shields_lost']), $exp);
        if ($strength >= 50) {
            IH_Log::news('raid', sprintf('%s fought off a Federal Security Forces raid in subnet %s.',
                $p->alias_name, $where));
        }
        return $msgs;
    }

    /**
     * Defence guidance. Every figure comes from the formulas the fights themselves use: luck can
     * add 15% to an attack, so "enough" means beating the attack at its luckiest.
     */
    const LUCK = 1.15;

    /** The strongest Federal Security Forces raid at this many hops from Aurelia. */
    public static function raid_max($hops) {
        $scale = max(0, (int) IH_Settings::get('raid_strength_percent')) / 100;
        return max(5, (int) round((20 + 5 * max(1, (int) $hops)) * $scale));
    }

    /** Honeypots that outlast the strongest raid at this distance, if it finds you. */
    public static function honeypots_for_raid($hops) {
        return (int) ceil(self::raid_max($hops) * self::LUCK) + 1;
    }

    /**
     * Honeypots to carry for a route, building on the route risk reading. It covers the worst single
     * thing the route can throw at the computer (the strongest raid at its furthest point, the
     * largest hostile offensive defence group on it, or the hardest-hitting hack-back system),
     * plus half again for the honeypots burned slipping past raids and encounters on the way.
     * Like the risk reading it never says what the danger is or where.
     *
     * @return int 0 for a route that stays in the Imperial Core
     */
    public static function honeypots_for_route($p, array $path) {
        $ahead = array_map('intval', array_slice($path, 1));
        $ahead = array_values(array_filter($ahead, function ($s) { return !IH_Game::is_core($s); }));
        if (!$ahead) return 0;
        $dist = IH_Pathfinder::distances(null, 1);
        $worst = 0;
        foreach ($ahead as $sector) {
            $worst = max($worst, self::raid_max(isset($dist[$sector]) ? (int) $dist[$sector] : 10));
            foreach (self::fleets_in_sector($sector) as $fleet) {
                if ($fleet->fleet_mode !== 'offensive' || self::fleet_is_friendly($p, $fleet)) continue;
                $worst = max($worst, (int) ceil($fleet->fighter_count * self::fleet_odds($fleet)));
            }
            foreach (IH_Planets::in_sector($sector) as $planet) {
                if ((int) $planet->bastion_level >= 3 && IH_Planets::is_hostile($p, $planet)) {
                    $worst = max($worst, (int) ((100 * ((int) $planet->bastion_level - 2)) / self::LUCK));
                }
            }
        }
        $need = (int) ceil($worst * self::LUCK) + 1;
        return (int) (ceil($need * 1.5 / 10) * 10);
    }

    /**
     * The largest attack a building is sure to hold off: attack strength (security bots times the
     * attacking computer's attack rating) it beats even at the attacker's luckiest and its own
     * unluckiest. Honeypots soak strength one for one; security bots count with the Security
     * Stack's odds.
     */
    public static function building_holds($planet) {
        $guard = (int) $planet->shield_points + (int) $planet->fighters * IH_Planets::defense_odds($planet) * 0.85;
        return max(0, (int) floor($guard / self::LUCK));
    }

    /** Security bots a building needs, on top of its honeypots, to hold off an attack of this strength. */
    public static function forces_to_hold($strength, $level, $honeypots = 0) {
        $left = $strength * self::LUCK - $honeypots;
        if ($left <= 0) return 0;
        return (int) ceil($left / ((1 + 0.25 * (int) $level) * 0.85));
    }

    /**
     * Ratings: the defence guidance as a word rather than a number, levels 0-4 like the route risk.
     * Each returns ['level', 'label', 'value'], value being the figure the rating is read from.
     */
    const DEFENCE_LABELS = [0 => 'Exposed', 1 => 'Light', 2 => 'Solid', 3 => 'Hardened', 4 => 'Fortified'];
    const OFFENCE_LABELS = [0 => 'Weak', 1 => 'Moderate', 2 => 'Strong', 3 => 'Heavy', 4 => 'Overwhelming'];
    const MATCHUP_LABELS = [0 => 'Outmatched', 1 => 'Even', 2 => 'Favoured', 3 => 'Overwhelming'];

    /** A computer's defence, read from how far from Aurelia its honeypots outlast the strongest raid. */
    public static function defence_rating($honeypots) {
        $honeypots = (int) $honeypots;
        $level = 0;
        foreach ([1 => 1, 2 => 6, 3 => 16, 4 => 31] as $l => $hops) {
            if ($honeypots >= self::honeypots_for_raid($hops)) $level = $l;
        }
        return ['level' => $level, 'label' => self::DEFENCE_LABELS[$level], 'value' => $honeypots];
    }

    /** The strongest attack a hacker can make: security bots the computer directs times its attack rating. */
    public static function offence_strength($p) {
        list($forces) = IH_Player::defense($p);
        return (int) floor($forces * IH_Player::ship($p)['off']);
    }

    public static function offence_rating($p) {
        $strength = self::offence_strength($p);
        $level = 0;
        foreach ([1 => 500, 2 => 2501, 3 => 14001, 4 => 30001] as $l => $min) {
            if ($strength >= $min) $level = $l;
        }
        return ['level' => $level, 'label' => self::OFFENCE_LABELS[$level], 'value' => $strength];
    }

    /**
     * Your offence against a rival computer's honeypots. Outmatched: even your luckiest full attack
     * cannot get through. Even: it comes down to luck. Favoured: your unluckiest full attack gets
     * through. Overwhelming: with twice that to spare.
     */
    public static function matchup_rating($p, $target) {
        $strength = self::offence_strength($p);
        $pots = IH_Player::honeypots($target);
        if ($strength * self::LUCK <= $pots) $level = 0;
        elseif ($strength * 0.85 <= $pots) $level = 1;
        elseif ($strength * 0.85 <= 2 * $pots) $level = 2;
        else $level = 3;
        return ['level' => $level, 'label' => self::MATCHUP_LABELS[$level], 'value' => $strength];
    }

    /** A building's defence, read from the attacks in the guide that it holds off. */
    public static function building_rating($planet) {
        $holds = self::building_holds($planet);
        $level = 0;
        foreach ([1 => 1000, 2 => 2500, 3 => 14000, 4 => 30000] as $l => $attack) {
            if ($holds >= $attack) $level = $l;
        }
        return ['level' => $level, 'label' => self::DEFENCE_LABELS[$level], 'value' => $holds];
    }

    /** The Colonial Counter Hack Team's defensive tools: what spots a hacker on a connection or a route hop. */
    const DEFENSIVE_TOOLS = ['an Intrusion Detection Sentinel', 'a Packet Sniffer', 'a SIEM Correlator', 'a Canary Token',
        'an EDR Agent', 'a Log Watcher', 'a Honeytoken Tripwire', 'a Deep Packet Inspector'];

    /**
     * Blue team detection. Outside the Imperial Core, a connection or a route hop can trip one of the
     * Colonial Counter Hack Team's defensive tools. The hacker is kicked off at once: the turn already spent
     * is lost, nothing is gained, a fine comes off the credits on hand, and one honeypot is burned
     * (never the last one).
     *
     * @param int $sector the subnet being entered or connected in
     * @param string $what 'connect' or 'route'
     * @return string the message to show, or '' when nobody noticed
     */
    public static function detect($p, $sector, $what, $extra = 0, $note = '') {
        $chance = (IH_Game::is_core($sector) ? 0 : max(0, (int) IH_Settings::get('detect_chance'))) + max(0, (int) $extra);
        $chance = min(80, $chance);
        if ($chance <= 0 || IH_Game::rand(1, 100) > $chance) return '';
        $fine = min((int) $p->credits, max(25, (int) round((int) $p->credits * max(0, (int) IH_Settings::get('detect_penalty_percent')) / 100)));
        if ($fine > 0) IH_Player::add($p, ['credits' => -$fine]);
        IH_Seized::add($fine);   // fines build up the Seized Funds in the team's vault
        // They also burn one of your honeypots, but never your last one.
        $pot = (int) $p->shield_points > 1;
        if ($pot) IH_Player::add($p, ['shield_points' => -1]);
        $tool = self::DEFENSIVE_TOOLS[array_rand(self::DEFENSIVE_TOOLS)];
        $doing = $what === 'connect' ? 'you were kicked off' : sprintf('you were bounced back to subnet %s', IH_Game::subnet($p->sector_id));
        return sprintf('A Colonial Counter Hack Team defensive tool, %s, detected you in subnet %s: %s and lost %s credits%s.%s Better luck next time.',
            $tool, IH_Game::subnet($sector), $doing, IH_Game::fmt($fine), $pot ? ' and a honeypot' : '', $note !== '' ? ' ' . $note : '');
    }

    /** Whether a deployed group is a hacker's honeypot field rather than a Colonial Counter Hack Team division. */
    public static function is_honeypot_field($fleet) {
        return (int) $fleet->owner_player_id > 0;
    }

    /**
     * Deploys honeypots from the Room into the current subnet. Security bots only go to
     * buildings, so honeypots are how a hacker holds a subnet: a defensive field claims it (no one
     * else can deploy there until it is cleared), an offensive field also springs on every rival
     * computer that routes in, and can take it down if its own honeypots run out first.
     */
    public static function deploy($p, $qty, $mode) {
        global $wpdb;
        if (IH_Game::is_core($p->sector_id)) throw new IH_Game_Exception('Honeypots may not be deployed in the Imperial Core.');
        $qty = (int) $qty;
        if (!in_array($mode, ['offensive', 'defensive'], true)) $mode = 'defensive';
        if ($qty <= 0) throw new IH_Game_Exception('Enter a quantity greater than zero.');
        if ($qty > (int) $p->shield_points) throw new IH_Game_Exception(sprintf('You only have %s honeypots.', esc_html(IH_Game::fmt($p->shield_points))));
        $existing = null;
        foreach (self::fleets_in_sector($p->sector_id) as $fleet) {
            if (!self::fleet_is_friendly($p, $fleet)) throw new IH_Game_Exception('Hostile defences hold this subnet. Clear them first.');
            if ((int) $fleet->owner_player_id === (int) $p->id) $existing = $fleet;
        }
        // Atomic: honeypots deployed twice at once must not both come out of the same Room.
        IH_Player::take($p, ['shield_points' => $qty], sprintf('You do not have %s honeypots.', IH_Game::fmt($qty)));
        if ($existing) {
            IH_DB::query($wpdb->prepare(
                'UPDATE %i SET fighter_count = LEAST(GREATEST(CAST(fighter_count AS SIGNED) + %d, -2147483648), 2147483647), fleet_mode = %s WHERE id = %d',
                IH_DB::t('fleets'), $qty, $mode, $existing->id
            ));
        } else {
            IH_DB::insert(IH_DB::t('fleets'), [
                'faction' => '', 'owner_player_id' => $p->id, 'team_id' => (int) $p->team_id, 'sector_id' => $p->sector_id,
                'fighter_count' => $qty, 'fleet_mode' => $mode, 'created_at' => current_time('mysql'),
            ]);
        }
        if ($qty >= 100) {
            IH_Log::news('combat', sprintf('%s seeded subnet %s with %s %s honeypots.',
                $p->alias_name, IH_Game::subnet($p->sector_id), IH_Game::fmt($qty), $mode));
        }
        return sprintf('Deployed %s %s honeypots to hold subnet %s. %s',
            IH_Game::fmt($qty), $mode, IH_Game::subnet($p->sector_id),
            $mode === 'offensive' ? 'They will spring on any rival computer that routes in.' : 'They claim the subnet; rivals must clear them before deploying here.');
    }

    public static function recall($p, $fleet_id, $qty) {
        global $wpdb;
        $fleet = IH_DB::row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', IH_DB::t('fleets'), $fleet_id));
        if (!$fleet || (int) $fleet->sector_id !== (int) $p->sector_id || (int) $fleet->owner_player_id !== (int) $p->id) {
            throw new IH_Game_Exception('You have no honeypots here to take back.');
        }
        $qty = min((int) $qty, (int) $fleet->fighter_count);
        if ($qty <= 0) throw new IH_Game_Exception('Enter a quantity greater than zero.');
        // Atomic: the field gives up the honeypots before the Room gets them, so two recalls fired at
        // once cannot both take back the same field.
        $ok = IH_DB::query($wpdb->prepare(
            'UPDATE %i SET fighter_count = fighter_count - %d WHERE id = %d AND owner_player_id = %d AND fighter_count >= %d', IH_DB::t('fleets'),
            $qty, $fleet->id, $p->id, $qty
        ));
        if (!$ok) throw new IH_Game_Exception('Those honeypots have already been moved. Check the subnet and try again.');
        IH_DB::query($wpdb->prepare('DELETE FROM %i WHERE id = %d AND fighter_count <= 0', IH_DB::t('fleets'), $fleet->id));
        IH_Player::add($p, ['shield_points' => $qty]);
        return sprintf('Took back %s honeypots.', IH_Game::fmt($qty));
    }

    /**
     * Hostile defences (honeypots or Colonial Counter Hack Team security bots) deployed in each of the given subnets, in one query rather than one
     * per subnet. Hostile means not yours or your crew's, the same test fleet_is_friendly() applies to one group.
     *
     * @return array [sector_id => security bots]
     */
    public static function hostiles_by_sector($p, array $sectors) {
        global $wpdb;
        $sectors = array_values(array_unique(array_map('intval', $sectors)));
        if (!$sectors) return [];
        $args = array_merge([IH_DB::t('fleets')], $sectors, [(int) $p->id, (int) $p->team_id, (int) $p->team_id]);
        $rows = IH_DB::results($wpdb->prepare(
            'SELECT sector_id, SUM(fighter_count) total FROM %i WHERE fighter_count > 0 AND sector_id IN ('
                . implode(',', array_fill(0, count($sectors), '%d'))
                . ') AND NOT (owner_player_id = %d OR (owner_player_id > 0 AND %d > 0 AND team_id = %d)) GROUP BY sector_id',
            $args
        ));
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->sector_id] = (int) $row->total;
        }
        return $out;
    }

    /** All honeypots a hacker has deployed across the net. */
    public static function deployed_by($player_id) {
        global $wpdb;
        return IH_DB::results($wpdb->prepare('SELECT * FROM %i WHERE owner_player_id = %d ORDER BY sector_id', IH_DB::t('fleets'), $player_id));
    }
}
