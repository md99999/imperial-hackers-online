<?php
if (!defined('ABSPATH')) exit;

/**
 * Buildings (the engine's planets): Aurelia Prime (where scammers are recruited and the Room
 * is kept), Shell Company and pre-placed buildings, scammer earnings and Security Stack levels.
 *
 * Scammers (the engine's colonists), security bots (fighters) and honeypots (shield points)
 * never ride in a computer's storage. Bought or recruited, they sit in the hacker's Room until
 * they are assigned to a building, and Remove sends them back to the Room. A computer has no
 * transport for people or hardware, so the assignment is made from the Room at Aurelia Prime.
 */
class IH_Planets {
    const CROWN_WORLD = 'C';
    const MAX_PER_SECTOR = 3;
    const TRANSFERABLE = ['colonists', 'fighters', 'shield_points', 'vending_machines', 'ore', 'organics', 'equipment'];

    /** The data classes scammers turn up from their exploits. Data moves between a building and storage, not the Room. */
    const DATA = ['ore', 'organics', 'equipment'];

    /**
     * Earnings are per 1,000 scammers per day, at the base rate (scaled by the Building output setting, 120% by default): credits, paid into the building's
     * vault; datacrons of the three data classes from their exploits (ore = Private Data, organics =
     * Consortium Secrets, equipment = Imperial Data), stored in the building until you download them,
     * as Barons planets stockpiled goods; and security bots recruited into its defences. What a building actually makes is this
     * scaled by output_multiplier(): the site's Building output setting, plus 10% a Security Stack level.
     */
    const CLASSES = [
        'T' => ['name' => 'Tenement Block', 'credits' => 500, 'ore' => 20, 'organics' => 10, 'equipment' => 5,  'fighters' => 10, 'max_colonists' => 30000],
        'O' => ['name' => 'Office Tower',   'credits' => 400, 'ore' => 10, 'organics' => 20, 'equipment' => 10, 'fighters' => 15, 'max_colonists' => 25000],
        'W' => ['name' => 'Warehouse',      'credits' => 300, 'ore' => 30, 'organics' => 10, 'equipment' => 5,  'fighters' => 20, 'max_colonists' => 40000],
        'K' => ['name' => 'Call Center',    'credits' => 800, 'ore' => 15, 'organics' => 15, 'equipment' => 5,  'fighters' => 5,  'max_colonists' => 20000],
        'P' => ['name' => 'Pawn Shop',      'credits' => 650, 'ore' => 10, 'organics' => 10, 'equipment' => 15, 'fighters' => 10, 'max_colonists' => 12000],
        'D' => ['name' => 'Data Center',    'credits' => 400, 'ore' => 5,  'organics' => 15, 'equipment' => 20, 'fighters' => 25, 'max_colonists' => 15000],
        'R' => ['name' => 'Rooftop Relay',  'credits' => 250, 'ore' => 10, 'organics' => 10, 'equipment' => 10, 'fighters' => 30, 'max_colonists' => 10000],
        'C' => ['name' => 'Crown Building', 'credits' => 0,   'ore' => 0,  'organics' => 0,  'equipment' => 0,  'fighters' => 0,  'max_colonists' => 0],
    ];

    /** Cost of building each Security Stack level: credits from the hacker, and enough scammers in the building to build it. */
    const BASTION = [
        1 => ['name' => 'Firewall & Vault',      'credits' => 5000,   'colonists' => 100],
        2 => ['name' => 'Ops Room',              'credits' => 15000,  'colonists' => 300],
        3 => ['name' => 'Hack-Back System',   'credits' => 30000,  'colonists' => 800],
        4 => ['name' => 'Bunker Servers',        'credits' => 60000,  'colonists' => 1500],
        5 => ['name' => 'Black ICE Dome',        'credits' => 120000, 'colonists' => 3000],
        6 => ['name' => 'Sovereign Citadel',     'credits' => 225000, 'colonists' => 6000],
    ];

    public static function class_name($class) {
        return isset(self::CLASSES[$class]) ? self::CLASSES[$class]['name'] : 'Unknown';
    }

    /** Security bots defending a building fight at better odds for each Security Stack level. */
    public static function defense_odds($planet) {
        return 1 + 0.25 * (int) $planet->bastion_level;
    }

    public static function random_class() {
        $pool = ['T', 'T', 'O', 'O', 'W', 'K', 'P', 'D', 'D', 'R'];
        return $pool[array_rand($pool)];
    }

    public static function get($id) {
        global $wpdb;
        return IH_DB::row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', IH_DB::t('planets'), $id));
    }

    public static function in_sector($sector_id) {
        global $wpdb;
        return IH_DB::results($wpdb->prepare('SELECT * FROM %i WHERE sector_id = %d ORDER BY id', IH_DB::t('planets'), $sector_id));
    }

    public static function owned_by($player_id) {
        global $wpdb;
        return IH_DB::results($wpdb->prepare('SELECT * FROM %i WHERE owner_player_id = %d ORDER BY sector_id', IH_DB::t('planets'), $player_id));
    }

    /** Yours, or your crew's: crewmates share buildings. */
    public static function is_friendly($p, $planet) {
        if ((int) $planet->owner_player_id === (int) $p->id) return true;
        return (int) $p->team_id > 0 && (int) $planet->owner_player_id > 0 && (int) $planet->team_id === (int) $p->team_id;
    }

    public static function team_planets($team_id) {
        global $wpdb;
        return IH_DB::results($wpdb->prepare('SELECT * FROM %i WHERE team_id = %d AND owner_player_id > 0 ORDER BY sector_id', IH_DB::t('planets'), $team_id));
    }

    public static function is_hostile($p, $planet) {
        return $planet->planet_class !== self::CROWN_WORLD && (int) $planet->owner_player_id > 0 && !self::is_friendly($p, $planet);
    }

    public static function owner_label($planet) {
        if ($planet->planet_class === self::CROWN_WORLD) return 'The Imperium Hackers Group';
        if (!(int) $planet->owner_player_id) return 'Unclaimed';
        return IH_Player::name($planet->owner_player_id);
    }

    public static function land($p, $planet_id) {
        $planet = self::get($planet_id);
        if (!$planet || (int) $planet->sector_id !== (int) $p->sector_id) throw new IH_Game_Exception('That building is not in this subnet.');
        if (self::is_hostile($p, $planet) && (int) $planet->fighters > 0) {
            throw new IH_Game_Exception(sprintf('Building security (%s security bots) blocks the door. Defeat them first.', esc_html(IH_Game::fmt($planet->fighters))));
        }
        IH_Player::update($p, ['landed_planet_id' => $planet->id, 'docked_port_id' => 0]);
        return $planet;
    }

    public static function require_landed($p) {
        $planet = (int) $p->landed_planet_id ? self::get($p->landed_planet_id) : null;
        if (!$planet || (int) $planet->sector_id !== (int) $p->sector_id) throw new IH_Game_Exception('You are not inside a building.');
        return $planet;
    }

    public static function require_friendly($p) {
        $planet = self::require_landed($p);
        if (!self::is_friendly($p, $planet)) throw new IH_Game_Exception('This building does not belong to you.');
        return $planet;
    }

    public static function leave($p) {
        IH_Player::update($p, ['landed_planet_id' => 0]);
    }

    /**
     * Siege window. Another hacker's building cannot be taken in one sitting: the first attack (or
     * the first attempt to claim it undefended) starts a siege, and it can only be claimed once the
     * window has passed and the day has changed, so the owner has time to read the message and
     * come back to reinforce it. A siege that has gone quiet for three windows is forgotten.
     */
    public static function siege_start($planet) {
        global $wpdb;
        if (!(int) $planet->owner_player_id || self::siege_active($planet)) return false;
        $now = current_time('mysql');
        IH_DB::update(IH_DB::t('planets'), ['siege_started_at' => $now], ['id' => $planet->id]);
        $planet->siege_started_at = $now;
        return true;
    }

    private static function siege_hours() {
        return max(0, (int) IH_Settings::get('siege_hours'));
    }

    public static function siege_active($planet) {
        if (empty($planet->siege_started_at)) return false;
        $age = current_time('timestamp') - strtotime($planet->siege_started_at);
        return $age < 3 * max(24, self::siege_hours()) * HOUR_IN_SECONDS;
    }

    /** When the building can be claimed: the later of the window's end and the start of the next day. */
    public static function siege_ends($planet) {
        $start = strtotime($planet->siege_started_at);
        return max($start + self::siege_hours() * HOUR_IN_SECONDS, strtotime('tomorrow', $start));
    }

    public static function claim($p) {
        global $wpdb;
        $planet = self::require_landed($p);
        if ($planet->planet_class === self::CROWN_WORLD) throw new IH_Game_Exception('Aurelia Prime belongs to the Imperium Hackers Group.');
        if (self::is_friendly($p, $planet)) throw new IH_Game_Exception('This building already belongs to you or your crew.');
        if ((int) $planet->fighters > 0) throw new IH_Game_Exception('The building is still guarded.');
        if ((int) $planet->owner_player_id) {
            if (self::siege_start($planet)) {
                IH_Messages::system($planet->owner_player_id, 'Building under siege', sprintf(
                    '%s is trying to take over your undefended building %s in subnet %s. They can claim it from %s unless you assign security bots to it first.',
                    $p->alias_name, $planet->planet_name, IH_Game::subnet($planet->sector_id), date_i18n('M j, g:i a', self::siege_ends($planet))));
            }
            if (current_time('timestamp') < self::siege_ends($planet)) {
                throw new IH_Game_Exception(sprintf('The building is under siege, and its owner has been warned. You can claim it from %s if its defences are still down.',
                    esc_html(date_i18n('M j, g:i a', self::siege_ends($planet)))));
            }
        }
        $previous = (int) $planet->owner_player_id;
        IH_DB::update(IH_DB::t('planets'), ['siege_started_at' => null], ['id' => $planet->id]);
        self::set_owner($planet, $p);
        // Taking a rival's building pays a capture bonus that grows with its Security Stack.
        $bonus = $previous ? self::capture_bonus($planet) : 0;
        IH_Player::add($p, ['experience' => 5 + $bonus]);
        if (!$previous) {
            IH_Log::news('planet', sprintf('%s claimed the %s %s in subnet %s.',
                $p->alias_name, self::class_name($planet->planet_class), $planet->planet_name, IH_Game::subnet($planet->sector_id)));
        }
        if ($previous) {
            IH_Messages::system($previous, 'Building lost', sprintf('%s has taken over your building %s in subnet %s.', $p->alias_name, $planet->planet_name, IH_Game::subnet($planet->sector_id)));
            IH_Log::news('planet', sprintf('%s took over the building %s in subnet %s.', $p->alias_name, $planet->planet_name, IH_Game::subnet($planet->sector_id)));
        }
        return sprintf('You have claimed %s! (+%d experience%s)', $planet->planet_name, 5 + $bonus,
            $bonus ? sprintf(', including a %d capture bonus for a Security Stack level %d building', $bonus, (int) $planet->bastion_level) : '');
    }

    /** Experience for taking a building from another hacker: 25, plus 25 for each Security Stack level. */
    public static function capture_bonus($planet) {
        return 25 + 25 * (int) $planet->bastion_level;
    }

    public static function set_owner($planet, $p) {
        global $wpdb;
        IH_DB::update(IH_DB::t('planets'), ['owner_player_id' => $p->id, 'team_id' => (int) $p->team_id], ['id' => $planet->id]);
        // Anyone else inside is put back out on the street.
        IH_DB::query($wpdb->prepare(
            'UPDATE %i SET landed_planet_id = 0 WHERE landed_planet_id = %d AND id <> %d', IH_DB::t('players'), $planet->id, $p->id
        ));
    }

    /**
     * Assign sends scammers, security bots or honeypots from the Room to the building ('leave');
     * Remove sends them back to the Room ('take'). For data, Download copies it from the building
     * into storage ('take') and Upload puts it back ('leave').
     */
    public static function transfer($p, $what, $dir, $qty) {
        global $wpdb;
        if (!in_array($what, self::TRANSFERABLE, true)) throw new IH_Game_Exception('You cannot move that.');
        $planet = self::require_friendly($p);
        $qty = (int) $qty;
        if ($qty <= 0) throw new IH_Game_Exception('Enter a quantity greater than zero.');
        $t = IH_DB::t('planets');
        $label = IH_Game::label($what);
        $data = in_array($what, self::DATA, true);
        $where = $data ? 'storage' : 'your Room';

        if ($dir === 'take') {
            // Crewmates can only add to each other's buildings; taking anything out is the owner's call.
            if ((int) $planet->owner_player_id !== (int) $p->id) {
                throw new IH_Game_Exception('Only the owner can remove or download from this building. Crewmates can assign and upload.');
            }
            if ($data && $qty > IH_Player::holds_free($p)) {
                throw new IH_Game_Exception(sprintf('You only have %s datacrons of free storage.', esc_html(IH_Game::fmt(IH_Player::holds_free($p)))));
            }
            $ok = IH_DB::query($wpdb->prepare('UPDATE %i SET %i = %i - %d WHERE id = %d AND %i >= %d', $t, $what, $what, $qty, $planet->id, $what, $qty));
            if (!$ok) throw new IH_Game_Exception(sprintf('The building does not have that many %s.', $data ? esc_html($label) : esc_html(strtolower($label))));
            IH_Player::add($p, [$what => $qty]);
            return $data
                ? sprintf('Downloaded %s datacrons of %s into storage.', IH_Game::fmt($qty), $label)
                : sprintf('Removed %s %s from %s; they are back in your Room at Aurelia Prime.', IH_Game::fmt($qty), strtolower($label), $planet->planet_name);
        }

        if ($qty > (int) $p->$what) {
            throw new IH_Game_Exception($data
                ? sprintf('Your storage only holds %s datacrons of %s.', esc_html(IH_Game::fmt($p->$what)), esc_html($label))
                : sprintf('Your Room only holds %s %s.', esc_html(IH_Game::fmt($p->$what)), esc_html(strtolower($label))));
        }
        if ($what === 'colonists') {
            $max = self::CLASSES[$planet->planet_class]['max_colonists'];
            if ($planet->colonists + $qty > $max) throw new IH_Game_Exception(sprintf('This building can only hold %s scammers.', esc_html(IH_Game::fmt($max))));
        }
        // Atomic: two Assigns fired at once must not both spend the same units from the Room.
        IH_Player::take($p, [$what => $qty], $data
            ? sprintf('Your storage does not hold %s datacrons of %s.', IH_Game::fmt($qty), $label)
            : sprintf('Your Room does not hold %s %s.', IH_Game::fmt($qty), strtolower($label)));
        IH_DB::query($wpdb->prepare(
            'UPDATE %i SET %i = LEAST(GREATEST(CAST(%i AS SIGNED) + %d, -2147483648), 2147483647) WHERE id = %d',
            $t, $what, $what, $qty, $planet->id
        ));
        return $data
            ? sprintf('Uploaded %s datacrons of %s to %s.', IH_Game::fmt($qty), $label, $planet->planet_name)
            : sprintf('Assigned %s %s from your Room to %s.', IH_Game::fmt($qty), strtolower($label), $planet->planet_name);
    }

    public static function build_bastion($p) {
        global $wpdb;
        $planet = self::require_friendly($p);
        $next = (int) $planet->bastion_level + 1;
        if (!isset(self::BASTION[$next])) throw new IH_Game_Exception('The Security Stack is already at its maximum level.');
        $req = self::BASTION[$next];
        if ((int) $planet->colonists < $req['colonists']) {
            throw new IH_Game_Exception(sprintf('Level %d needs %s scammers in the building to build it (it has %s).', esc_html($next), esc_html(IH_Game::fmt($req['colonists'])), esc_html(IH_Game::fmt($planet->colonists))));
        }
        IH_Player::spend_credits($p, $req['credits']);
        IH_DB::query($wpdb->prepare('UPDATE %i SET bastion_level = %d WHERE id = %d', IH_DB::t('planets'), $next, $planet->id));
        IH_Player::add($p, ['experience' => 10 * $next]);
        IH_Log::news('bastion', sprintf('%s completed Security Stack level %d (%s) at %s in subnet %s.',
            $p->alias_name, $next, $req['name'], $planet->planet_name, IH_Game::subnet($planet->sector_id)));
        return sprintf('Your scammers finish the job: %s now has Security Stack level %d (%s).', $planet->planet_name, $next, $req['name']);
    }

    /**
     * $dir is 'deposit' or 'withdraw'. Scammer earnings land in the vault on their own, so
     * withdrawing is always open to the owner; depositing your own credits needs a Security Stack.
     */
    public static function vault($p, $dir, $amount) {
        global $wpdb;
        $planet = self::require_friendly($p);
        $amount = (int) $amount;
        if ($amount <= 0) throw new IH_Game_Exception('Enter an amount greater than zero.');
        $t = IH_DB::t('planets');
        if ($dir === 'deposit') {
            if ((int) $planet->bastion_level < 1) throw new IH_Game_Exception('Build Security Stack level 1 (Firewall & Vault) before you deposit credits here.');
            IH_Player::spend_credits($p, $amount);
            IH_DB::query($wpdb->prepare('UPDATE %i SET bastion_vault = bastion_vault + %d WHERE id = %d', $t, $amount, $planet->id));
            return sprintf('Deposited %s credits in the vault.', IH_Game::fmt($amount));
        }
        if ((int) $planet->owner_player_id !== (int) $p->id) {
            throw new IH_Game_Exception('Only the owner can withdraw from this vault. Crewmates can deposit.');
        }
        $ok = IH_DB::query($wpdb->prepare('UPDATE %i SET bastion_vault = bastion_vault - %d WHERE id = %d AND bastion_vault >= %d', $t, $amount, $planet->id, $amount));
        if (!$ok) throw new IH_Game_Exception('The vault does not hold that much.');
        IH_Player::add($p, ['credits' => $amount]);
        return sprintf('Withdrew %s credits from the vault.', IH_Game::fmt($amount));
    }

    public static function rename($p, $name) {
        global $wpdb;
        $planet = self::require_landed($p);
        if ((int) $planet->owner_player_id !== (int) $p->id) throw new IH_Game_Exception('Only the owner can rename a building.');
        $name = trim(sanitize_text_field($name));
        if ($name === '' || strlen($name) > 100) throw new IH_Game_Exception('Enter a name of up to 100 characters.');
        IH_DB::update(IH_DB::t('planets'), ['planet_name' => $name], ['id' => $planet->id]);
        return 'Building renamed to ' . $name . '.';
    }

    /**
     * Recruit scammers into the Room: either inside Aurelia Prime, or connected to the Computer
     * Store, whose back room is where most hackers find them.
     */
    public static function buy_colonists($p, $qty) {
        $planet = (int) $p->landed_planet_id ? self::get($p->landed_planet_id) : null;
        $on_crown_world = $planet && $planet->planet_class === self::CROWN_WORLD && (int) $planet->sector_id === (int) $p->sector_id;
        if (!$on_crown_world) {
            $port = IH_Ports::in_sector($p->sector_id);
            $at_armory = $port && (int) $port->port_class === IH_Ports::ARMORY && (int) $p->docked_port_id === (int) $port->id;
            if (!$at_armory) {
                throw new IH_Game_Exception('Scammers are recruited inside Aurelia Prime, or at the Imperial Store while connected.');
            }
        }
        $qty = (int) $qty;
        if ($qty <= 0) throw new IH_Game_Exception('Enter a quantity greater than zero.');
        $afford = (int) floor((int) $p->credits / max(1, (int) IH_Settings::get('price_colonist')));
        if ($qty > $afford) throw new IH_Game_Exception(sprintf('You can afford %s scammers.', esc_html(IH_Game::fmt($afford))));
        $cost = $qty * (int) IH_Settings::get('price_colonist');
        IH_Player::spend_credits($p, $cost);
        IH_Player::add($p, ['colonists' => $qty]);
        return sprintf('%s scammers sign on and wait in your Room at Aurelia Prime (%s credits in signing fees).',
            IH_Game::fmt($qty), IH_Game::fmt($cost));
    }

    public static function launch_worldseed($p, $name) {
        global $wpdb;
        if ((int) $p->worldseeds < 1) throw new IH_Game_Exception('You have no Shell Companies.');
        if (IH_Game::is_core($p->sector_id)) throw new IH_Game_Exception('Imperial law forbids new buildings in the Imperial Core.');
        if (count(self::in_sector($p->sector_id)) >= self::MAX_PER_SECTOR) throw new IH_Game_Exception('This subnet has no room for another building.');
        $name = trim(sanitize_text_field($name));
        if ($name === '') $name = $p->alias_name . "'s Hideout";
        $name = mb_substr($name, 0, 100);
        $class = self::random_class();
        // Atomic: one Shell Company opens one building, however many requests arrive at once.
        IH_Player::take($p, ['worldseeds' => 1], 'You have no Shell Companies.');
        $ok = IH_DB::insert(IH_DB::t('planets'), [
            'sector_id' => $p->sector_id, 'planet_name' => $name, 'planet_class' => $class,
            'owner_player_id' => $p->id, 'team_id' => (int) $p->team_id, 'created_at' => current_time('mysql'),
        ]);
        if (!$ok) {
            IH_Player::add($p, ['worldseeds' => 1]);
            throw new IH_Game_Exception('The building could not be registered. Your Shell Company is untouched; please try again.');
        }
        IH_Player::add($p, ['experience' => 10]);
        IH_Log::news('worldseed', sprintf('%s set up a Shell Company, a new %s called %s, in subnet %s.', $p->alias_name, self::class_name($class), $name, IH_Game::subnet($p->sector_id)));
        return sprintf('Your Shell Company opens its doors: a new %s, %s, is wired into the net!', self::class_name($class), $name);
    }

    /**
     * How much a building makes against the base rates: the site's Building output setting (120% by
     * default), and a further 10% for each Security Stack level, which gives fortifying a building a
     * return beyond defending it.
     */
    public static function output_multiplier($planet) {
        $pct = max(0, (int) IH_Settings::get('planet_output_percent'));
        $level = isset($planet->bastion_level) ? (int) $planet->bastion_level : 0;
        return $pct / 100 * (1 + 0.10 * $level);
    }

    /** Honeypots a day per 1,000 scammers, in any building type; not scaled by the output multiplier. */
    const HONEYPOTS_PER_1000 = 1;

    /** This building's daily output per 1,000 scammers, after the multiplier (honeypots excepted). */
    public static function output_rates($planet) {
        $def = isset(self::CLASSES[$planet->planet_class]) ? self::CLASSES[$planet->planet_class] : self::CLASSES['T'];
        $multiplier = self::output_multiplier($planet);
        $rates = [];
        foreach (['credits', 'ore', 'organics', 'equipment', 'fighters'] as $k) $rates[$k] = $def[$k] * $multiplier;
        // Every building's scammers also set up honeypots: a flat one a day per 1,000 scammers.
        $rates['shield_points'] = self::HONEYPOTS_PER_1000;
        return $rates;
    }

    /** Rounds fractional production up or down at random so small crews still produce over time. */
    private static function random_round($x) {
        $whole = (int) floor($x);
        return $whole + ((mt_rand() / mt_getrandmax()) < ($x - $whole) ? 1 : 0);
    }

    /** Hourly: scammers pay credits into the vault, pile up data from their exploits, recruit security bots and set up honeypots. */
    public static function produce() {
        global $wpdb;
        $t = IH_DB::t('planets');
        $planets = IH_DB::results($wpdb->prepare('SELECT id, planet_class, colonists, bastion_level, owner_player_id, fence_data FROM %i WHERE colonists > 0 AND planet_class <> \'C\'', $t));
        foreach ($planets as $pl) {
            $rates = self::output_rates($pl);
            $gain = [];
            foreach ($rates as $k => $rate) $gain[$k] = self::random_round($pl->colonists / 1000 * $rate / 24);
            if (array_sum($gain) === 0) continue;
            // The data fence: an owned building sells its new data on the spot, into the vault.
            $fenced = 0;
            if ((int) $pl->owner_player_id && (int) $pl->fence_data) {
                foreach (['ore', 'organics', 'equipment'] as $k) {
                    $fenced += $gain[$k] * self::fence_price($k);
                    $gain[$k] = 0;
                }
                $fenced = self::random_round($fenced);
            }
            IH_DB::query($wpdb->prepare(
                'UPDATE %i SET bastion_vault = bastion_vault + %d,
                    ore = LEAST(GREATEST(CAST(ore AS SIGNED) + %d, -2147483648), 2147483647),
                    organics = LEAST(GREATEST(CAST(organics AS SIGNED) + %d, -2147483648), 2147483647),
                    equipment = LEAST(GREATEST(CAST(equipment AS SIGNED) + %d, -2147483648), 2147483647),
                    fighters = LEAST(GREATEST(CAST(fighters AS SIGNED) + %d, -2147483648), 2147483647),
                    shield_points = LEAST(GREATEST(CAST(shield_points AS SIGNED) + %d, -2147483648), 2147483647),
                    earned_today = earned_today + %d, fenced_today = fenced_today + %d WHERE id = %d',
                $t, $gain['credits'] + $fenced, $gain['ore'], $gain['organics'], $gain['equipment'], $gain['fighters'], $gain['shield_points'],
                $gain['credits'] + $fenced, $fenced, $pl->id
            ));
        }
        return count($planets);
    }

    /** What the data fence pays for one datacron of a data class: its base market price less the fence's cut. */
    public static function fence_price($commodity) {
        $pct = max(0, min(100, (int) IH_Settings::get('fence_percent'))) / 100;
        return IH_Game::COMMODITIES[$commodity]['base'] * $pct;
    }

    public static function set_fence($p, $on) {
        global $wpdb;
        $planet = self::require_friendly($p);
        if ((int) $planet->owner_player_id !== (int) $p->id) throw new IH_Game_Exception('Only the owner can change the data fence.');
        IH_DB::update(IH_DB::t('planets'), ['fence_data' => $on ? 1 : 0], ['id' => $planet->id]);
        return $on
            ? sprintf('The data fence is on: %s now sells the data its scammers turn up, straight into the vault.', $planet->planet_name)
            : sprintf('The data fence is off: %s keeps its data for you to download and sell yourself.', $planet->planet_name);
    }

    /**
     * Withdraws from one of your vaults without travelling to it. The Imperium's bank keeps a line to
     * every vault on the net, so this works from anywhere: the My Computer page, the Imperial
     * Store and Aurelia Prime all offer it. Credits drawn out are on hand, and lootable, from then on.
     */
    public static function remote_withdraw($p, $planet_id, $amount) {
        global $wpdb;
        $planet = self::get($planet_id);
        // Remote access is to your own vaults only; a crewmate's vault is drawn on inside the building.
        if (!$planet || (int) $planet->owner_player_id !== (int) $p->id) throw new IH_Game_Exception('That building does not belong to you.');
        $amount = min((int) $amount, (int) $planet->bastion_vault);
        if ($amount <= 0) throw new IH_Game_Exception('That vault is empty.');
        $ok = IH_DB::query($wpdb->prepare('UPDATE %i SET bastion_vault = bastion_vault - %d WHERE id = %d AND bastion_vault >= %d', IH_DB::t('planets'), $amount, $planet->id, $amount));
        if (!$ok) throw new IH_Game_Exception('The vault does not hold that much.');
        IH_Player::add($p, ['credits' => $amount]);
        return sprintf('Withdrew %s credits from the vault at %s.', IH_Game::fmt($amount), $planet->planet_name);
    }

    public static function remote_withdraw_all($p) {
        $total = 0;
        foreach (self::owned_by($p->id) as $planet) {
            if ((int) $planet->bastion_vault <= 0) continue;
            self::remote_withdraw($p, $planet->id, $planet->bastion_vault);
            $total += (int) $planet->bastion_vault;
        }
        if (!$total) throw new IH_Game_Exception('Your vaults are empty.');
        return sprintf('Withdrew %s credits from all your vaults.', IH_Game::fmt($total));
    }

    /**
     * Daily: each owner hears what their buildings earned that day, then the day's tallies roll over
     * into yesterday's for the Buildings page and the dashboard.
     */
    public static function daily_report() {
        global $wpdb;
        $t = IH_DB::t('planets');
        $rows = IH_DB::results($wpdb->prepare('SELECT owner_player_id, SUM(earned_today) earned, SUM(fenced_today) fenced, COUNT(*) n
            FROM %i WHERE owner_player_id > 0 GROUP BY owner_player_id HAVING SUM(earned_today) > 0', $t));
        foreach ($rows as $r) {
            IH_Messages::system((int) $r->owner_player_id, 'Daily building earnings', sprintf(
                'Your %s earned %s credits yesterday: %s from your scammers\' earnings and %s from data sold through the fence. It is waiting in the vaults; withdraw it from the Your vaults panel on the My Computer page.',
                (int) $r->n === 1 ? 'building' : (int) $r->n . ' buildings', IH_Game::fmt($r->earned),
                IH_Game::fmt((int) $r->earned - (int) $r->fenced), IH_Game::fmt($r->fenced)));
        }
        IH_DB::query($wpdb->prepare('UPDATE %i SET earned_yesterday = earned_today, fenced_yesterday = fenced_today, earned_today = 0, fenced_today = 0', $t));
        return count($rows);
    }

    /**
     * Vending machines. Scammers need snacks and beer: a building needs vending_per_1000 machines (1 by
     * default) for every 1,000 scammers, each restocked every day for vending_restock credits (75).
     * At 120% output a fresh building makes about 1,500 credits a day per 1,000 scammers, so the
     * upkeep is around 5% of the takings, more as a share of a building with no Security Stack.
     */
    public static function vending_needed($planet) {
        $per = max(0, (int) IH_Settings::get('vending_per_1000'));
        if (!$per || (int) $planet->colonists <= 0) return 0;
        return (int) ceil((int) $planet->colonists / 1000 * $per);
    }

    /** Restock for one machine in this building: the base rate, plus a share per Security Stack level. */
    public static function vending_unit_cost($planet) {
        $base = max(0, (int) IH_Settings::get('vending_restock'));
        return (int) round($base * (1 + max(0, (int) IH_Settings::get('vending_stack_percent')) / 100 * (int) $planet->bastion_level));
    }

    /** Daily restock bill: each machine in use (up to what the crew needs). */
    public static function vending_cost($planet) {
        return min((int) $planet->vending_machines, self::vending_needed($planet)) * self::vending_unit_cost($planet);
    }

    /** Whole days of restocking the supply fund covers; null when nothing needs restocking. */
    public static function vending_days_left($planet) {
        $cost = self::vending_cost($planet);
        return $cost > 0 ? (int) floor((int) $planet->vending_fund / $cost) : null;
    }

    /** Puts your own credits into a building's vending supply fund; open to the owner and crewmates. */
    public static function vending_contribute($p, $amount, $planet_id = 0) {
        global $wpdb;
        if ($planet_id) {
            // From the Buildings list, anywhere: your own buildings and your crew's.
            $planet = self::get($planet_id);
            if (!$planet || !(int) $planet->owner_player_id || !self::is_friendly($p, $planet)) throw new IH_Game_Exception('That building is not yours or your crew\'s.');
        } else {
            $planet = self::require_friendly($p);
        }
        $amount = (int) $amount;
        if ($amount <= 0) throw new IH_Game_Exception('Enter an amount greater than zero.');
        IH_Player::spend_credits($p, $amount);
        IH_DB::query($wpdb->prepare('UPDATE %i SET vending_fund = vending_fund + %d WHERE id = %d', IH_DB::t('planets'), $amount, $planet->id));
        $cost = self::vending_cost($planet);
        $fund = (int) $planet->vending_fund + $amount;
        return sprintf('Added %s credits to the vending supply fund at %s (%s in the fund%s).', IH_Game::fmt($amount), $planet->planet_name,
            IH_Game::fmt($fund), $cost ? sprintf(', about %s days of restocking', IH_Game::fmt(floor($fund / $cost))) : '');
    }

    /**
     * Daily, before crews grow: restock every building's vending machines, paying from its supply
     * fund and then its vault. Scammers without a stocked machine make the building short. After
     * vending_grace_days short days in a row, vending_desert_percent of those scammers walk out
     * each day until it is fixed. A short building does not grow. Owners are told either way.
     */
    public static function vending_daily() {
        global $wpdb;
        $per = max(0, (int) IH_Settings::get('vending_per_1000'));
        if (!$per) return 0;
        $vault_pays = (int) IH_Settings::get('vending_vault_pays') === 1;
        $warn_days = max(0, (int) IH_Settings::get('vending_warn_days'));
        $grace = max(0, (int) IH_Settings::get('vending_grace_days'));
        $desert = max(0, min(100, (int) IH_Settings::get('vending_desert_percent'))) / 100;
        $t = IH_DB::t('planets');
        $count = 0;
        foreach (IH_DB::results($wpdb->prepare('SELECT * FROM %i WHERE owner_player_id > 0 AND colonists > 0', $t)) as $pl) {
            $needed = self::vending_needed($pl);
            $using = min((int) $pl->vending_machines, $needed);
            $restock = self::vending_unit_cost($pl);
            $bill = $using * $restock;
            $from_fund = min((int) $pl->vending_fund, $bill);
            $from_vault = $vault_pays ? min((int) $pl->bastion_vault, $bill - $from_fund) : 0;
            $paid = $from_fund + $from_vault;
            $stocked = $restock > 0 ? min($using, (int) floor($paid / $restock)) : $using;
            $served = (int) floor($stocked * 1000 / $per);
            $unserved = max(0, (int) $pl->colonists - $served);
            $short = $unserved > 0 ? (int) $pl->vending_short_days + 1 : 0;
            $left = (int) $pl->colonists;
            $walked = 0;
            if ($unserved > 0 && $short > $grace) {
                $walked = min($unserved, (int) ceil($unserved * $desert));
                $left -= $walked;
            }
            IH_DB::query($wpdb->prepare(
                'UPDATE %i SET vending_fund = vending_fund - %d, bastion_vault = bastion_vault - %d, vending_short_days = %d, colonists = %d WHERE id = %d', $t,
                $from_fund, $from_vault, min(255, $short), $left, $pl->id
            ));
            if ($unserved > 0) {
                $why = (int) $pl->vending_machines < $needed
                    ? sprintf('it has %s vending machines and its %s scammers need %s', IH_Game::fmt($pl->vending_machines), IH_Game::fmt($pl->colonists), IH_Game::fmt($needed))
                    : ($vault_pays ? 'its supply fund and vault could not pay the restock' : 'its supply fund ran out');
                $msg = $walked
                    ? sprintf('%s scammers walked out of %s in subnet %s because %s. Assign more vending machines or add to its supply fund to stop it.',
                        IH_Game::fmt($walked), $pl->planet_name, IH_Game::subnet($pl->sector_id), $why)
                    : sprintf('%s is short of stocked vending machines because %s. %s scammers are going hungry; they will start to walk out %s.',
                        $pl->planet_name, $why, IH_Game::fmt($unserved),
                        $short >= $grace ? 'tomorrow' : sprintf('in %d days', $grace - $short + 1));
                IH_Messages::system((int) $pl->owner_player_id, $walked ? 'Scammers walked out' : 'Vending machines running low', $msg);
                // Shown at the top of the owner's next page, in System Notifications, whenever they next log in.
                self::notice((int) $pl->owner_player_id, $walked ? 'error' : 'warning', $walked
                    ? sprintf('%s scammers starved and walked off the job. You lost %s scammers from %s (subnet %s): %s.',
                        IH_Game::fmt($walked), IH_Game::fmt($walked), $pl->planet_name, IH_Game::subnet($pl->sector_id), $why)
                    : sprintf('%s is short of stocked vending machines (%s): %s scammers are going hungry and will start to walk out %s.',
                        $pl->planet_name, $why, IH_Game::fmt($unserved), $short >= $grace ? 'tomorrow' : sprintf('in %d days', $grace - $short + 1)));
                if ($walked) {
                    IH_Log::news('vending', sprintf('%s scammers starved and walked off the job at %s in subnet %s.',
                        IH_Game::fmt($walked), $pl->planet_name, IH_Game::subnet($pl->sector_id)));
                }
            }
            // Low-fund warning, so the supply fund is a number worth watching.
            $fund_left = (int) $pl->vending_fund - $from_fund;
            if (!$unserved && $warn_days && $bill > 0 && $fund_left < $bill * $warn_days) {
                $days = (int) floor($fund_left / $bill);
                self::notice((int) $pl->owner_player_id, 'warning', sprintf(
                    '%s\'s vending supply fund covers %s of restocking (%s credits a day)%s. Add to it on the building\'s page.',
                    $pl->planet_name, $days === 1 ? '1 day' : $days . ' days', IH_Game::fmt($bill),
                    $vault_pays ? '; after that the vault pays' : '; after that its scammers go hungry'));
            }
            $count++;
        }
        return $count;
    }

    /**
     * Building notices that wait for the owner's next visit, kept for 30 days and shown once in the
     * System Notifications block. Repeats of the same building's notice replace the older one.
     */
    public static function notice($player_id, $type, $text) {
        $key = 'ih_bnotice_' . (int) $player_id;
        $list = get_transient($key);
        $list = is_array($list) ? $list : [];
        $list[md5(substr($text, 0, 40) . $type)] = [$type, $text];
        set_transient($key, array_slice($list, -20, null, true), 30 * DAY_IN_SECONDS);
    }

    /** @return array the waiting notices for a hacker, cleared as they are read */
    public static function take_notices($player_id) {
        $key = 'ih_bnotice_' . (int) $player_id;
        $list = get_transient($key);
        if (!is_array($list) || !$list) return [];
        delete_transient($key);
        return array_values($list);
    }

    /** Daily: crews grow by the Crew growth setting (2% by default) up to the building's capacity, as word gets around. */
    public static function grow() {
        global $wpdb;
        $t = IH_DB::t('planets');
        $rate = max(0, (int) IH_Settings::get('crew_growth_percent')) / 100;
        $per = max(0, (int) IH_Settings::get('vending_per_1000'));
        if ($rate <= 0) return;
        foreach (self::CLASSES as $class => $def) {
            if (!$def['max_colonists']) continue;
            IH_DB::query($wpdb->prepare(
                'UPDATE %i SET colonists = GREATEST(colonists, LEAST(%d, colonists + CEIL(colonists * %f), IF(%d > 0, FLOOR(vending_machines * 1000 / %d), %d)))
                 WHERE planet_class = %s AND colonists > 0 AND vending_short_days = 0', $t,
                $def['max_colonists'], $rate, $per, max(1, $per), $def['max_colonists'], $class
            ));
        }
    }
}
