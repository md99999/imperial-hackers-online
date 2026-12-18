<?php
if (!defined('ABSPATH')) exit;

class IH_Installer {

    public static function activate() {
        self::install_schema();
        if (get_option(IH_Settings::OPTION) === false) {
            update_option(IH_Settings::OPTION, IH_Settings::defaults());
        }
        IH_Maintenance::schedule();
    }

    public static function deactivate() {
        IH_Maintenance::unschedule();
    }

    /**
     * Sites that set up the game's pages before a new page existed get it on their own: any page
     * in IH_UI::PAGES missing from ih_page_ids is created. Sites that never set up pages are left
     * to the admin's Set up pages button.
     */
    public static function ensure_pages() {
        $ids = get_option('ih_page_ids', []);
        if (!$ids || !is_array($ids)) return;
        $missing = array_diff_key(IH_UI::PAGES, $ids);
        if (!$missing) return;
        foreach ($missing as $key => $def) {
            list($title, $slug, $shortcode) = $def;
            $existing = get_page_by_path($slug);
            $ids[$key] = ($existing && $existing->post_status !== 'trash') ? $existing->ID : wp_insert_post([
                'post_title' => $title, 'post_name' => $slug, 'post_content' => '[' . $shortcode . ']',
                'post_status' => 'publish', 'post_type' => 'page', 'comment_status' => 'closed', 'ping_status' => 'closed',
            ]);
        }
        update_option('ih_page_ids', $ids);
    }

    public static function maybe_upgrade() {
        if (get_option('ih_db_version') !== IH_DB_VERSION) {
            self::install_schema();
        }
    }

    /** Runs the schema in sql/install-schema.php through dbDelta, substituting the table prefix. */
    public static function install_schema() {
        global $wpdb;
        $from = (int) get_option('ih_db_version', 0);
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $sql = require IH_PATH . 'sql/install-schema.php';
        $sql = str_replace(
            ['{prefix}', '{charset_collate}'],
            [$wpdb->prefix, $wpdb->get_charset_collate()],
            $sql
        );
        dbDelta($sql);
        // DataHouses (classes 4-7) never buy, so any Crypto Vaults they deal in are available, not wanted.
        IH_DB::query($wpdb->prepare('UPDATE %i SET spec_mode = \'S\' WHERE port_class BETWEEN 4 AND 7 AND spec_commodity <> \'\'', IH_DB::t('ports')));
        // The shop in Aurelia was renamed from the Computer Store to the Imperial Store.
        IH_DB::query($wpdb->prepare('UPDATE %i SET port_name = \'The Imperial Store\' WHERE port_class = %d AND port_name = \'The Computer Store\'', IH_DB::t('ports'), IH_Ports::ARMORY));
        // Security bots may no longer guard subnets: any a hacker left in one before v5 go back to
        // their Room. Groups deployed since then are honeypots and stay put.
        if ($from > 0 && $from < 5) foreach ((array) IH_DB::results($wpdb->prepare('SELECT owner_player_id, SUM(fighter_count) n FROM %i WHERE owner_player_id > 0 GROUP BY owner_player_id', IH_DB::t('fleets'))) as $row) {
            IH_DB::query($wpdb->prepare(
                'UPDATE %i SET fighters = LEAST(GREATEST(CAST(fighters AS SIGNED) + %d, -2147483648), 2147483647) WHERE id = %d',
                IH_DB::t('players'), (int) $row->n, (int) $row->owner_player_id
            ));
        }
        if ($from > 0 && $from < 5) IH_DB::query($wpdb->prepare('DELETE FROM %i WHERE owner_player_id > 0', IH_DB::t('fleets')));
        // v10 brings vending machines. Buildings that already have crews are given the machines they
        // need, once, so nobody's scammers walk out on the day of the update; restocking is up to them.
        if ($from > 0 && $from < 10) {
            $per = max(0, (int) IH_Settings::get('vending_per_1000'));
            if ($per) IH_DB::query($wpdb->prepare('UPDATE %i SET vending_machines = CEIL(colonists / 1000 * %d) WHERE owner_player_id > 0 AND colonists > 0 AND vending_machines = 0', IH_DB::t('planets'), $per));
        }
        // v11: the vault no longer pays the restock by default, so every building with a crew starts
        // with a supply fund covering a few days, giving owners time to see the new panel.
        if ($from > 0 && $from < 11) {
            foreach ((array) IH_DB::results($wpdb->prepare('SELECT * FROM %i WHERE owner_player_id > 0 AND colonists > 0 AND vending_fund = 0', IH_DB::t('planets'))) as $pl) {
                $days = max(3, (int) IH_Settings::get('vending_warn_days'));
                IH_DB::update(IH_DB::t('planets'), ['vending_fund' => IH_Planets::vending_cost($pl) * $days], ['id' => $pl->id]);
            }
        }
        // v14: the Imperial Syndicate Payment default rose from 500 to 10,000 credits and its ceiling
        // fell from 1,000,000 to 50,000. A site still saving the old default moves to the new one;
        // any other value is kept, brought down to the new ceiling if it is above it.
        if ($from > 0 && $from < 14) {
            $saved = get_option(IH_Settings::OPTION, []);
            if (is_array($saved) && array_key_exists('syndicate_payment', $saved)) {
                $old = IH_Settings::parse_count($saved['syndicate_payment']);
                if ($old === 500) $saved['syndicate_payment'] = (int) IH_Settings::defaults()['syndicate_payment'];
                elseif ($old !== null && $old > IH_Settings::MAX['syndicate_payment']) $saved['syndicate_payment'] = (int) IH_Settings::MAX['syndicate_payment'];
                update_option(IH_Settings::OPTION, $saved);
            }
        }
        update_option('ih_db_version', IH_DB_VERSION);
    }

    public static function drop_schema() {
        global $wpdb;
        foreach (IH_DB::TABLES as $table) {
            IH_DB::query($wpdb->prepare('DROP TABLE IF EXISTS %i', IH_DB::t($table)));
        }
    }
}
