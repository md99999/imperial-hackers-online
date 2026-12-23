# Security Policy

## Reporting a vulnerability

Please report security problems privately, by email, rather than opening a public issue:

**sysop@maddogproductions.online**

Please do not post the details publicly until a fix is available, so that sites running the game
are not exposed in the meantime.

### What to include

The more of this you can give, the faster it can be fixed:

- what the problem is, and what an attacker could do with it
- the steps to reproduce it, ideally with the exact request, URL or form involved
- the plugin version (shown on the Plugins screen and in the game's footer bar)
- WordPress and PHP versions, and anything unusual about the site
- whether the attacker needs to be signed in, and with what role
- any proof-of-concept code, patch or suggested fix you have

### What to expect

This is a hobby project maintained by one person, so please be patient. The aim is to acknowledge
a report within a week, agree what the problem is and how serious it is, fix it and release a new
version, and credit you in the release notes if you would like that. No bounty is offered.

## How input is handled

For anyone auditing the plugin, this is the approach it takes. It is not a claim that the code is
flawless: it is what to check, and where a mistake would most likely be.

- **Every game action is a POST** carrying a WordPress nonce, checked with `wp_verify_nonce()`
  before anything happens, and refused outright unless the visitor is signed in and has a hacker.
- **Posted fields are read through one helper** that discards anything which is not a scalar, then
  casts to the type wanted: `(int)` for quantities and ids, `sanitize_key()` for fixed choices such
  as a data class or action, `sanitize_text_field()` for names and `sanitize_textarea_field()` for
  message bodies.
- **Every SQL statement with a variable in it uses `$wpdb->prepare()`** with placeholders. Values
  are never concatenated into SQL.
- **Where a column name is chosen at runtime** (Assign and Remove, trading a data class), the name is
  matched against a fixed whitelist in the code first, so a request cannot introduce one.
- **Output is escaped at the point of printing** with `esc_html()`, `esc_attr()` or `esc_url()`,
  and message text is escaped before `nl2br()`. Nothing from the database is echoed raw.
- **No file paths come from user input.** The only dynamic `include` statements use keys from a
  fixed list of pages, so directory traversal has nothing to act on.
- **Nothing in the plugin folder is served.** Every PHP file stops dead unless WordPress loaded it,
  the command-line scripts refuse anything but CLI, each directory holds an `index.php` so nothing
  can be listed, and the database schema lives in a PHP file rather than a `.sql` one so that a
  server with no rules for it cannot hand it out. The bundled `.htaccess` adds the same refusals on
  Apache for anything else that ends up in the folder, such as a `.git` directory from a clone.
- **No shell, `eval()`, `unserialize()` or dynamic code execution** anywhere in the plugin.
- **Ownership and capability are checked on the action, not the page.** Entering buildings, Assign and Remove,
  taking back security bots and reading mail all verify that the hacker owns the thing; admin functions
  require `manage_options` plus their own nonce. Hiding a link is never treated as a control.
- **Redirects are validated** with `wp_validate_redirect()`, so a crafted form cannot bounce a
  player off-site.
- **Guessing and flooding are rate-limited in the database.** Crew joins allow five attempts an hour
  per hacker and private or crew mail a configurable number of messages an hour (30 by default).
  The count and the check are one guarded `UPDATE`, so parallel requests get no extra tries.
- **Crew passwords** must be 10 to 64 characters, not a common password, and not contain the crew or
  hacker name (NIST SP 800-63B: length and a blocklist, no composition rules). They are stored with
  `wp_hash_password()`. Crews formed earlier keep their password until the leader changes it.
- **Security events are logged** (Imperial Hackers Online > Logs): forms without a valid nonce, wrong
  crew passwords, hitting the join or mail limits, and sysop-only actions tried by others. Entries hold
  the user, the connecting IP (`REMOTE_ADDR` only, never a forwarded header) and a short description;
  never a password, nonce or posted value. They are capped per user and kept for 90 days.
- **Turn, credit and stock changes are atomic** single UPDATE statements with the guard in the
  WHERE clause, so a double-submitted form cannot spend the same turn or credits twice.

## If you deploy from a git clone

The plugin is installed as a folder of files, so whatever is in that folder sits under your web
root. A clone of the repository carries a `.git` directory holding the whole project history; the
released zip does not. The plugin ships an `.htaccess` that refuses `.git`, `*.sql`, `*.md`, logs
and editor leftovers, and an `index.php` in every directory so nothing can be listed, but
`.htaccess` is Apache-only and nginx needs the rules in the README. The safe course is not to put
`.git` on the server at all: install the released zip, or build one with `git archive`, as
[Building a release zip](README.md#building-a-release-zip) describes.

## Scheduled maintenance

The game's jobs run from WP-Cron, so the safest real cron job is the `curl` request to
`wp-cron.php` that the README recommends: cron then runs no plugin code. The optional PHP scripts in
`maintenance/` refuse to run over the web, refuse to run as root unless told to, and refuse to load
WordPress when the files they would run are writable by everyone or owned by an unexpected user.
`--wp-path` pins the WordPress they load, and `--owner` makes them insist on running as a user that
can read the code but not change it. The wp-admin Health notice compares the installed code with the
release's SHA-256 checksums. None of this protects a server where an attacker can already write as
the files' owner or as root; the README's
[Protecting the maintenance scripts](README.md#protecting-the-maintenance-scripts) explains the
server setup and a checksum check kept outside the attacker's reach.

## What has been tested

Version 0.1.0 was probed on a local WordPress through the game's own form handler. The probes
included oversized and negative quantities, column names and SQL fragments posted in place of a data
class or item, path fragments such as `../../wp-config`, arrays posted where strings are expected,
script and HTML payloads in hacker, computer and message fields, oversized message bodies, and
attacks, recalls, vault withdrawals and message deletions aimed at things the hacker does not own.
Each page was then rendered to confirm no payload came back unescaped.

That probing found and fixed one serious bug: a huge purchase quantity overflowed the price
arithmetic, so security bots and scammers could be bought for nothing. Posted numbers are now
clamped to what the database holds, every shop purchase is capped at what the hacker can afford,
and an unpayable price is refused. It also fixed three smaller gaps: an array posted as the return
address caused a server error, message bodies had no server-side length limit, and deleting a
message that was not yours reported success (it never deleted anything).

This is a hobby project, not an audited product, and a clean run of these checks is evidence rather
than proof. Please still report anything you find.

## In scope

Anything in this plugin's own code, for example:

- a player action that works without being signed in, or without the right hacker or ownership
- one player affecting another's computer, buildings, credits or messages when the rules should not allow it
- SQL injection, cross-site scripting, cross-site request forgery, or a missing capability check
- an administrator-only function reachable by someone who is not an administrator
- a way to gain turns, credits or data that the game's rules do not permit

## Out of scope

- vulnerabilities in WordPress core, other plugins, themes, PHP, MySQL or the web server: report
  those to the projects concerned
- anything that requires an administrator account to exploit, since administrators can already
  edit plugin code and run arbitrary SQL
- missing hardening on the site around the plugin, such as weak passwords, no HTTPS, open
  registration without an anti-bot check, or an out-of-date WordPress install
- denial of service through sheer volume of requests, which is a hosting concern

## Supported versions

Only the latest release is supported. Fixes are made on the current version rather than backported,
so please update before reporting a problem, and keep sites up to date.

## No warranty

As set out in the [README](README.md) and the [GNU General Public License v2](LICENSE), this
software is provided **as is, without warranty of any kind**. You install and run it at your own
risk, and the author accepts no responsibility or liability for any loss, damage or compromise
arising from its use. Every effort is made to write it safely, but new vulnerabilities are
discovered in software of every kind every day and no website can be guaranteed secure.
