<?php
/**
 * Authentication and access control for POS
 *
 * @package Rifnex_POS
 */

if (!defined('ABSPATH')) {
    exit;
}

class Rifnex_POS_Auth {

    public static function init() {

        // 🔐 Protect POS endpoint
        add_action('template_redirect', array(__CLASS__, 'handle_pos_access'), 1);
    
        // 🔁 Redirect after login
        add_filter('login_redirect', array(__CLASS__, 'login_redirect_to_pos'), 10, 3);
    
        // 🚪 Redirect after logout
        add_action('wp_logout', array(__CLASS__, 'logout_redirect'));
    
        // 👁 Hide admin bar for non-admin
        add_action('after_setup_theme', array(__CLASS__, 'hide_admin_bar_for_non_admin'));
    
        // 🔒 Block wp-admin untuk kasir
        add_action('admin_init', array(__CLASS__, 'block_kasir_admin_access'));
    }

    /**
     * Handle access control for POS endpoint
     */
    public static function handle_pos_access() {

        // 🚫 Bukan halaman POS
        if (!self::is_pos_request()) {
            return;
        }

        // 🔐 Belum login → redirect ke login WP
        if (!is_user_logged_in()) {
            wp_safe_redirect(wp_login_url(home_url('/pos')));
            exit;
        }

        // ⛔ Sudah login tapi bukan kasir / shop manager / admin
        if (!current_user_can('manage_woocommerce')) {
            wp_die('Anda tidak punya akses ke POS.', 'Akses ditolak', array('response' => 403));
        }
    }

    /**
     * Redirect user to POS after successful login
     */
    public static function login_redirect_to_pos($redirect_to, $request, $user) {

        // Invalid user
        if (
        is_wp_error($user)
        || !isset($user->roles)
        ) {
        return $redirect_to;
        }
        
        // Redirect hanya role kasir
        if (
        in_array('kasir', (array) $user->roles, true)
        ) {
        
         return home_url('/pos');
        
        }
        
        // Role lain normal
        return $redirect_to;
        }

    /**
     * Redirect user after logout
     */
    public static function logout_redirect() {
        wp_redirect(wp_login_url());
        exit;
    }

    /**
     * Hide admin bar for non-admin users
     */
    public static function hide_admin_bar_for_non_admin() {
        if (is_user_logged_in()) {
            $user = wp_get_current_user();
            if (!in_array('administrator', (array) $user->roles, true)) {
                show_admin_bar(false);
            }
        }
    }

    /**
     * Kasir tidak boleh masuk wp-admin (AJAX tetap jalan)
     */
    public static function block_kasir_admin_access() {
        if (wp_doing_ajax()) {
            return;
        }

        $user = wp_get_current_user();
        if (in_array('kasir', (array) $user->roles, true)) {
            wp_safe_redirect(home_url('/pos'));
            exit;
        }
    }

    /**
     * Detect POS endpoint
     */
    private static function is_pos_request() {
        return (bool) get_query_var('rifnex_pos');
    }
}

// Init auth
add_action('plugins_loaded', array('Rifnex_POS_Auth', 'init'));
