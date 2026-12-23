<?php
/**
 * AJAX handlers for POS system
 *
 * @package Rifnex_POS
 */

if (!defined('ABSPATH')) {
    exit;
}

class Rifnex_POS_AJAX {

    /**
     * Cek nonce + hak akses untuk semua AJAX POS
     */
    public static function guard() {
        check_ajax_referer('pos_nonce', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => 'Anda tidak punya akses POS.'], 403);
        }
    }
    
    public static function init() {
        // Product related AJAX
        add_action('wp_ajax_get_products', array(__CLASS__, 'get_products_callback'));
        
        add_action('wp_ajax_add_or_update_product', array(__CLASS__, 'add_or_update_product_handler'));
        add_action('wp_ajax_get_product_categories', array(__CLASS__, 'get_product_categories_handler'));
        add_action('wp_ajax_delete_product', array(__CLASS__, 'delete_product_handler'));
        
        // Filter products AJAX (for frontend category filter)
        add_action('wp_ajax_filter_products', array(__CLASS__, 'filter_products_callback'));
        
        // Report related AJAX
        add_action('wp_ajax_get_sales_report', array(__CLASS__, 'get_sales_report_handler'));
        add_action('wp_ajax_export_sales_csv', array(__CLASS__, 'export_sales_csv_handler'));
        
        // Receipt AJAX
        add_action('wp_ajax_get_pos_receipt', array(__CLASS__, 'pos_get_receipt_handler'));
        
        // Manual confirmation
        add_action('wp_ajax_confirm_midtrans_payment', array(__CLASS__, 'confirm_midtrans_payment_handler'));
    }
    
    public static function get_products_callback() {
        self::guard();
        
        $page = isset($_POST['page']) ? max(1, intval($_POST['page'])) : 1;
        $per_page = isset($_POST['per_page']) ? intval($_POST['per_page']) : 6;
        $search = isset($_POST['search']) ? sanitize_text_field($_POST['search']) : '';
        $category = isset($_POST['category']) ? sanitize_text_field($_POST['category']) : '';
        $is_management = isset($_POST['management']) && $_POST['management'] === 'true';

        try {
            $args = [
                'status' => 'publish',
                'limit' => $per_page,
                'paginate' => true,
                'page' => $page,
                'return' => 'objects',
            ];

            // Filter pencarian
            if (!empty($search)) {
                $args['s'] = $search;
            }

            // Filter kategori
            if (!empty($category)) {
                $args['category'] = [$category];
            }
            
            // Untuk manajemen produk, tampilkan lebih banyak data
            if ($is_management) {
                $args['limit'] = 10;
                $args['paginate'] = false;
            }

            $products = wc_get_products($args);
            
            $formatted_products = [];
            
            // Untuk manajemen produk, kita ambil lebih banyak data
            if ($is_management) {
                foreach ($products as $product) {
                    $image_id = $product->get_image_id();
                    $image_url = $image_id ? 
                        wp_get_attachment_image_url($image_id, 'woocommerce_thumbnail') : 
                        wc_placeholder_img_src('woocommerce_thumbnail');
                    
                   $stock_quantity = $product->get_stock_quantity();
                    $stock_status = ($product->get_stock_status() === 'instock' && $stock_quantity !== null) 
                        ? $stock_quantity . ' in stock' 
                        : 'Out of stock';

                    $formatted_products[] = [
                        'id' => $product->get_id(),
                        'name' => $product->get_name(),
                        'price' => $product->get_price(),
                        'stock_quantity' => $stock_quantity,
                        'stock_status' => $stock_status,
                        'image' => $image_url,
                        'short_description' => $product->get_short_description(),
                        'sku' => $product->get_sku()
                    ];
                }
                
                wp_send_json_success([
                    'products' => $formatted_products
                ]);
            }
            else {
                // Untuk halaman kasir, tampilan biasa
                foreach ($products->products as $product) {
                    $image_id = $product->get_image_id();
                    $image_url = $image_id ? 
                        wp_get_attachment_image_url($image_id, 'woocommerce_thumbnail') : 
                        wc_placeholder_img_src('woocommerce_thumbnail');
                    
                    $stock_quantity = $product->get_stock_quantity();
                    $stock_status = ($product->get_stock_status() === 'instock' && $stock_quantity !== null) 
                        ? $stock_quantity . ' in stock' 
                        : 'Out of stock';
                    
                    $formatted_products[] = [
                        'id' => $product->get_id(),
                        'name' => $product->get_name(),
                        'price' => $product->get_price(),
                        'stock_status' => $stock_status,
                        'image' => $image_url
                    ];
                }

                wp_send_json_success([
                    'products' => $formatted_products,
                    'total_pages' => $products->max_num_pages
                ]);
            }

        } catch (Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    /**
     * AJAX handler for filter_products - returns product categories for frontend dropdown
     */
    public static function filter_products_callback() {
        self::guard();
        
        // Check if we're getting categories
        if (isset($_POST['get_categories']) && $_POST['get_categories'] === 'true') {
            // Get all product categories, excluding uncategorized
            $categories = get_terms([
                'taxonomy' => 'product_cat',
                'hide_empty' => false,
                'orderby' => 'name',
                'exclude' => [get_option('default_product_cat')] // Exclude uncategorized
            ]);
            
            if (is_wp_error($categories)) {
                wp_send_json_error(['message' => $categories->get_error_message()]);
            }
            
            $formatted_categories = [];
            foreach ($categories as $category) {
                $formatted_categories[] = [
                    'id' => $category->term_id,
                    'name' => $category->name,
                    'slug' => $category->slug
                ];
            }
            
            wp_send_json_success(['categories' => $formatted_categories]);
        }
        
        // If not getting categories, return error or handle product filtering
        wp_send_json_error(['message' => 'Invalid request']);
    }
    
    public static function add_or_update_product_handler() {
        self::guard();
        
        $product_id = intval($_POST['product_id'] ?? 0);
        $name = sanitize_text_field($_POST['name'] ?? '');
        $price = floatval($_POST['price'] ?? 0);
        $stock = intval($_POST['stock'] ?? 0);
        $category = intval($_POST['category'] ?? 0);
        $description = sanitize_textarea_field($_POST['description'] ?? '');

        try {
            if (empty($name)) throw new Exception('Nama produk wajib diisi!');
            if ($price <= 0) throw new Exception('Harga harus lebih dari 0!');
            if ($stock < 0) throw new Exception('Stok tidak boleh negatif!');

            // Handle product creation/update
            $product = $product_id ? wc_get_product($product_id) : new WC_Product_Simple();
            
            $product->set_name($name);
            $product->set_description($description);
            $product->set_regular_price($price);
            $product->set_manage_stock(true);
            $product->set_stock_quantity($stock);
            $product->set_stock_status($stock > 0 ? 'instock' : 'outofstock');
            
            if ($category > 0) {
                $product->set_category_ids([$category]);
            }
            
            // Handle image upload
            if (!empty($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
                require_once(ABSPATH . 'wp-admin/includes/image.php');
                require_once(ABSPATH . 'wp-admin/includes/file.php');
                require_once(ABSPATH . 'wp-admin/includes/media.php');
                
                $attachment_id = media_handle_upload('image', 0);
                if (!is_wp_error($attachment_id)) {
                    $product->set_image_id($attachment_id);
                }
            }
            
            $product_id = $product->save();
            
            wp_send_json_success([
                'message' => $product_id ? 'Produk berhasil diperbarui!' : 'Produk berhasil ditambahkan!',
                'product_id' => $product_id
            ]);
            
        } catch (Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    public static function get_product_categories_handler() {
        self::guard();
        
        $categories = get_terms([
            'taxonomy' => 'product_cat',
            'hide_empty' => false,
            'orderby' => 'name',
        ]);
        
        $formatted = array_map(function($cat) {
            return [
                'id' => $cat->term_id,
                'name' => $cat->name
            ];
        }, $categories);
        
        wp_send_json_success($formatted);
    }
    
    public static function delete_product_handler() {
        self::guard();

        $product_id = intval($_POST['product_id'] ?? 0);
        if (!$product_id) {
            wp_send_json_error(['message' => 'ID produk tidak valid']);
        }

        // Cek apakah produk ada
        $product = wc_get_product($product_id);
        if (!$product) {
            wp_send_json_error(['message' => 'Produk tidak ditemukan']);
        }

        try {
            // Hapus produk (termasuk dari trash jika sudah di-trash)
            $result = wp_delete_post($product_id, true);
            
            if (!$result) {
                throw new Exception('Gagal menghapus produk');
            }
            
            wp_send_json_success(['message' => 'Produk berhasil dihapus']);
        } catch (Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    public static function get_sales_report_handler() {
        self::guard();
        
        $start_date = sanitize_text_field($_POST['start_date'] ?? '');
        $end_date = sanitize_text_field($_POST['end_date'] ?? '');
        
        // Validasi tanggal
        if (empty($start_date)) $start_date = date('Y-m-01');
        if (empty($end_date)) $end_date = date('Y-m-d');
        
        // Ambil data laporan
        $report_data = Rifnex_POS_Report::get_sales_report_data($start_date, $end_date);
        
        wp_send_json_success([
            'start_date' => $start_date,
            'end_date' => $end_date,
            'sales_data' => $report_data['sales_data'],
            'products_report' => $report_data['products_report'],
            'payment_methods_report' => $report_data['payment_methods_report'],
            'dates' => $report_data['dates'],
            'daily_sales' => $report_data['daily_sales']
        ]);
    }
    
    public static function export_sales_csv_handler() {
        self::guard();
        
        $start_date = sanitize_text_field($_POST['start_date'] ?? '');
        $end_date = sanitize_text_field($_POST['end_date'] ?? '');
        
        // Validasi tanggal
        if (empty($start_date)) $start_date = date('Y-m-01');
        if (empty($end_date)) $end_date = date('Y-m-d');
        
        // Ambil data laporan
        $report_data = Rifnex_POS_Report::get_sales_report_data($start_date, $end_date);
        
        // Generate CSV
        $filename = "laporan-penjualan-{$start_date}-{$end_date}.csv";
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=' . $filename);
        
        $output = fopen('php://output', 'w');
        
        // Header utama
        fputcsv($output, ["LAPORAN PENJUALAN"]);
        fputcsv($output, ["Periode: {$start_date} s/d {$end_date}"]);
        fputcsv($output, ["Dicetak pada: " . date('d/m/Y H:i:s')]);
        fputcsv($output, [""]);
        
        // Ringkasan
        $total_sales = array_sum(array_column($report_data['sales_data'], 'total'));
        $total_orders = count($report_data['sales_data']);
        $avg_order = $total_orders > 0 ? $total_sales / $total_orders : 0;
        
        fputcsv($output, ["RINGKASAN PENJUALAN"]);
        fputcsv($output, ["Total Transaksi", $total_orders]);
        fputcsv($output, ["Total Penjualan", 'Rp ' . number_format($total_sales, 0, ',', '.')]);
        fputcsv($output, ["Rata-rata per Transaksi", 'Rp ' . number_format($avg_order, 0, ',', '.')]);
        fputcsv($output, [""]);
        
        // Data transaksi
        fputcsv($output, ["DETAIL TRANSAKSI"]);
        fputcsv($output, ['ID', 'Tanggal', 'Pelanggan', 'Total', 'Metode', 'Status']);
        
        foreach ($report_data['sales_data'] as $sale) {
            fputcsv($output, [
                $sale['order_id'],
                date('d/m/Y H:i', strtotime($sale['created_at'])),
                $sale['customer_name'],
                'Rp ' . number_format($sale['total'], 0, ',', '.'),
                $sale['payment_method'] === 'cash' ? 'Cash' : 'Midtrans',
                $sale['status']
            ]);
        }
        
        fputcsv($output, [""]);
        
        // Data produk
        fputcsv($output, ["PRODUK TERLARIS"]);
        fputcsv($output, ['Produk', 'Jumlah', 'Total Penjualan']);
        
        foreach ($report_data['products_report'] as $product) {
            fputcsv($output, [
                $product['name'],
                $product['qty'],
                'Rp ' . number_format($product['total'], 0, ',', '.')
            ]);
        }
        
        fclose($output);
        exit;
    }
    
    public static function pos_get_receipt_handler() {
        self::guard();

        $order_id = intval($_POST['order_id'] ?? 0);
        $order    = $order_id ? wc_get_order($order_id) : false;

        if (!$order) {
            wp_send_json_error(['message' => 'Order tidak ditemukan!']);
        }

        $customer_name = $order->get_meta('customer_name') ?: $order->get_billing_first_name();
        wp_send_json_success([
            'receipt_html' => Rifnex_POS_Orders::generate_receipt_html($order, $customer_name),
        ]);
    }
    
    public static function confirm_midtrans_payment_handler() {
        self::guard();
        
        $order_id = intval($_POST['order_id'] ?? 0);
        $transaction_id = sanitize_text_field($_POST['transaction_id'] ?? '');
        
        if (!$order_id) {
            wp_send_json_error(['message' => 'Order ID tidak valid']);
        }
        
        $order = wc_get_order($order_id);
        if (!$order) {
            wp_send_json_error(['message' => 'Order tidak ditemukan']);
        }

        try {
            // Kalau belum lunas (webhook belum masuk), cek dulu ke Midtrans
            if (!$order->is_paid()) {
                $midtrans_order_id = $order->get_meta('_midtrans_order_id');
                if (!$midtrans_order_id) {
                    throw new Exception('Order ini bukan transaksi Midtrans.');
                }

                $status = Rifnex_POS_Midtrans::pos_midtrans_request('GET', '/v2/' . rawurlencode($midtrans_order_id) . '/status');

                $paid     = in_array($status['transaction_status'] ?? '', ['capture', 'settlement'], true);
                $fraud_ok = ($status['fraud_status'] ?? 'accept') === 'accept';
                if (!$paid || !$fraud_ok) {
                    throw new Exception('Pembayaran belum diterima Midtrans.');
                }

                $order->payment_complete($status['transaction_id'] ?? $transaction_id);
                $order->update_status('completed', 'Pembayaran Midtrans terverifikasi');
                wc_reduce_stock_levels($order_id);
            }

            // Simpan ke custom table (otomatis dilewati kalau sudah ada)
            Rifnex_POS_Orders::save_to_custom_orders_table($order, 'midtrans');
            
            // 5. Generate struk
            $customer_name = $order->get_meta('customer_name') ?: $order->get_billing_first_name();
            $receipt_html = Rifnex_POS_Orders::generate_receipt_html($order, $customer_name);
            
            wp_send_json_success([
                'receipt_html' => $receipt_html
            ]);
            
        } catch (Exception $e) {
            wp_send_json_error(['message' => 'Error: ' . $e->getMessage()]);
        }
    }
}

// Initialize AJAX handlers
add_action('plugins_loaded', array('Rifnex_POS_AJAX', 'init'));