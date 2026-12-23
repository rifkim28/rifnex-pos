<?php
/**
 * Uninstall script for Rifnex POS System
 *
 * @package Rifnex_POS
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Remove plugin options
delete_option('rifnex_pos_page_id');
delete_option('rifnex_pos_version');
delete_option('rifnex_pos_settings');

// Remove custom user role
remove_role('kasir');

// Clear any scheduled cron jobs
$timestamp = wp_next_scheduled('rifnex_pos_daily_report');
if ($timestamp) {
    wp_unschedule_event($timestamp, 'rifnex_pos_daily_report');
}

// Remove transients
delete_transient('rifnex_pos_products_cache');
delete_transient('rifnex_pos_categories_cache');

// Optional: Remove custom database tables
global $wpdb;
$table_name = $wpdb->prefix . 'custom_orders';

// Check if table exists
$table_exists = $wpdb->get_var($wpdb->prepare(
    "SHOW TABLES LIKE %s",
    $table_name
));

if ($table_exists) {
    // Uncomment to remove table (be careful!)
    // $wpdb->query("DROP TABLE IF EXISTS {$table_name}");
}

// Clear rewrite rules
flush_rewrite_rules();