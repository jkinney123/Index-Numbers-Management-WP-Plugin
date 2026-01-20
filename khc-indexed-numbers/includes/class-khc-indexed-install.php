<?php

if (!defined('ABSPATH')) {
    exit;
}

class KHC_Indexed_Install
{

    public static function activate()
    {
        self::create_tables();
        self::schedule_cron();
    }

    public static function deactivate()
    {
        self::unschedule_cron();
    }

    protected static function create_tables()
    {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();

        $numbers_table = $wpdb->prefix . 'khc_indexed_numbers';
        $updates_table = $wpdb->prefix . 'khc_indexed_number_updates';

        $sql_numbers = "CREATE TABLE {$numbers_table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `key` VARCHAR(100) NOT NULL UNIQUE,
            family VARCHAR(50) NOT NULL,
            description TEXT NOT NULL,
            current_value DECIMAL(18,4) NOT NULL,
            unit ENUM('$', '%', 'number') NOT NULL DEFAULT 'number',
            effective_period ENUM('tax_year','plan_year','calendar_year','other') NOT NULL DEFAULT 'tax_year',
            effective_year INT NOT NULL,
            guidance_type VARCHAR(50) NULL,
            bluebook_citation VARCHAR(255) NULL,
            source_url VARCHAR(255) NULL,
            notes TEXT NULL,
            status ENUM('active','deprecated') NOT NULL DEFAULT 'active',
            last_checked DATETIME NULL,
            last_updated DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id)
        ) {$charset_collate};";

        $sql_updates = "CREATE TABLE {$updates_table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            indexed_key VARCHAR(100) NOT NULL,
            old_value DECIMAL(18,4) NOT NULL,
            new_value DECIMAL(18,4) NOT NULL,
            unit ENUM('$', '%', 'number') NOT NULL DEFAULT 'number',
            old_effective_year INT NOT NULL,
            new_effective_year INT NOT NULL,
            old_bluebook_citation VARCHAR(255) NULL,
            new_bluebook_citation VARCHAR(255) NULL,
            old_source_url VARCHAR(255) NULL,
            new_source_url VARCHAR(255) NULL,
            guidance_type VARCHAR(50) NULL,
            notes TEXT NULL,
            raw_ai_response LONGTEXT NULL,
            status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            decided_at DATETIME NULL,
            decided_by BIGINT UNSIGNED NULL,
            decision_note TEXT NULL,
            PRIMARY KEY  (id),
            KEY indexed_key (indexed_key),
            KEY status (status)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql_numbers);
        dbDelta($sql_updates);
    }

    protected static function schedule_cron()
    {
        if (!wp_next_scheduled('khc_indexed_numbers_update_event')) {
            // Weekly by default; we can tweak this later
            wp_schedule_event(time(), 'weekly', 'khc_indexed_numbers_update_event');
        }
    }

    protected static function unschedule_cron()
    {
        $timestamp = wp_next_scheduled('khc_indexed_numbers_update_event');
        if ($timestamp) {
            wp_unschedule_event($timestamp, 'khc_indexed_numbers_update_event');
        }
    }
}
