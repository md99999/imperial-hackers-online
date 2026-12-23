=== Imperial Hackers Online ===
Contributors: md99999
Tags: game, turn-based, strategy, multiplayer, hacking
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A turn-based hacking, data-trading and conquest game, played by your site's members through ordinary WordPress pages.

== Description ==

The Imperium Hackers Group has opened its frontier to novice hackers on the colony planet Cryptara Prime. Its systems are networked through hubs and routes, and every system holds a wealth of information. Hack it, sell it, build a criminal empire of buildings full of scammers, and climb from humble Vagrant to Imperial Hacker.

Imperial Hackers Online is a fictional game built around the themes of trading and hacking. No real hacking takes place: every system, network, tool and piece of data in it is made up, and nothing in the game touches any real computer or account.

Players sign in to your WordPress site and play in the browser. There is nothing to download.

* **Build a fortune:** route between subnets, hack data out of DataHouses and sell it to Syndicates. Net worth is the main measure of success.
* **Earn your title:** gain experience by hacking, selling, haggling, exploring and fighting, and climb sixteen ranks from Vagrant to Imperial Hacker.
* **Explore the net:** chart subnets, systems and routes to find the most valuable data and the best places to sell it.
* **Build a hacked empire:** claim buildings or set up Shell Companies, staff them with scammers who earn credits, and fortify them.
* **Fight:** defend your buildings with security bots, carry honeypots, and take on the Colonial Counter Hack Team, Federal Security Forces raids and rival hackers, alone or as a crew.

Each hacker gets a set number of turns a day (75 by default), so the best players plan carefully. The game is configured, monitored and reset from its own admin screens, and every page is a shortcode you can place where you like.

The full guide, including setup, cron and every setting, is in the README.md file that comes with the plugin.

== Installation ==

1. Upload the plugin through Plugins > Add New > Upload Plugin, or copy the imperial-hackers-online folder into wp-content/plugins.
2. Activate Imperial Hackers Online. This creates the game's tables and schedules its hourly and daily jobs.
3. Go to Imperial Hackers Online > Network Founding, review the options, and found the network. Then click Validate network.
4. Go to Imperial Hackers Online > Dashboard and click Create pages & menu.
5. Let players in: create accounts for them, or allow registration under Settings > General (as Subscribers, with an anti-bot plugin on the form).
6. Optionally, run the hourly and daily jobs from a real cron job rather than WP-Cron. Imperial Hackers Online > Maintenance shows the commands for your site.

== Frequently Asked Questions ==

= Does this do any real hacking? =

No. Everything in the game is fictional, and nothing in it touches any real computer, network or account.

= Can I wipe the game and start again? =

Yes. Founding a new network under Imperial Hackers Online > Network Founding erases the old network and all hacker data.

== Changelog ==

= 1.1.1 =
* Cron maintenance scripts refuse to run as root, load only the WordPress named with --wp-path, and refuse when their files or folders are world-writable or owned by an unexpected user.
* Health screen warns when a shipped PHP, JS or CSS file no longer matches this release.
* README: guidance on a separate read-only cron user and checking files before each run.

= 1.1.0 =
* Security hardening: all output is escaped where it is printed, and every database query is prepared, with table names passed as identifiers.
* Values in game error messages are escaped where they are raised.
* Passes the WordPress Plugin Check with no findings.
* Continuous integration: PHP lint and tests on PHP 7.4 to 8.4, WordPress tests, CodeQL and a blocking Plugin Check.

= 1.0.0 =
* First release.
