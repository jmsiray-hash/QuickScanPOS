@extends('layouts.app')

@section('title', 'Your Shopping Cart | QuickScanPos')

@section('content')
    <section class="shop-cart">
        <div id="customer-cart-content" class="customer-cart-content">
            <div class="page-actions">
                <div>
                    <p class="shop-eyebrow">QUICKSCANPOS · SCAN &amp; GO</p>
                    <h2>My cart</h2>
                    <p>Welcome, <strong>{{ $cart->customer_name }}</strong></p>
                </div>
                <span class="cart-token">{{ $cart->token }}</span>
            </div>

            <div id="shop-message" class="alert" role="status" hidden></div>
            @include('components.code-scanner')

            <div class="table-wrap">
                <table>
                    <thead><tr><th>Product / Code</th><th>Price</th><th>Quantity</th><th>Total</th><th></th></tr></thead>
                    <tbody id="shop-cart-items"></tbody>
                </table>
            </div>
            <div id="shop-summary" class="cart-summary"></div>
            <button id="finish-shopping" class="button" type="button" @disabled($cart->status !== 'shopping')>
                Finish &amp; Generate Cashier QR
            </button>
        </div>
        <dialog id="cashier-qr-dialog" class="cashier-qr-dialog" aria-labelledby="cashier-qr-title">
            <p class="shop-eyebrow">READY FOR CHECKOUT</p>
            <h2 id="cashier-qr-title">Show this QR to the cashier</h2>
            <p class="qr-modal-copy">Your cart is locked so the cashier checks out the same items and quantities.</p>
            <p class="qr-scan-hint">Keep the full white border visible while the cashier scans.</p>
            <div class="cashier-qr-stage">
                <div id="cashier-cart-qr" aria-label="Cashier checkout QR code"></div>
            </div>
            <p class="qr-cart-token">Cart <strong id="cashier-cart-token"></strong></p>
            <p id="cashier-qr-status" class="qr-modal-copy">Keep this screen open. It will update when the cashier scans your QR.</p>
        </dialog>
        <section id="processing-panel" class="processing-panel" hidden aria-live="polite">
            <span class="processing-spinner" aria-hidden="true"></span>
            <p class="shop-eyebrow">CASHIER CHECKOUT</p>
            <h2>Processing Transaction</h2>
            <p>The cashier has scanned your cart. Please wait while your order is completed.</p>
        </section>
        <section id="cancelled-panel" class="processing-panel" hidden aria-live="polite">
            <p class="shop-eyebrow">CART UNAVAILABLE</p>
            <h2>This checkout cart was cancelled</h2>
            <p>Please ask the cashier for help or start a new shopping cart.</p>
        </section>
        <section id="paid-panel" class="paid-panel" hidden aria-live="polite">
            <div class="checkout-success-mark" role="img" aria-label="Transaction complete">
                <svg viewBox="0 0 64 64" aria-hidden="true"><circle cx="32" cy="32" r="29"></circle><path d="m17 33 10 10 21-23"></path></svg>
            </div>
            <p class="shop-eyebrow">PAYMENT CONFIRMED</p>
            <h2>Transaction Complete</h2>
            <p class="paid-banner">Thank you for shopping with us.</p>
            <p id="receipt-printer-status" class="receipt-printer-status" hidden>Receipt printed at the cashier.</p>
            <section id="mobile-receipt" class="mobile-receipt" hidden></section>
            <div id="rating-form-wrap">
                <p><strong>Rate our service</strong></p>
                <div class="rating-stars" role="radiogroup" aria-label="Service rating">
                    @for ($i = 1; $i <= 5; $i++)
                        <label class="rating-star"><input type="radio" name="service_rating" value="{{ $i }}"> {{ $i }}★</label>
                    @endfor
                </div>
                <label for="service-feedback">Feedback (optional)</label>
                <textarea id="service-feedback" rows="3" maxlength="1000" placeholder="Tell us about your experience"></textarea>
                <button id="submit-rating" class="button" type="button">Submit Rating</button>
            </div>
            <p id="rating-thanks" hidden></p>
        </section>
    </section>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const initialCart = @json($cartData);
            const csrf = document.querySelector('meta[name="csrf-token"]').content;
            const scanUrl = @json(route('shop.cart.scan', $cart->token));
            const finalizeUrl = @json(route('shop.cart.finalize', $cart->token));
            const rateUrl = @json(route('shop.cart.rate', $cart->token));
            const statusUrl = @json(route('shop.cart.status', $cart->token));
            const itemUrl = @json(route('shop.cart.item.update', ['token' => $cart->token, 'item' => 'ITEM_ID']));
            const body = document.getElementById('shop-cart-items');
            const summary = document.getElementById('shop-summary');
            const message = document.getElementById('shop-message');
            const cartContent = document.getElementById('customer-cart-content');
            const finish = document.getElementById('finish-shopping');
            const qrDialog = document.getElementById('cashier-qr-dialog');
            const processingPanel = document.getElementById('processing-panel');
            const cancelledPanel = document.getElementById('cancelled-panel');
            const qrStatus = document.getElementById('cashier-qr-status');
            const paidPanel = document.getElementById('paid-panel');
            const receiptPrinterStatus = document.getElementById('receipt-printer-status');
            const ratingFormWrap = document.getElementById('rating-form-wrap');
            const ratingThanks = document.getElementById('rating-thanks');
            const mobileReceipt = document.getElementById('mobile-receipt');
            let cart = initialCart;
            let pollTimer = null;
            let statusRequestInProgress = false;
            let statusRefreshQueued = false;
            const refreshableStatuses = new Set(['shopping', 'ready_for_checkout', 'verified_ready']);
            const shouldRefreshCart = () => refreshableStatuses.has(cart.status)
                || (cart.status === 'paid' && !cart.receipt_printed_at);

            const escapeHtml = value => String(value).replace(/[&<>"']/g, char => ({
                '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
            })[char]);
            const money = value => '₱' + Number(value).toFixed(2);
            const showMessage = (text, isError = false) => {
                message.textContent = text;
                message.className = 'alert ' + (isError ? 'alert-errors' : 'alert-success');
                message.hidden = false;
            };
            const send = async (url, method, data = {}) => {
                const response = await fetch(url, {
                    method,
                    cache: method === 'GET' ? 'no-store' : 'default',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                    },
                    body: method === 'GET' ? undefined : JSON.stringify(data),
                });
                const result = await response.json().catch(() => ({}));
                if (!response.ok) {
                    const error = new Error(result.message || 'The request could not be completed.');
                    error.status = response.status;
                    throw error;
                }
                return result;
            };

            const pollDelay = () => window.Echo?.connector?.pusher?.connection?.state === 'connected' ? 15000 : 2000;
            const schedulePoll = (delay = pollDelay()) => {
                if (pollTimer) window.clearTimeout(pollTimer);
                pollTimer = null;
                if (document.visibilityState !== 'visible' || !shouldRefreshCart()) return;
                pollTimer = window.setTimeout(async () => {
                    pollTimer = null;
                    if (statusRequestInProgress) {
                        statusRefreshQueued = true;
                        return;
                    }

                    statusRequestInProgress = true;
                    let retryDelay = null;
                    try {
                        const result = await send(statusUrl, 'GET');
                        if (result.cart) {
                            cart = result.cart;
                            render();
                        }
                    } catch (error) {
                        if (error.status === 404 || error.status === 410) {
                            cart = { ...cart, status: 'expired', cashier_scanned_at: null, items: [], total_pieces: 0, grand_total: 0 };
                            render();
                            return;
                        }
                        console.error('Could not refresh Scan & Go cart status.', error);
                        retryDelay = 5000;
                    } finally {
                        statusRequestInProgress = false;
                        const nextDelay = statusRefreshQueued ? 0 : (retryDelay ?? pollDelay());
                        statusRefreshQueued = false;
                        schedulePoll(nextDelay);
                    }
                }, delay);
            };
            const refreshCartStatus = () => {
                if (statusRequestInProgress) {
                    statusRefreshQueued = true;
                    return;
                }
                schedulePoll(0);
            };
            document.addEventListener('visibilitychange', () => schedulePoll());
            window.Echo?.channel('cart.' + cart.token).listen('.pos.sync', refreshCartStatus);

            function renderRating() {
                const paid = cart.status === 'paid';
                if (!paid) return;
                renderReceipt(cart.receipt);
                if (cart.rated_at) {
                    ratingFormWrap.hidden = true;
                    ratingThanks.hidden = false;
                    ratingThanks.textContent = `Thank you! You rated our service ${cart.service_rating}/5.`;
                } else {
                    ratingFormWrap.hidden = false;
                    ratingThanks.hidden = true;
                }
            }

            function renderReceipt(receipt) {
                if (!receipt) return;
                mobileReceipt.hidden = false;
                const rows = receipt.items.map(item => `
                    <tr>
                        <td>${escapeHtml(item.name)}${item.is_promo ? ' <strong class="promo-tag">PROMO</strong>' : ''}</td>
                        <td>${item.quantity}</td>
                        <td>${money(item.unit_price)}</td>
                        <td>${money(item.line_total)}</td>
                    </tr>
                `).join('');
                mobileReceipt.innerHTML = `
                    <h4>${escapeHtml(receipt.store_name || 'QuickScanPos')}</h4>
                    <p>${escapeHtml(receipt.store_address || '')}</p>
                    <p><strong>PAID RECEIPT #${receipt.id}</strong><br>${escapeHtml(receipt.created_at)}</p>
                    <p>Customer: ${escapeHtml(receipt.customer_name || cart.customer_name || 'Walk-in customer')}</p>
                    <div class="table-wrap"><table><thead><tr><th>Item</th><th>Qty</th><th>Price</th><th>Total</th></tr></thead><tbody>${rows}</tbody></table></div>
                    <p>Subtotal: ${money(receipt.subtotal)}<br>Discount: ${money(receipt.discount)}<br>Tax: ${money(receipt.tax)}<br><strong>Paid total: ${money(receipt.total)}</strong><br>Payment: ${escapeHtml(String(receipt.payment_method || '').toUpperCase())}${receipt.payment_reference ? '<br>Reference: ' + escapeHtml(receipt.payment_reference) : ''}${receipt.cash_received === null ? '' : '<br>Cash received: ' + money(receipt.cash_received) + '<br>Change: ' + money(receipt.change_due)}</p>
                    <button class="button save-customer-receipt" type="button" id="download-customer-receipt">Save Receipt to This Device</button>`;
                document.getElementById('download-customer-receipt').addEventListener('click', () => downloadReceipt(receipt));
            }

            function downloadReceipt(receipt) {
                const rows = receipt.items.map(item => `
                    <tr>
                        <td><strong>${escapeHtml(item.name)}${item.is_promo ? ' · PROMO' : ''}</strong><small>${escapeHtml(item.barcode || item.code || '')}</small></td>
                        <td>${Number(item.quantity)}</td>
                        <td>${money(item.promo_price ?? item.unit_price)}</td>
                        <td>${money(item.line_total)}</td>
                    </tr>
                `).join('');
                const receiptHtml = `<!doctype html>
                    <html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
                    <title>Receipt #${Number(receipt.id)}</title><style>
                        *{box-sizing:border-box}body{color:#17212b;font:14px/1.5 Arial,Helvetica,sans-serif;margin:24px auto;max-width:680px;padding:0 18px}
                        header{border-bottom:2px solid #0f766e;margin-bottom:16px;padding-bottom:12px;text-align:center}
                        h1{color:#123d3a;font-size:23px;margin:0 0 4px}header p{color:#475569;margin:2px 0;white-space:pre-line}
                        .paid{color:#087d51;font-size:12px;font-weight:800;letter-spacing:.08em;margin:12px 0 0}
                        .details{display:grid;gap:8px 16px;grid-template-columns:repeat(2,minmax(0,1fr));margin:14px 0}
                        .details div{border-bottom:1px solid #e2e8f0;padding:5px 0}.details span{color:#64748b;display:block;font-size:10px;text-transform:uppercase}
                        .details strong{overflow-wrap:anywhere}
                        table{border-collapse:collapse;font-size:12px;width:100%}th,td{border-bottom:1px solid #dce5e3;padding:8px 6px;text-align:left;vertical-align:top}
                        th{background:#f0f7f6;color:#38545a;font-size:10px;text-transform:uppercase}
                        td:first-child small{color:#64748b;display:block;font-size:10px;margin-top:2px}
                        td:nth-child(n+2),th:nth-child(n+2){text-align:right}td:nth-child(n+2){font-variant-numeric:tabular-nums}
                        .totals{border-top:1px solid #cbd5e1;margin:14px 0 0 auto;max-width:320px;padding-top:8px}
                        .totals div{display:flex;justify-content:space-between;gap:16px;padding:3px 0}
                        .grand-total{border-top:2px solid #17212b;font-size:16px;font-weight:800;margin-top:5px;padding-top:8px!important}
                        .thanks{color:#64748b;margin:22px 0 0;text-align:center}
                        @page{margin:10mm}
                        @media print{body{margin:0 auto;max-width:none;padding:0}tr{break-inside:avoid}thead{display:table-header-group}}
                    </style></head><body>
                    <header><h1>${escapeHtml(receipt.store_name || 'QuickScanPos')}</h1><p>${escapeHtml(receipt.store_address || '')}</p>
                    <p class="paid">PAID RECEIPT #${Number(receipt.id)} · ${escapeHtml(receipt.created_at)}</p></header>
                    <section class="details">
                        <div><span>Customer</span><strong>${escapeHtml(receipt.customer_name || cart.customer_name || 'Walk-in customer')}</strong></div>
                        <div><span>Payment</span><strong>${escapeHtml(String(receipt.payment_method || '').toUpperCase())}</strong></div>
                        ${receipt.payment_reference ? `<div><span>Reference</span><strong>${escapeHtml(receipt.payment_reference)}</strong></div>` : ''}
                        ${receipt.cash_received === null ? '' : `<div><span>Cash received</span><strong>${money(receipt.cash_received)}</strong></div><div><span>Change</span><strong>${money(receipt.change_due)}</strong></div>`}
                    </section>
                    <table><thead><tr><th>Item</th><th>Qty</th><th>Price</th><th>Total</th></tr></thead><tbody>${rows}</tbody></table>
                    <section class="totals">
                        <div><span>Subtotal</span><strong>${money(receipt.subtotal)}</strong></div>
                        <div><span>Discount</span><strong>−${money(receipt.discount)}</strong></div>
                        <div><span>Tax</span><strong>${money(receipt.tax)}</strong></div>
                        <div class="grand-total"><span>Paid total</span><strong>${money(receipt.total)}</strong></div>
                    </section><p class="thanks">Thank you for shopping with us.</p></body></html>`;
                const url = URL.createObjectURL(new Blob([receiptHtml], { type: 'text/html;charset=utf-8' }));
                const link = document.createElement('a');
                link.href = url;
                link.download = `QuickScanPOS-Receipt-${Number(receipt.id)}.html`;
                document.body.append(link);
                link.click();
                link.remove();
                window.setTimeout(() => URL.revokeObjectURL(url), 1000);
            }

            function render() {
                const editable = cart.status === 'shopping';
                const paid = cart.status === 'paid';
                const cancelled = cart.status === 'expired';
                const processing = Boolean(cart.cashier_scanned_at) && !paid && cart.status !== 'expired';
                cartContent.hidden = processing || paid || cancelled;
                processingPanel.hidden = !processing;
                cancelledPanel.hidden = !cancelled;
                paidPanel.hidden = !paid;
                receiptPrinterStatus.hidden = !cart.receipt_printed_at;
                if (!receiptPrinterStatus.hidden) {
                    receiptPrinterStatus.textContent = 'Receipt sent to the cashier printer.';
                }
                if (processing || paid) {
                    if (qrDialog.open) qrDialog.close();
                }
                body.innerHTML = cart.items.length ? cart.items.map(item => `
                    <tr>
                        <td data-label="Product">
                            <div class="shop-cart-product">
                                ${item.image_url ? `<img class="shop-product-image" src="${escapeHtml(item.image_url)}" alt="${escapeHtml(item.name)}" onerror="this.onerror=null;this.outerHTML='<span class=\\'shop-product-image-placeholder\\'>No photo</span>';">` : '<span class="shop-product-image-placeholder">No photo</span>'}
                                <span>${escapeHtml(item.name)}<br><small>${escapeHtml(item.code)}</small><br><small class="shop-stock-left">${Number(item.remaining_stock)} left in stock</small></span>
                            </div>
                        </td>
                        <td data-label="Unit price">${item.is_promo ? `${money(item.promo_price)}<br><small>Was ${money(item.price)}</small>` : money(item.price)}${item.discount_amount > 0 ? `<br><small>Discount: ${money(item.discount_amount)}</small>` : ''}</td>
                        <td data-label="Quantity"><input class="shop-quantity" data-id="${item.id}" type="number" min="1" max="${item.stock_quantity}" value="${item.qty}" ${editable ? '' : 'disabled'} aria-label="Quantity for ${escapeHtml(item.name)}"></td>
                        <td data-label="Item total">${money(item.line_total)}</td>
                        <td data-label="Remove">${editable ? `<button class="button button-secondary shop-remove" data-id="${item.id}" type="button">Remove item</button>` : ''}</td>
                    </tr>
                `).join('') : '<tr><td colspan="5">Your cart is empty. Scan or enter a product code to begin.</td></tr>';

                summary.innerHTML = `<p><strong>Total Pieces:</strong> ${cart.total_pieces}</p><p><strong>Running Grand Total:</strong> ${money(cart.grand_total)}</p>`;

                document.querySelectorAll('.shop-quantity').forEach(input => {
                    input.addEventListener('change', () => updateItem(input.dataset.id, Number(input.value)));
                });
                document.querySelectorAll('.shop-remove').forEach(button => {
                    button.addEventListener('click', () => updateItem(button.dataset.id, 0));
                });

                finish.disabled = !editable || cart.items.length === 0;
                if (!processing && !paid && ['ready_for_checkout', 'verified_ready'].includes(cart.status)) {
                    showQr(cart.token);
                }
                renderRating();
                schedulePoll();
            }

            async function updateItem(id, qty) {
                try {
                    const result = await send(itemUrl.replace('ITEM_ID', id), 'PUT', { qty });
                    cart = result.cart;
                    render();
                } catch (error) {
                    showMessage(error.message, true);
                }
            }

            document.addEventListener('pos:code-scanned', async event => {
                if (cart.status !== 'shopping') return;
                try {
                    const result = await send(scanUrl, 'POST', { code: event.detail.code });
                    cart = result.cart;
                    render();
                    showMessage(result.message);
                } catch (error) {
                    showMessage(error.message, true);
                }
            });

            function showQr(token, cartUrl = cart.verification_url || cart.cart_url || token) {
                document.getElementById('cashier-cart-token').textContent = token;
                const qr = document.getElementById('cashier-cart-qr');
                if (!qr.childElementCount) {
                    if (window.QRCode) new QRCode(qr, { text: cartUrl, width: 260, height: 260 });
                    else qrStatus.textContent = 'QR library could not load. Give the cashier this cart code: ' + token;
                }
                if (!qrDialog.open) qrDialog.showModal();
            }

            finish.addEventListener('click', async () => {
                try {
                    const result = await send(finalizeUrl, 'POST');
                    cart = result.cart;
                    render();
                    showQr(result.qr_value, result.verification_url || result.qr_url);
                    showMessage(result.message);
                } catch (error) {
                    showMessage(error.message, true);
                }
            });

            document.getElementById('submit-rating').addEventListener('click', async () => {
                const selected = document.querySelector('input[name="service_rating"]:checked');
                if (!selected) {
                    showMessage('Please select a rating from 1 to 5 stars.', true);
                    return;
                }
                try {
                    const result = await send(rateUrl, 'POST', {
                        rating: Number(selected.value),
                        feedback: document.getElementById('service-feedback').value,
                    });
                    cart = result.cart;
                    render();
                    showMessage(result.message);
                } catch (error) {
                    showMessage(error.message, true);
                }
            });

            document.querySelector('.scanner-input')?.focus();
            qrDialog.addEventListener('cancel', event => event.preventDefault());
            render();
        });
    </script>
    <style>
        .shop-cart { margin:auto; max-width:860px; }
        .customer-cart-content { background:#fff; border:1px solid #dce8e5; border-radius:16px; box-shadow:0 12px 32px rgba(15,54,47,.07); padding:22px; }
        .shop-eyebrow { color:#0d8c78; font-size:.7rem; font-weight:800; letter-spacing:.12em; margin:0 0 5px; }
        .shop-cart .page-actions h2 { margin:0 0 4px; }
        .shop-cart-product { align-items:center; display:flex; gap:12px; min-width:190px; }
        .shop-stock-left { color:#0d7668; font-weight:700; }
        .shop-product-image,.shop-product-image-placeholder { background:#f1f5f9; border:1px solid #dbe5e3; border-radius:6px; flex:none; height:64px; object-fit:cover; width:64px; }
        .shop-product-image-placeholder { align-items:center; color:#64748b; display:flex; font-size:.65rem; justify-content:center; text-align:center; }
        .cart-token { color:#64748b; font-size:.85rem; overflow-wrap:anywhere; }
        .cart-summary { display:flex; flex-wrap:wrap; gap:28px; font-size:1.15rem; }
        .shop-quantity { width:84px; border:1px solid #94a3b8; border-radius:5px; font:inherit; padding:8px; }
        #code-scanner-focus { display:none !important; }
        .cashier-qr-dialog { background:#e9eeed; border:1px solid #c4cfcd; border-radius:24px; box-shadow:0 24px 70px rgba(7,25,33,.3); color:#17212b; max-width:430px; padding:26px; text-align:center; width:calc(100% - 32px); }
        .cashier-qr-dialog::backdrop { backdrop-filter:blur(7px); background:rgba(8,24,32,.82); }
        .cashier-qr-dialog h2 { font-size:1.55rem; margin:4px 0 8px; }
        .qr-modal-copy { color:#4c5c60; font-size:.9rem; margin:8px 0; }
        .qr-scan-hint { color:#34484b; font-size:.82rem; font-weight:700; margin:12px 0 0; }
        .cashier-qr-stage { background:#b9c4c2; border:1px solid #9daaa8; border-radius:20px; display:flex; justify-content:center; margin:12px auto; max-width:100%; padding:8px; width:max-content; }
        #cashier-cart-qr { align-items:center; background:#fff; border:1px solid #fff; border-radius:12px; display:flex; justify-content:center; max-width:100%; overflow:hidden; padding:24px; width:max-content; }
        #cashier-cart-qr img,#cashier-cart-qr canvas { background:#fff; display:block; height:auto; image-rendering:pixelated; max-width:100%; }
        .qr-cart-token { color:#435357; font-size:.78rem; overflow-wrap:anywhere; }
        .processing-panel,.paid-panel { background:#fff; border:1px solid #dce8e5; border-radius:20px; margin:auto; max-width:640px; padding:clamp(20px,5vw,36px); text-align:center; }
        .processing-panel h2,.paid-panel h2 { font-size:clamp(1.6rem,6vw,2.25rem); margin:4px 0 8px; }
        .processing-panel>p:last-child { color:#64748b; margin:0; }
        .processing-spinner { animation:shop-spin .9s linear infinite; border:4px solid #dce8e5; border-radius:50%; border-top-color:#0d9b80; display:block; height:52px; margin:0 auto 18px; width:52px; }
        .checkout-success-mark { animation:shop-check-pop .6s cubic-bezier(.2,1.8,.4,1) both; height:clamp(86px,22vw,126px); margin:0 auto 12px; width:clamp(86px,22vw,126px); }
        .checkout-success-mark svg { height:100%; overflow:visible; width:100%; }
        .checkout-success-mark circle { fill:#e8fff3; stroke:#18a765; stroke-width:4; }
        .checkout-success-mark path { fill:none; stroke:#129653; stroke-dasharray:48; stroke-dashoffset:48; stroke-linecap:round; stroke-linejoin:round; stroke-width:6; animation:shop-check-draw .55s .25s ease-out forwards; }
        .paid-banner { color:#45705c; margin:0 auto 14px; }
        .receipt-printer-status { background:#e8fff3; border-radius:9px; color:#116b42; font-size:.85rem; font-weight:700; margin:12px auto; padding:10px; }
        .mobile-receipt { background:#fff; border:1px solid #99f6e4; border-radius:8px; color:#17212b; font-family:Arial,Helvetica,sans-serif; margin:18px auto; max-width:620px; padding:16px; text-align:left; }
        .mobile-receipt h4,.mobile-receipt>p:first-of-type { margin:0; text-align:center; white-space:pre-line; }
        .mobile-receipt table { font-size:.82rem; min-width:0; width:100%; }
        .mobile-receipt th { background:#f0f7f6; color:#38545a; font-size:.7rem; }
        .mobile-receipt td,.mobile-receipt th { padding:7px 5px; }
        .save-customer-receipt { display:block; margin:16px auto 0; max-width:360px; width:100%; }
        .rating-stars { display:flex; flex-wrap:wrap; gap:10px; justify-content:center; margin:12px 0; }
        .rating-star { background:#f0fdfa; border:1px solid #99f6e4; border-radius:6px; cursor:pointer; padding:8px 12px; }
        .rating-star input { margin-right:4px; }
        #service-feedback { border:1px solid #94a3b8; border-radius:6px; font:inherit; margin:8px 0 12px; padding:10px; width:100%; }
        #rating-thanks { color:#0f766e; font-weight:700; }
        @keyframes shop-spin { to { transform:rotate(360deg); } }
        @keyframes shop-check-pop { from { opacity:0; transform:scale(.55); } to { opacity:1; transform:scale(1); } }
        @keyframes shop-check-draw { to { stroke-dashoffset:0; } }
        @media(max-width:640px) {
            main { padding:10px; }
            .shop-cart { max-width:480px; }
            .customer-cart-content { border-radius:14px; padding:12px; }
            .shop-cart .page-actions { align-items:flex-start; flex-direction:row; gap:8px; }
            .shop-cart .page-actions>div { min-width:0; }
            .shop-cart .page-actions h2 { font-size:1.25rem; }
            .shop-cart .page-actions p { font-size:.82rem; margin:3px 0; }
            .cart-token { font-size:.65rem; max-width:104px; text-align:right; }
            .shop-cart .code-scanner { gap:7px; margin:10px 0; }
            .shop-cart .scanner-controls { display:grid; gap:7px; grid-template-columns:minmax(0,1fr) auto; }
            .shop-cart .scanner-controls input { grid-column:1/-1; min-height:42px; min-width:0; padding:9px 10px; }
            .shop-cart .scanner-controls .scanner-add { min-height:42px; }
            .shop-cart .scanner-modes { display:grid; gap:7px; grid-template-columns:1fr 1fr; }
            .shop-cart .scanner-modes .button { font-size:.76rem; min-height:42px; padding:8px; }
            .shop-cart .scanner-message { font-size:.78rem; min-height:1.2em; }
            .shop-cart table { min-width:0; width:100%; }
            .shop-cart thead { display:none; }
            .shop-cart tbody tr { background:#fff; border:1px solid #e0e9e7; border-radius:10px; display:grid; gap:0 8px; grid-template-columns:repeat(2,minmax(0,1fr)); margin:8px 0; overflow:hidden; padding:6px; }
            .shop-cart tbody td { border:0; display:block; min-width:0; overflow-wrap:anywhere; padding:6px; text-align:left; }
            .shop-cart tbody td::before { color:#64748b; content:attr(data-label); display:block; font-size:.62rem; font-weight:700; margin-bottom:2px; text-transform:uppercase; }
            .shop-cart tbody td:first-child,.shop-cart tbody td:last-child { grid-column:1 / -1; }
            .shop-cart-product { gap:8px; min-width:0; }
            .shop-product-image,.shop-product-image-placeholder { height:46px; width:46px; }
            .shop-cart tbody td:last-child .button { width:100%; }
            .shop-quantity { max-width:100%; padding:6px; width:100%; }
            .cart-summary { background:#f0fdfa; border-radius:10px; display:grid; font-size:.9rem; gap:0 8px; grid-template-columns:1fr 1fr; margin:9px 0; padding:6px 10px; }
            .cart-summary p { margin:6px 0; }
            #finish-shopping { min-height:44px; width:100%; }
            .cashier-qr-dialog { border-radius:0; height:100dvh; max-height:100dvh; max-width:none; padding:22px 16px; width:100%; }
            .cashier-qr-dialog h2 { font-size:1.45rem; }
            .cashier-qr-stage { margin:12px auto; width:100%; }
            #cashier-cart-qr { padding:24px; width:auto; }
            .processing-panel,.paid-panel { border:0; border-radius:14px; box-shadow:none; padding:22px 14px; }
            .mobile-receipt { border-radius:12px; margin:14px 0; padding:12px; }
            .shop-cart .button { min-height:42px; }
        }
        @media(prefers-reduced-motion:reduce) {
            .processing-spinner,.checkout-success-mark,.checkout-success-mark path { animation:none; }
            .checkout-success-mark path { stroke-dashoffset:0; }
        }
        @media print {
            body,.mobile-receipt { color:#111827; font-family:Arial,Helvetica,sans-serif; }
            body { font-size:10pt; line-height:1.4; }
            .site-header,.site-sidebar,.site-shell>footer,.shop-cart> :not(#paid-panel),#rating-form-wrap,#download-customer-receipt { display:none !important; }
            .site-shell,.site-content { display:block; max-width:none; padding:0; }
            main { border:0; box-shadow:none; margin:0; padding:0; }
            .paid-panel,.mobile-receipt { border:0; box-shadow:none; margin:0; max-width:none; padding:0; }
            .checkout-success-mark { height:54px; width:54px; }
            .receipt-printer-status { background:transparent; color:#111827; padding:4px 0; }
            .mobile-receipt table { min-width:0; width:100%; }
            .mobile-receipt th,.mobile-receipt td { border-bottom:1px solid #d1d5db; }
            * { -webkit-print-color-adjust:exact; print-color-adjust:exact; }
        }
    </style>
@endsection
