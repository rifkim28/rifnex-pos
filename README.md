# POS System by Rifnex (RIFNEX POS)

Standalone Point of Sale (POS) WordPress plugin integrated with WooCommerce for retail and cafe operations.

## Key Features
- **WooCommerce Integration:** Real-time product catalog, stock validation, and order syncing.
- **Standalone POS Interface (`/pos`):** Clean, mobile-responsive cashier UI with Coffee & Light themes and hidden WP admin bar.
- **Payments:** Cash (with automatic change calculation) and Midtrans Snap/QRIS with SHA-512 webhook verification.
- **Thermal Receipt Printing:** Customizable 58mm receipt layout with store info and logo preview.
- **Sales Reporting:** Date-range filters, Chart.js analytics, and CSV/PDF export.
- **Role-Based Access:** Dedicated `kasir` role locked to `/pos`, plus `shop_manager` access to POS settings.

## Tech Stack
- PHP 7.4+ / WordPress 6.0+ / WooCommerce
- MySQL (custom `wp_custom_orders` reporting table)
- JavaScript (jQuery, AJAX, Chart.js, jsPDF)
- Midtrans Snap & Core API

## Installation
1. Upload the `rifnex-pos` folder to `/wp-content/plugins/`.
2. Activate the plugin through the **Plugins** menu in WordPress (requires WooCommerce).
3. Configure store info, Midtrans keys, and theme under **POS System → Settings**.
4. Open `/pos` to launch the cashier interface.

## Live Demo
- Portfolio: https://rifki.rifnex.com

## Screenshots

### Antarmuka Kasir (`/pos`)
![Antarmuka Kasir](screenshots/kasir-pos.png)

### Antarmuka Midtrans (`/pos`)
![Antarmuka Midtrans](screenshots/midtrans-pos.png)

### Laporan Penjualan
![Laporan Penjualan](screenshots/laporan-pos.png)

### Dashboard Plugin 
![Laporan Penjualan](screenshots/wp-plugin=setting1.png)

### Dashboard Plugin Setting
![Laporan Penjualan](screenshots/wp-plugin=setting2.png)

