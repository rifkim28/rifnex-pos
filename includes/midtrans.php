<?php
/**
 * Midtrans payment gateway integration
 *
 * @package Rifnex_POS
 */

if (!defined('ABSPATH')) {
    exit;
}

class Rifnex_POS_Midtrans {
    
    public static function init() {
        // AJAX handlers for Midtrans
        add_action('wp_ajax_create_midtrans_pos', array(__CLASS__, 'create_midtrans_pos_handler'));
        add_action('wp_ajax_finalize_midtrans_pos', array(__CLASS__, 'finalize_midtrans_pos_handler'));
        
        // Webhook handler
        add_action('woocommerce_api_midtrans_pos_webhook', array(__CLASS__, 'handle_midtrans_webhook'));
    }
    
    
    // ===================== HELPER MIDTRANS =====================
    public static function pos_midtrans_base_url() {
        $is_production = get_option('rifnex_pos_midtrans_mode', 'sandbox') === 'production';
        return $is_production
            ? 'https://app.midtrans.com'
            : 'https://app.sandbox.midtrans.com';
    }
    
    public static function pos_midtrans_core_base_url() {
        $is_production = get_option('rifnex_pos_midtrans_mode', 'sandbox') === 'production';
        return $is_production
            ? 'https://api.midtrans.com'
            : 'https://api.sandbox.midtrans.com';
    }
    
    public static function pos_midtrans_request($method, $path, $body = null) {
        // Snap ada di app.*, sedangkan cek status (/v2) ada di api.*
        $base = strpos($path, '/snap/') === 0 ? self::pos_midtrans_base_url() : self::pos_midtrans_core_base_url();
        $url  = $base . $path;
        
        // Get server key from options
        $server_key = get_option('rifnex_pos_midtrans_server_key', '');
        
        if (empty($server_key)) {
            throw new Exception('Midtrans Server Key belum dikonfigurasi di pengaturan plugin.');
        }
    
        $ch = curl_init($url);
        $headers = [
            'Content-Type: application/json',
            'Accept: application/json',
            'Authorization: Basic ' . base64_encode($server_key . ':'),
        ];
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 30,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }
        $resp = curl_exec($ch);
        $errno = curl_errno($ch);
        $err   = curl_error($ch);
        $code  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
    
        if ($errno) {
            throw new Exception('Midtrans cURL error: ' . $err);
        }
        $json = json_decode($resp, true);
        if ($code < 200 || $code >= 300) {
            $msg = isset($json['status_message']) ? $json['status_message'] : ('HTTP ' . $code);
            throw new Exception('Midtrans API error: ' . $msg);
        }
        return $json;
    }

    // ===================== AJAX: BUAT ORDER & SNAP TOKEN =====================
    public static function create_midtrans_pos_handler() {
        Rifnex_POS_AJAX::guard();

        $items = isset($_POST['items']) ? json_decode(stripslashes($_POST['items']), true) : [];
        $discount = floatval($_POST['discount'] ?? 0);
        $fee = floatval($_POST['fee'] ?? 0);
        $customer_name = sanitize_text_field($_POST['customer_name'] ?? '');

        // Validasi data
        if (empty($items)) {
            wp_send_json_error(['message' => 'Keranjang kosong!']);
        }
        if ($customer_name === '') {
            wp_send_json_error(['message' => 'Nama customer wajib diisi!']);
        }

        try {
            // 1) Buat order WooCommerce PENDING
            $order = wc_create_order();

            $subtotal = 0;
            foreach ($items as $item) {
                $pid = intval($item['id'] ?? 0);
                $qty = max(1, intval($item['qty'] ?? 1));
                $price = floatval($item['price'] ?? 0);
                
                if (!$pid) continue;
                
                $product = wc_get_product($pid);
                if (!$product) continue;

                // Cek stok minimal
                if ($product->managing_stock() && $product->get_stock_quantity() < $qty) {
                    throw new Exception('Stok tidak cukup untuk ' . $product->get_name());
                }
                
                $order->add_product($product, $qty);
                $subtotal += $price * $qty;
            }

            // Tambahkan biaya
            if ($fee > 0) {
                $fee_item = new WC_Order_Item_Fee();
                $fee_item->set_name('Biaya Tambahan');
                $fee_item->set_amount($fee);
                $fee_item->set_total($fee);
                $order->add_item($fee_item);
            }

            // Diskon disimpan sebagai fee negatif (sama seperti order tunai)
            if ($discount > 0) {
                $discount_item = new WC_Order_Item_Fee();
                $discount_item->set_name('Diskon');
                $discount_item->set_amount(-$discount);
                $discount_item->set_total(-$discount);
                $order->add_item($discount_item);
            }

            // Minimal billing
            $order->set_address([
                'first_name' => $customer_name,
                'email'      => 'pos@example.com',
            ], 'billing');

            // Tandai metode pembayaran
            $order->set_payment_method(MIDTRANS_GATEWAY_ID);
            $order->set_payment_method_title('Midtrans (POS)');

            // Simpan nama customer & flag POS
            $order->update_meta_data('customer_name', $customer_name);
            $order->update_meta_data('_from_pos', 1);

            $order->calculate_totals();
            $order->set_status('pending', 'Menunggu pembayaran Midtrans (POS)');
            $order->save();

            $order_id = $order->get_id();
            $gross_amount = 0;
            $item_details = [];

            // 2) Build item_details untuk Midtrans
            foreach ($order->get_items() as $it) {
                $p = $it->get_product();
                $price = (int) round($p->get_price());
                $quantity = (int) $it->get_quantity();
                $item_total = $price * $quantity;
                
                $item_details[] = [
                    'id'       => (string) $p->get_id(),
                    'price'    => $price,
                    'quantity' => $quantity,
                    'name'     => mb_substr($it->get_name(), 0, 50),
                ];
                $gross_amount += $item_total;
            }

            // Fee
            foreach ($order->get_fees() as $fee_item) {
                $fee_total = (int) round($fee_item->get_total());
                $item_details[] = [
                    'id'       => 'fee',
                    'price'    => $fee_total,
                    'quantity' => 1,
                    'name'     => mb_substr($fee_item->get_name(), 0, 50),
                ];
                $gross_amount += $fee_total;
            }

            // 3) Panggil Snap API
            $payload = [
                'transaction_details' => [
                    // HAPUS PREFIX 'wc-'
                    'order_id' => (string) $order_id,
                    'gross_amount' => $gross_amount,
                ],
                'item_details' => $item_details,
                'customer_details' => [
                    'first_name' => $customer_name,
                    'email'      => 'pos@example.com',
                ],
                'callbacks' => [
                    'finish' => add_query_arg(['order_id' => $order_id], POS_SUMMARY_URL),
                ],
            ];

            // SIMPAN ORDER ID TANPA PREFIX
            $order->update_meta_data('_midtrans_order_id', (string) $order_id);
            $snap = self::pos_midtrans_request('POST', '/snap/v1/transactions', $payload);
            
            if (empty($snap['token'])) {
                throw new Exception('Tidak menerima Snap Token dari Midtrans.');
            }

            // Simpan token untuk verifikasi nanti
            $order->update_meta_data('_midtrans_snap_token', $snap['token']);
            $order->save();

            wp_send_json_success([
                'order_id'    => $order_id,
                'snap_token'  => $snap['token'],
                'snap_redirect_url' => $snap['redirect_url'] ?? '',
            ]);

        } catch (Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }

    // ===================== AJAX: FINALIZE (verifikasi & cetak struk) =====================
    public static function finalize_midtrans_pos_handler() {
        Rifnex_POS_AJAX::guard();

        // Mulai log
        if (RIFNEX_POS_DEBUG) {
            error_log('=== START FINALIZE MIDTRANS HANDLER ===');
            error_log('Received POST data: ' . print_r($_POST, true));
        }

        $order_id = intval($_POST['order_id'] ?? 0);
        $transaction_id = sanitize_text_field($_POST['transaction_id'] ?? '');
        $force = isset($_POST['force']) && $_POST['force'] === '1';

        if (RIFNEX_POS_DEBUG) {
            error_log("Input parameters - Order ID: $order_id, Transaction ID: $transaction_id, Force: $force");
        }

        if (!$order_id) {
            $error_msg = 'Order ID tidak valid';
            if (RIFNEX_POS_DEBUG) error_log($error_msg);
            wp_send_json_error(['message' => $error_msg]);
        }
        
        $order = wc_get_order($order_id);
        if (!$order) {
            $error_msg = 'Order tidak ditemukan';
            if (RIFNEX_POS_DEBUG) error_log($error_msg);
            wp_send_json_error(['message' => $error_msg]);
        }

        try {
            if (RIFNEX_POS_DEBUG) {
                error_log("Order status: " . $order->get_status());
            }
            
            // Jika dipaksa (force), langsung berikan struk jika status completed
            if ($force && ($order->get_status() === 'completed' || $order->get_status() === 'processing')) {
                if (RIFNEX_POS_DEBUG) error_log("Force mode - returning receipt");
                $customer_name = $order->get_meta('customer_name') ?: $order->get_billing_first_name();
                wp_send_json_success([
                    'receipt_html' => Rifnex_POS_Orders::generate_receipt_html($order, $customer_name),
                ]);
                return;
            }

            // Dapatkan Midtrans order ID dari meta
            $midtrans_order_id = $order->get_meta('_midtrans_order_id');
            if (RIFNEX_POS_DEBUG) {
                error_log("Midtrans Order ID from meta: " . $midtrans_order_id);
            }

            if (empty($midtrans_order_id)) {
                $error_msg = 'Midtrans order ID tidak ditemukan di meta order';
                if (RIFNEX_POS_DEBUG) error_log($error_msg);
                throw new Exception($error_msg);
            }

            // TAMBAHKAN RETRY MECHANISM
            $max_retries = 3;
            $retry_delay = 2; // detik
            $status = null;
            
            for ($i = 0; $i < $max_retries; $i++) {
                try {
                    $status = self::pos_midtrans_request('GET', '/v2/' . rawurlencode($midtrans_order_id) . '/status');
                    if (RIFNEX_POS_DEBUG) {
                        error_log("Midtrans API response: " . print_r($status, true));
                    }
                    break;
                } catch (Exception $e) {
                    if (RIFNEX_POS_DEBUG) {
                        error_log("Retry $i failed: " . $e->getMessage());
                    }
                    if ($i < ($max_retries - 1)) {
                        sleep($retry_delay);
                    } else {
                        throw $e;
                    }
                }
            }

            // Verifikasi status pembayaran
            $okStatuses = ['capture', 'settlement', 'success'];
            if (!empty($status['transaction_status']) && in_array($status['transaction_status'], $okStatuses)) {
                if (RIFNEX_POS_DEBUG) error_log("Payment successful - completing order");
                
                // Selesaikan order
                $order->payment_complete($transaction_id ?: ($status['transaction_id'] ?? ''));
                $order->update_status('completed', 'Pembayaran Midtrans berhasil');
                wc_reduce_stock_levels($order_id);
                
                // Simpan data transaksi untuk fallback
                $order->update_meta_data('_midtrans_transaction_data', $status);
                $order->save();
                
                // Simpan ke custom table
                Rifnex_POS_Orders::save_to_custom_orders_table($order, 'midtrans');
                
                $customer_name = $order->get_meta('customer_name') ?: $order->get_billing_first_name();
                wp_send_json_success([
                    'receipt_html' => Rifnex_POS_Orders::generate_receipt_html($order, $customer_name),
                ]);
            } else {
                $ts = $status['transaction_status'] ?? 'unknown';
                $error_msg = 'Status pembayaran: ' . $ts;
                if (RIFNEX_POS_DEBUG) error_log($error_msg);
                throw new Exception($error_msg);
            }
        } catch (Exception $e) {
            if (RIFNEX_POS_DEBUG) error_log("Exception: " . $e->getMessage());
            
            // Fallback: Coba verifikasi menggunakan data yang sudah ada
            $transaction_data = $order->get_meta('_midtrans_transaction_data');
            if (RIFNEX_POS_DEBUG) {
                error_log("Fallback transaction data: " . print_r($transaction_data, true));
            }
            
            if ($transaction_data && isset($transaction_data['transaction_status']) && 
                in_array($transaction_data['transaction_status'], ['capture', 'settlement'])) {
                
                if (RIFNEX_POS_DEBUG) error_log("Using fallback transaction data");
                $order->payment_complete($transaction_data['transaction_id'] ?? '');
                $order->update_status('completed', 'Pembayaran diverifikasi via fallback');
                wc_reduce_stock_levels($order_id);
                
                // Simpan ke custom table
                Rifnex_POS_Orders::save_to_custom_orders_table($order, 'midtrans');
                
                $customer_name = $order->get_meta('customer_name') ?: $order->get_billing_first_name();
                wp_send_json_success([
                    'receipt_html' => Rifnex_POS_Orders::generate_receipt_html($order, $customer_name),
                ]);
                return;
            }
            
            $error_msg = 'Verifikasi gagal: ' . $e->getMessage();
            if (RIFNEX_POS_DEBUG) error_log($error_msg);
            wp_send_json_error(['message' => $error_msg]);
        } finally {
            if (RIFNEX_POS_DEBUG) error_log('=== END FINALIZE MIDTRANS HANDLER ===');
        }
    }

    // ===================== MIDTRANS WEBHOOK =====================
    public static function handle_midtrans_webhook() {
        $payload = @file_get_contents('php://input');
        $data = json_decode($payload, true);

        if (!$data || empty($data['order_id'])) {
            status_header(400);
            exit('Invalid request');
        }

        // Verifikasi signature: pastikan notifikasi benar dari Midtrans
        $server_key = get_option('rifnex_pos_midtrans_server_key', '');
        $signature  = (string) ($data['signature_key'] ?? '');
        $expected   = hash(
            'sha512',
            $data['order_id'] . ($data['status_code'] ?? '') . ($data['gross_amount'] ?? '') . $server_key
        );

        if ($server_key === '' || !hash_equals($expected, $signature)) {
            status_header(403);
            exit('Invalid signature');
        }

        // GUNAKAN LANGSUNG ORDER ID TANPA REPLACE
        $order_id = $data['order_id'];
        $order = wc_get_order($order_id);

        if (!$order) {
            status_header(404);
            exit('Order not found');
        }

        // Hanya proses order dari POS, dan abaikan notifikasi ulang
        if (!$order->get_meta('_from_pos') || $order->is_paid()) {
            status_header(200);
            exit('Ignored');
        }

        // Verifikasi status pembayaran
        $okStatuses = ['capture', 'settlement'];
        $fraud_ok = ($data['fraud_status'] ?? 'accept') === 'accept';

        if ($fraud_ok && isset($data['transaction_status']) && in_array($data['transaction_status'], $okStatuses, true)) {
            // Simpan data transaksi
            $order->update_meta_data('_midtrans_transaction_data', $data);
            
            // Tandai pembayaran selesai
            $order->payment_complete($data['transaction_id']);
            wc_reduce_stock_levels($order_id);
            
            // Update status order
            $order->update_status('completed', 'Pembayaran berhasil melalui Midtrans');
            $order->save();

            // Simpan ke custom table
            Rifnex_POS_Orders::save_to_custom_orders_table($order, 'midtrans');
        }

        status_header(200);
        exit('Webhook processed');
    }
}

// Initialize Midtrans
add_action('plugins_loaded', array('Rifnex_POS_Midtrans', 'init'));