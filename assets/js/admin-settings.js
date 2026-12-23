jQuery(document).ready(function ($) {

    let mediaUploader;

    /* =========================================
     * MEDIA UPLOADER – LOGO STRUK
     * ========================================= */
    $('#rifnex-pos-upload-logo').on('click', function (e) {
        e.preventDefault();

        if (mediaUploader) {
            mediaUploader.open();
            return;
        }

        mediaUploader = wp.media({
            title: 'Pilih Logo Struk',
            button: { text: 'Gunakan Logo' },
            multiple: false
        });

        mediaUploader.on('select', function () {
            const attachment = mediaUploader.state()
                .get('selection')
                .first()
                .toJSON();

            $('#rifnex_pos_store_logo').val(attachment.url);

            // Preview logo kecil di form
            $('#rifnex-pos-logo-preview').html(`
                <img src="${attachment.url}" 
                     style="max-height:60px;border:1px solid #ddd;padding:6px;background:#fff;">
            `);

            updateReceiptPreview({ storeLogo: attachment.url });
        });

        mediaUploader.open();
    });

    /* =========================================
     * GENERATE RECEIPT PREVIEW
     * ========================================= */
    function updateReceiptPreview(data = {}) {

        const storeName =
            data.storeName ??
            $('input[name="rifnex_pos_store_name"]').val() ??
            pos_admin_settings.store_name ??
            pos_admin_settings.site_name;

        const storeAddress =
            data.storeAddress ??
            $('textarea[name="rifnex_pos_store_address"]').val() ??
            '';

        const storePhone =
            data.storePhone ??
            $('input[name="rifnex_pos_store_phone"]').val() ??
            '';

        const storeLogo =
            data.storeLogo ??
            $('#rifnex_pos_store_logo').val() ??
            '';

        let html = `
        <div class="receipt-preview" style="
            width:58mm;
            background:#fff;
            border-radius:6px;
            padding:14px;
            border:1px solid #ddd;
            font-family:'Courier New', monospace;
            font-size:10pt;
            line-height:1.2;
            margin:0 auto;
        ">
            <!-- HEADER -->
            <div class="receipt-header" style="text-align:center; margin-bottom:6px;">
        `;

        /* LOGO – PALING ATAS */
        if (storeLogo) {
            html += `
                <div style="margin-bottom:4px;">
                    <img src="${storeLogo}"
                         style="max-width:36px;height:auto;display:block;margin:0 auto;">
                </div>
            `;
        }

        /* NAMA TOKO */
        html += `
            <div style="font-weight:bold;font-size:11pt;">
                ${storeName}
            </div>
        `;

        /* ALAMAT + TELP */
        if (storeAddress || storePhone) {
            html += `
                <div style="font-size:9pt;line-height:1.2;margin-top:2px;">
            `;
            if (storeAddress) html += `${storeAddress}<br>`;
            if (storePhone) html += `Telp: ${storePhone}`;
            html += `</div>`;
        }

        html += `
            </div><!-- END HEADER -->

            <hr style="border:none;border-top:1px dashed #000;margin:6px 0;">

            <h3 style="font-size:12pt;text-align:center;margin:6px 0;">
                Struk #12345
            </h3>

            <div style="margin-bottom:6px;">
                <p style="margin:1px 0;"><strong>Pelanggan:</strong> John Doe</p>
                <p style="margin:1px 0;"><strong>Tanggal:</strong> 01 Jan 2024 14:30</p>
            </div>

            <hr style="border:none;border-top:1px dashed #000;margin:6px 0;">

            <table style="width:100%;border-collapse:collapse;">
                <tr>
                    <td>Americano × 2</td>
                    <td style="text-align:right;">Rp 40.000</td>
                </tr>
                <tr>
                    <td>Croissant × 1</td>
                    <td style="text-align:right;">Rp 25.000</td>
                </tr>
            </table>

            <hr style="border:none;border-top:1px dashed #000;margin:6px 0;">

            <table style="width:100%;">
                <tr>
                    <td>Subtotal</td>
                    <td style="text-align:right;">Rp 65.000</td>
                </tr>
                <tr style="font-weight:bold;">
                    <td>TOTAL</td>
                    <td style="text-align:right;">Rp 65.000</td>
                </tr>
            </table>

            <p style="text-align:center;font-style:italic;margin-top:8px;font-size:9pt;">
                Terima kasih atas kunjungan Anda!
            </p>

            <p style="text-align:center;font-size:8pt;color:#666;margin-top:6px;">
                Preview struk (bukan data transaksi asli)
            </p>
        </div>
        `;

        $('#rifnex-pos-receipt-preview').html(html);
    }

    /* =========================================
     * LIVE PREVIEW – INPUT CHANGE
     * ========================================= */
    $('.rifnex-pos-preview-trigger').on('input', function () {
        const target = $(this).data('target');
        const value = $(this).val();

        let payload = {};
        if (target === 'store-name') payload.storeName = value;
        if (target === 'store-address') payload.storeAddress = value;
        if (target === 'store-phone') payload.storePhone = value;
        if (target === 'store-logo') payload.storeLogo = value;

        updateReceiptPreview(payload);
    });

    /* =========================================
     * INIT PREVIEW ON LOAD
     * ========================================= */
    setTimeout(updateReceiptPreview, 200);

});


/* =========================================
 * PASSWORD VISIBILITY TOGGLE
 * ========================================= */

document.addEventListener('DOMContentLoaded', function() {
    const toggleButtons = document.querySelectorAll('.rifnex-password-toggle-btn');
    
    toggleButtons.forEach(function(button) {
        button.addEventListener('click', function(e) {
            e.preventDefault();
            
            const input = this.parentElement.querySelector('input');
            const icon = this.querySelector('.rifnex-password-toggle-icon');
            
            if (input.type === 'password') {
                input.type = 'text';
                icon.textContent = '🙈'; // Hide icon
                this.setAttribute('aria-label', 'Hide password');
            } else {
                input.type = 'password';
                icon.textContent = '👁'; // Show icon
                this.setAttribute('aria-label', 'Show password');
            }
        });
    });
    
    // Also handle focus state for better UX
    const passwordInputs = document.querySelectorAll('.rifnex-password-toggle input[type="password"], .rifnex-password-toggle input[type="text"]');
    
    passwordInputs.forEach(function(input) {
        input.addEventListener('focus', function() {
            this.parentElement.querySelector('.rifnex-password-toggle-btn').style.color = 'var(--primary)';
        });
        
        input.addEventListener('blur', function() {
            this.parentElement.querySelector('.rifnex-password-toggle-btn').style.color = 'var(--muted)';
        });
    });
});
