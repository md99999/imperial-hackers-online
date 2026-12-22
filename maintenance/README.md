# Maintenance scripts

Command-line scripts for running the game's scheduled jobs from a real (system) cron job:

| Script | Schedule | Does |
|---|---|---|
| `hourly_maintenance.php` | every hour | systems restock, scammers pay into vaults and recruit security bots, the Colonial Counter Hack Team regenerates and roams |
| `daily_maintenance.php` | once a day at the site's midnight | turns reset, scammer crews grow, old news and read mail purged |

Each script finds and loads WordPress by itself, so it can be run from any directory:

```
php /path/to/wordpress/wp-content/plugins/imperial-hackers-online/maintenance/hourly_maintenance.php --wp-path=/path/to/wordpress
```

Run them as an ordinary user, never root. Before loading WordPress each script checks that the files
it is about to run can't have been changed by anyone but their owner, and refuses with a message on
standard error if they could. `--wp-path` loads exactly that WordPress instead of searching upward
for one; `--owner=<user>` names the user that owns the site's files, so the script can insist on
running as a different user that can only read them; `--allow-root` overrides the root check (don't).
The checks are in `class-ih-cli-preflight.php`.

If you can, use the `curl` job on `wp-cron.php` instead: it runs both game jobs without cron running
any plugin code at all. See **Protecting the maintenance scripts** in the main README.

Running these alongside WP-Cron is safe: each job takes a database lock before it does anything,
so only one run of a kind happens at a time whatever started it, a run arriving while another is
working stands down, and each job refuses to run twice in the same period. WP-Cron does not need
to be disabled.

**Imperial Hackers Online → Maintenance** in wp-admin shows these commands with your site's real
paths, ready to copy into cPanel or a crontab.

For full cron setup instructions (cPanel, Plesk, crontab, Windows Task Scheduler, and the
recommended alternative of triggering `wp-cron.php`), see
**[Scheduled maintenance (cron)](../README.md#scheduled-maintenance-cron)** in the main README.
