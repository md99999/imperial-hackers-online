# Network Founding

Network Founding menu (the engine calls this the Universe Forge)
- Found the network
- Validate network: checks every subnet has routes, no subnet exceeds 6 routes, all routes lead
  to real subnets, every subnet is reachable from Aurelia and can return to it, and the Computer
  Store, the Imperial Network Building and Aurelia Prime all exist
- Export network: downloads subnets, routes, systems, buildings and Colonial Counter Hack Team groups as JSON
- Reset network: erases everything without founding a new network

> **At your own risk.** Founding or resetting a network permanently erases game data and cannot be
> undone; take a database backup first. The plugin is provided as is, without warranty, and the
> author accepts no responsibility for data loss. See the Disclaimer in the main README.

Destructive actions require:
1. Warning checkbox
2. Typing `FOUND` (or `RESET`)
3. `manage_options` capability and a valid nonce
4. An entry in the audit log (Imperial Hackers Online → Logs)

## Founding steps
1. Scatter N subnets (100-5,000) on a jittered 1000x1000 grid. The subnets nearest the centre become the Imperial Core (001-010), with Aurelia as subnet 001.
2. Link each subnet to 1-5 of its nearest neighbours, both ways, capped at 6 routes.
3. Join any disconnected clusters through their closest pair of subnets.
4. Make a percentage of routes outside the Imperial Core one-way, keeping each change only if every subnet can still reach Aurelia and be reached from it.
5. Divide the rest of the net into named zones (for example Botnet Basin or the Darknet Marches), each the region around a random seed subnet. Network charts sell one zone at a time.
6. Place the Imperial Store (class 0) and the Crown building Aurelia Prime in subnet 001, the Imperial Network Building (class 9) 4-8 hops from Aurelia, and DataHouses and Syndicates (classes 1-8) at the chosen density, each with a random mix of data and a name made of a cyber-security in-joke and a kind of site, such as "Salted Hash Exchange" or "Hunter2 Data Vault". Some deal in Crypto Vaults (+R), more often far from Aurelia.
7. Scatter unclaimed buildings and seed Colonial Counter Hack Team defence groups. The Cobalt Wardens' home cluster is the subnet farthest from Aurelia.

A seed can be supplied to reproduce the same network.
