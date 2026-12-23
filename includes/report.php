<?php
/**
 * Reporting and export functionality
 *
 * @package Rifnex_POS
 */

if (!defined('ABSPATH')) {
    exit;
}

class Rifnex_POS_Report {
    
    public static function init() {
        // Reports are handled via AJAX in ajax.php
    }
    
    // Fungsi untuk mendapatkan data laporan
    public static function get_sales_report_data($start_date, $end_date) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'custom_orders';
        
        // Query utama untuk data penjualan
        $query = $wpdb->prepare(
            "SELECT * FROM $table_name 
            WHERE DATE(created_at) BETWEEN %s AND %s 
            ORDER BY created_at DESC",
            $start_date,
            $end_date
        );
        
        $sales_data = $wpdb->get_results($query, ARRAY_A);
        
        // Data untuk laporan per produk
        $products_report = [];
        $payment_methods_report = [
            'cash' => ['count' => 0, 'total' => 0],
            'midtrans' => ['count' => 0, 'total' => 0]
        ];
        
        foreach ($sales_data as $sale) {
            $items = json_decode($sale['items'], true);
            
            // Hitung per produk
            foreach ($items as $item) {
                if ($item['id'] === 'fee' || $item['id'] === 'discount') continue;
                
                $product_id = $item['id'];
                
                if (!isset($products_report[$product_id])) {
                    $product = wc_get_product($product_id);
                    $products_report[$product_id] = [
                        'name' => $product ? $product->get_name() : 'Produk Dihapus',
                        'qty' => 0,
                        'total' => 0
                    ];
                }
                
                $products_report[$product_id]['qty'] += $item['qty'];
                $products_report[$product_id]['total'] += $item['total'];
            }
            
            // Hitung per metode pembayaran
            $method = $sale['payment_method'];

                if ($method === 'midtrans_manual') {
                    $method = 'midtrans';
                }
                
                if (isset($payment_methods_report[$method])) {
                    $payment_methods_report[$method]['count']++;
                    $payment_methods_report[$method]['total'] += $sale['total'];
                }
        }
        
        // Format data untuk grafik
        $dates = [];
        $daily_sales = [];
        $current_date = new DateTime($start_date);
        $end_date_obj = new DateTime($end_date);
        
        while ($current_date <= $end_date_obj) {
            $date_str = $current_date->format('Y-m-d');
            $dates[] = $date_str;
            $daily_sales[$date_str] = 0;
            $current_date->modify('+1 day');
        }
        
        foreach ($sales_data as $sale) {
            $sale_date = date('Y-m-d', strtotime($sale['created_at']));
            if (isset($daily_sales[$sale_date])) {
                $daily_sales[$sale_date] += $sale['total'];
            }
        }
        
        return [
            'sales_data' => $sales_data,
            'products_report' => $products_report,
            'payment_methods_report' => $payment_methods_report,
            'dates' => $dates,
            'daily_sales' => array_values($daily_sales)
        ];
    }
}

// Initialize reports
add_action('plugins_loaded', array('Rifnex_POS_Report', 'init'));