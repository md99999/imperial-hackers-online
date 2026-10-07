Imperial Hackers Online (wp-admin menu, requires `manage_options`)
- Dashboard: network stats, page status, install health (folder name, duplicate copies, a stray `.git`), **Create pages & menu**
- Network Founding: current network summary, Validate, Export (JSON), Found the network, Reset
- Settings: turns per day, turn costs, starting credits and storage, prices, system regeneration, raids, Imperial Core size
- Hackers: send a message to all hackers; edit subnet, turns, credits and Room security forces; delete a hacker
- Systems: browse by class, restock all
- Buildings: browse owned and unowned buildings
- Maintenance: run hourly/daily jobs now, see last and next run
- Logs: admin audit log and Imperial Hacker News

Every admin action posts to `admin-post.php` with a nonce and a capability check, and is recorded in the audit log.

**Disclaimer:** you run this plugin at your own risk. Every effort has been made to write it safely,
but no website can be guaranteed secure, and the author accepts no responsibility or liability for
loss or damage arising from its use. See the Disclaimer section in the main README.
