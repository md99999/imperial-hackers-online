<?php
/**
 * The FAQ page: answers to the questions hackers ask most, readable by anyone. [ih_faq]
 *
 * To add a question, add an entry to $ih_faq: a question and its answer as HTML. Figures that
 * come from Settings are read live, so the answers stay right when the settings change.
 *
 * @var object|null $p the hacker, when one is signed in
 */
if (!defined('ABSPATH')) exit;
$ih_s = IH_Settings::all();
$ih_url = function ($key, $label) { return '<a href="' . esc_url(IH_UI::url($key)) . '">' . esc_html($label) . '</a>'; };
$ih_fmt = function ($n) { return IH_Game::fmt($n); };
$ih_core = esc_html(IH_Game::subnet($ih_s['core_sectors']));

$ih_faq = [
    'What is the sequence of play?' => '
        <p>A typical turn of play runs through three pages, in this order:</p>
        <ol>
            <li><strong>' . $ih_url('computer', 'Scanner') . ':</strong> where you are and what is nearby. It shows your subnet,
                its routes and a scan of the subnets next door, and the systems near you: DataHouses to hack data from and
                Syndicates to trade it with. Plan a route here, with its Risk and the honeypots it calls for.</li>
            <li><strong>' . $ih_url('port', 'Systems') . ':</strong> the system you are connected to. Hack data out of a
                DataHouse or buy and sell at a Syndicate, then see where to sell what you carry, or where to hack or buy next, with
                <em>Route &amp; Connect</em> or <em>Route &amp; Hack In</em> to get there in one click.</li>
            <li><strong>' . $ih_url('planet', 'Buildings') . ':</strong> once your runs have paid for one, your buildings turn
                scammers into wealth while you are away. Assign scammers, security bots and honeypots, build the Security
                Stack and watch each building\'s Defence rating and earnings.</li>
        </ol>
        <p><strong>' . $ih_url('ship', 'My Computer') . '</strong> is your computer\'s status page. It shows your storage, the
        security bots it can command and the honeypots on board, its Defence and Offence ratings, your hacker record
        (rank, experience, pwns, net worth, turns left), the data in storage (with a Wipe button), what waits in your Room at
        Aurelia Prime, and <em>Your vaults</em>, where you can draw on any building\'s vault from anywhere. You can rename
        your computer there too.</p>',

    'How do I defend my building?' => '
        <p><strong>Security bots are what keep a building yours.</strong> A rival has to burn through the building\'s honeypots
        and then defeat every one of its security bots before they can claim it, so:</p>
        <ul>
            <li><strong>Assign security bots</strong> from your Room on the building\'s page (Assign and Remove). A building with
                none can be put under siege and claimed without a fight.</li>
            <li><strong>Add honeypots too.</strong> They soak up an attack first, one point of strength each, so the attacker wastes
                security bots on decoys.</li>
            <li><strong>Build the Security Stack.</strong> Each level makes every security bot count 25% more, and from level 3 a
                hack-back system hits rival computers that route into the subnet.</li>
            <li><strong>Watch the Defence rating</strong> on the ' . $ih_url('planet', 'Buildings') . ' page. Aim for Solid (holds off a
                full Scrapdeck 386) early and Hardened once rivals run bigger computers.</li>
            <li><strong>Answer a siege.</strong> A rival cannot claim your building until ' . (int) $ih_s['siege_hours'] . ' hours after
                their first attack, and never the same day. "Building under attack" in your Messages is your cue to route back and
                reinforce.</li>
        </ul>
        <p>Your scammers recruit security bots and set up honeypots in the building every day, and crewmates can add theirs.</p>',

    'How do I attack?' => '
        <p>Attacks happen outside the Imperial Core (subnets 001-' . $ih_core . '), from the ' . $ih_url('computer', 'Scanner') . '
        page while you are in the same subnet as your target. Each attack costs ' . (int) $ih_s['attack_turn_cost'] . ' turn and commits
        security bots from your Room, up to what your computer can direct.</p>
        <ul>
            <li><strong>A rival\'s computer:</strong> you fight only its honeypots. Break through them all and the computer goes down:
                you score a pwn and loot ' . (int) $ih_s['loot_percent'] . '% of the credits they carry and the data in their storage.</li>
            <li><strong>A rival\'s building:</strong> its honeypots first, then its security bots. When they are gone, the first
                attack has started a siege; claim it once the siege runs out for a capture bonus of experience.</li>
            <li><strong>A honeypot field</strong> holding a subnet: burn it down to free the subnet.</li>
            <li><strong>A Colonial Counter Hack Team group:</strong> the Imperium pays a bounty for each security bot you knock out
                (attacking the White Hat Institute or the Bug Bounty League hurts your alignment instead). You find these groups
                with the Scanner: its network scan flags subnets next door that hold hostile defences, and once you are in their
                subnet, its Subnet defences panel lists each group with an Attack button. Offensive groups strike as you route in,
                so carry enough honeypots.</li>
        </ul>
        <p>Before you attack a rival computer, check <em>Your attack</em> beside it: Outmatched, Even, Favoured or Overwhelming.
        The Systems and My Computer pages also flag anything you can attack in your subnet, and hostile defences next door,
        with a link to the Scanner.</p>',

    'How do I build up my defence when I go out on the routes?' => '
        <p>Out in the subnets, <strong>honeypots are your computer\'s only defence</strong>: raids, the Colonial Counter Hack Team,
        hack-back systems and rival hackers all have to burn through them before they reach your computer.</p>
        <ul>
            <li><strong>Plan the route first.</strong> The route planner on the ' . $ih_url('computer', 'Scanner') . ' shows the
                Risk, the honeypots recommended for that route and how many you carry.</li>
            <li><strong>Top up before you leave.</strong> Honeypots cost ' . $ih_fmt($ih_s['price_shield']) . ' credits at the
                Imperial Store (subnet 001) or the Imperial Network Building.</li>
            <li><strong>Mind your computer\'s limit.</strong> Each type carries only so many; the Blackice Sentinel carries the most.
                Your <em>Defence rating</em> on ' . $ih_url('ship', 'My Computer') . ' tells you how far out you are safe.</li>
            <li><strong>Restock as you go.</strong> Slipping away from a raid burns some honeypots, and being caught by a defensive
                tool burns one.</li>
        </ul>',

    'How do I go on the offence?' => '
        <ul>
            <li><strong>Build an attack force.</strong> Buy security bots (' . $ih_fmt($ih_s['price_fighter']) . ' credits each) at the
                Imperial Store or the Network Building; your scammers also recruit them in your buildings.</li>
            <li><strong>Get a computer that hits harder.</strong> Your attack strength is the security bots your computer directs
                times its attack rating. The Blackice Sentinel (1.4), Spectre Mainframe (1.3) and Quantum Throne (1.5) are the
                fighters; see your <em>Offence rating</em> on ' . $ih_url('ship', 'My Computer') . '.</li>
            <li><strong>Scout, then strike.</strong> The Scanner shows rival computers, buildings and defences in your subnet and
                a reading of the subnets next door. Pick fights you are Favoured in.</li>
            <li><strong>Trap the routes.</strong> Deploy an offensive honeypot field in a subnet rivals pass through; it springs on
                every rival computer that routes in.</li>
            <li><strong>Hunt as a crew.</strong> Crewmates cannot hit each other, and every pwn counts for the crew\'s ranking.</li>
        </ul>',

    'What part do security bots play, and where?' => '
        <p>Security bots wait in your Room at Aurelia Prime and do two jobs:</p>
        <ul>
            <li><strong>Attacking:</strong> your computer directs them, up to its limit, against rival computers, buildings,
                honeypot fields and Colonial Counter Hack Team groups.</li>
            <li><strong>Defending buildings:</strong> assigned to a building, they are what stops it being taken.</li>
        </ul>
        <p>They <strong>never</strong> guard your computer or a subnet: out on the routes your computer relies on honeypots alone,
        and subnets are held with honeypot fields.</p>',

    'How do security bots help me, and where?' => '
        <ul>
            <li><strong>In your buildings</strong> they protect your vault, scammers, data and Security Stack. Each Security Stack
                level makes them count 25% more, so a well-built building needs far fewer of them.</li>
            <li><strong>On the attack</strong> they earn you pwns, loot, captured buildings with their vaults, Colonial Counter Hack
                Team bounties and experience.</li>
            <li><strong>Where to get them:</strong> the Imperial Store and the Network Building sell them, and every building\'s
                scammers recruit more each day.</li>
        </ul>
        <p>The Defence guide in ' . $ih_url('howto', 'How to Play') . ' lists the security bots a building needs at each
        Security Stack level.</p>',

    'How do honeypots help, and where should I assign them?' => '
        <p>Honeypots are decoys: an attack spends itself on them before it reaches anything real. They work in three places.</p>
        <ul>
            <li><strong>Your computer (first priority):</strong> its only defence on the routes, and the more you carry, the better
                your chance of slipping away from a raid untouched. Keep it near the route\'s recommendation.</li>
            <li><strong>Your buildings:</strong> they soak up attacks before the security bots fight. They cannot hold a building
                on their own, so add them alongside security bots.</li>
            <li><strong>Subnets:</strong> deploy them from the Scanner outside the Imperial Core. A <em>defensive</em> field claims
                the subnet; an <em>offensive</em> field also springs on rival computers that route in.</li>
        </ul>
        <p>Each building\'s scammers set up one honeypot a day per 1,000 of them, which you can assign or take back out.</p>',

    'How do I best use scammers?' => '
        <ul>
            <li><strong>Put them to work.</strong> Recruit them at the Imperial Store or inside Aurelia Prime
                (' . $ih_fmt($ih_s['price_colonist']) . ' credits each) and assign them to a building. They earn nothing waiting in your
                Room, and they are lost with it if your computer goes down.</li>
            <li><strong>Fill the building.</strong> Every hour they pay credits into the vault, turn up data, recruit security bots
                and set up honeypots. A crew grows ' . (int) $ih_s['crew_growth_percent'] . '% a day by itself up to the building\'s capacity.</li>
            <li><strong>Feed them.</strong> Every 1,000 scammers need ' . (int) $ih_s['vending_per_1000'] . ' stocked vending machine
                (' . $ih_fmt($ih_s['price_vending']) . ' credits at the Imperial Store or the Network Building, ' . $ih_fmt($ih_s['vending_restock']) . ' a day to restock).
                Short of machines, a building stops growing, and after ' . (int) $ih_s['vending_grace_days'] . ' days scammers start to walk out.
                Contribute to the building\'s supply fund so the restocking never comes up short.</li>
            <li><strong>Keep the data fence on</strong> to have their data sold into the vault (' . (int) $ih_s['fence_percent'] . '% of
                base price) without spending turns or storage.</li>
            <li><strong>Build the Security Stack.</strong> Each level needs enough scammers in the building, and adds 10% to its
                output.</li>
            <li><strong>Pick the right building type.</strong> Each earns differently; the building\'s page shows its daily take per
                1,000 scammers.</li>
        </ul>',

    'What are the Seized Funds, and how do I win them?' => '
        <p>Every fine the Colonial Counter Hack Team collects goes into its vault as Seized Funds, along with ' . (int) $ih_s['takedown_seize_percent'] . '% of the credits a hacker carries when the Federal Security Forces or the Counter Hack Team take their computer down, so the pot grows every
            time someone is caught, and it never holds less than ' . $ih_fmt($ih_s['vault_seed']) . ' credits. The ' . $ih_url('rankings', 'Rankings') . ' page shows how much is inside and
            the region the vault is hidden in, but not its subnet: you have to find it.</p>
        <p>Route through that region and watch the ' . $ih_url('computer', 'Scanner') . ': it shows the vault when you reach its
            subnet. Cracking it costs ' . (int) $ih_s['vault_turn_cost'] . ' turns.
            ' . (int) min(95, $ih_s['vault_detect_chance']) . '% of attempts are caught: you pay a ' . (int) $ih_s['vault_fine_percent'] . '% fine on
            the credits you carry, and it goes straight into the vault. Get in and you take ' . (int) $ih_s['vault_payout_percent'] . '% of the
            Seized Funds, the rest stays inside for the next hacker, and the vault moves to a new hiding place.</p>
        <p>Credits on hand can be looted, so carry few when you try, and bank your winnings in a building vault.</p>',
    'What is the Bug Bounty?' => '
        <p>A pot of credits hidden in one subnet outside the Imperial Core, with no clue to where. It starts at
            ' . $ih_fmt($ih_s['bounty_seed']) . ' credits and grows ' . (int) $ih_s['bounty_growth_percent'] . '% every day until someone finds it; the
            ' . $ih_url('rankings', 'Rankings') . ' page shows what it is worth now.</p>
        <p>The first hacker to route into that subnet takes all of it, automatically. A new bounty is then hidden somewhere
            else, so it pays to explore subnets you have not visited.</p>',
    'What is the Imperial Syndicate Payment?' => '
        <p>' . ((int) $ih_s['syndicate_payment'] > 0
            ? 'Every night, at daily maintenance, the Imperial Syndicate pays every hacker ' . $ih_fmt($ih_s['syndicate_payment']) . '
            credits, straight into your credits on hand. You get it once a night whether or not you played that day.'
            : 'A nightly payment from the Imperial Syndicate to every hacker. It is turned off on this network at the moment.') . '</p>
        <p>Credits on hand can be looted, so move what you do not need into a building vault.</p>',
    'What is a good strategy for a new hacker?' => '
        <ol>
            <li><strong>Learn the data run in the Imperial Core.</strong> Hack data from a DataHouse and sell it to a Syndicate; the
                Systems page shows where to sell and Route &amp; Connect gets you there. Nothing can attack you in subnets
                001-' . $ih_core . '.</li>
            <li><strong>Rotate DataHouses.</strong> More than ' . (int) $ih_s['repeat_free_visits'] . ' connections to the same one in a day
                raises your chance of being caught.</li>
            <li><strong>Spend early profits on storage.</strong> More datacrons, more profit per run.</li>
            <li><strong>Load up on honeypots</strong> before your first trip outside the Core, and follow the route planner\'s
                recommendation.</li>
            <li><strong>Save for a Shell Company</strong> (' . $ih_fmt($ih_s['price_worldseed']) . ' credits at the Imperial Network
                Building) or claim an unowned building, then fill it with scammers. Buildings earn while you are away.</li>
            <li><strong>Guard it</strong> with security bots and honeypots, and build the Security Stack.</li>
            <li><strong>Join a crew</strong> once crews open, to share buildings and rank together.</li>
        </ol>',
];
?>
<?php if (IH_Shortcodes::att('logo', '1') !== '0') { $ih_logo_small = !empty($p) || IH_Shortcodes::att('compact', false); include IH_PATH . 'includes/frontend/views/_logo.php'; } ?>
<div class="ih-panel ih-faq">
    <h2>Frequently asked questions</h2>
    <p class="ih-small ih-dim">Click a question to open its answer. The full rules are in <?php echo esc_html($ih_url('howto', 'How to Play')); ?>.</p>
    <?php foreach ($ih_faq as $ih_q => $ih_a) : ?>
        <details class="ih-help ih-faq-item">
            <summary><?php echo esc_html($ih_q); ?></summary>
            <div class="ih-faq-answer"><?php echo wp_kses_post($ih_a); ?></div>
        </details>
    <?php endforeach; ?>
</div>
