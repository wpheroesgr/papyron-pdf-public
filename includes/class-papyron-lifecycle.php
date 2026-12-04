<?php
defined('ABSPATH') || exit;

final class Papyron_Lifecycle {
    const SCHEMA_OPTION = 'papyron_pdf_schema_version';
    const SCHEMA_VERSION = 4;

    public static function activate() {
        if (get_option(Papyron_Global_Settings::OPTION, null) === null) {
            add_option(Papyron_Global_Settings::OPTION, Papyron_Global_Settings::defaults(), '', false);
        }
        update_option(self::SCHEMA_OPTION, self::SCHEMA_VERSION, false);
        Papyron_PDF::register();
        Papyron_Categories::register();
        flush_rewrite_rules(false);
    }

    public static function maybe_upgrade() {
        $installed = absint(get_option(self::SCHEMA_OPTION, 0));
        if ($installed >= self::SCHEMA_VERSION) return;
        // Defaults are merged at read time. Never replace an existing settings array during an upgrade.
        if (get_option(Papyron_Global_Settings::OPTION, null) === null) {
            add_option(Papyron_Global_Settings::OPTION, Papyron_Global_Settings::defaults(), '', false);
        }
        update_option(self::SCHEMA_OPTION, self::SCHEMA_VERSION, false);
    }
}
