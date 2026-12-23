<?php
/**
 * Plugin Name: POS System by Rifnex
 * Plugin URI: https://rifnex.com/
 * Description: Complete Point of Sale System for WordPress with WooCommerce integration
 * Version: 1.0.1
 * Author: Rifnex
 * License: GPL v2 or later
 * Text Domain: rifnex-pos
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('RIFNEX_POS_VERSION', '1.0.1');
define('RIFNEX_POS_FILE', __FILE__);
define('RIFNEX_POS_PATH', plugin_dir_path(__FILE__));
define('RIFNEX_POS_URL', plugin_dir_url(__FILE__));
define('RIFNEX_POS_BASENAME', plugin_basename(__FILE__));
define('RIFNEX_POS_TEMPLATES', RIFNEX_POS_PATH . 'templates/');
define('RIFNEX_POS_ASSETS', RIFNEX_POS_URL . 'assets/');
define('RIFNEX_POS_ASSETS_PATH', RIFNEX_POS_PATH . 'assets/');
define('RIFNEX_POS_ENDPOINT', 'pos'); // New constant for endpoint

// Debug mode (set in wp-config.php)
if (!defined('RIFNEX_POS_DEBUG')) {
    define('RIFNEX_POS_DEBUG', false);
}

// if (!defined('MIDTRANS_IS_PRODUCTION')) {
//     define('MIDTRANS_IS_PRODUCTION', false);
// }
// 
// if (!defined('MIDTRANS_SERVER_KEY')) {
//     define('MIDTRANS_SERVER_KEY', '');
// }
// 
// if (!defined('MIDTRANS_CLIENT_KEY')) {
//     define('MIDTRANS_CLIENT_KEY', '');
// }


// Midtrans helpers
function rifnex_pos_get_midtrans_client_key() {
    return get_option('rifnex_pos_midtrans_client_key', '');
}

function rifnex_pos_get_midtrans_server_key() {
    return get_option('rifnex_pos_midtrans_server_key', '');
}

function rifnex_pos_is_midtrans_production() {
    return get_option('rifnex_pos_midtrans_mode', 'sandbox') === 'production';
}

// Store info helpers
function rifnex_pos_get_store_name() {
    return get_option('rifnex_pos_store_name', get_bloginfo('name'));
}

function rifnex_pos_get_store_address() {
    return get_option('rifnex_pos_store_address', '');
}

function rifnex_pos_get_store_phone() {
    return get_option('rifnex_pos_store_phone', '');
}

function rifnex_pos_get_store_logo() {
    return get_option('rifnex_pos_store_logo', '');
}

// Plugin page slug
define('POS_SUMMARY_URL', home_url('/pos')); // Updated to /pos
define('MIDTRANS_GATEWAY_ID', 'midtrans');

// Include required files
require_once RIFNEX_POS_PATH . 'includes/loader.php';
require_once RIFNEX_POS_PATH . 'includes/auth.php';
require_once RIFNEX_POS_PATH . 'includes/ajax.php';
require_once RIFNEX_POS_PATH . 'includes/orders.php';
require_once RIFNEX_POS_PATH . 'includes/midtrans.php';
require_once RIFNEX_POS_PATH . 'includes/report.php';

// Initialize the plugin
add_action('plugins_loaded', 'rifnex_pos_init');

function rifnex_pos_init() {
    // Check if WooCommerce is active
    if (!class_exists('WooCommerce')) {
        add_action('admin_notices', 'rifnex_pos_woocommerce_missing_notice');
        return;
    }
    
    // Initialize loader
    Rifnex_POS_Loader::init();
}

function rifnex_pos_woocommerce_missing_notice() {
    ?>
    <div class="notice notice-error">
        <p><?php _e('Rifnex POS System requires WooCommerce to be installed and activated.', 'rifnex-pos'); ?></p>
    </div>
    <?php
}

// Register activation/deactivation hooks
register_activation_hook(__FILE__, array('Rifnex_POS_Loader', 'activate'));
register_deactivation_hook(__FILE__, array('Rifnex_POS_Loader', 'deactivate'));

// Add settings link to plugin page
add_filter('plugin_action_links_' . RIFNEX_POS_BASENAME, 'rifnex_pos_add_settings_link');

function rifnex_pos_add_settings_link($links) {
    $settings_link = '<a href="' . admin_url('admin.php?page=rifnex-pos-settings') . '">' . __('Settings', 'rifnex-pos') . '</a>';
    array_unshift($links, $settings_link);
    return $links;
}

// Add rewrite rules for /pos endpoint
add_action('init', 'rifnex_pos_add_rewrite_rules');
function rifnex_pos_add_rewrite_rules() {
    add_rewrite_rule('^pos/?$', 'index.php?rifnex_pos=1', 'top');
    add_rewrite_endpoint('pos', EP_ROOT);
}

// Add query var
add_filter('query_vars', 'rifnex_pos_query_vars');
function rifnex_pos_query_vars($vars) {
    $vars[] = 'rifnex_pos';
    return $vars;
}

// Template redirect for /pos endpoint
add_action('template_redirect', 'rifnex_pos_template_redirect');
function rifnex_pos_template_redirect() {
    if (get_query_var('rifnex_pos')) {
        // Check if user is logged in
        if (!is_user_logged_in()) {
            wp_redirect(wp_login_url(home_url('/pos')));
            exit;
        }
        
        // Load POS standalone template
        include RIFNEX_POS_TEMPLATES . 'pos-frontend.php';
        exit;
    }
}

// Flush rewrite rules on activation/deactivation
add_action('wp_loaded', 'rifnex_pos_flush_rewrite_rules');
function rifnex_pos_flush_rewrite_rules() {
    if (get_option('rifnex_pos_flush_rewrite_rules')) {
        flush_rewrite_rules();
        delete_option('rifnex_pos_flush_rewrite_rules');
    }
}

register_activation_hook(__FILE__, 'rifnex_pos_activate');

function rifnex_pos_activate() {

    delete_option('rifnex_pos_midtrans_client_key');
    delete_option('rifnex_pos_midtrans_server_key');
    delete_option('rifnex_pos_midtrans_mode');
    // pastikan function sudah kebaca
    if (function_exists('rifnex_pos_create_tables')) {
        rifnex_pos_create_tables();
    }
    
    flush_rewrite_rules();
}