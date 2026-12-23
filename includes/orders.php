<?php
/**
 * Order processing and management
 *
 * @package Rifnex_POS
 */

if (!defined('ABSPATH')) {
    exit;
}

class Rifnex_POS_Orders {
    
    public static function init() {
        // Cash order processing
        add_action('wp_ajax_process_pos_order', array(__CLASS__, 'process_pos_order_handler'));
    }
    
    public static function process_pos_order_handler() {
        Rifnex_POS_AJAX::guard();

        // PERBAIKAN: GUNAKAN JSON_DECODE YANG BENAR
        $items = isset($_POST['items']) ? json_decode(stripslashes($_POST['items']), true) : [];
        $discount = floatval($_POST['discount'] ?? 0);
        $fee = floatval($_POST['fee'] ?? 0);
        $customer_name = sanitize_text_field($_POST['customer_name'] ?? '');

        if (empty($items)) {
            wp_send_json_error(['message' => 'Keranjang kosong!']);
        }
        if (empty($customer_name)) {
            wp_send_json_error(['message' => 'Nama customer wajib diisi!']);
        }

        try {
            // 1. Buat order baru
            $order = wc_create_order();
            
           // 2. Validasi stock dulu
            $product_quantities = [];

            foreach ($items as $item) {

                $pid = intval($item['id'] ?? 0);
                $qty = max(1, intval($item['qty'] ?? 1));

                if (!isset($product_quantities[$pid])) {
                    $product_quantities[$pid] = 0;
                }

                $product_quantities[$pid] += $qty;
            }

            foreach ($product_quantities as $pid => $qty) {

                $product = wc_get_product($pid);

                if (!$product) {
                    throw new Exception('Produk tidak ditemukan');
                }

                // Validasi stock WooCommerce
                if (!$product->has_enough_stock($qty)) {

                    throw new Exception(
                        sprintf(
                            'Stock "%s" kosong',
                            $product->get_name()
                        )
                    );

                }
            }

            // 3. Tambahkan produk ke order
            foreach ($items as $item) {

                $product = wc_get_product($item['id']);

                if (!$product) {
                    continue;
                }

                $order->add_product($product, $item['qty']);
            }
            
            // 3. Tambahkan diskon dan biaya
            if ($discount > 0) {
                // Tambahkan sebagai fee negatif biar kebaca di struk
                $discount_item = new WC_Order_Item_Fee();
                $discount_item->set_name('Diskon');
                $discount_item->set_amount(-$discount); 
                $discount_item->set_total(-$discount); 
                $order->add_item($discount_item);
            }

            if ($fee > 0) {
                $fee_item = new WC_Order_Item_Fee();
                $fee_item->set_name('Biaya Tambahan');
                $fee_item->set_amount($fee);
                $fee_item->set_total($fee);
                $order->add_item($fee_item);
            }
            
            // 4. Set data customer
            $order->set_billing_first_name($customer_name);
            $order->set_billing_email('pos@example.com');
            $order->set_payment_method('cod');
            $order->set_payment_method_title('Cash (POS)');
            
            // 5. Simpan dan update
            $order->calculate_totals();
            $order->update_status('completed', 'Pembayaran cash diterima');
            $order->save();
            
            // 6. Kurangi stok
            wc_reduce_stock_levels($order->get_id());
            
            // 7. Simpan ke custom table
            self::save_to_custom_orders_table($order, 'cash');
            
            // 8. Generate struk - PASTIKAN ORDER SUDAH DIHITUNG
            $order->calculate_totals();
            $receipt_html = self::generate_receipt_html($order, $customer_name);
            
            wp_send_json_success([
                'order_id' => $order->get_id(),
                'receipt_html' => $receipt_html
            ]);
            
        } catch (Exception $e) {
            wp_send_json_error(['message' => 'Error: ' . $e->getMessage()]);
        }
    }
    
    // ===================== FUNGSI SIMPAN KE TABEL CUSTOM_ORDERS =====================
    public static function save_to_custom_orders_table($order, $payment_method) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'custom_orders';

        // Cek duplikat
        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table_name WHERE order_id = %d",
            $order->get_id()
        ));
        if ($existing) {
            error_log('Order already exists in custom table: ' . $order->get_id());
            return;
        }

        // Format items
        $items = array();
        foreach ($order->get_items() as $item_id => $item) {
            $product = $item->get_product();
            $items[] = array(
                'id' => $product ? $product->get_id() : 0,
                'name' => $item->get_name(),
                'price' => $item->get_total() / max(1, $item->get_quantity()),
                'qty' => $item->get_quantity(),
                'total' => $item->get_total()
            );
        }

        // Fee
        foreach ($order->get_fees() as $fee) {
            $items[] = array(
                'id' => 'fee',
                'name' => $fee->get_name(),
                'price' => $fee->get_total(),
                'qty' => 1,
                'total' => $fee->get_total()
            );
        }

        // Diskon
        if ($order->get_total_discount() > 0) {
            $items[] = array(
                'id' => 'discount',
                'name' => 'Diskon',
                'price' => -$order->get_total_discount(),
                'qty' => 1,
                'total' => -$order->get_total_discount()
            );
        }

        // Dapatkan status (dipotong jika terlalu panjang)
        $order_status = $order->get_status();
        if(strlen($order_status) > 20) {
            $order_status = substr($order_status, 0, 20);
        }

        // Simpan ke database
        $wpdb->insert(
            $table_name,
            array(
                'order_id' => $order->get_id(),
                'customer_name' => $order->get_meta('customer_name') ?: $order->get_billing_first_name(),
                'total' => $order->get_total(),
                'status' => $order_status,
                'payment_method' => $payment_method,
                'items' => json_encode($items)
            ),
            array('%d', '%s', '%f', '%s', '%s', '%s')
        );
        
        // Log jika error
        if(false === $wpdb->insert_id) {
            error_log('Gagal menyimpan custom order: ' . $wpdb->last_error);
        }
        else {
            error_log('Order saved to custom table: ' . $order->get_id());
        }
    }
    
    public static function generate_receipt_html($order, $customer_name) {
        // Get store settings with fallbacks
        $store_name = get_option('rifnex_pos_store_name', '');
        $store_address = get_option('rifnex_pos_store_address', '');
        $store_phone = get_option('rifnex_pos_store_phone', '');
        $store_logo = get_option('rifnex_pos_store_logo', '');
        
        // Fallback to site name if store name is empty
        if (empty($store_name)) {
            $store_name = get_bloginfo('name');
        }
        
        ob_start(); 
        ?>
        <div id="receipt-content" style="width:58mm; font-family:'Courier New', monospace; font-size:10pt; line-height:1.2; margin:0 auto; word-wrap:break-word;">
            
            <div class="text-center" style="text-align:center;">
                <?php if (!empty($store_logo)): ?>
                <img src="<?php echo esc_url($store_logo); ?>" 
                     alt="Logo" 
                     style="max-width:40px; height:auto; margin:0 auto 3px; display:block;">
                <?php endif; ?>
                
                <p style="margin:1px 0; font-size:11pt; font-weight:bold;"><?php echo esc_html($store_name); ?></p>
                
                <?php if (!empty($store_address) || !empty($store_phone)): ?>
                <p style="margin:1px 0; font-size:9pt; line-height:1.1;">
                    <?php if (!empty($store_address)): ?>
                        <?php echo esc_html($store_address); ?><br>
                    <?php endif; ?>
                    <?php if (!empty($store_phone)): ?>
                        Telp: <?php echo esc_html($store_phone); ?>
                    <?php endif; ?>
                </p>
                <?php endif; ?>
            </div>

            <h3 style="font-size:12pt; margin:4px 0; text-align:center;">
                Struk #<?php echo $order->get_id(); ?>
            </h3>

            <div style="margin-bottom:5px; font-size:10pt;">
                <p style="margin:1px 0;"><strong>Pelanggan:</strong> <?php echo esc_html($customer_name); ?></p>
                <p style="margin:1px 0;"><strong>Tanggal:</strong> <?php echo wc_format_datetime($order->get_date_created()); ?></p>
            </div>
            
            <hr style="border:none; border-top:1px dashed #000; margin:3px 0;">
            
            <table style="width:100%; border-collapse:collapse; font-size:10pt;">
                <?php foreach ($order->get_items() as $item_id => $item): 
                    $product = $item->get_product();
                    $product_name = $product ? $product->get_name() : $item->get_name();
                ?>
                    <tr>
                        <td style="padding:2px 0; vertical-align:top; word-break:break-word;">
                            <?php echo esc_html($product_name); ?> × <?php echo $item->get_quantity(); ?>
                        </td>
                        <td style="padding:2px 0; text-align:right; white-space:nowrap;">
                            <?php echo wc_price($item->get_total()); ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
            
            <hr style="border:none; border-top:1px dashed #000; margin:3px 0;">
            
            <table style="width:100%; border-collapse:collapse; font-size:10pt; margin:3px 0;">
                <tr>
                    <td>Subtotal:</td>
                    <td style="text-align:right; white-space:nowrap;"><?php echo wc_price($order->get_subtotal()); ?></td>
                </tr>

                <?php foreach ($order->get_fees() as $fee): ?>
                <tr>
                    <td><?php echo esc_html($fee->get_name()); ?>:</td>
                    <td style="text-align:right; white-space:nowrap;"><?php echo wc_price($fee->get_total()); ?></td>
                </tr>
                <?php endforeach; ?>
                
                <tr style="font-weight:bold; border-top:1px dashed #000;">
                    <td style="padding-top:3px;">TOTAL:</td>
                    <td style="text-align:right; padding-top:3px; white-space:nowrap;">
                        <?php echo $order->get_formatted_order_total(); ?>
                    </td>
                </tr>
            </table>
            
            <?php if ($order->get_customer_note()): ?>
            <div style="margin-top:5px; font-size:9pt;">
                <p><strong>Catatan:</strong> <?php echo esc_html($order->get_customer_note()); ?></p>
            </div>
            <?php endif; ?>
            
            <p style="text-align:center; font-style:italic; margin-top:5px; font-size:9pt;">
                Terima kasih atas kunjungan Anda!
            </p>
        </div>
        <?php
        return ob_get_clean();
    }
}

// Initialize orders
add_action('plugins_loaded', array('Rifnex_POS_Orders', 'init'));