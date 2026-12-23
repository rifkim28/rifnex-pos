<?php
/**
 * Plugin loader and setup
 *
 * @package Rifnex_POS
 */

if (!defined('ABSPATH')) {
    exit;
}

class Rifnex_POS_Loader {
    
    private static $instance = null;
    
    public static function init() {
        if (is_null(self::$instance)) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    public function __construct() {
        $this->setup_hooks();
    }
    
    private function setup_hooks() {
        // Remove old template hooks since we're using endpoint now
        
        // Enqueue scripts and styles for /pos endpoint
        add_action('wp_enqueue_scripts', array($this, 'enqueue_scripts'));
        
        // Enqueue admin scripts for settings page
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
        
        // Register admin menu
        add_action('admin_menu', array($this, 'add_admin_menu'));
        
        // Register settings
        add_action('admin_init', array($this, 'register_settings'));
        
        // Izinkan Shop Manager (manage_woocommerce) menyimpan opsi POS
        add_filter('option_page_capability_rifnex_pos_store_settings', array($this, 'settings_capability'));
        add_filter('option_page_capability_rifnex_pos_payment_settings', array($this, 'settings_capability'));
        add_filter('option_page_capability_rifnex_pos_theme_settings', array($this, 'settings_capability'));
        
        // Load text domain
        add_action('plugins_loaded', array($this, 'load_textdomain'));
    }

    public function settings_capability() {
        return 'manage_woocommerce';
    }
    
    public function register_settings() {
        // ===================== STORE SETTINGS GROUP =====================
        register_setting(
            'rifnex_pos_store_settings',
            'rifnex_pos_store_name',
            array(
                'type' => 'string',
                'sanitize_callback' => 'sanitize_text_field',
                'default' => get_bloginfo('name')
            )
        );
        
        register_setting(
            'rifnex_pos_store_settings',
            'rifnex_pos_store_address',
            array(
                'type' => 'string',
                'sanitize_callback' => 'sanitize_textarea_field'
            )
        );
        
        register_setting(
            'rifnex_pos_store_settings',
            'rifnex_pos_store_phone',
            array(
                'type' => 'string',
                'sanitize_callback' => 'sanitize_text_field'
            )
        );
        
        register_setting(
            'rifnex_pos_store_settings',
            'rifnex_pos_store_logo',
            array(
                'type' => 'string',
                'sanitize_callback' => 'esc_url_raw'
            )
        );
        
        // ===================== PAYMENT SETTINGS GROUP =====================
        register_setting(
            'rifnex_pos_payment_settings',
            'rifnex_pos_midtrans_client_key',
            array(
                'type' => 'string',
                'sanitize_callback' => 'sanitize_text_field'
            )
        );
        
        register_setting(
            'rifnex_pos_payment_settings',
            'rifnex_pos_midtrans_server_key',
            array(
                'type' => 'string',
                'sanitize_callback' => 'sanitize_text_field'
            )
        );
        
        register_setting(
            'rifnex_pos_payment_settings',
            'rifnex_pos_midtrans_mode',
            array(
                'type' => 'string',
                'sanitize_callback' => array($this, 'sanitize_midtrans_mode'),
                'default' => 'sandbox'
            )
        );
        
        // ===================== THEME SETTINGS GROUP =====================
        register_setting(
            'rifnex_pos_theme_settings',
            'rifnex_pos_theme',
            array(
                'type' => 'string',
                'sanitize_callback' => array($this, 'sanitize_theme'),
                'default' => 'coffee'
            )
        );
    }
    
    public function sanitize_midtrans_mode($input) {
        $valid = array('sandbox', 'production');
        return in_array($input, $valid) ? $input : 'sandbox';
    }
    
    public function sanitize_theme($input) {
        $valid = array('coffee', 'light');
        return in_array($input, $valid) ? $input : 'coffee';
    }
    
    public function enqueue_admin_scripts($hook) {
        $allowed_hooks = array(
            'toplevel_page_rifnex-pos',                 // Dashboard POS
            'pos-system_page_rifnex-pos-settings',      // Settings POS
        );

        if (!in_array($hook, $allowed_hooks, true)) {
            return;
        }
        
        /**
         * Font Awesome (ADMIN)
         * Aman karena hanya load di halaman plugin kita
         */
        wp_enqueue_style(
            'rifnex-pos-fontawesome',
            'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css',
            array(),
            '6.5.1'
        );

        // Media uploader (dipakai di settings)
        wp_enqueue_media();

        // Admin CSS (dipakai di dashboard & settings)
        wp_enqueue_style(
            'rifnex-pos-admin-settings',
            RIFNEX_POS_ASSETS . 'css/admin-settings.css',
            array(),
            filemtime(RIFNEX_POS_ASSETS_PATH . 'css/admin-settings.css')
        );

        // Admin JS (opsional, aman diload di dua halaman)
        wp_enqueue_script(
            'rifnex-pos-admin-settings',
            RIFNEX_POS_ASSETS . 'js/admin-settings.js',
            array('jquery'),
            filemtime(RIFNEX_POS_ASSETS_PATH . 'js/admin-settings.js'),
            true
        );

        wp_localize_script(
            'rifnex-pos-admin-settings',
            'pos_admin_settings',
            array(
                'store_name'    => get_option('rifnex_pos_store_name', get_bloginfo('name')),
                'store_address' => get_option('rifnex_pos_store_address', ''),
                'store_phone'   => get_option('rifnex_pos_store_phone', ''),
                'store_logo'    => get_option('rifnex_pos_store_logo', ''),
                'midtrans_client_key' => get_option('rifnex_pos_midtrans_client_key', ''),
                'midtrans_mode' => get_option('rifnex_pos_midtrans_mode', 'sandbox'),
            )
        );
    }
    
    public static function activate() {
        // Create custom user role
        add_role(
            'kasir',
            __('Kasir', 'rifnex-pos'),
            array(
                'read' => true,
                'edit_posts' => false,
                'delete_posts' => false,
                'manage_woocommerce' => true,
                'view_admin_dashboard' => true,
            )
        );
        
        // Set flag to flush rewrite rules
        update_option('rifnex_pos_flush_rewrite_rules', true);
        
        // Set plugin version
        update_option('rifnex_pos_version', RIFNEX_POS_VERSION);
        
        // Set default store name if not exists
        if (!get_option('rifnex_pos_store_name')) {
            update_option('rifnex_pos_store_name', get_bloginfo('name'));
        }
        
        // Set default theme if not exists
        if (!get_option('rifnex_pos_theme')) {
            update_option('rifnex_pos_theme', 'coffee');
        }
    }
    
    public static function deactivate() {
        // Flush rewrite rules
        flush_rewrite_rules();
        
        // Remove flag
        delete_option('rifnex_pos_flush_rewrite_rules');
    }
    
    public function enqueue_scripts() {
        // Only enqueue on /pos endpoint
        if (!get_query_var('rifnex_pos')) {
            return;
        }
        
        // Enqueue CSS
        wp_enqueue_style(
            'rifnex-pos-style',
            RIFNEX_POS_ASSETS . 'css/pos-style.css',
            array(),
            filemtime(RIFNEX_POS_ASSETS_PATH . 'css/pos-style.css')
        );
        
        // Enqueue Font Awesome
        wp_enqueue_style(
            'font-awesome',
            RIFNEX_POS_ASSETS . 'vendor/fontawesome/css/all.min.css',
            array(),
            '6.5.2'
        );
        
        // Enqueue Chart.js for reports
        wp_enqueue_script(
            'chart-js',
            'https://cdn.jsdelivr.net/npm/chart.js',
            array(),
            '3.9.1',
            true
        );
        
        // jsPDF + autotable
        wp_enqueue_script(
            'jspdf',
            'https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js',
            array(),
            '2.5.1',
            true
        );
        
        wp_enqueue_script(
            'jspdf-autotable',
            'https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.25/jspdf.plugin.autotable.min.js',
            array('jspdf'),
            '3.5.25',
            true
        );
        
        // Enqueue main JS
        wp_enqueue_script(
            'rifnex-pos-script',
            RIFNEX_POS_ASSETS . 'js/pos.js',
            array('jquery'),
            filemtime(RIFNEX_POS_ASSETS_PATH . 'js/pos.js'),
            true
        );
        
        // Localize script (HARUS setelah wp_enqueue_script)
        wp_localize_script(
            'rifnex-pos-script',
            'pos_ajax_object',
            array(
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce'    => wp_create_nonce('pos_nonce'),
        
                // Midtrans from saved options
                'client_key'    => get_option('rifnex_pos_midtrans_client_key', ''),
                'is_production' => get_option('rifnex_pos_midtrans_mode', 'sandbox') === 'production',
        
                // POS info
                'pos_page_url'      => home_url('/pos'),
                'currency_symbol'   => get_woocommerce_currency_symbol(),
                'currency_position'=> get_option('woocommerce_currency_pos'),
                'current_theme'     => get_option('rifnex_pos_theme', 'coffee'),
        
                // i18n
                'i18n' => array(
                    'added_to_cart'       => __('Ditambahkan ke keranjang', 'rifnex-pos'),
                    'empty_cart'          => __('Keranjang masih kosong', 'rifnex-pos'),
                    'select_payment'      => __('Pilih metode pembayaran!', 'rifnex-pos'),
                    'customer_required'   => __('Nama customer wajib diisi!', 'rifnex-pos'),
                    'insufficient_payment'=> __('Uang diterima kurang dari total!', 'rifnex-pos'),
                    'processing'          => __('Memproses...', 'rifnex-pos'),
                ),
            )
        );
    }
    
    public function add_admin_menu() {
        add_menu_page(
            __('POS System', 'rifnex-pos'),
            __('POS System', 'rifnex-pos'),
            'manage_woocommerce',
            'rifnex-pos',
            array($this, 'admin_page_callback'),
            'dashicons-cart',
            56
        );
        
        add_submenu_page(
            'rifnex-pos',
            __('Settings', 'rifnex-pos'),
            __('Settings', 'rifnex-pos'),
            'manage_woocommerce',
            'rifnex-pos-settings',
            array($this, 'settings_page_callback')
        );
    }
    
    public function admin_page_callback() {
?>
<div class="wrap rifnex-pos-admin">

    <h1 class="wp-heading-inline">
        <i class="fa fa-cash-register"></i> POS System
    </h1>
    <p class="rifnex-pos-subtitle">
        Sistem Point of Sale terintegrasi dengan WooCommerce
    </p>

    <div class="rifnex-pos-dashboard">

        <!-- LEFT: MAIN CARD -->
        <div class="rifnex-pos-card rifnex-pos-card-main">
            <h2> Akses Cepat</h2>

            <p class="desc">
                Buka antarmuka kasir untuk mulai melakukan transaksi penjualan.
            </p>

            <a href="<?php echo esc_url(home_url('/pos')); ?>"
               class="button button-primary button-hero"
               target="_blank">
                Buka Sistem POS
            </a>

            <ul class="rifnex-pos-features">
                <li>
                    <i class="fas fa-shopping-cart"></i>
                    <span>Terintegrasi penuh dengan pesanan WooCommerce</span>
                </li>
                <li>
                    <i class="fas fa-credit-card"></i>
                    <span>Mendukung pembayaran tunai dan online</span>
                </li>
                <li>
                    <i class="fas fa-receipt"></i>
                    <span>Cetak struk thermal profesional</span>
                </li>
                <li>
                    <i class="fas fa-chart-line"></i>
                    <span>Riwayat transaksi & laporan penjualan</span>
                </li>
            </ul>

        </div>

        <!-- RIGHT: INFO / STATUS -->
        <div class="rifnex-pos-card rifnex-pos-card-side">

            <h3>
                <i class="fa fa-info-circle"></i> Informasi Sistem
            </h3>

            <table class="rifnex-pos-info-table">
                <tr>
                    <td>Versi Plugin</td>
                    <td>
                        <strong><?php echo esc_html(get_option('rifnex_pos_version', '1.0.0')); ?></strong>
                    </td>
                </tr>
                <tr>
                    <td>Status WooCommerce</td>
                    <td>
                        <?php if (class_exists('WooCommerce')): ?>
                            <span style="color:#16a34a;">
                                <i class="fa fa-check-circle"></i> Aktif
                            </span>
                        <?php else: ?>
                            <span style="color:#dc2626;">
                                <i class="fa fa-times-circle"></i> Tidak Aktif
                            </span>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <td>Endpoint POS</td>
                    <td><code>/pos</code></td>
                </tr>
                <tr>
                    <td>Status Midtrans</td>
                    <td>
                        <?php 
                        $client_key = get_option('rifnex_pos_midtrans_client_key', '');
                        $server_key = get_option('rifnex_pos_midtrans_server_key', '');
                        if ($client_key && $server_key): 
                            $mode = get_option('rifnex_pos_midtrans_mode', 'sandbox');
                        ?>
                            <span style="color:#16a34a;">
                                <i class="fa fa-check-circle"></i> <?php echo esc_html(ucfirst($mode)); ?>
                            </span>
                        <?php else: ?>
                            <span style="color:#f59e0b;">
                                <i class="fa fa-exclamation-circle"></i> Belum dikonfigurasi
                            </span>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <td>Tema Aktif</td>
                    <td>
                        <?php 
                        $current_theme = get_option('rifnex_pos_theme', 'coffee');
                        $theme_names = array(
                            'coffee' => 'Coffee Brown',
                            'light' => 'Light Grey'
                        );
                        ?>
                        <span style="color:#3a78b9;">
                            <i class="fa fa-palette"></i> <?php echo esc_html($theme_names[$current_theme] ?? $current_theme); ?>
                        </span>
                    </td>
                </tr>
            </table>

            <a href="<?php echo esc_url(admin_url('admin.php?page=rifnex-pos-settings')); ?>"
               class="button button-secondary">
                <i class="fa fa-cog"></i>
                Pengaturan POS
            </a>

        </div>

    </div>

    <!-- FOOTER NOTE -->
    <div class="rifnex-pos-footer-note">
    Sistem POS © <?php echo date('Y'); ?> Rifnex | Next Digital Partner
    </div>

</div>
<?php
    }
    
    public function settings_page_callback() {
        $active_tab = $_GET['tab'] ?? 'store';
    ?>
    <div class="wrap woocommerce">
        <h1 class="wp-heading-inline">POS Settings</h1>
        <hr class="wp-header-end">

        <!-- Tabs -->
        <nav class="nav-tab-wrapper woo-nav-tab-wrapper">
            <a href="?page=rifnex-pos-settings&tab=store"
               class="nav-tab <?php echo $active_tab === 'store' ? 'nav-tab-active' : ''; ?>">
                Kelola Toko
            </a>
            <a href="?page=rifnex-pos-settings&tab=payment"
               class="nav-tab <?php echo $active_tab === 'payment' ? 'nav-tab-active' : ''; ?>">
                Payment Gateway
            </a>
            <a href="?page=rifnex-pos-settings&tab=theme"
               class="nav-tab <?php echo $active_tab === 'theme' ? 'nav-tab-active' : ''; ?>">
                Theme
            </a>
        </nav>

        <div class="rifnex-pos-settings-wrapper">
            <?php if ($active_tab === 'store'): ?>
            <div class="rifnex-pos-settings-container">
                <!-- Left Column: Form -->
                <div class="rifnex-pos-settings-form">
                    <form method="post" action="options.php">
                        <?php settings_fields('rifnex_pos_store_settings'); ?>
                        
                        <table class="form-table">
                            <tr>
                                <th scope="row">Nama Usaha</th>
                                <td>
                                    <input type="text"
                                           class="regular-text rifnex-pos-preview-trigger"
                                           data-target="store-name"
                                           name="rifnex_pos_store_name"
                                           value="<?php echo esc_attr(get_option('rifnex_pos_store_name')); ?>">
                                    <p class="description">Nama akan muncul di struk</p>
                                </td>
                            </tr>

                            <tr>
                                <th scope="row">Alamat Toko</th>
                                <td>
                                    <textarea class="large-text rifnex-pos-preview-trigger"
                                              rows="3"
                                              data-target="store-address"
                                              name="rifnex_pos_store_address"><?php
                                        echo esc_textarea(get_option('rifnex_pos_store_address'));
                                    ?></textarea>
                                    <p class="description">Alamat akan muncul di struk</p>
                                </td>
                            </tr>

                            <tr>
                                <th scope="row">No. Telepon</th>
                                <td>
                                    <input type="text"
                                           class="regular-text rifnex-pos-preview-trigger"
                                           data-target="store-phone"
                                           name="rifnex_pos_store_phone"
                                           value="<?php echo esc_attr(get_option('rifnex_pos_store_phone')); ?>">
                                    <p class="description">Nomor telepon untuk struk</p>
                                </td>
                            </tr>

                            <tr>
                                <th scope="row">Logo Struk</th>
                                <td>
                                    <input type="text"
                                           class="regular-text rifnex-pos-preview-trigger"
                                           data-target="store-logo"
                                           id="rifnex_pos_store_logo"
                                           name="rifnex_pos_store_logo"
                                           value="<?php echo esc_attr(get_option('rifnex_pos_store_logo')); ?>">
                                    
                                    <button type="button" 
                                            class="button" 
                                            id="rifnex-pos-upload-logo">
                                        <?php _e('Pilih Logo', 'rifnex-pos'); ?>
                                    </button>
                                    
                                    <div id="rifnex-pos-logo-preview" style="margin-top:10px;">
                                        <?php if ($logo_url = get_option('rifnex_pos_store_logo')): ?>
                                            <img src="<?php echo esc_url($logo_url); ?>" 
                                                 style="max-height:60px;border:1px solid #ddd;padding:5px;background:#fff;">
                                        <?php endif; ?>
                                    </div>
                                    <p class="description">Logo akan muncul di struk (rekomendasi: 200x200px)</p>
                                </td>
                            </tr>
                        </table>
                        
                        <?php submit_button('Simpan Pengaturan Toko'); ?>
                    </form>
                </div>
                
                <!-- Right Column: Preview -->
                <div class="rifnex-pos-settings-preview">
                    <h3>Preview Struk</h3>
                    <p class="description">Preview akan update otomatis saat anda mengubah data toko</p>
                    
                    <div id="rifnex-pos-receipt-preview" class="receipt-preview-container">
                        <!-- Preview will be dynamically updated by JavaScript -->
                    </div>
                    
                    <div class="preview-notes">
                        <p><strong>Catatan:</strong></p>
                        <ul>
                            <li>Preview ini hanya untuk tampilan saja</li>
                            <li>Logo, nama, alamat, dan telepon akan muncul di struk asli</li>
                            <li>Jika alamat kosong, bagian alamat akan disembunyikan di struk</li>
                            <li>Jika logo kosong, logo tidak akan muncul di struk</li>
                        </ul>
                    </div>
                </div>
            </div>
            
            <?php elseif ($active_tab === 'payment'): ?>
            <div class="rifnex-pos-settings-container">
                <form method="post" action="options.php">
                    <?php settings_fields('rifnex_pos_payment_settings'); ?>
                
                    <table class="form-table">
                        <tr>
                            <th>Midtrans Client Key</th>
                            <td>
                                <input type="text"
                                       name="rifnex_pos_midtrans_client_key"
                                       class="regular-text"
                                       value="<?php echo esc_attr(get_option('rifnex_pos_midtrans_client_key', '')); ?>"
                                       placeholder="SB-Mid-client-XXXXXXXXXXXXXXXX">
                                <p class="description">
                                    Client Key untuk Snap.js (digunakan di frontend). Dapatkan dari dashboard Midtrans.
                                </p>
                            </td>
                        </tr>
                
                        <tr>
                            <th>Midtrans Server Key</th>
                            <td>
                                <div class="rifnex-password-toggle" style="position: relative; max-width: 420px;">
                                    <input type="password"
                                           name="rifnex_pos_midtrans_server_key"
                                           class="regular-text"
                                           value="<?php echo esc_attr(get_option('rifnex_pos_midtrans_server_key', '')); ?>"
                                           placeholder="SB-Mid-server-XXXXXXXXXXXXXXXX"
                                           style="padding-right: 40px; width: 100%;">
                                    <button type="button" 
                                            class="rifnex-password-toggle-btn"
                                            aria-label="Show password"
                                            style="position: absolute; right: 10px; top: 50%; transform: translateY(-50%); background: none; border: none; cursor: pointer; padding: 0; margin: 0; font-size: 16px; color: #777;">
                                        <span class="rifnex-password-toggle-icon">👁</span>
                                    </button>
                                </div>
                                <p class="description">
                                    Server Key untuk backend API. JANGAN dibagikan ke publik.
                                </p>
                            </td>
                        </tr>


                
                        <tr>
                            <th>Mode Environment</th>
                            <td>
                                <select name="rifnex_pos_midtrans_mode">
                                    <option value="sandbox" <?php selected(get_option('rifnex_pos_midtrans_mode', 'sandbox'), 'sandbox'); ?>>
                                        Sandbox (Testing)
                                    </option>
                                    <option value="production" <?php selected(get_option('rifnex_pos_midtrans_mode'), 'production'); ?>>
                                        Production (Live)
                                    </option>
                                </select>
                                <p class="description">
                                    Pilih Sandbox untuk testing atau Production untuk transaksi real.
                                </p>
                            </td>
                        </tr>
                        
                        <tr>
                            <th scope="row">Status</th>
                            <td>
                                <?php
                                $client_key = get_option('rifnex_pos_midtrans_client_key', '');
                                $server_key = get_option('rifnex_pos_midtrans_server_key', '');
                                $mode = get_option('rifnex_pos_midtrans_mode', 'sandbox');
                                
                                $status_class = 'notice-warning';
                                $status_text = 'Belum dikonfigurasi';
                                
                                if ($client_key && $server_key) {
                                    $status_class = 'notice-success';
                                    $status_text = 'Terkonfigurasi (' . ucfirst($mode) . ')';
                                } elseif ($client_key || $server_key) {
                                    $status_class = 'notice-error';
                                    $status_text = 'Konfigurasi tidak lengkap';
                                }
                                ?>
                                <div class="notice <?php echo esc_attr($status_class); ?>" style="padding: 10px;">
                                    <strong><?php echo esc_html($status_text); ?></strong>
                                </div>
                            </td>
                        </tr>
                    </table>
                    
                    <?php submit_button('Simpan Pengaturan'); ?>
                </form>
                
                <div class="card-m">
                    <h3>Informasi Midtrans</h3>
                    <p>Untuk mendapatkan API keys:</p>
                    <ol>
                        <li>Login ke <a href="https://dashboard.midtrans.com" target="_blank">Midtrans Dashboard</a></li>
                        <li>Pilih menu <strong>Settings > Access Keys</strong></li>
                        <li>Copy Server Key dan Client Key sesuai environment (Sandbox/Production)</li>
                        <li>Simpan di form di atas</li>
                    </ol>
                    <p><strong>Note:</strong> Pastikan URL webhook diatur ke: <code><?php echo esc_url(home_url('/wc-api/midtrans_pos_webhook')); ?></code></p>
                </div>
            </div>
                
            <?php elseif ($active_tab === 'theme'): ?>
                <form method="post" action="options.php">
                    <?php settings_fields('rifnex_pos_theme_settings'); ?>
                    <table class="form-table">
                        <tr>
                            <th>Tema POS</th>
                            <td>
                                <select name="rifnex_pos_theme">
                                    <option value="coffee" <?php selected(get_option('rifnex_pos_theme', 'coffee'), 'coffee'); ?>>
                                        Coffee Brown (Default)
                                    </option>
                                    <option value="light" <?php selected(get_option('rifnex_pos_theme', 'coffee'), 'light'); ?>>
                                        Light Grey
                                    </option>
                                </select>
                                <p class="description">
                                    Pilih tema untuk antarmuka POS.
                                </p>
                            </td>
                        </tr>
                        
                        <tr>
                            <th>Preview Tema</th>
                            <td>
                                <div style="display: flex; gap: 20px; margin: 15px 0;">
                                    <div style="text-align: center;">
                                        <div style="width: 120px; height: 80px; background: #6b4c3b; border: 2px solid #6b4c3b; border-radius: 8px; margin-bottom: 5px;"></div>
                                        <span>Coffee Brown</span>
                                    </div>
                                    <div style="text-align: center;">
                                        <div style="width: 120px; height: 80px; background: #334155; border: 2px solid #334155; border-radius: 8px; margin-bottom: 5px;"></div>
                                        <span>Light Grey</span>
                                    </div>
                                </div>
                                <p class="description">
                                    Perubahan tema akan diterapkan setelah halaman dimuat ulang.
                                </p>
                            </td>
                        </tr>
                    </table>
                    <?php submit_button('Simpan Tema'); ?>
                </form>
            <?php endif; ?>
        </div>
    </div>
    <?php
    }
    
    public function load_textdomain() {
        load_plugin_textdomain(
            'rifnex-pos',
            false,
            dirname(RIFNEX_POS_BASENAME) . '/languages'
        );
    }
}

// Hide admin bar on POS page
add_filter('show_admin_bar', function ($show) {
    if (get_query_var('rifnex_pos') == 1) {
        return false;
    }
    return $show;
});

// Create custom orders table
function rifnex_pos_create_tables() {
    global $wpdb;

    $table_name = $wpdb->prefix . 'custom_orders';
    $charset_collate = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE $table_name (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        order_id BIGINT UNSIGNED NOT NULL,
        customer_name VARCHAR(191),
        total DECIMAL(12,2) NOT NULL,
        status VARCHAR(20),
        payment_method VARCHAR(50),
        items LONGTEXT NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY order_id (order_id)
    ) $charset_collate;";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql);
}

    require_once RIFNEX_POS_PATH . 'includes/helpers.php';
