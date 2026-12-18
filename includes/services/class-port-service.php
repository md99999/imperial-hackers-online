<?php
if (!defined('ABSPATH')) exit;

/**
 * Systems (the engine's ports), hacking and selling data, haggling, and the two shops.
 *
 * A trading system's class (1-8) is written as three letters giving its stance on Data
 * Classes 1, 2 and 3 in that order: B = the system buys (you Sell to it), S = it sells (you
 * Spend credits to hack the data out of it). A system that mostly sells is a DataHouse; one
 * that mostly buys is a Syndicate. Class 0 is the Imperial Store in Aurelia; class 9 is the
 * Imperial Network Building.
 *
 * For a data class the system SELLS, *_qty is stock on hand.
 * For a data class the system BUYS, *_qty is how many units it still wants.
 * Both regenerate toward *_max every hour.
 */
class IH_Ports {
    const CLASSES = [1 => 'BBS', 2 => 'BSB', 3 => 'SBB', 4 => 'SSB', 5 => 'SBS', 6 => 'BSS', 7 => 'SSS', 8 => 'BBB'];
    const ARMORY = 0;
    const SHIPYARD = 9;
    const MAX_WORLDSEEDS_CARRIED = 5;

    /**
     * Hacking tools, rolled each time a hacker connects to a system with data to take. The tool
     * sets how much of the computer's storage can be filled on that connection. The System
     * Scanner turns up most often; the RE Shell, which takes the most, is the hard one to land.
     * weight = relative chance, share = fraction of storage that can be filled, exp = bonus experience.
     */
    const TOOLS = [
        1 => ['name' => 'System Scanner',  'weight' => 65, 'share' => 0.5,  'exp' => 0],
        2 => ['name' => 'MD Exploit Tool', 'weight' => 28, 'share' => 0.75, 'exp' => 1],
        3 => ['name' => 'RE Shell',        'weight' => 7,  'share' => 1.0,  'exp' => 3],
    ];

    /** Exploits a hacker finds on the way into a DataHouse; the connect message names one at random. */
    const EXPLOITS = [
        'Interactive Security Agent', 'Call-Back Connector', 'Secure Call-Back Connector',
        'Waiting Service Listener', 'Script Delivery Platform', 'Credential Validation Scanner',
        'Credential Auditor', 'Remote Access Auditor', 'Network Discovery Tool', 'Remote Desktop Enumerator',
        'File Transfer Service Scanner', 'Web Service Identifier', 'Database Discovery Tool',
        'Database Inspector', 'Code Application Validator', 'Framework Exposure Tester',
        'Middleware Assessment Tool', 'Website Platform Validator', 'Collaboration Platform Tester',
        'Messaging Platform Validator', 'Directory Discovery Tool', 'Domain Security Reviewer',
        'Authentication Validator', 'Administrative Access Validator', 'Windows Management Tester',
        'Automation Framework Tester', 'Credential Exposure Demonstrator', 'Identity Delegation Tester',
        'Credential Reuse Demonstrator', 'Authorization Boundary Tester', 'Exposure Recommendation Engine',
        'Network Pivot Manager', 'Pivoting Gateway', 'Host Discovery Tool', 'Service Discovery Tool',
        'Naming Infrastructure Explorer', 'Device Information Collector', 'Assessment Workbench',
        'System Facts Collector', 'Process Viewer', 'Password Audit Extractor', 'Process Relocation Tool',
        'Keyboard Activity Monitor', 'Camera Access Demonstrator', 'File Transfer Manager',
        'Network Pivot Controller', 'Advanced Remote Agent', 'Encrypted Remote Agent',
        'Web-Based Remote Agent', 'Basic Command Shell', 'Protected Command Shell', 'Waiting Command Shell',
        'Application Server Agent'
    ];

    /** A single trade worth at least this many credits is reported in the news. */
    const NEWSWORTHY_TRADE = 10000;

    public static function class_code($class) {
        $class = (int) $class;
        if ($class === self::ARMORY) return 'Store';
        if ($class === self::SHIPYARD) return 'Network';
        if (!isset(self::CLASSES[$class])) return '???';
        // A DataHouse buys nothing, so the classes it lacks show as a dash: BSS reads -SS.
        return self::kind($class) === 'DataHouse' ? str_replace('B', '-', self::CLASSES[$class]) : self::CLASSES[$class];
    }

    /** 'DataHouse' for a system that mostly sells data, 'Syndicate' for one that mostly buys it. */
    public static function kind($port) {
        $class = (int) (is_object($port) ? $port->port_class : $port);
        if ($class === self::ARMORY) return 'Imperial Store';
        if ($class === self::SHIPYARD) return 'Imperial Network Building';
        if (!isset(self::CLASSES[$class])) return 'System';
        return substr_count(self::CLASSES[$class], 'S') >= 2 ? 'DataHouse' : 'Syndicate';
    }

    public static function in_sector($sector_id) {
        global $wpdb;
        return IH_DB::row($wpdb->prepare('SELECT * FROM %i WHERE sector_id = %d', IH_DB::t('ports'), $sector_id));
    }

    public static function get($id) {
        global $wpdb;
        return IH_DB::row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', IH_DB::t('ports'), $id));
    }

    public static function is_trading_port($port) {
        return $port && (int) $port->port_class >= 1 && (int) $port->port_class <= 8;
    }

    /** The specialist good this port deals in, or '' for none. */
    public static function specialty($port) {
        $key = ($port && isset($port->spec_commodity)) ? (string) $port->spec_commodity : '';
        return IH_Game::is_specialist($key) ? $key : '';
    }

    /** Goods this port trades: the three staples, plus its specialist good if it has one. */
    public static function goods($port) {
        if (!self::is_trading_port($port)) return [];
        $goods = IH_Game::commodities();
        $special = self::specialty($port);
        if ($special) $goods[] = $special;
        // Leave out what the system does not deal in at all, such as the classes a DataHouse lacks.
        return array_values(array_filter($goods, function ($key) use ($port) { return self::mode($port, $key) !== null; }));
    }

    /**
     * @return 'selling'|'buying'|null from the system's perspective. A DataHouse never buys: data
     * there is only ever available to take, and its B letters mean "not dealt in here". Buying and
     * selling data happen only at Syndicates.
     */
    public static function mode($port, $commodity) {
        if (!self::is_trading_port($port)) return null;
        if (IH_Game::is_specialist($commodity)) {
            if (self::specialty($port) !== $commodity) return null;
            $mode = $port->spec_mode === 'S' ? 'selling' : 'buying';
        } else {
            $idx = array_search($commodity, IH_Game::commodities(), true);
            if ($idx === false) return null;
            $mode = self::CLASSES[(int) $port->port_class][$idx] === 'S' ? 'selling' : 'buying';
        }
        if ($mode === 'buying' && self::kind($port) === 'DataHouse') return null;
        return $mode;
    }

    /** Column prefix: the staple's own prefix, or 'spec' for the port's specialist good. */
    private static function col($commodity) {
        return IH_Game::is_specialist($commodity) ? 'spec' : IH_Game::COMMODITIES[$commodity]['col'];
    }

    public static function qty($port, $commodity) {
        return (int) $port->{self::col($commodity) . '_qty'};
    }

    public static function max($port, $commodity) {
        return (int) $port->{self::col($commodity) . '_max'};
    }

    /**
     * Listed price per unit. Plentiful stock is cheap; strong demand pays well.
     * Specialist goods carry a higher 'vol', so their prices swing further either way.
     */
    public static function price($port, $commodity) {
        $c = IH_Game::COMMODITIES[$commodity];
        $max = self::max($port, $commodity);
        $ratio = $max > 0 ? self::qty($port, $commodity) / $max : 0;
        $vol = isset($c['vol']) ? (float) $c['vol'] : 1.0;
        $selling = self::mode($port, $commodity) === 'selling';
        $deviation = $selling
            ? 0.25 - 0.35 * $ratio
            : -0.25 + 0.45 * $ratio;
        $price = $c['base'] * (1 + $vol * $deviation);
        // A DataHouse's cost effort is the market price less a discount (65% by default): stealing
        // the data costs less than buying it from a Syndicate.
        if ($selling && self::is_datahouse($port)) {
            $price *= 1 - max(0, min(90, (int) IH_Settings::get('datahouse_discount_percent'))) / 100;
        }
        return max(1, (int) round($price));
    }

    /**
     * Connects to the subnet's system: one turn, charged once. Outside the Imperial Core a blue
     * team tool may detect the hacker and kick them off ($p->kicked is set and they are not
     * connected), or the connection can draw a Federal Security Forces raid. The report is left in
     * $p->raid_messages, and $p->destroyed is set if the computer was seized.
     */
    public static function dock($p) {
        $p->raid_messages = [];
        $port = self::in_sector($p->sector_id);
        if (!$port) throw new IH_Game_Exception('There is no system in this subnet.');
        if ((int) $p->docked_port_id === (int) $port->id) return $port;
        IH_Player::spend_turns($p, (int) IH_Settings::get('dock_turn_cost'));
        // Hitting the same DataHouse again and again gets noticed: past the free visits, every
        // connection in the last 24 hours adds to the chance of being caught and getting nothing.
        $extra = 0;
        $note = '';
        if (self::is_datahouse($port)) {
            $visits = self::record_visit($p, $port);
            $over = max(0, $visits - (int) IH_Settings::get('repeat_free_visits'));
            if ($over > 0) {
                $extra = $over * max(0, (int) IH_Settings::get('repeat_detect_step'));
                $note = sprintf('You have hit %s %d times in 24 hours, and its defenders were waiting for you.', $port->port_name, $visits);
            }
        }
        $p->kicked = IH_Combat::detect($p, (int) $p->sector_id, 'connect', $extra, $note);
        if ($p->kicked) {
            if (self::is_datahouse($port) && self::makes_news()) {
                IH_Log::news('caught', sprintf('%s was caught trying to break into %s and got kicked off empty-handed.',
                    $p->alias_name, $port->port_name));
            }
            IH_Player::update($p, ['docked_port_id' => 0]);
            $p->raid_messages = [$p->kicked];
            return $port;
        }
        $tool = self::is_datahouse($port) && self::sells_data($port) ? self::roll_tool() : 0;
        $p->exploit = $tool ? self::EXPLOITS[array_rand(self::EXPLOITS)] : '';
        $left = $tool ? (int) floor((int) $p->cargo_holds * self::TOOLS[$tool]['share']) : 0;
        IH_Player::update($p, ['docked_port_id' => $port->id, 'landed_planet_id' => 0, 'hack_tool' => $tool, 'hack_left' => $left]);
        if ($tool && self::TOOLS[$tool]['exp']) IH_Player::add($p, ['experience' => self::TOOLS[$tool]['exp']]);
        // Some hacks make the news, so other hackers see who is working which DataHouse; the rare
        // RE Shell always does.
        if ($tool && ($tool === 3 || self::makes_news())) {
            IH_Log::news('hack', sprintf('%s found an exploit, %s, and was able to hack into %s. Using the %s, they could take up to %s datacrons.',
                $p->alias_name, $p->exploit, $port->port_name, self::TOOLS[$tool]['name'], IH_Game::fmt($left)));
        }
        $p->raid_messages = IH_Combat::raid($p);
        return $port;
    }

    /**
     * DataHouses do not trade: their data is there to be taken, for a fixed cost effort in credits,
     * with no haggling, and how much can be taken depends on the hacking tool rolled on connect.
     * Syndicates are the real market, where data is bought and sold and haggled over.
     */
    public static function is_datahouse($port) {
        return self::is_trading_port($port) && self::kind($port) === 'DataHouse';
    }

    private static function makes_news() {
        $chance = max(0, min(100, (int) IH_Settings::get('hack_news_chance')));
        return $chance > 0 && IH_Game::rand(1, 100) <= $chance;
    }

    /** True when the system has at least one data class available (S), so there is something to take. */
    public static function sells_data($port) {
        foreach (self::goods($port) as $key) {
            if (self::mode($port, $key) === 'selling') return true;
        }
        return false;
    }

    private static function roll_tool() {
        $roll = IH_Game::rand(1, array_sum(array_column(self::TOOLS, 'weight')));
        foreach (self::TOOLS as $id => $tool) {
            if (($roll -= $tool['weight']) <= 0) return $id;
        }
        return 1;
    }

    /**
     * How a DataHouse connection went: "Zero found an exploit, Pivoting Gateway, and was able to
     * hack into X. Using the System Scanner, you can take up to 15 datacrons on this connection."
     */
    public static function tool_message($p, $port) {
        $tool = (int) $p->hack_tool;
        if (!$tool || !isset(self::TOOLS[$tool])) return sprintf('Connected to %s.', $port->port_name);
        $t = self::TOOLS[$tool];
        $exploit = !empty($p->exploit) ? $p->exploit : self::EXPLOITS[array_rand(self::EXPLOITS)];
        return sprintf('%s found an exploit, %s, and was able to hack into %s. Using the %s, you can take up to %s datacrons on this connection.%s',
            $p->alias_name, $exploit, $port->port_name, $t['name'], IH_Game::fmt($p->hack_left),
            $t['exp'] ? sprintf(' (+%d experience)', $t['exp']) : '');
    }

    /**
     * Records a connection to a DataHouse and returns how many this hacker has made to it in the
     * last 24 hours, this one included. Kept in a transient per hacker and DataHouse.
     */
    public static function record_visit($p, $port) {
        $key = 'ih_visits_' . (int) $p->id . '_' . (int) $port->id;
        $now = time();
        $list = array_values(array_filter((array) get_transient($key), function ($t) use ($now) {
            return is_int($t) && $t > $now - DAY_IN_SECONDS;
        }));
        $list[] = $now;
        set_transient($key, $list, DAY_IN_SECONDS);
        return count($list);
    }

    /** Connections this hacker has made to a DataHouse in the last 24 hours, for the page. */
    public static function recent_visits($p, $port) {
        $now = time();
        return count(array_filter((array) get_transient('ih_visits_' . (int) $p->id . '_' . (int) $port->id), function ($t) use ($now) {
            return is_int($t) && $t > $now - DAY_IN_SECONDS;
        }));
    }

    public static function require_docked($p) {
        $port = self::in_sector($p->sector_id);
        if (!$port || (int) $p->docked_port_id !== (int) $port->id) {
            throw new IH_Game_Exception('You must connect to the system first.');
        }
        return $port;
    }

    /**
     * Spend (hack data out of) or sell to the connected system.
     * $offer is an optional haggled price per unit; 0 accepts the listed price.
     */
    public static function trade($p, $commodity, $qty, $offer = 0) {
        global $wpdb;
        if (!isset(IH_Game::COMMODITIES[$commodity])) throw new IH_Game_Exception('Unknown data class.');
        $port = self::require_docked($p);
        $mode = self::mode($port, $commodity);
        if (!$mode) throw new IH_Game_Exception('This system does not deal in that data class.');
        $qty = (int) $qty;
        if ($qty <= 0) throw new IH_Game_Exception('Enter a quantity greater than zero.');

        $label = IH_Game::COMMODITIES[$commodity]['label'];
        $datahouse = self::is_datahouse($port);
        $col = self::col($commodity) . '_qty';
        $stock = self::qty($port, $commodity);
        $list = self::price($port, $commodity);

        // A sysop who has cut you off over a haggle will not trade that data class with you at all,
        // at any price, until the lock runs out. Checked here, on the server, so a hand-built form
        // (or one left open in another tab) cannot get round the grayed-out controls.
        if (!$datahouse) {
            $locked = self::haggle_locked_minutes($p, $port, $commodity);
            if ($locked > 0) {
                throw new IH_Game_Exception(sprintf(
                    'The sysop cut you off after that haggle and will not trade %s with you for another %d minute(s).',
                    esc_html($label), esc_html($locked)
                ), 'warning');
            }
        }

        if ($mode === 'selling') {
            if ($qty > $stock) throw new IH_Game_Exception(sprintf('The system only has %s datacrons of %s %s.', esc_html(IH_Game::fmt($stock)), esc_html($label), $datahouse ? 'available' : 'for sale'));
            if ($qty > IH_Player::holds_free($p)) throw new IH_Game_Exception(sprintf('You only have %d datacrons of free storage.', esc_html(IH_Player::holds_free($p))));
            if ($datahouse && $qty > (int) $p->hack_left) {
                $tool = self::TOOLS[(int) $p->hack_tool]['name'] ?? 'your tool';
                throw new IH_Game_Exception((int) $p->hack_left > 0
                    ? sprintf('Your %s can only take %s more datacrons on this connection.', esc_html($tool), esc_html(IH_Game::fmt($p->hack_left)))
                    : sprintf('Your %s has taken all it can on this connection. Disconnect and connect again for a new roll.', esc_html($tool)));
            }
        } else {
            if ($qty > (int) $p->$commodity) throw new IH_Game_Exception(sprintf('You only hold %d datacrons of %s.', esc_html($p->$commodity), esc_html($label)));
            if ($qty > $stock) throw new IH_Game_Exception(sprintf('The system will only buy %s more datacrons of %s.', esc_html(IH_Game::fmt($stock)), esc_html($label)));
        }

        // Only Syndicates haggle. A DataHouse's cost effort is what it is.
        list($unit, $exp) = $datahouse ? [$list, 0] : self::haggle($p, $port, $commodity, $mode, $list, (int) $offer);
        $total = (int) round($unit * $qty);

        // Take what the hacker is spending from them atomically first (the data they sell, or a
        // DataHouse tool's allowance), so the same units cannot be spent twice by requests fired in
        // parallel: the checks above read a copy of the hacker that may already be out of date.
        $held = [];
        if ($mode !== 'selling') {
            $held = [$commodity => $qty];
        } elseif ($datahouse) {
            $held = ['hack_left' => $qty];
        }
        if ($held) {
            IH_Player::take($p, $held, $mode !== 'selling'
                ? sprintf('You do not hold %s datacrons of %s.', IH_Game::fmt($qty), $label)
                : 'Your tool has taken all it can on this connection.');
        }

        // Claim the port's stock/demand so two traders can't take the same units.
        $claimed = IH_DB::query($wpdb->prepare(
            'UPDATE %i SET %i = %i - %d WHERE id = %d AND %i >= %d', IH_DB::t('ports'), $col, $col, $qty, $port->id, $col, $qty
        ));
        if (!$claimed) {
            if ($held) IH_Player::add($p, $held);
            throw new IH_Game_Exception('Another hacker just beat you to it. Please try again.');
        }

        if ($mode === 'selling') {
            try {
                IH_Player::spend_credits($p, $total);
            } catch (IH_Game_Exception $e) {
                IH_DB::query($wpdb->prepare(
                    'UPDATE %i SET %i = LEAST(GREATEST(CAST(%i AS SIGNED) + %d, -2147483648), 2147483647) WHERE id = %d',
                    IH_DB::t('ports'), $col, $col, $qty, $port->id
                ));
                if ($held) IH_Player::add($p, $held);
                throw $e;
            }
            IH_Player::add($p, [$commodity => $qty, 'experience' => 1 + $exp]);
            $msg = $datahouse
                ? sprintf('You took %s datacrons of %s, at a cost effort of %s cr each: %s credits.', IH_Game::fmt($qty), $label, IH_Game::fmt($unit), IH_Game::fmt($total))
                : sprintf('You bought %s datacrons of %s at %s cr each for %s credits.', IH_Game::fmt($qty), $label, IH_Game::fmt($unit), IH_Game::fmt($total));
        } else {
            // Selling is what climbs the ranks, so a sale is worth more experience than a hack.
            IH_Player::add($p, ['credits' => $total, 'experience' => 2 + $exp]);
            $msg = sprintf('You sold %s datacrons of %s at %s cr each for %s credits.', IH_Game::fmt($qty), $label, IH_Game::fmt($unit), IH_Game::fmt($total));
        }
        if ($exp > 1) $msg .= ' "Fine, you drive a hard bargain, hacker." (+' . $exp . ' experience)';
        if ($total >= self::NEWSWORTHY_TRADE) {
            IH_Log::news('trade', sprintf('%s %s %s datacrons of %s at %s for %s credits.',
                $p->alias_name, $mode === 'selling' ? ($datahouse ? 'took' : 'bought') : 'sold',
                IH_Game::fmt($qty), $label, $port->port_name, IH_Game::fmt($total)));
        }
        return $msg;
    }

    private static function haggle_key($p, $port, $commodity) {
        return 'ih_hag_' . (int) $p->id . '_' . (int) $port->id . '_' . sanitize_key($commodity);
    }

    /**
     * Minutes left on a lost-haggle lock for this hacker, system and data class, or 0 when trading
     * is open. While locked the hacker can neither buy nor sell that class there. The lock lives in
     * a transient that WordPress expires on its own; its value is the Unix time it ends.
     */
    public static function haggle_locked_minutes($p, $port, $commodity) {
        $until = get_transient(self::haggle_key($p, $port, $commodity) . '_lock');
        if ($until === false) return 0;
        $until = is_numeric($until) ? (int) $until : 0;
        // A lock saved before the end time was stored (value 1), or a malformed value, still counts
        // as locked: fail closed and report the full hour rather than letting the hacker trade.
        if ($until <= 1) return (int) ceil(HOUR_IN_SECONDS / MINUTE_IN_SECONDS);
        $left = $until - time();
        if ($left <= 0) return 0;
        return (int) max(1, min(ceil(HOUR_IN_SECONDS / MINUTE_IN_SECONDS), ceil($left / MINUTE_IN_SECONDS)));
    }

    /** The port's last counter-offer, used to pre-fill the trade form. */
    public static function counter_offer($p, $port, $commodity) {
        $state = get_transient(self::haggle_key($p, $port, $commodity));
        return ($state && !empty($state['counter'])) ? (int) $state['counter'] : 0;
    }

    /**
     * The port privately decides how far it will bend (3-10%). Offers inside that
     * margin are accepted; greedier offers get a counter-offer until attempts run out.
     *
     * @return array [unit price, bonus experience]
     */
    private static function haggle($p, $port, $commodity, $mode, $list, $offer) {
        $better = $mode === 'selling' ? ($offer > 0 && $offer < $list) : ($offer > $list);
        if (!$better) return [$list, 0];

        $key = self::haggle_key($p, $port, $commodity);
        // trade() refuses a locked class before it gets here; this is a second line of defence.
        if (get_transient($key . '_lock') !== false) {
            throw new IH_Game_Exception('The sysop cut you off and will not trade that data class with you again this hour.', 'warning');
        }
        $state = get_transient($key);
        if (!$state) $state = ['tol' => IH_Game::rand(3, 10) / 100, 'attempts' => 0, 'counter' => 0];

        $ratio = abs($offer - $list) / $list;
        if ($ratio <= $state['tol']) {
            delete_transient($key);
            return [$offer, $ratio >= $state['tol'] * 0.75 ? 3 : 1];
        }

        $state['attempts']++;
        $max = max(1, (int) IH_Settings::get('max_haggle_attempts'));
        if ($state['attempts'] >= $max) {
            delete_transient($key);
            set_transient($key . '_lock', time() + HOUR_IN_SECONDS, HOUR_IN_SECONDS);
            throw new IH_Game_Exception('"Nice try, script kiddie. Connection refused!" The sysop will not buy or sell that data class with you for the next hour.', 'warning');
        }
        $shift = $list * $state['tol'] * IH_Game::rand(40, 80) / 100;
        $state['counter'] = (int) round($mode === 'selling' ? $list - $shift : $list + $shift);
        set_transient($key, $state, HOUR_IN_SECONDS);
        throw new IH_Game_Exception(sprintf(
            '"%s per unit? Ridiculous! I could do %s." (%d haggle attempt(s) left)',
            esc_html(IH_Game::fmt($offer)), esc_html(IH_Game::fmt($state['counter'])), esc_html($max - $state['attempts'])
        ), 'warning');
    }

    /** Price of buying $n more storage when the computer already has $current. Each unit costs a little more. */
    public static function hold_cost($current, $n) {
        $base = (int) IH_Settings::get('price_hold_base');
        return (int) ($n * $base + 5 * ($n * $current + $n * ($n - 1) / 2));
    }

    /**
     * What the shops sell. Storage goes into the computer, up to its type's limit; security bots,
     * honeypots and Shell Companies go into the Room.
     *
     * @return array item => [label, unit price or null, max purchasable]
     */
    public static function hardware_catalog($p, $port) {
        $s = IH_Settings::all();
        $ship = IH_Player::ship($p);
        $afford = function ($price) use ($p) { return max(0, (int) floor((int) $p->credits / max(1, (int) $price))); };
        $items = [
            'holds'    => ['Storage', null, max(0, $ship['max_holds'] - $p->cargo_holds)],
            'fighters' => ['Security bots', $s['price_fighter'], $afford($s['price_fighter'])],
            'shields'  => ['Honeypots', $s['price_shield'], $afford($s['price_shield'])],
        ];
        // Vending machines are sold wherever buildings are: the Imperial Store and the Network Building.
        if ((int) $s['vending_per_1000'] > 0) {
            $items['vending'] = ['Vending machines', $s['price_vending'], $afford($s['price_vending'])];
        }
        if ((int) $port->port_class === self::SHIPYARD) {
            $items['worldseed'] = ['Shell Companies', $s['price_worldseed'], max(0, self::MAX_WORLDSEEDS_CARRIED - $p->worldseeds)];
        }
        return $items;
    }

    public static function buy_hardware($p, $item, $qty) {
        $port = self::require_docked($p);
        if (!in_array((int) $port->port_class, [self::ARMORY, self::SHIPYARD], true)) throw new IH_Game_Exception('This system does not sell hardware.');
        $catalog = self::hardware_catalog($p, $port);
        if (!isset($catalog[$item])) throw new IH_Game_Exception('That item is not sold here.');
        $qty = (int) $qty;
        list($label, $unit, $max) = $catalog[$item];
        if ($qty <= 0) throw new IH_Game_Exception('Enter a quantity greater than zero.');
        if ($item === 'holds' && $qty > $max) throw new IH_Game_Exception(sprintf('Your computer can only take %s more storage.', esc_html(IH_Game::fmt($max))));
        if ($item === 'worldseed' && $qty > $max) throw new IH_Game_Exception(sprintf('Your Room can only hold %s more Shell Companies.', esc_html(IH_Game::fmt($max))));
        if ($qty > $max) throw new IH_Game_Exception(sprintf('You can afford %s %s.', esc_html(IH_Game::fmt($max)), esc_html(strtolower($label))));

        $cost = $item === 'holds' ? self::hold_cost($p->cargo_holds, $qty) : $unit * $qty;
        IH_Player::spend_credits($p, $cost);
        $col = ['holds' => 'cargo_holds', 'fighters' => 'fighters', 'shields' => 'shield_points', 'worldseed' => 'worldseeds', 'vending' => 'vending_machines'][$item];
        IH_Player::add($p, [$col => $qty]);
        $where = $item === 'holds' ? 'installed in your computer' : 'added to your Room';
        $msg = sprintf('Purchased %s %s for %s credits, %s.', IH_Game::fmt($qty), $item === 'worldseed' ? $label : strtolower($label), IH_Game::fmt($cost), $where);
        if ($item === 'worldseed' && (int) IH_Settings::get('vending_per_1000') > 0) {
            $msg .= sprintf(' Remember the vending machines: every 1,000 scammers in your new building need %d, stocked with snacks and beer. They are sold right here, %s credits each.',
                (int) IH_Settings::get('vending_per_1000'), IH_Game::fmt(IH_Settings::get('price_vending')));
        }
        return $msg;
    }

    public static function trade_in_value($p) {
        $ship = IH_Player::ship($p);
        return (int) floor($ship['price'] / 2);
    }

    public static function buy_ship($p, $type) {
        $port = self::require_docked($p);
        if ((int) $port->port_class !== self::SHIPYARD) throw new IH_Game_Exception('Computers are only sold at the Imperial Network Building.');
        $all = IH_Ships::all();
        if (!isset($all[$type])) throw new IH_Game_Exception('Unknown computer type.');
        if ($type === $p->ship_type) throw new IH_Game_Exception('You already run that model.');
        $new = $all[$type];

        $cost = max(0, $new['price'] - self::trade_in_value($p));
        IH_Player::spend_credits($p, $cost);

        // Storage carries over up to the new model's limit. Data that will not fit is wiped, the
        // lowest class first; the Room is untouched, as it never lived in the old machine.
        $holds = max($new['base_holds'], min((int) $p->cargo_holds, $new['max_holds']));
        $data = [];
        foreach (array_keys(IH_Game::COMMODITIES) as $k) $data[$k] = (int) $p->$k;
        foreach (array_keys(IH_Game::COMMODITIES) as $k) {
            $excess = array_sum($data) - $holds;
            if ($excess <= 0) break;
            $data[$k] -= min($data[$k], $excess);
        }
        IH_Player::update($p, array_merge($data, ['ship_type' => $type, 'cargo_holds' => $holds]));
        IH_Log::news('ship', sprintf('%s booted up a new %s.', $p->alias_name, $new['name']));
        return sprintf('Your new %s is online! After trade-in it cost %s credits.', $new['name'], IH_Game::fmt($cost));
    }

    /** Hourly: stock and demand recover toward their maximums. */
    /**
     * Every system in charted space, with how many hops away it is, nearest first.
     * Charted means visited, scanned or charted: what the hacker could know about.
     *
     * @return array list of [port, hops]
     */
    public static function charted($p) {
        global $wpdb;
        $charted = array_flip(IH_Player::charted_ids($p->id));
        $dist = IH_Pathfinder::distances(null, (int) $p->sector_id);
        $out = [];
        foreach (IH_DB::results($wpdb->prepare('SELECT * FROM %i', IH_DB::t('ports'))) as $port) {
            $sector = (int) $port->sector_id;
            if (!isset($charted[$sector], $dist[$sector])) continue;
            $out[] = [$port, (int) $dist[$sector]];
        }
        usort($out, function ($a, $b) { return $a[1] <=> $b[1]; });
        return $out;
    }

    /**
     * Charted ports that sell ($want 'buy') or buy ($want 'sell') one commodity, nearest first.
     * Used by the computer panel on the Port page and by the Computer page's port finder.
     *
     * @return array rows of ['port', 'price', 'units', 'hops', 'turns', 'reachable']
     */
    public static function search($p, $commodity, $want = 'buy', $limit = 10) {
        if (!isset(IH_Game::COMMODITIES[$commodity])) return [];
        $mode_wanted = $want === 'sell' ? 'buying' : 'selling';
        $move = (int) IH_Settings::get('move_turn_cost');
        $dock = (int) IH_Settings::get('dock_turn_cost');
        $rows = [];
        foreach (self::charted($p) as $entry) {
            list($port, $hops) = $entry;
            if (!self::is_trading_port($port)) continue;
            if (!in_array($commodity, self::goods($port), true)) continue;
            if (self::mode($port, $commodity) !== $mode_wanted) continue;
            $turns = $hops * $move + ($hops ? $dock : 0);
            $rows[] = [
                'port'      => $port,
                'price'     => self::price($port, $commodity),
                'units'     => self::qty($port, $commodity),
                'hops'      => $hops,
                'turns'     => $turns,
                'reachable' => (int) $p->turns_remaining >= $turns,
            ];
            if (count($rows) >= max(1, (int) $limit)) break;
        }
        return $rows;
    }

    /**
     * Where to go next: the charted ports that will buy what is in the holds, and, for empty
     * holds, where to hack or buy the next load. This is the question a trader asks after every
     * sale, and answering it on the Port page is what keeps the loop off the Computer page.
     *
     * With empty holds the list mixes DataHouses (hack) and Syndicates (buy) when both are charted,
     * rather than letting the DataHouse discount crowd every Syndicate out, and it includes the
     * system in the hacker's own subnet: after selling out at a Syndicate, buying there is the
     * cheapest next run of all.
     *
     * @param  object $p
     * @param  int    $limit rows to return
     * @return array  rows of ['port', 'commodity', 'mode', 'action', 'here', 'price', 'units',
     *                'value', 'hops', 'turns', 'reachable']; action is 'sell', 'hack' or 'buy'
     */
    public static function runs_for($p, $limit = 8) {
        $limit = max(1, min(50, (int) $limit));
        $move = max(0, (int) IH_Settings::get('move_turn_cost'));
        $dock = max(0, (int) IH_Settings::get('dock_turn_cost'));
        $turns = (int) $p->turns_remaining;
        $here = (int) $p->sector_id;
        $docked_id = (int) $p->docked_port_id;
        $credits = max(0, (int) $p->credits);
        $free = max(0, (int) IH_Player::holds_free($p));

        $carrying = [];
        foreach (array_keys(IH_Game::COMMODITIES) as $key) {
            if (isset($p->$key) && (int) $p->$key > 0) $carrying[$key] = (int) $p->$key;
        }
        $selling = !empty($carrying);
        $rows = [];

        foreach (self::charted($p) as $entry) {
            list($port, $hops) = $entry;
            if (!self::is_trading_port($port)) continue;
            $is_here = (int) $port->sector_id === $here;
            // Selling: the trading table on this page already covers the system you are in.
            if ($is_here && $selling) continue;

            foreach (self::goods($port) as $key) {
                $mode = self::mode($port, $key);
                $price = self::price($port, $key);
                if ($selling) {
                    // Somewhere to sell what is aboard.
                    if ($mode !== 'buying' || empty($carrying[$key])) continue;
                    $units = min($carrying[$key], self::qty($port, $key));
                } else {
                    // Nothing aboard: somewhere to hack or buy, sized to storage and credits.
                    if ($mode !== 'selling') continue;
                    $units = min(self::qty($port, $key), $free, intdiv($credits, max(1, $price)));
                }
                // Already connected to a DataHouse here: the tool rolled on connect caps the take.
                if (!$selling && $is_here && $docked_id === (int) $port->id && self::is_datahouse($port)) {
                    $units = min($units, max(0, (int) $p->hack_left));
                }
                if ($units < 1) continue;
                if ($is_here) {
                    // No route; connecting is the only cost, and nothing if already connected.
                    $cost = $docked_id === (int) $port->id ? 0 : $dock;
                } else {
                    $cost = $hops * $move + $dock;
                }
                $rows[] = [
                    'port'      => $port,
                    'commodity' => $key,
                    'mode'      => $mode,
                    'action'    => $selling ? 'sell' : (self::is_datahouse($port) ? 'hack' : 'buy'),
                    'here'      => $is_here,
                    'price'     => $price,
                    'units'     => $units,
                    'value'     => $units * $price,
                    'hops'      => $is_here ? 0 : (int) $hops,
                    'turns'     => $cost,
                    'reachable' => $turns >= $cost,
                ];
            }
        }

        // Best first: what the run is worth, then how far away it is. Selling ranks on the money
        // on offer; buying ranks on the cheapest goods, since the profit comes later.
        usort($rows, function ($a, $b) use ($selling) {
            if ($a['reachable'] !== $b['reachable']) return $a['reachable'] ? -1 : 1;
            $cmp = $selling ? $b['value'] <=> $a['value'] : $a['price'] <=> $b['price'];
            return $cmp ?: $a['hops'] <=> $b['hops'];
        });

        if ($selling) return self::spread($rows, 'commodity', $limit);

        // Buying: what is on offer right here comes first, then DataHouses and Syndicates take
        // turns, each list itself spread across the data classes. The kind whose best run is
        // better leads, so the first suggestion is still the best one.
        $out = [];
        $by_kind = ['hack' => [], 'buy' => []];
        foreach ($rows as $row) {
            if ($row['here'] && $row['reachable']) {
                if (count($out) < $limit) $out[] = $row;
            } else {
                $by_kind[$row['action']][] = $row;
            }
        }
        $lists = [];
        foreach ($by_kind as $list) {
            if ($list) $lists[] = self::spread($list, 'commodity', $limit);
        }
        // spread() keeps each list's best row first, and both are already in usort order.
        if (count($lists) === 2) {
            $a = $lists[0][0];
            $b = $lists[1][0];
            $first_better = $a['reachable'] !== $b['reachable'] ? $a['reachable']
                : ($a['price'] !== $b['price'] ? $a['price'] < $b['price'] : $a['hops'] <= $b['hops']);
            if (!$first_better) $lists = array_reverse($lists);
        }
        for ($i = 0; count($out) < $limit; $i++) {
            $added = false;
            foreach ($lists as $list) {
                if (!isset($list[$i])) continue;
                $out[] = $list[$i];
                $added = true;
                if (count($out) >= $limit) break;
            }
            if (!$added) break;
        }
        return $out;
    }

    /**
     * Round-robin the (already ranked) rows across one field, so the list is not filled by the
     * one value that happens to rank best: a hold of ore and a hold of biostock each need a buyer.
     */
    private static function spread(array $rows, $field, $limit) {
        $groups = [];
        foreach ($rows as $row) $groups[(string) $row[$field]][] = $row;
        $out = [];
        for ($round = 0; count($out) < $limit; $round++) {
            $added = false;
            foreach ($groups as $list) {
                if (!isset($list[$round])) continue;
                $out[] = $list[$round];
                $added = true;
                if (count($out) >= $limit) break;
            }
            if (!$added) break;
        }
        return $out;
    }

    public static function regenerate() {
        global $wpdb;
        $pct = max(0, (int) IH_Settings::get('port_regen_percent')) / 100;
        return IH_DB::query($wpdb->prepare(
            'UPDATE %i SET
                ore_qty = LEAST(ore_max, ore_qty + CEIL(ore_max * %f)),
                org_qty = LEAST(org_max, org_qty + CEIL(org_max * %f)),
                equ_qty = LEAST(equ_max, equ_qty + CEIL(equ_max * %f)),
                spec_qty = LEAST(spec_max, spec_qty + CEIL(spec_max * %f))
             WHERE port_class BETWEEN 1 AND 8',
            IH_DB::t('ports'), $pct, $pct, $pct, $pct
        ));
    }
}
