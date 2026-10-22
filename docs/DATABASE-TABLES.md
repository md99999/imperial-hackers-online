All tables use the site's table prefix (shown here as `wp_`). The schema lives in `sql/install-schema.php`, which is a PHP file so that no web server will serve it.

| Table | Contents |
|---|---|
| wp_ih_players | one row per hacker, linked to a WordPress user: subnet, computer, storage and data, Room, credits, turns, experience, alignment |
| wp_ih_sectors | subnets: id, map x/y, zone name (`nebula`), Imperial Core flag (`is_core`), banner |
| wp_ih_warps | directed routes (from_sector, to_sector) |
| wp_ih_ports | one system per subnet: class 0-9, per-data-class quantity and maximum, Crypto Vaults (`spec_*`) |
| wp_ih_planets | buildings: type, owner, scammers, security forces, honeypots, Security Stack level, vault |
| wp_ih_messages | private messages between hackers, and system notices |
| wp_ih_fleets | deployed security forces: hacker-owned, or the Colonial Counter Hack Team (owner 0) |
| wp_ih_explored | which subnets each hacker has charted or visited (drives the map and scanner) |
| wp_ih_news | Imperial Hacker News feed |
| wp_ih_admin_log | admin audit log |

The columns keep the engine's names (see *Engine vocabulary* in the README): `ore` = Private Data,
`organics` = Consortium Secrets, `equipment` = Imperial Data, `isotopes` = Crypto Vaults,
`cargo_holds` = storage, `colonists` = scammers, `fighters` = security forces, `shield_points` =
honeypots, `worldseeds` = Shell Companies.

Game settings are stored in the `ih_settings` option rather than a table.
Other options: `ih_universe` (last network founding summary), `ih_page_ids`, `ih_db_version`, `ih_last_hourly`, `ih_last_daily`, `ih_cron_log` (the Cron Maintenance Log: the last 10 days of scheduled-job runs, shown on the Maintenance page).
