/* ===============================
   Disable console output (production)
   =============================== */
if (typeof console !== 'undefined') {
  console.log = function () {};
  console.warn = function () {};
  console.error = function () {};
  console.info = function () {};
}



// ===== Utilities
const rupiah = (n = 0) => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(n);

// ===== State
const CART = new Map();
let discount = 0, fee = 0;

// Theme handling
document.addEventListener('DOMContentLoaded', function() {
    // Initialize theme from data attribute
    const posApp = document.querySelector('.pos-app');
    const currentTheme = posApp ? posApp.dataset.theme : 'coffee';
    
    // Store theme globally for potential future use
    window.posTheme = currentTheme;
    
    // Optional: Function to switch theme dynamically (for future use)
    window.switchPosTheme = function(newTheme) {
        if (posApp && ['coffee', 'light'].includes(newTheme)) {
            posApp.dataset.theme = newTheme;
            window.posTheme = newTheme;
            
            // Dispatch event for any theme-dependent components
            const event = new CustomEvent('posthemechanged', { 
                detail: { theme: newTheme }
            });
            document.dispatchEvent(event);
            
            return true;
        }
        return false;
    };
    
    console.log('POS Theme initialized:', currentTheme);
});

// ===== Elements
const el = (sel) => document.querySelector(sel);
const $$ = (sel) => document.querySelectorAll(sel);

const productGrid = el('#product-grid');
const paginationContainer = el('#product-pagination-container');
const cartItems = el('#cart-items');
const subtotalEl = el('#cart-subtotal');
const discountEl = el('#cart-discount');
const feeEl = el('#cart-fee');
const totalEl = el('#cart-total');
const checkoutBtn = el('#show-checkout-modal-btn');
const checkoutModal = el('#checkout-modal');
const successModal = el('#success-modal');
const toast = el('#pos-toast');

// ===== Product Management
let currentPage = 1;
let productsPerPage = window.innerWidth >= 768 ? 20 : 6;

function getPerPage() {
    return window.innerWidth >= 768 ? 20 : 6;
}

function handleResize() {
    const newPerPage = getPerPage();
    if (newPerPage !== productsPerPage) {
        productsPerPage = newPerPage;
        currentPage = 1;
        loadProducts(currentPage);
    }
}

// ===== Loading Spinner =====
function showLoading(id) {
    const overlay = document.getElementById(id);
    if (overlay) overlay.classList.add('show');
}
function hideLoading(id) {
    const overlay = document.getElementById(id);
    if (overlay) overlay.classList.remove('show');
}

// ===== Navigation between sections =====
function setupNavigation() {
    document.querySelectorAll('.sidebar-menu a').forEach(link => {
        link.addEventListener('click', function(e) {
            e.preventDefault();
            const target = this.getAttribute('data-target');

            sidebar.classList.remove('open');
            overlay.classList.remove('show');

            document.querySelectorAll('.sidebar-menu a').forEach(a => a.classList.remove('active'));
            this.classList.add('active');

            document.querySelectorAll('.kasir-section, .report-section, .kelola-produk-section')
                .forEach(section => section.classList.remove('active'));

            const targetSection = document.getElementById(target);
            if (targetSection) {
                targetSection.classList.add('active');

                if (target === 'laporan') {
                    initCharts();
                } else if (target === 'kelola-produk') {
                    initProductManagement();
                }
            }
        });
    });
}

setupNavigation();

// ===== Product Kategori
function loadCategories() {
    $.ajax({
        url: pos_ajax_object.ajax_url,
        type: 'POST',
        data: {
            action: 'get_products',
            nonce: pos_ajax_object.nonce,
            get_categories: true
        },
        success: function(response) {
            if (response.success) {
                const categories = response.data.categories;
                const $select = $('#product-category');
                
                $select.find('option:not(:first)').remove();
                
                categories.forEach(category => {
                    $select.append(`<option value="${category.slug}">${category.name}</option>`);
                });
            }
        },
        error: function(xhr, status, error) {
            console.error('Error loading categories:', error);
        }
    });
}

let currentSearch = '';
let currentCategory = '';

async function loadProducts(page = 1) {
    try {
        showLoading('kasir-loading');
        
        const params = new URLSearchParams({
            action: 'get_products',
            page: page,
            per_page: productsPerPage,
            nonce: pos_ajax_object.nonce,
            search: currentSearch,
            category: currentCategory
        });

        const response = await fetch(pos_ajax_object.ajax_url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: params
        });

        const data = await response.json();

        if (data.success) {
            renderProducts(data.data.products);
            renderPagination(data.data.total_pages, page);
        } else {
            productGrid.innerHTML = '<div class="error">Error loading products</div>';
        }
    } catch (error) {
        console.error('Error:', error);
        productGrid.innerHTML = '<div class="error">Connection error</div>';
    } finally {
        hideLoading('kasir-loading');
    }
}

function applyFilters() {
    currentPage = 1;
    loadProducts(currentPage);
}

el('#product-search').addEventListener('input', (e) => {
    currentSearch = e.target.value;
    applyFilters();
});

el('#product-category').addEventListener('change', (e) => {
    currentCategory = e.target.value;
    applyFilters();
});

const plusIcon = `
<svg class="pos-icon" viewBox="0 0 24 24" fill="none">
    <path
        d="M12 5V19M5 12H19"
        stroke="currentColor"
        stroke-width="2"
        stroke-linecap="round"
    />
</svg>
`;


function renderProducts(products) {
    productGrid.innerHTML = '';

    products.forEach(product => {
        const price = parseInt(product.price).toLocaleString('id-ID');
        const productCard = document.createElement('div');
        productCard.className = 'product-card';
        productCard.dataset.id = product.id;
        productCard.dataset.name = product.name;
        productCard.dataset.price = product.price;

        productCard.innerHTML = `
            <div class="product-thumb">
                <img src="${product.image}" alt="${product.name}" />
            </div>
            <div class="product-info">
                <div class="product-title">${product.name}</div>
                <div class="product-meta">
                    ${product.stock_status} · 
                    <span class="product-price">Rp ${price}</span>
                </div>
            </div>
            <button class="btn-add" aria-label="Tambah">
        ${plusIcon}
            </button>
        `;

        productGrid.appendChild(productCard);
    });
}

function renderPagination(totalPages, currentPageNum) {
  paginationContainer.innerHTML = '';

  if (totalPages <= 1) return;

  // wrapper pagination (WAJIB buat CSS)
  const paginationWrapper = document.createElement('div');
  paginationWrapper.className = 'pagination';

  for (let i = 1; i <= totalPages; i++) {
    const pageBtn = document.createElement('button');
    pageBtn.textContent = i;
    pageBtn.classList.add('pagination-btn');
    pageBtn.dataset.page = i;

    if (i === currentPageNum) {
      pageBtn.classList.add('active');
      pageBtn.setAttribute('aria-current', 'true');
    }

    pageBtn.addEventListener('click', () => {
      if (i === currentPage) return;

      currentPage = i;
      loadProducts(currentPage);

      window.scrollTo({
        top: productGrid.offsetTop,
        behavior: 'smooth'
      });
    });

    paginationWrapper.appendChild(pageBtn);
  }

  paginationContainer.appendChild(paginationWrapper);
}


productGrid.addEventListener('click', (e) => {
    const btn = e.target.closest('.btn-add');
    if (!btn) return;
    const card = btn.closest('.product-card');
    const id = card.dataset.id;
    const name = card.dataset.name;
    const price = Number(card.dataset.price);
    const item = CART.get(id) || { id, name, price, qty: 0 };
    item.qty += 1; 
    CART.set(id, item);
    renderCart();
    showToast(pos_ajax_object.i18n.added_to_cart + ': ' + name);

    document.dispatchEvent(new CustomEvent('pos:add-to-cart', { detail: { id, name, price, qty: item.qty } }));
});

const sidebar = el('#sidebar');
const overlay = el('#sidebar-overlay');
const hamburger = el('#hamburger');

function openSidebar() {
    sidebar.classList.add('open');
    overlay.classList.add('show');
}

function closeSidebar() {
    sidebar.classList.remove('open');
    overlay.classList.remove('show');
}

hamburger.addEventListener('click', openSidebar);
overlay.addEventListener('click', closeSidebar);
sidebar.addEventListener('click', (e) => {
    e.stopPropagation();
});

const POS_ICONS = {

    close: `
    <svg class="pos-icon" viewBox="0 0 24 24" fill="none">
        <path
            d="M18 6L6 18M6 6L18 18"
            stroke="currentColor"
            stroke-width="2"
            stroke-linecap="round"
        />
    </svg>
    `

};

const cartIcon = `
<svg class="pos-icon" viewBox="0 0 24 24" fill="none">
    <path
        d="M6 6H22L20 14H8L6 6Z"
        stroke="currentColor"
        stroke-width="2"
        stroke-linejoin="round"
    />
    <path
        d="M6 6L5 3H2"
        stroke="currentColor"
        stroke-width="2"
        stroke-linecap="round"
    />
    <circle
        cx="9"
        cy="19"
        r="1.5"
        fill="currentColor"
    />
    <circle
        cx="18"
        cy="19"
        r="1.5"
        fill="currentColor"
    />
</svg>
`;

function renderCart() {
    cartItems.innerHTML = '';
    if (CART.size === 0) {
        cartItems.innerHTML = `<div class="cart-empty-msg">
                ${cartIcon}
                ${pos_ajax_object.i18n.empty_cart}
            </div>`;
        checkoutBtn.disabled = true;
    } else {
        CART.forEach(item => {
            const row = document.createElement('div');
            row.className = 'cart-row';
            row.innerHTML = `
                <div class="cart-title">${item.name}</div>
                <div class="qty-control">
                    <button data-act="dec">-</button>
                    <span>${item.qty}</span>
                    <button data-act="inc">+</button>
                </div>
                <div class="cart-line-total">${rupiah(item.qty * item.price)}</div>
                <button class="cart-remove" title="Hapus">
            ${POS_ICONS.close}
            </button>
            `;
            row.querySelector('[data-act="inc"]').addEventListener('click', () => { 
                item.qty++; 
                CART.set(item.id, item); 
                renderCart(); 
            });
            row.querySelector('[data-act="dec"]').addEventListener('click', () => { 
                item.qty = Math.max(1, item.qty - 1); 
                CART.set(item.id, item); 
                renderCart(); 
            });
            row.querySelector('.cart-remove').addEventListener('click', () => { 
                CART.delete(item.id); 
                renderCart(); 
            });
            cartItems.appendChild(row);
        });
        checkoutBtn.disabled = false;
    }
    updateTotals();
}

function updateTotals() {
    const subtotal = Array.from(CART.values()).reduce((s, i) => s + i.price * i.qty, 0);
    subtotalEl.textContent = rupiah(subtotal);
    discountEl.textContent = '- ' + rupiah(discount || 0);
    feeEl.textContent = '+ ' + rupiah(fee || 0);
    const total = Math.max(0, subtotal - (discount || 0) + (fee || 0));
    totalEl.textContent = rupiah(total);
    return total;
}

function openModal(m) { 
    m.classList.add('show'); 
}
function closeModal(m) { 
    m.classList.remove('show'); 
}

$$('.modal-close-btn').forEach(btn => btn.addEventListener('click', (e) => {
    const target = e.currentTarget.getAttribute('data-close');
    if (target) { 
        closeModal(el(target)); 
    }
}));

el('#payment-method-selector').addEventListener('change', (e) => {
    const val = e.target.value;
    el('#cash-payment-fields').style.display = (val === 'cod') ? 'grid' : 'none';
});

el('#discount-input').addEventListener('input', (e) => { 
    discount = Number(e.target.value || 0); 
    updateTotals(); 
    refreshCheckoutPreview(); 
});
el('#fee-input').addEventListener('input', (e) => { 
    fee = Number(e.target.value || 0); 
    updateTotals(); 
    refreshCheckoutPreview(); 
});

el('#amount-tendered').addEventListener('input', () => {
    const total = updateTotals();
    const paid = Number(el('#amount-tendered').value || 0);
    const change = Math.max(0, paid - total);
    el('#change-due').textContent = rupiah(change);
});

checkoutBtn.addEventListener('click', () => {
    const total = updateTotals();
    el('#final-total').textContent = rupiah(total);
    el('#current-date').textContent = new Date().toLocaleString('id-ID');
    refreshCheckoutPreview();
    openModal(checkoutModal);
});

function refreshCheckoutPreview() {
    const tbody = el('#cart-preview-body');
    tbody.innerHTML = '';
    CART.forEach(item => {
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td style="padding:8px; border-bottom:1px solid var(--line)">${item.name}</td>
            <td style="text-align:center; border-bottom:1px solid var(--line)">${item.qty}</td>
            <td style="text-align:right; border-bottom:1px solid var(--line)">${rupiah(item.price)}</td>
            <td style="text-align:right; border-bottom:1px solid var(--line)">${rupiah(item.qty * item.price)}</td>
        `;
        tbody.appendChild(tr);
    });
    
    const subtotal = Array.from(CART.values()).reduce((s, i) => s + i.price * i.qty, 0);
    const total = Math.max(0, subtotal - (discount || 0) + (fee || 0));
    const tr1 = document.createElement('tr');
    tr1.innerHTML = `<td colspan="3" style="padding:8px; text-align:right">Subtotal</td><td style="text-align:right; padding:8px">${rupiah(subtotal)}</td>`;
    const tr2 = document.createElement('tr');
    tr2.innerHTML = `<td colspan="3" style="padding:8px; text-align:right">Diskon</td><td style="text-align:right; padding:8px">- ${rupiah(discount || 0)}</td>`;
    const tr3 = document.createElement('tr');
    tr3.innerHTML = `<td colspan="3" style="padding:8px; text-align:right">Biaya</td><td style="text-align:right; padding:8px">+ ${rupiah(fee || 0)}</td>`;
    const tr4 = document.createElement('tr');
    tr4.innerHTML = `<td colspan="3" style="padding:8px; text-align:right; font-weight:700">Total</td><td style="text-align:right; padding:8px; font-weight:700">${rupiah(total)}</td>`;
    tbody.append(tr1, tr2, tr3, tr4);
}

const checkoutOverlayEl = el('#checkout-overlay-loading');
const showCheckoutOverlay = () => checkoutOverlayEl && checkoutOverlayEl.classList.add('show');
const hideCheckoutOverlay = () => checkoutOverlayEl && checkoutOverlayEl.classList.remove('show');

el('#process-checkout-btn').addEventListener('click', async function() {
    const method = el('#payment-method-selector').value;
    if (!method) { 
        showToast(pos_ajax_object.i18n.select_payment); 
        return; 
    }
    
    const customer = el('#customer-name').value || 'Guest';
    if (!customer.trim()) {
        showToast(pos_ajax_object.i18n.customer_required);
        return;
    }

    const btn = this;
    const originalText = btn.textContent;
    btn.disabled = true;
    btn.textContent = pos_ajax_object.i18n.processing;

    try {
        const items = Array.from(CART.values());
        const total = updateTotals();

        if (method === 'cod') {
            const paid = Number(el('#amount-tendered').value || 0);
            if (paid < total) { 
                showToast(pos_ajax_object.i18n.insufficient_payment); 
                return; 
            }
            
            showCheckoutOverlay();

            const formData = new URLSearchParams();
            formData.append('action', 'process_pos_order');
            formData.append('nonce', pos_ajax_object.nonce);
            formData.append('items', JSON.stringify(items.map(item => ({
                id: item.id,
                name: item.name,
                price: item.price,
                qty: item.qty
            }))));
            formData.append('discount', discount);
            formData.append('fee', fee);
            formData.append('customer_name', customer);
            
            const response = await fetch(pos_ajax_object.ajax_url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: formData
            });
            
            const data = await response.json();
            if (!data.success) {
                throw new Error(data.data?.message || 'Gagal memproses pembayaran cash');
            }
            
            el('#receipt-container').innerHTML = data.data.receipt_html;
            hideCheckoutOverlay();
            closeModal(checkoutModal);
            openModal(successModal);
            clearCart();

        } else if (method === 'midtrans') {
            showCheckoutOverlay();
            
            if (!window.snap) {
                await loadMidtransScript();
            }
            
            const formData = new URLSearchParams();
            formData.append('action', 'create_midtrans_pos');
            formData.append('nonce', pos_ajax_object.nonce);
            formData.append('items', JSON.stringify(items.map(item => ({
                id: item.id,
                name: item.name,
                price: item.price,
                qty: item.qty
            }))));
            formData.append('discount', discount);
            formData.append('fee', fee);
            formData.append('customer_name', customer);
            
            const response = await fetch(pos_ajax_object.ajax_url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: formData
            });
            
            const data = await response.json();
            if (!data.success) {
                const errorMsg = data.data?.error_message || 
                               data.data?.message || 
                               'Gagal membuat transaksi Midtrans';
                throw new Error(errorMsg);
            }
            
            const { order_id, snap_token } = data.data;
            window.currentMidtransOrder = { order_id };
            
            hideCheckoutOverlay();

            window.snap.pay(snap_token, {
                onSuccess: async function(result) {
                    try {
                        showCheckoutOverlay();
                        window.currentMidtransOrder.transaction_id = result.transaction_id;

                        await finalizeMidtransOrder(order_id, result.transaction_id);

                        hideCheckoutOverlay();
                        closeModal(checkoutModal);
                        openModal(successModal);
                        clearCart();
                    } catch (err) {
                        hideCheckoutOverlay();
                        showToast('Error saat finalisasi: ' + err.message);
                    }
                },
                onPending: function(result) {
                    showToast('Pembayaran tertunda: ' + result.status_message);
                },
                onError: function(result) {
                    showToast('Pembayaran gagal: ' + result.status_message);
                },
                onClose: function() {
                    showToast('Pembayaran dibatalkan');
                }
            });
        }
    } catch (error) {
        console.error('Payment error:', error);
        showToast('Error: ' + error.message);
    } finally {
        btn.disabled = false;
        btn.textContent = originalText;
        hideCheckoutOverlay();
    }
});

async function finalizeMidtransOrder(orderId, transactionId = '') {
    try {
        showToast('Memverifikasi pembayaran...');
        
        const formData = new URLSearchParams();
        formData.append('action', 'finalize_midtrans_pos');
        formData.append('nonce', pos_ajax_object.nonce);
        formData.append('order_id', orderId);
        formData.append('transaction_id', transactionId);
        
        const response = await fetch(pos_ajax_object.ajax_url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: formData
        });
        
        const data = await response.json();
        
        if (!data.success) {
            const errorMsg = data.data?.message || 'Verifikasi pembayaran gagal';
            throw new Error(errorMsg);
        }
        
        el('#receipt-container').innerHTML = data.data.receipt_html;
        closeModal(checkoutModal);
        openModal(successModal);
        clearCart();
        
    } catch (error) {
        console.error('Finalize error:', error);
        showToast('Silahkan Konfirmasi Pembayaran');
        
       const fallbackHtml = `
    <div class="payment-fallback">
        <p style="margin-bottom:10px; font-weight:600; font-size:18px;">
            Pembayaran Berhasil!
        </p>

        <p style="margin-bottom:20px; color:#666; line-height:1.6;">
            Jika struk belum muncul otomatis,<br>
            klik tombol di bawah untuk melanjutkan.
        </p>

        <button 
            onclick="confirmManualPayment(${orderId}, '${transactionId}')"
            style="
                all: unset;
                display:inline-block;
                background-color:#4CAF50;
                color:white;
                padding:12px 24px;
                font-size:16px;
                border-radius:6px;
                cursor:pointer;
                font-weight:600;
            "
        >
            Tampilkan Struk
        </button>
    </div>
`;
        el('#receipt-container').innerHTML = fallbackHtml;
        closeModal(checkoutModal);
        openModal(successModal);
    }
}

window.confirmManualPayment = async function(orderId, transactionId) {
    showToast('Mengonfirmasi pembayaran...');
    try {
        const response = await fetch(pos_ajax_object.ajax_url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({
                action: 'confirm_midtrans_payment',
                nonce: pos_ajax_object.nonce,
                order_id: orderId,
                transaction_id: transactionId
            })
        });
        
        const data = await response.json();
        
        if (data.success) {
            el('#receipt-container').innerHTML = data.data.receipt_html;
            showToast('Pembayaran berhasil dikonfirmasi!');
            clearCart();
        } else {
            showToast('Konfirmasi gagal: ' + (data.data?.message || 'Silakan coba lagi'));
        }
    } catch (error) {
        showToast('Error: ' + error.message);
    }
};

function loadMidtransScript() {
    return new Promise((resolve, reject) => {
        if (window.snap) {
            resolve();
            return;
        }
        
        const script = document.createElement('script');
        const baseUrl = pos_ajax_object.is_production ? 
            'https://app.midtrans.com/snap/snap.js' : 
            'https://app.sandbox.midtrans.com/snap/snap.js';
        
        script.src = baseUrl;
        script.setAttribute('data-client-key', pos_ajax_object.client_key);
        script.onload = () => {
            if (window.snap) resolve();
            else reject(new Error('Midtrans script failed to load'));
        };
        script.onerror = () => reject(new Error('Failed to load Midtrans script'));
        
        document.head.appendChild(script);
    });
}
								
window.checkPaymentStatus = async function(orderId) {
    showToast('Memeriksa status pembayaran...');
    try {
        const formData = new URLSearchParams();
        formData.append('action', 'finalize_midtrans_pos');
        formData.append('nonce', pos_ajax_object.nonce);
        formData.append('order_id', orderId);
        formData.append('force', '1');
        
        const response = await fetch(pos_ajax_object.ajax_url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: formData
        });
        
        const data = await response.json();
        
        if (data.success) {
            el('#receipt-container').innerHTML = data.data.receipt_html;
            showToast('Pembayaran berhasil diverifikasi!');
        } else {
            showToast('Verifikasi masih gagal: ' + (data.data?.message || 'Silakan hubungi admin'));
        }
    } catch (error) {
        showToast('Error: ' + error.message);
    }
};
	
function setupPrintButton() {
    const printBtn = document.getElementById('print-receipt-btn');
    if (!printBtn) return;

    const clone = printBtn.cloneNode(true);
    printBtn.parentNode.replaceChild(clone, printBtn);
    clone.addEventListener('click', function() {
        const receiptContent = document.getElementById('receipt-container')?.innerHTML || '';
        const printWindow = window.open('', '_blank', 'width=400,height=600');

        printWindow.document.write(`
<!DOCTYPE html>
<html>
<head>
    <title>Cetak Struk</title>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Courier New', Courier, monospace; font-size: 12px; line-height: 1.3; color: #000; background: #fff; padding: 0; }
        .receipt { width: 100%; max-width: 58mm; margin: 0 auto; word-wrap: break-word; }
        .text-center { text-align: center; }
        .logo { max-width: 50px; margin: 0 auto 5px; display: block; }
        h3 { font-size: 13px; font-weight: bold; margin: 5px 0; text-align: center; }
        hr { border: none; border-top: 1px dashed #000; margin: 5px 0; }
        table { width: 100%; border-collapse: collapse; margin: 5px 0; font-size: 11px; }
        td { padding: 3px 0; vertical-align: top; }
        .item-name { width: 70%; }
        .item-price { width: 30%; text-align: right; }
        .thank-you { text-align: center; font-style: italic; margin-top: 8px; font-size: 10px; }
        .print-actions { margin-top: 15px; text-align: center; }
        .print-btn, .close-btn { padding: 6px 12px; border: none; border-radius: 3px; cursor: pointer; font-size: 11px; margin: 3px; font-family: 'Courier New', Courier, monospace; }
        .print-btn { background: #4CAF50; color: white; }
        .close-btn { background: #f44336; color: white; }
        @page { size: 58mm auto; margin: 0; }
        @media print { .print-actions { display: none; } body { margin: 0; padding: 0; } }
    </style>
</head>
<body>
    <div class="receipt">
        ${receiptContent}
    </div>
    <div class="print-actions no-print">
        <button class="print-btn" onclick="window.print()">Cetak</button>
        <button class="close-btn" onclick="window.close()">Tutup</button>
    </div>
</body>
</html>
        `);
        printWindow.document.close();
    });
}

document.addEventListener('DOMContentLoaded', () => {
    setupPrintButton();
    
    const successModal = document.getElementById('success-modal');
    if (successModal) {
        successModal.addEventListener('DOMNodeInserted', setupPrintButton);
    }
});

document.querySelectorAll('.modal-close-btn').forEach(btn => {
    btn.addEventListener('click', () => {
        const target = btn.getAttribute('data-close');
        if (target) {
            document.querySelector(target).classList.remove('show');
        }
    });
});

function clearCart() {
    CART.clear();
    discount = 0;
    fee = 0;
    renderCart();
    el('#customer-name').value = '';
    el('#discount-input').value = 0;
    el('#fee-input').value = 0;
    el('#amount-tendered').value = 0;
    el('#change-due').textContent = rupiah(0);
}
							
let toastTimer;
function showToast(text) {
    toast.textContent = text; 
    toast.classList.add('show');
    clearTimeout(toastTimer); 
    toastTimer = setTimeout(() => toast.classList.remove('show'), 1600);
}

let salesChart = null;
let paymentChart = null;

function initCharts() {
    const ctx = document.getElementById('daily-sales-chart').getContext('2d');
    const paymentCtx = document.getElementById('payment-method-chart').getContext('2d');
    
    if (salesChart) salesChart.destroy();
    if (paymentChart) paymentChart.destroy();
    
    salesChart = new Chart(ctx, {
        type: 'line',
        data: {
            labels: [],
            datasets: [{
                label: 'Penjualan Harian',
                data: [],
                backgroundColor: 'rgba(107, 76, 59, 0.2)',
                borderColor: 'rgba(107, 76, 59, 1)',
                borderWidth: 2,
                tension: 0.3,
                fill: true
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: (value) => 'Rp' + value.toLocaleString('id-ID')
                    }
                }
            }
        }
    });
    
    paymentChart = new Chart(paymentCtx, {
        type: 'doughnut',
        data: {
            labels: ['Cash', 'Midtrans'],
            datasets: [{
                data: [0, 0],
                backgroundColor: ['#6b4c3b', '#c49a6c'],
                borderWidth: 0
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { position: 'bottom' }
            }
        }
    });
}

async function loadSalesReport() {
    const startDate = document.getElementById('start-date').value;
    const endDate = document.getElementById('end-date').value;
    
    try {
        const response = await fetch(pos_ajax_object.ajax_url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({
                action: 'get_sales_report',
                nonce: pos_ajax_object.nonce,
                start_date: startDate,
                end_date: endDate
            })
        });
        
        const data = await response.json();
        
        if (data.success) {
            renderSalesReport(data.data);
        } else {
            showToast('Gagal memuat laporan');
        }
    } catch (error) {
        console.error('Laporan error:', error);
        showToast('Error: ' + error.message);
    }
}

function renderSalesReport(report) {
    const totalSales = report.sales_data.reduce((sum, sale) => sum + parseFloat(sale.total), 0);
    const totalOrders = report.sales_data.length;
    const avgOrder = totalOrders > 0 ? totalSales / totalOrders : 0;
    
    document.getElementById('total-sales').textContent = 'Rp ' + totalSales.toLocaleString('id-ID');
    document.getElementById('total-orders').textContent = totalOrders;
    document.getElementById('avg-order').textContent = 'Rp ' + avgOrder.toLocaleString('id-ID');
    
    salesChart.data.labels = report.dates;
    salesChart.data.datasets[0].data = report.daily_sales;
    salesChart.update();
    
    const cashTotal = report.payment_methods_report.cash.total;
    const midtransTotal = report.payment_methods_report.midtrans.total;
    
    paymentChart.data.datasets[0].data = [cashTotal, midtransTotal];
    paymentChart.update();
    
    const productsTable = document.getElementById('products-table-body');
    productsTable.innerHTML = '';
    
    Object.values(report.products_report).forEach(product => {
        const tr = document.createElement('tr');
        
        tr.innerHTML = `
            <td>${product.name}</td>
            <td>${product.qty}</td>
            <td>Rp ${parseFloat(product.total).toLocaleString('id-ID')}</td>
        `;
        
        productsTable.appendChild(tr);
    });
}

function exportCSV() {
    const startDate = document.getElementById('start-date').value;
    const endDate = document.getElementById('end-date').value;
    
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = pos_ajax_object.ajax_url;
    
    const params = {
        action: 'export_sales_csv',
        nonce: pos_ajax_object.nonce,
        start_date: startDate,
        end_date: endDate
    };
    
    for (const key in params) {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = key;
        input.value = params[key];
        form.appendChild(input);
    }
    
    document.body.appendChild(form);
    form.submit();
    document.body.removeChild(form);
}

function exportPDF() {
    const { jsPDF } = window.jspdf;
    const doc = new jsPDF('p', 'mm', 'a4');
    
    const margin = 15;
    let y = margin;
    
    const titleStyle = { fontSize: 18, fontStyle: 'bold', textColor: [107, 76, 59] };
    const headerStyle = { fontSize: 14, fontStyle: 'bold', textColor: [107, 76, 59] };
    const normalStyle = { fontSize: 12 };
    const smallStyle = { fontSize: 10 };
    
    const startDate = document.getElementById('start-date').value;
    const endDate = document.getElementById('end-date').value;
    const title = `LAPORAN PENJUALAN`;
    
    doc.setFontSize(titleStyle.fontSize);
    doc.setTextColor(...titleStyle.textColor);
    doc.setFont(undefined, titleStyle.fontStyle);
    doc.text(title, 105, y, null, null, 'center');
    y += 10;
    
    doc.setFontSize(normalStyle.fontSize);
    doc.setTextColor(0, 0, 0);
    doc.setFont(undefined, 'normal');
    doc.text(`Periode: ${startDate} s/d ${endDate}`, 105, y, null, null, 'center');
    y += 6;
    
    doc.setFontSize(smallStyle.fontSize);
    doc.text(`Dicetak pada: ${new Date().toLocaleString('id-ID')}`, 105, y, null, null, 'center');
    y += 15;
    
    const totalOrders = document.getElementById('total-orders').textContent;
    const totalSales = document.getElementById('total-sales').textContent;
    const avgOrder = document.getElementById('avg-order').textContent;
    
    doc.setFontSize(headerStyle.fontSize);
    doc.setTextColor(...headerStyle.textColor);
    doc.text("RINGKASAN PENJUALAN", margin, y);
    y += 8;
    
    doc.setFontSize(normalStyle.fontSize);
    doc.setTextColor(0, 0, 0);
    
    const summaryData = [
        ["Total Transaksi", totalOrders],
        ["Total Penjualan", totalSales],
        ["Rata-rata per Transaksi", avgOrder]
    ];
    
    summaryData.forEach(row => {
        doc.text(`${row[0]}:`, margin, y);
        doc.text(row[1], 180, y, null, null, 'right');
        y += 8;
    });
    
    y += 10;
    
    doc.setFontSize(headerStyle.fontSize);
    doc.setTextColor(...headerStyle.textColor);
    doc.text("GRAFIK PENJUALAN", margin, y);
    y += 8;
    
    const chartWidth = 80;
    const chartHeight = 60;
    
    const dailyCanvas = document.getElementById('daily-sales-chart');
    const dailyImg = dailyCanvas.toDataURL('image/jpeg', 0.8);
    doc.addImage(dailyImg, 'JPEG', margin, y, chartWidth, chartHeight);
    
    const paymentCanvas = document.getElementById('payment-method-chart');
    const paymentImg = paymentCanvas.toDataURL('image/jpeg', 0.8);
    doc.addImage(paymentImg, 'JPEG', 110, y, chartWidth, chartHeight);
    
    y += chartHeight + 15;
    
    doc.setFontSize(headerStyle.fontSize);
    doc.setTextColor(...headerStyle.textColor);
    doc.text("PRODUK TERLARIS", margin, y);
    y += 8;
    
    const products = [];
    document.querySelectorAll('#products-table-body tr').forEach(row => {
        const cols = [];
        row.querySelectorAll('td').forEach(cell => {
            cols.push(cell.textContent);
        });
        products.push(cols);
    });
    
    const headers = ["Produk", "Jumlah", "Total Penjualan"];
    
    doc.autoTable({
        startY: y,
        head: [headers],
        body: products,
        theme: 'grid',
        headStyles: { 
            fillColor: [107, 76, 59],
            textColor: [255, 255, 255],
            fontStyle: 'bold'
        },
        styles: { 
            fontSize: normalStyle.fontSize,
            cellPadding: 3
        },
        margin: { left: margin }
    });
    
    const pageCount = doc.internal.getNumberOfPages();
    for (let i = 1; i <= pageCount; i++) {
        doc.setPage(i);
        doc.setFontSize(smallStyle.fontSize);
        doc.setTextColor(100, 100, 100);
        doc.text(
            `Halaman ${i} dari ${pageCount}`,
            105,
            287,
            null,
            null,
            'center'
        );
    }
    
    doc.save(`laporan-penjualan-${startDate}-${endDate}.pdf`);
}

document.addEventListener('DOMContentLoaded', () => {
    initCharts();
    loadSalesReport();
    
    document.getElementById('apply-filter-btn').addEventListener('click', loadSalesReport);
    document.getElementById('export-csv-btn').addEventListener('click', exportCSV);
    document.getElementById('export-pdf-btn').addEventListener('click', exportPDF);
    
    document.getElementById('start-date').addEventListener('change', function() {
        if (this.value) loadSalesReport();
    });
    
    document.getElementById('end-date').addEventListener('change', function() {
        if (this.value) loadSalesReport();
    });
});

const mobileTabs = el('#mobile-tabs');
const mq = window.matchMedia('(max-width: 768px)');
const handleMobile = () => {
    if (mq.matches) {
        mobileTabs.hidden = false;
        el('.pos-left').style.display = '';
        el('.pos-right').style.display = '';
    } else {
        mobileTabs.hidden = true;
        el('.pos-left').style.display = '';
        el('.pos-right').style.display = '';
    }
};
mq.addEventListener('change', handleMobile); 
handleMobile();

el('#product-search').addEventListener('input', (e) => {
    document.dispatchEvent(new CustomEvent('pos:search', { detail: { q: e.target.value } }));
});
el('#product-category').addEventListener('change', (e) => {
    document.dispatchEvent(new CustomEvent('pos:filter-category', { detail: { category: e.target.value } }));
});

document.getElementById('product-search')?.addEventListener('input', () => {
    currentPage = 1;
    loadProducts(currentPage);
});

document.getElementById('product-category')?.addEventListener('change', () => {
    currentPage = 1;
    loadProducts(currentPage);
});

document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') { 
        [checkoutModal, successModal, sidebar].forEach(m => m && m.classList.remove('show', 'open')); 
        overlay.classList.remove('show'); 
    }
});

let currentEditProduct = null;

async function loadProductCategories() {
    try {
        const response = await fetch(pos_ajax_object.ajax_url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({
                action: 'get_product_categories',
                nonce: pos_ajax_object.nonce
            })
        });
        const data = await response.json();
        if (data.success) {
            const categorySelect = document.getElementById('product-category-form');
            const mgmtCategorySelect = document.getElementById('product-management-category');
            categorySelect.innerHTML = '<option value="">Pilih Kategori</option>';
            mgmtCategorySelect.innerHTML = '<option value="">Semua Kategori</option>';
            data.data.forEach(category => {
                const option = document.createElement('option');
                option.value = category.id;
                option.textContent = category.name;
                categorySelect.appendChild(option.cloneNode(true));
                mgmtCategorySelect.appendChild(option);
            });
        }
    } catch (error) { console.error('Error loading categories:', error); }
}

async function loadProductsForManagement(page = 1) {
    const search = document.getElementById('product-management-search').value;
    const category = document.getElementById('product-management-category').value;
    try {
        showLoading('kelola-loading');
        const params = new URLSearchParams({
            action: 'get_products',
            nonce: pos_ajax_object.nonce,
            page: page,
            per_page: 20,
            search: search,
            category: category,
            for_management: true
        });
        const response = await fetch(pos_ajax_object.ajax_url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: params
        });
        const data = await response.json();
        if (data.success) {
            renderProductsForManagement(data.data.products);
        }
    } catch (error) { 
        console.error('Error loading products:', error); 
    } finally {
        hideLoading('kelola-loading');
    }
}

const editIcon = `
<svg class="pos-icon" viewBox="0 0 24 24" fill="none">
    <path
        d="M12 20H21"
        stroke="currentColor"
        stroke-width="2"
        stroke-linecap="round"
    />
    <path
        d="M16.5 3.5a2.1 2.1 0 013 3L7 19l-4 1 1-4 12.5-12.5z"
        stroke="currentColor"
        stroke-width="2"
        stroke-linecap="round"
        stroke-linejoin="round"
    />
</svg>
`;

const trashIcon = `
<svg class="pos-icon" viewBox="0 0 24 24" fill="none">
    <path
        d="M3 6H21"
        stroke="currentColor"
        stroke-width="2"
        stroke-linecap="round"
    />
    <path
        d="M8 6V4h8v2"
        stroke="currentColor"
        stroke-width="2"
        stroke-linecap="round"
    />
    <path
        d="M19 6l-1 14H6L5 6"
        stroke="currentColor"
        stroke-width="2"
        stroke-linejoin="round"
    />
</svg>
`;

function renderProductsForManagement(products) {
    const grid = document.getElementById('product-management-grid');
    grid.innerHTML = '';
    products.forEach(product => {
        const card = document.createElement('div');
        card.className = 'product-card';
        card.dataset.id = product.id;
        card.innerHTML = `
            <div class="product-thumb"><img src="${product.image}" alt="${product.name}" /></div>
            <div class="product-info">
                <div class="product-title">${product.name}</div>
                <div class="product-meta">Rp ${parseInt(product.price).toLocaleString('id-ID')} · ${product.stock_status}</div>
            </div>
            <div class="product-actions">
                <button class="btn-edit" title="Edit Produk">
            ${editIcon}
        </button>
                 <button class="btn-delete" title="Hapus Produk">
            ${trashIcon}
        </button>
            </div>
        `;
        card.querySelector('.btn-edit').addEventListener('click', () => { editProduct(product); });
        card.querySelector('.btn-delete').addEventListener('click', () => { deleteProduct(product.id, card); });
        grid.appendChild(card);
    });
}

async function deleteProduct(productId, cardElement) {
    if (!confirm('Apakah Anda yakin ingin menghapus produk ini?')) {
        return;
    }

    const overlay = document.createElement('div');
    overlay.className = 'loading-overlay show';
    overlay.innerHTML = `<div class="spinner"></div>`;
    cardElement.style.position = "relative";
    cardElement.appendChild(overlay);

    try {
        const response = await fetch(pos_ajax_object.ajax_url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({
                action: 'delete_product',
                nonce: pos_ajax_object.nonce,
                product_id: productId
            })
        });

        const data = await response.json();

        if (data.success) {
            showToast('Produk berhasil dihapus');
            cardElement.remove();
        } else {
            throw new Error(data.data?.message || 'Gagal menghapus produk');
        }
    } catch (error) {
        showToast('Error: ' + error.message);
    } finally {
        if (cardElement.contains(overlay)) {
            overlay.remove();
        }
    }
}

function editProduct(product) {
    currentEditProduct = product;
    document.getElementById('form-title').textContent = 'Edit Produk';
    document.getElementById('product-id').value = product.id;
    document.getElementById('product-name').value = product.name;
    document.getElementById('product-description').value = product.description || '';
    document.getElementById('product-price').value = product.price;
    document.getElementById('product-stock').value = product.stock_quantity;
    document.getElementById('product-category-form').value = product.category_id || '';
    const preview = document.getElementById('image-preview');
    preview.innerHTML = product.image ? `<img src="${product.image}" alt="Preview" style="max-width:100px; margin-top:10px;">` : '';
    document.querySelector('.product-form-container').scrollIntoView();
}

function resetProductForm() {
    document.getElementById('product-form').reset();
    document.getElementById('product-id').value = '0';
    document.getElementById('image-preview').innerHTML = '';
    document.getElementById('form-title').textContent = 'Tambah Produk Baru';
    currentEditProduct = null;
}

function showFormLoading() {
  const loadingEl = document.getElementById('product-form-loading');
  loadingEl.classList.add('show');
}
function hideFormLoading() {
  const loadingEl = document.getElementById('product-form-loading');
  loadingEl.classList.remove('show');
}

const productForm = document.getElementById('product-form');
if (productForm) {
    productForm.addEventListener('submit', async function(e) {
        e.preventDefault();
        const submitBtn = document.getElementById('submit-product');
        const originalText = submitBtn.textContent;

        showFormLoading();
        submitBtn.disabled = true;
        submitBtn.textContent = 'Menyimpan...';

        const formData = new FormData();
        formData.append('action', 'add_or_update_product');
        formData.append('nonce', pos_ajax_object.nonce);
        formData.append('product_id', document.getElementById('product-id').value);
        formData.append('name', document.getElementById('product-name').value);
        formData.append('description', document.getElementById('product-description').value);
        formData.append('price', document.getElementById('product-price').value);
        formData.append('stock', document.getElementById('product-stock').value);
        formData.append('category', document.getElementById('product-category-form').value);
        const imageInput = document.getElementById('product-image');
        if (imageInput.files[0]) { formData.append('image', imageInput.files[0]); }

        try {
            const response = await fetch(pos_ajax_object.ajax_url, { method: 'POST', body: formData });
            const data = await response.json();
            if (data.success) {
                showToast(data.data.message);
                resetProductForm();
                loadProductsForManagement();

                const target = document.getElementById('product-management-grid'); 
                if (target) {
                    target.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            } else {
                throw new Error(data.data?.message || 'Gagal menyimpan produk');
            }
        } catch (error) { 
            showToast('Error: ' + error.message); 
        } finally {
            hideFormLoading();
            submitBtn.disabled = false;
            submitBtn.textContent = originalText;
        }
    });
}

document.getElementById('product-image')?.addEventListener('change', function(e) {
    const file = e.target.files[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = function(event) {
        const preview = document.getElementById('image-preview');
        preview.innerHTML = `<img src="${event.target.result}" alt="Preview" style="max-width:100px; margin-top:10px;">`;
    };
    reader.readAsDataURL(file);
});

function initProductManagement() {
    loadProductCategories();
    loadProductsForManagement();
    document.getElementById('product-management-search').addEventListener('input', () => loadProductsForManagement());
    document.getElementById('product-management-category').addEventListener('change', () => loadProductsForManagement());
}

document.addEventListener('DOMContentLoaded', () => {
    productsPerPage = getPerPage();
    loadProducts(currentPage);
    loadCategories();
    renderCart();
    window.addEventListener('resize', handleResize);
    handleResize();

    initCharts();
    loadSalesReport();

    if (document.getElementById('kelola-produk')) {
        initProductManagement();
    }

    const profilePic = document.getElementById('profile-pic');
    const dropdown = document.getElementById('profile-dropdown');

    if (profilePic && dropdown) {
        profilePic.addEventListener('click', (e) => {
            e.stopPropagation();
            dropdown.style.display = dropdown.style.display === 'block' ? 'none' : 'block';
        });

        document.addEventListener('click', () => {
            dropdown.style.display = 'none';
        });
    }
});