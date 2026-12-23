<?php
/**
 * Standalone POS Frontend Template
 * Accessed via /pos endpoint
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Get current user info
$current_user = wp_get_current_user();
$user_name = $current_user->display_name;

// Standalone HTML structure - no WordPress theme headers/footers
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>POS System - <?php echo get_bloginfo('name'); ?></title>
    
    <!-- Load WordPress scripts and styles for our POS -->
    <?php
    wp_head();
    
    // Add Midtrans script if client key is set
    if (defined('MIDTRANS_CLIENT_KEY') && MIDTRANS_CLIENT_KEY) {
        $midtrans_url = MIDTRANS_IS_PRODUCTION ? 
            'https://app.midtrans.com/snap/snap.js' : 
            'https://app.sandbox.midtrans.com/snap/snap.js';
        ?>
        <script src="<?php echo $midtrans_url; ?>" 
                data-client-key="<?php echo esc_attr(MIDTRANS_CLIENT_KEY); ?>"></script>
        <?php
    }
    ?>
    
    <style>
        /* Reset some WordPress theme styles that might interfere */
        body {
            margin: 0 !important;
            padding: 0 !important;
            background: var(--bg) !important;
            overflow-x: hidden !important;
        }
        
        /* Hide admin bar if shown */
        #wpadminbar {
            display: none !important;
        }
        
        /* Ensure our POS container takes full viewport */
        .pos-container-frontend {
            min-height: 100vh;
            width: 100vw;
        }

        /* Pastikan sidebar punya layer di atas overlay & ruang bawah aman */
.pos-sidebar {
    display: flex;
    flex-direction: column;
    height: 100vh;
    height: 100dvh;
    box-sizing: border-box;
    overflow-y: auto;
    z-index: 1001;
}

#sidebar-overlay {
    z-index: 1000;
}

/* Jangan biarkan toast menangkap klik saat sedang tersembunyi */
#pos-toast:not(.show) {
    pointer-events: none;
}

/* Tombol aksi di bagian bawah sidebar */
.pos-sidebar .sidebar-logout {
    margin-top: auto;
    padding: 10px 6px calc(24px + env(safe-area-inset-bottom));
    border-top: 1px solid rgba(255, 255, 255, .1);
    display: flex;
    flex-direction: column;
    gap: 6px;
    flex-shrink: 0;
    position: relative;
    z-index: 2;
}

.pos-sidebar .sidebar-logout a {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    min-height: 44px;
    padding: 10px;
    border-radius: 12px;
    color: #f8efe7;
    text-decoration: none;
    cursor: pointer;
    position: relative;
    z-index: 3;
    pointer-events: auto;
}

.pos-sidebar .sidebar-logout a:hover,
.pos-sidebar .sidebar-logout a:focus-visible {
    background: rgba(255, 255, 255, .12);
}

/* pos-style.css memberi fill ke semua svg sidebar, ikon ini hanya garis */
.pos-sidebar .sidebar-logout svg {
    fill: none;
    pointer-events: none;
}

.pos-sidebar .sidebar-logout span {
    display: none;
}

@media (max-width: 768px) {
    .pos-sidebar .sidebar-logout {
        padding: 12px 10px calc(32px + env(safe-area-inset-bottom));
    }
    .pos-sidebar .sidebar-logout a {
        justify-content: flex-start;
    }
    .pos-sidebar .sidebar-logout span {
        display: inline;
    }
}
    </style>
</head>
<body class="rifnex-pos-body">
    <?php
    // Get the saved theme or fallback to 'coffee'
    $current_theme = get_option('rifnex_pos_theme', 'coffee');
    // Validate theme to prevent invalid values
    $valid_themes = array('coffee', 'light');
    $current_theme = in_array($current_theme, $valid_themes) ? $current_theme : 'coffee';
    ?>
    <div class="pos-app" data-theme="<?php echo esc_attr($current_theme); ?>">
    <div class="pos-container-frontend">
        <!-- SIDEBAR -->
                <aside class="pos-sidebar" id="sidebar">
        
            <div class="sidebar-header">
                <?php rifnex_pos_icon('cash-register'); ?>
            </div>
        
            <ul class="sidebar-menu">
        
                <li>
                    <a href="#" class="active" data-target="kasir">
                        <?php rifnex_pos_icon('cash-register'); ?>
                        <span>Kasir / Transaksi</span>
                    </a>
                </li>
        
                <li>
                    <a href="#" data-target="laporan">
                        <?php rifnex_pos_icon('chart-line'); ?>
                        <span>Laporan</span>
                    </a>
                </li>
        
                <li>
                    <a href="#" data-target="kelola-produk">
                        <?php rifnex_pos_icon('product-service'); ?>
                        <span>Produk</span>
                    </a>
                </li>
        
            </ul>

            <!-- Logout: di luar .sidebar-menu supaya tidak ditangkap navigasi tab di pos.js -->
            <!-- Aksi bawah: di luar .sidebar-menu supaya tidak ditangkap navigasi tab di pos.js -->
            <div class="sidebar-logout">
                <?php
                $can_access_admin = !empty(array_intersect(
                    array('administrator', 'shop_manager'),
                    (array) $current_user->roles
                ));
                if ($can_access_admin) :
                ?>
                    <a href="<?php echo esc_url(admin_url()); ?>" title="WordPress Admin" aria-label="WordPress Admin">
                        <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect x="3" y="3" width="7" height="7" rx="1"/>
                            <rect x="14" y="3" width="7" height="7" rx="1"/>
                            <rect x="14" y="14" width="7" height="7" rx="1"/>
                            <rect x="3" y="14" width="7" height="7" rx="1"/>
                        </svg>
                        <span>WP Admin</span>
                    </a>
                <?php endif; ?>

                <a href="<?php echo esc_url(wp_logout_url()); ?>" title="Logout" aria-label="Logout"
                   onclick="return confirm('Keluar dari POS? Isi keranjang akan hilang.');">
                    <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>
                    </svg>
                    <span>Logout</span>
                </a>
            </div>
        
        </aside>
        <div id="sidebar-overlay" class="sidebar-overlay"></div>

        <!-- MAIN WRAPPER -->
        <main class="pos-main-wrapper">
            <!-- HEADER -->
            <header class="pos-header">
                <div class="header-left">
                    <button class="hamburger" id="hamburger" aria-label="Toggle sidebar" title="Menu">
                        <span></span><span></span><span></span>
                    </button>
                    <div class="welcome-text">
                        <h1>Sistem POS</h1>
                    </div>
                </div>
                <div class="header-right">
                    <div class="user-profile">
                        <img id="profile-pic" 
                             src="<?php echo get_avatar_url(get_current_user_id()); ?>" 
                             alt="Profile" />
                        <ul id="profile-dropdown" class="dropdown-menu">
                            <li><a href="<?php echo wp_logout_url(home_url()); ?>">Logout</a></li>
                        </ul>
                    </div>
                </div>
            </header>

            <!-- CONTENT -->
            <section class="pos-main-content">
                <!-- Kasir / Transaksi -->
                <div id="kasir" class="kasir-section active">
                    <div class="pos-transaction-container">
                        <!-- Left: Product list -->
                        <div class="pos-left">
                            <div class="product-filters">
                                <input type="text" id="product-search" placeholder="Cari produk..." />
                                <select id="product-category">
                                    <option value="">Semua Kategori</option>
                                    <?php 
                                    $product_categories = get_terms([
                                        'taxonomy' => 'product_cat',
                                        'hide_empty' => true,
                                        'orderby' => 'name',
                                    ]);
                                    
                                    foreach ($product_categories as $category): ?>
                                        <option value="<?php echo esc_attr($category->slug); ?>">
                                            <?php echo esc_html($category->name); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="pill" id="filter-instock"><?php rifnex_pos_icon('product-service'); ?> In Stock</div>
                                <div class="pill" id="filter-featured"><?php rifnex_pos_icon('star'); ?></i> Featured</div>
                                <div class="pill" id="filter-sale"><?php rifnex_pos_icon('tags'); ?></i> On Sale</div>
                            </div>
                            <div class="product-grid-wrapper">
                                <div class="product-grid" id="product-grid">
                                    <!-- Product cards will be loaded here -->
                                </div>
                                <div class="loading-overlay" id="kasir-loading">
                                    <div class="spinner"></div>
                                </div>
                            </div>
                            <div id="product-pagination-container"></div>

                            <!-- Mobile tabs -->
                            <div class="mobile-tabs" id="mobile-tabs" hidden>
                                <button data-tab="products"><?php rifnex_pos_icon('product-service'); ?> Produk</button>
                                <button data-tab="cart"> <?php rifnex_pos_icon('basket'); ?> Keranjang</button>
                            </div>
                        </div>

                        <!-- Right: Cart -->
                        <div class="pos-right">
                            <div class="cart-container">
                                <h3>Keranjang</h3>
                                <div class="cart-items" id="cart-items">
                                    <div class="cart-empty-msg"> <?php rifnex_pos_icon('cart'); ?> Keranjang masih kosong</div>
                                </div>
                                <div class="cart-summary">
                                    <div class="summary-row"><span class="summary-label">Subtotal</span><span id="cart-subtotal">Rp 0</span></div>
                                    <div class="summary-row"><span class="summary-label">Diskon</span><span id="cart-discount">Rp 0</span></div>
                                    <div class="summary-row"><span class="summary-label">Biaya</span><span id="cart-fee">Rp 0</span></div>
                                    <div class="summary-row summary-total"><span class="summary-label">Total</span><span class="summary-value" id="cart-total">Rp 0</span></div>
                                    <button id="show-checkout-modal-btn" disabled>Proses Pembayaran</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Laporan -->
                <div id="laporan" class="report-section">
                    <h5>Laporan Penjualan</h5>
                    
                    <div class="report-filters">
                        <div class="filter-group">
                            <label for="start-date">Tanggal Mulai</label>
                            <input type="date" id="start-date" value="<?php echo date('Y-m-01'); ?>">
                        </div>
                        
                        <div class="filter-group">
                            <label for="end-date">Tanggal Akhir</label>
                            <input type="date" id="end-date" value="<?php echo date('Y-m-d'); ?>">
                        </div>
                        
                        <div class="filter-group">
                            <button id="apply-filter-btn"> <?php rifnex_pos_icon('filter'); ?> Terapkan Filter</button>
                        </div>
                    </div>
                    
                    <div class="export-buttons">
                        <button id="export-csv-btn"> <?php rifnex_pos_icon('file-csv'); ?> Ekspor ke CSV</button>
                        <button id="export-pdf-btn"> <?php rifnex_pos_icon('file-pdf'); ?> Ekspor ke PDF</button>
                    </div>
                    
                    <div class="report-summary">
                        <div class="summary-card">
                            <h3>Total Transaksi</h3>
                            <div class="value" id="total-orders">0</div>
                            <div class="label">Periode <span id="period-start"><?php echo date('d M Y', strtotime('first day of this month')); ?></span> - <span id="period-end"><?php echo date('d M Y'); ?></span></div>
                        </div>
                        
                        <div class="summary-card">
                            <h3>Total Penjualan</h3>
                            <div class="value" id="total-sales">Rp 0</div>
                            <div class="label">Total Pendapatan</div>
                        </div>
                        
                        <div class="summary-card">
                            <h3>Rata-rata per Transaksi</h3>
                            <div class="value" id="avg-order">Rp 0</div>
                            <div class="label">Nilai Rata-rata</div>
                        </div>
                    </div>
                    
                    <div class="chart-row">
                        <div class="chart-container">
                            <h5>Penjualan Harian</h5>
                            <div class="chart-wrapper">
                                <canvas id="daily-sales-chart"></canvas>
                            </div>
                        </div>
                        
                        <div class="chart-container">
                            <h5>Distribusi Metode Pembayaran</h5>
                            <div class="chart-wrapper">
                                <canvas id="payment-method-chart"></canvas>
                            </div>
                        </div>
                    </div>
                    
                    <div class="report-table-container">
                        <h5>Laporan per Produk</h5>
                        <table class="report-table">
                            <thead>
                                <tr>
                                    <th>Produk</th>
                                    <th>Jumlah Terjual</th>
                                    <th>Total Penjualan</th>
                                </tr>
                            </thead>
                            <tbody id="products-table-body">
                                <!-- Data akan diisi oleh JavaScript -->
                            </tbody>
                        </table>
                    </div>
                </div>
                
                <!-- Kelola Produk -->
                <div id="kelola-produk" class="kelola-produk-section">
                    <div class="pos-transaction-container">
                        <!-- Left: Product list -->
                        <div class="pos-left">
                            <div class="product-filters">
                                <input type="text" id="product-management-search" placeholder="Cari produk..." />
                                <select id="product-management-category">
                                    <option value="">Semua Kategori</option>
                                    <?php 
                                    $product_categories = get_terms([
                                        'taxonomy' => 'product_cat',
                                        'hide_empty' => true,
                                        'orderby' => 'name',
                                    ]);
                                    
                                    foreach ($product_categories as $category): ?>
                                        <option value="<?php echo esc_attr($category->slug); ?>">
                                            <?php echo esc_html($category->name); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="product-grid-wrapper">
                                <div class="product-grid" id="product-management-grid">
                                    <!-- Daftar produk untuk manajemen akan dimuat di sini -->
                                </div>
                                <div class="loading-overlay" id="kelola-loading">
                                    <div class="spinner"></div>
                                </div>
                            </div>
                            <div id="product-management-pagination-container"></div>
                            
                            <!-- Mobile tabs -->
                           <div class="mobile-tabs" id="mobile-tabs" hidden>
                                <button data-tab="products"><?php rifnex_pos_icon('product-service'); ?> Produk</button>
                                <button data-tab="cart"> <?php rifnex_pos_icon('basket'); ?> Keranjang</button>
                            </div>
                        </div>

                        <!-- Right: Form tambah/edit produk -->
                        <div class="">
                            <div class="product-form-container">
                                <div id="product-form-loading">
                                    <div class="form-spinner"></div> 
                                </div>
                                <h3 id="form-title">Tambah Produk Baru</h3>
                                <form id="product-form">
                                    <input type="hidden" id="product-id" value="0" />
                                    <div class="form-group">
                                        <label for="product-name">Nama Produk</label>
                                        <input type="text" id="product-name" required />
                                    </div>
                                    <div class="form-group">
                                        <label for="product-description">Deskripsi (Opsional)</label>
                                        <textarea id="product-description" rows="3"></textarea>
                                    </div>
                                    <div class="form-group">
                                        <label for="product-price">Harga (Rp)</label>
                                        <input type="number" id="product-price" step="100" min="0" required />
                                    </div>
                                    <div class="form-group">
                                        <label for="product-stock">Stok</label>
                                        <input type="number" id="product-stock" min="0" value="0" />
                                    </div>
                                    <div class="form-group">
                                        <label for="product-category-form">Kategori</label>
                                        <select id="product-category-form">
                                            <option value="">Pilih Kategori</option>
                                            <!-- Kategori akan diisi oleh JavaScript -->
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label for="product-image">Gambar Produk</label>
                                        <input type="file" id="product-image" accept="image/*" />
                                        <div id="image-preview"></div>
                                    </div>
                                    <button type="submit" id="submit-product">Simpan Produk</button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
            
            <!-- Checkout Modal -->
            <div class="pos-modal-overlay" id="checkout-modal">
                <div class="pos-modal-content">
                    <button class="modal-close-btn" data-close="#checkout-modal">&times;</button>
                    <div class="modal-header">
                        <h4>Checkout</h4> <div hidden id="final-total"></div>
                    </div>

                    <div class="cashier-info">
                        <div>Kasir: <strong><?php echo isset($user_name) ? esc_html($user_name) : 'Admin'; ?></strong></div>
                        <div>Tanggal: <span id="current-date"></span></div>
                    </div>

                    <div id="cart-preview" style="margin-bottom:10px; overflow:auto">
                        <table style="width:100%; border-collapse:collapse; font-size:.92em; background:#fff; border:1px solid var(--line); border-radius:12px; overflow:hidden">
                            <thead style="background:var(--primary); color:#fff">
                                <tr>
                                    <th style="text-align:left; padding:8px">Item</th>
                                    <th style="padding:8px">Qty</th>
                                    <th style="padding:8px">Harga</th>
                                    <th style="padding:8px">Total</th>
                                </tr>
                            </thead>
                            <tbody id="cart-preview-body"></tbody>
                        </table>
                    </div>

                    <div class="checkout-fields">
                        <div class="form-group">
                            <label for="customer-name">Nama Pelanggan</label>
                            <input type="text" id="customer-name" placeholder="Masukkan nama pelanggan" />
                        </div>
                        <div class="form-group">
                            <label for="discount-input">Diskon (Rp)</label>
                            <input type="number" id="discount-input" min="0" value="0" />
                        </div>
                        <div class="form-group">
                            <label for="fee-input">Biaya Tambahan (Rp)</label>
                            <input type="number" id="fee-input" min="0" value="0" />
                        </div>
                        <div class="form-group">
                            <label for="payment-method-selector">Metode Pembayaran</label>
                            <select id="payment-method-selector">
                                <option value="" selected disabled>Pilih Metode Pembayaran</option>
                                <option value="cod">Tunai</option>
                                <option value="midtrans">QR</option>
                            </select>
                        </div>
                        <div id="cash-payment-fields" class="form-group" style="grid-column:1/-1">
                            <div class="form-group">
                                <label for="amount-tendered">Uang Diterima (Rp)</label>
                                <input type="number" id="amount-tendered" min="0" value="0" />
                            </div>
                            <div class="form-group">
                                <label>Kembalian</label>
                                <div id="change-due" style="font-size:1.15em; font-weight:700; color:var(--success)">Rp 0</div>
                            </div>
                        </div>
                    </div>
                    <button id="process-checkout-btn">Proses Pembayaran</button>
                </div>
                <div id="checkout-overlay-loading" class="checkout-overlay-loading" aria-hidden="true" role="status">
                    <div class="spinner" aria-label="Loading"></div>
                    <p>Memproses pembayaran...</p>
                </div>
            </div>

            <!-- Success Modal -->
            <div class="pos-modal-overlay" id="success-modal">
                <div class="pos-modal-content">
                    <button class="modal-close-btn" data-close="#success-modal">&times;</button>
                    <div class="modal-header">
                        <h4>Transaksi Berhasil!</h4>
                    </div>
                    <div id="receipt-container"></div>
                    <button id="print-receipt-btn">Cetak Struk</button>
                </div>
            </div>
        </main>
    </div>
    </div>

    <div class="toast" id="pos-toast"><i class="fa-solid fa-circle-check"></i> Ditambahkan ke keranjang</div>

    <?php
    // Load WordPress footer scripts
    wp_footer();
    ?>
</body>
</html>