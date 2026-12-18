<?php
if (!defined('ABSPATH')) exit;
$s = IH_Settings::all();
$fields = [
    'General' => [
        'allow_new_players' => ['Allow new hackers', '1 = open registration, 0 = closed.'],
        'turns_per_day' => ['Turns per day', 'Turns reset at midnight (site timezone). Unused turns do not carry over.'],
        'news_retention_days' => ['Keep news for (days)', ''],
        'team_max_members' => ['Max crew size', 'Hackers per crew. 0 = unlimited. While the safeguard below is on, a crew is also held to a third of the active hackers.'],
        'team_min_active' => ['Active hackers before crews open', 'New crews can only be formed once this many hackers have played recently, and while it is on no crew may hold more than a third of them, so there is always another crew to compete with. 0 turns the safeguard off.'],
        'team_active_days' => ['Active means played in the last (days)', ''],
        'mail_per_hour' => ['Mail limit (messages an hour)', 'How many private and crew messages one hacker may send an hour, counting each inbox a message lands in (a crew message to five crewmates counts five). Stops inbox flooding. Sysop announcements are not limited. 0 = no limit.'],
        'hack_news_chance' => ['DataHouse hacks in the news (%)', 'Chance that a DataHouse hack, or a hacker caught at one, makes Imperial Hacker News. An RE Shell hack always does. 0 keeps them out.'],
    ],
    'Turn costs' => [
        'move_turn_cost' => ['Route to an adjacent subnet', ''],
        'dock_turn_cost' => ['Connect to a system', 'Trading while connected is free.'],
        'attack_turn_cost' => ['Attack', ''],
        'siege_hours' => ['Siege window (hours)', 'A hacker\'s building cannot be claimed until this long after the first attack on it, and never on the same day the siege began, so the owner has time to see the message and reinforce it. Unowned buildings can be claimed at once.'],
        'loot_percent' => ['Loot when you take down a hacker (%)', 'Share of the loser\'s credits on hand and of the data in their storage that the winner takes. Storage limits how much data fits. 0 turns looting off.'],
    ],
    'New hackers' => [
        'starting_credits' => ['Starting credits', ''],
        'starting_fighters' => ['Starting security bots', 'Put in the new hacker\'s Room.'],
        'starting_shields' => ['Starting honeypots', 'Put in the new hacker\'s Room.'],
        'starting_holds' => ['Starting storage', 'Also the storage a replacement Scrapdeck 386 comes with.'],
    ],
    'Economy' => [
        'port_regen_percent' => ['System regeneration % per hour', 'How fast systems restock and regain demand.'],
        'fence_percent' => ['Building fence price (%)', 'Buildings with the data fence on sell the data their scammers turn up every hour, straight into the vault, at this share of each data class\'s base market price. No turns or storage needed.'],
        'datahouse_discount_percent' => ['DataHouse cost effort discount (%)', 'The cost effort at a DataHouse is the market price for the data less this much.'],
        'max_haggle_attempts' => ['Haggle attempts', 'Failed counter-offers allowed before a sysop refuses to buy or sell that data class with the hacker for an hour.'],
        'price_fighter' => ['Security bot price', ''],
        'price_shield' => ['Honeypot price', ''],
        'price_hold_base' => ['Storage base price', 'Each additional datacron costs 5 credits more than the last.'],
        'price_worldseed' => ['Shell Company price', ''],
        'price_colonist' => ['Scammer signing fee (credits each)', 'Per scammer, so 1,000 scammers cost 1,000 times this.'],
        'price_vending' => ['Vending machine price', 'Bought at the Imperial Store. Scammers need them to stay in a building.'],
        'vending_per_1000' => ['Vending machines needed per 1,000 scammers', 'A building needs this many vending machines, kept stocked, for every 1,000 scammers. 0 turns vending machines off.'],
        'vending_restock' => ['Vending machine restock (credits a day each)', 'Paid at daily maintenance for each machine in use, from the building\'s supply fund (and its vault, if the setting below allows).'],
        'vending_stack_percent' => ['Restock rise per Security Stack level (%)', 'Each Security Stack level adds this much to a building\'s restock, so bigger operations need more attention.'],
        'vending_vault_pays' => ['Vault pays the restock', '1 = when the supply fund runs dry the vault pays, 0 = only the supply fund pays, so hackers have to come back and top it up.'],
        'vending_warn_days' => ['Warn when the supply fund runs low (days)', 'Owners are told on their next visit when a building\'s supply fund covers fewer days of restocking than this. 0 = no warning.'],
        'vending_grace_days' => ['Vending grace (days)', 'Days a building can go short of stocked machines before scammers start to walk out, so a hacker who misses a day or two can catch up.'],
        'vending_desert_percent' => ['Scammers walking out a day (%)', 'Once the grace runs out, this share of the scammers without a stocked machine walks out every day until it is fixed.'],
        'crew_growth_percent' => ['Crew growth (% a day)', 'How much each building\'s crew of scammers grows by itself every day, up to the building\'s capacity. It compounds, so small changes matter.'],
        'planet_output_percent' => ['Building output (%)', 'Scales every building type\'s daily earnings and security-force recruiting. 100 is the base rate; each Security Stack level adds a further 10%.'],
        'price_nebula_chart' => ['Network chart price', 'Charts every subnet in one zone of the net.'],
    ],
    'Exploration' => [
        'discovery_chance' => ['Discovery chance %', 'Chance that a first visit to a subnet outside the Imperial Core turns up a data dump, a crypto wallet, abandoned security bots, an old network map, or trouble.'],
    ],
    'Federal Security Forces raids' => [
        'raid_chance' => ['Raid chance %', 'Chance of a raid on each route hop or connection just outside the Imperial Core; it rises by a tenth of itself for every hop further from Aurelia. 0 turns raids off.'],
        'raid_strength_percent' => ['Raid strength %', 'Scales the number of agents in a raid.'],
    ],
    'Colonial Counter Hack Team detection' => [
        'detect_chance' => ['Detection chance %', 'Chance that a Colonial Counter Hack Team defensive tool spots you when you connect to a system or route into a subnet outside the Imperial Core. You are kicked off: the turn is lost, you pay a fine and lose one honeypot (never the last). 0 turns detection off.'],
        'detect_penalty_percent' => ['Fine (% of credits on hand)', 'What a detection costs, at least 25 credits.'],
        'repeat_free_visits' => ['Free repeat visits to a DataHouse', 'Connections to the same DataHouse within 24 hours before its defenders start watching for you.'],
        'vault_turn_cost' => ['Turns to try the vault', 'Turns one attempt to crack the Colonial Counter Hack Team vault costs. Every detection fine goes into the vault as Seized Funds.'],
        'vault_detect_chance' => ['Vault detection chance %', 'Chance an attempt on the vault is caught (capped at 95%). A caught hacker pays the fine below, and it goes into the Seized Funds.'],
        'vault_fine_percent' => ['Vault fine (% of credits on hand)', 'What getting caught at the vault costs, at least 25 credits.'],
        'takedown_seize_percent' => ['Credits seized on a takedown %', 'When the Federal Security Forces or a Colonial Counter Hack Team group take a computer down, they confiscate this share of the credits on hand into the Seized Funds. A rival hacker\'s honeypot field does not.'],
        'vault_seed' => ['Seized Funds minimum', 'Credits the vault always holds, from the day a network is founded. A payout never leaves less than this inside.'],
        'vault_payout_percent' => ['Vault payout %', 'Share of the Seized Funds a hacker who cracks the vault takes. The rest stays in for the next one.'],
        'repeat_detect_step' => ['Extra detection % per repeat visit', 'Added to the chance of being caught for each connection to the same DataHouse beyond the free ones, in the last 24 hours (capped at 80%). This applies in the Imperial Core too.'],
    ],
    'Imperial Syndicate Payment' => [
        'syndicate_payment' => ['Nightly payment (credits)', 'Paid by daily maintenance to every hacker, once a night, into their credits on hand. 0 turns it off.'],
    ],
    'Bug Bounty' => [
        'bounty_seed' => ['Bug Bounty seed', 'Credits a new Bug Bounty starts with. It is hidden in a secret subnet outside the Imperial Core; the first hacker to route in takes all of it, and a new one is hidden elsewhere.'],
        'bounty_growth_percent' => ['Daily growth %', 'Added to the Bug Bounty each day by daily maintenance, compounding, until someone finds it.'],
    ],
    'Network' => [
        'core_sectors' => ['Imperial Core subnets', 'Subnets 001-N are the protected Imperial Core. Applied at the next network founding.'],
        'vraxori_regeneration_rate' => ['Cobalt Wardens regeneration / hour', 'Security bots per group, up to ' . IH_Factions::VRAXORI_MAX_FIGHTERS . '.'],
    ],
];
?>
<?php IH_Admin::print_form_open('save_settings'); ?>
    <?php foreach ($fields as $section => $rows) : ?>
        <h2><?php echo esc_html($section); ?></h2>
        <table class="form-table" role="presentation">
            <?php foreach ($rows as $key => $row) :
                $text = in_array($key, IH_Settings::text_keys(), true); ?>
                <tr>
                    <th><label for="ih-<?php echo esc_attr($key); ?>"><?php echo esc_html($row[0]); ?></label></th>
                    <td>
                        <input id="ih-<?php echo esc_attr($key); ?>" name="ih[<?php echo esc_attr($key); ?>]"
                               type="<?php echo $text ? 'text' : 'number'; ?>" <?php echo $text ? '' : 'min="0"'; ?> <?php echo isset(IH_Settings::MAX[$key]) ? 'max="' . (int) IH_Settings::MAX[$key] . '"' : ''; ?>
                               value="<?php echo esc_attr($s[$key]); ?>" class="<?php echo $text ? 'regular-text' : 'small-text'; ?>">
                        <?php if ($row[1]) : ?><p class="description"><?php echo esc_html($row[1]); ?></p><?php endif; ?>
                        <?php
                        // Every field shows its default, and percentages their ceiling.
                        $ih_pct = IH_Settings::is_percent($key) || strpos($key, 'percent') !== false || strpos($key, 'chance') !== false;
                        $ih_def = IH_Settings::defaults()[$key];
                        ?>
                        <p class="description">Default: <?php echo esc_html($text ? $ih_def : IH_Game::fmt($ih_def) . ($ih_pct ? '%' : '')); ?><?php
                            if (isset(IH_Settings::MAX[$key])) echo esc_html(' · Highest allowed: ' . (IH_Settings::is_percent($key) ? (int) IH_Settings::MAX[$key] . '%' : IH_Game::fmt(IH_Settings::MAX[$key]))); ?>.</p>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>
    <?php endforeach; ?>
    <?php submit_button('Save settings'); ?>
</form>
