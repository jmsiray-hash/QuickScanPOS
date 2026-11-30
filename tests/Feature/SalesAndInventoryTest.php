<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\CashierShift;
use App\Models\CustomerCart;
use App\Models\CustomerCartItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SalesAndInventoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
    }

    public function test_sales_report_filters_transactions_and_sums_sold_items(): void
    {
        $todaySale = $this->sale('12.50', now());
        $yesterdaySale = $this->sale('8.00', now()->subDay());
        $this->saleItem($todaySale, 'Apples', 'APPLE-1', 2, '6.00');
        $this->saleItem($yesterdaySale, 'Bread', 'BREAD-1', 1, '8.00');

        $this->get(route('sales.index', ['from' => today()->toDateString(), 'to' => today()->toDateString()]))
            ->assertOk()
            ->assertSee('₱12.50')
            ->assertSee('Apples')
            ->assertSee('2')
            ->assertDontSee('Bread')
            ->assertSee(route('sales.show', $todaySale), false);
    }

    public function test_sale_receipt_displays_sold_product_snapshot(): void
    {
        $sale = $this->sale('15.00', now());
        $this->saleItem($sale, 'Discontinued Cereal', 'CEREAL-7', 3, '15.00');

        $this->get(route('sales.show', $sale))
            ->assertOk()
            ->assertSee('Sale Receipt #'.$sale->id)
            ->assertSee('Discontinued Cereal')
            ->assertSee('CEREAL-7')
            ->assertSee('Print Receipt')
            ->assertSee('Connect Bluetooth Printer')
            ->assertSee('Print to Bluetooth')
            ->assertSee('52 mm')
            ->assertSee('80 mm')
            ->assertSee('₱15.00');
        $this->get(route('sales.show', $sale).'?print=1')
            ->assertOk()
            ->assertSee("get('print') === '1'", false);
    }

    public function test_cashier_can_view_only_their_own_receipt_from_the_register(): void
    {
        $admin = auth()->user();
        $cashier = User::factory()->create(['role' => 'cashier']);

        $this->actingAs($cashier);
        $cashierSale = $this->sale('5.00', now());

        $this->get(route('sales.show', $cashierSale))
            ->assertOk()
            ->assertSee('Sale Receipt #'.$cashierSale->id);

        $this->actingAs($admin);
        $adminSale = $this->sale('7.00', now());

        $this->actingAs($cashier)
            ->get(route('sales.show', $adminSale))
            ->assertForbidden();
    }

    public function test_inventory_can_be_searched_and_filtered_by_stock_level(): void
    {
        $this->product('LOW-1', 'Low stock cereal', 3);
        $this->product('OUT-1', 'Out of stock milk', 0);
        $this->product('ENOUGH-1', 'Enough rice', 20);

        $this->get(route('products.index', ['stock' => 'low']))
            ->assertOk()
            ->assertSee('Low stock cereal')
            ->assertDontSee('Out of stock milk')
            ->assertDontSee('Enough rice');

        $this->get(route('products.index', ['search' => 'milk', 'stock' => 'out']))
            ->assertOk()
            ->assertSee('Out of stock milk')
            ->assertDontSee('Low stock cereal')
            ->assertSee('On hand');
    }

    public function test_admin_inventory_page_can_receive_stock_and_records_a_receipt(): void
    {
        $product = $this->product('INVENTORY-RECEIVE-1', 'Restock Coffee', 4);

        $this->get(route('inventory.index'))
            ->assertOk()
            ->assertSee('Stock overview')
            ->assertSee('Recent stock receipts')
            ->assertSee('Receive stock')
            ->assertSee(route('inventory.receive-stock', $product), false);

        $this->post(route('inventory.receive-stock', $product), [
            'quantity_received' => 12,
            'reference' => 'INV-2026-104',
            'notes' => 'Delivery checked and shelved',
        ])
            ->assertRedirect(route('inventory.index'))
            ->assertSessionHas('status', 'Stock received and inventory updated.');

        $this->assertSame(16, $product->fresh()->stock_quantity);
        $this->assertDatabaseHas('inventory_receipts', [
            'product_id' => $product->id,
            'received_by' => auth()->id(),
            'product_name' => 'Restock Coffee',
            'barcode' => 'INVENTORY-RECEIVE-1',
            'quantity_received' => 12,
            'stock_before' => 4,
            'stock_after' => 16,
            'reference' => 'INV-2026-104',
            'notes' => 'Delivery checked and shelved',
        ]);
        $this->get(route('inventory.index'))
            ->assertOk()
            ->assertSee('INV-2026-104')
            ->assertSee('+12');
    }

    public function test_inventory_page_is_admin_only(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);

        $this->actingAs($cashier)
            ->get(route('inventory.index'))
            ->assertRedirect(route('cashier-dashboard'));
    }

    public function test_only_admins_can_receive_inventory_stock(): void
    {
        $product = $this->product('INVENTORY-ADMIN-ONLY', 'Restricted Restock', 7);
        $cashier = User::factory()->create(['role' => 'cashier']);

        $this->actingAs($cashier)
            ->post(route('inventory.receive-stock', $product), [
                'quantity_received' => 5,
            ])
            ->assertForbidden();

        $this->assertSame(7, $product->fresh()->stock_quantity);
        $this->assertDatabaseCount('inventory_receipts', 0);
    }

    public function test_primary_register_supports_manual_scan_customer_and_item_discount_controls(): void
    {
        $product = $this->product('MANUAL-POS-1', 'Manually Added Rice', 8);
        $this->product('MANUAL-POS-EMPTY', 'Out of stock rice', 0);

        $this->get(route('pos.index'))
            ->assertRedirect(route('cashier-dashboard'));
        $this->get(route('cashier-dashboard'))
            ->assertOk()
            ->assertSee('register-code')
            ->assertSee('cashier-brand-logo', false)
            ->assertSee('images/quickscanpos-logo.png', false)
            ->assertSee('aria-label="Scan barcode or QR"', false)
            ->assertSee(route('products.create'), false)
            ->assertSee('Add product')
            ->assertSee('product-stock-ready', false)
            ->assertSee('Connect cashier phone')
            ->assertSee('register-customer-search')
            ->assertSee('line-discount-type')
            ->assertSee('line-discount-mode')
            ->assertSee('line-discount-value')
            ->assertSee('register-discount-hint')
            ->assertSee('Apply a manual discount to any item')
            ->assertSee('Amount per unit')
            ->assertDontSee('Apply discount')
            ->assertDontSee('id="open-discount"', false);

        $this->getJson(route('products.search-for-pos', ['q' => 'Manual']))
            ->assertOk()
            ->assertJsonCount(1, 'products')
            ->assertJsonPath('products.0.id', $product->id)
            ->assertJsonPath('products.0.name', 'Manually Added Rice')
            ->assertJsonPath('products.0.price', 2)
            ->assertJsonPath('products.0.stock_quantity', 8);

        $this->postJson(route('pos.cart.update'), [
            'product_id' => $product->id,
            'quantity' => 3,
        ])->assertOk()
            ->assertJsonPath('cart.items.0.product_id', $product->id)
            ->assertJsonPath('cart.items.0.quantity', 3)
            ->assertJsonPath('cart.items.0.line_total', 6)
            ->assertJsonPath('cart.subtotal', 6)
            ->assertJsonPath('cart.tax', 0)
            ->assertJsonPath('cart.total', 6);

        $this->postJson(route('pos.cart.update'), [
            'product_id' => $product->id,
            'quantity' => 2,
        ])->assertOk()
            ->assertJsonPath('cart.items.0.quantity', 2)
            ->assertJsonPath('cart.items.0.line_total', 4)
            ->assertJsonPath('cart.total', 4);

        $this->postJson(route('pos.cart.update'), [
            'product_id' => $product->id,
            'quantity' => 9,
        ])->assertUnprocessable();
    }

    public function test_cashier_dashboard_browses_available_products_by_category_and_adds_to_checkout(): void
    {
        $fruit = Product::create([
        'barcode' => 'DASHBOARD-APPLE',
        'name' => 'Green Apple',
        'category' => 'Fruits',
        'cost_price' => 1,
        'selling_price' => 3.25,
        'stock_quantity' => 5,
        'is_active' => true,
        ]);
        Product::create([
        'barcode' => 'DASHBOARD-BREAD',
        'name' => 'Fresh Bread',
        'category' => 'Bakery',
        'cost_price' => 1,
        'selling_price' => 4,
        'stock_quantity' => 3,
        'is_active' => true,
        ]);
        Product::create([
        'barcode' => 'DASHBOARD-EMPTY',
        'name' => 'Out of Stock Fruit',
        'category' => 'Fruits',
        'cost_price' => 1,
        'selling_price' => 2,
        'stock_quantity' => 0,
        'is_active' => true,
        ]);

        $this->get(route('cashier-dashboard'))
        ->assertOk()
        ->assertSee('QuickScan POS Register')
        ->assertSee('.cashier-app-shell > .site-sidebar,.cashier-app-shell .site-content > footer { display:none; }', false)
        ->assertDontSee('Start order')
        ->assertSee("const money = value => '₱' + Number(value || 0).toFixed(2);", false)
        ->assertSee('function renderPaymentSummary(totals)', false)
        ->assertSee("setTextContent(document.getElementById('payment-button-total'), money(totals.total));", false)
        ->assertSee("setTextContent(document.getElementById('payment-dialog-total'), money(totals.total));", false)
        ->assertSee("setTextContent(document.getElementById('payment-dialog-subtotal'), money(totals.subtotal));", false)
        ->assertSee('id="sales-report-paper-width"', false)
        ->assertSee('id="print-sales-report"', false)
        ->assertSee('id="browser-print-sales-report"', false)
        ->assertSee("salesReportUrl + '?date=' + encodeURIComponent(date) + '&complete=1'", false)
        ->assertSee('function makeSalesReportBytes(report)', false)
        ->assertSee('All transactions (${report.transactions.length})', false)
        ->assertSee('@page{size:A4 landscape;margin:12mm}', false)
        ->assertSee('Array.isArray(cart?.items) ? cart.items : []', false)
        ->assertSee("button.textContent = 'Print receipt';", false)
        ->assertSee('await printReceiptToBluetooth(completedSale.receipt);', false)
        ->assertSee('id="receipt-preview-content" class="receipt-preview-content"', false)
        ->assertSee('function renderReceiptPreview(receipt)', false)
        ->assertSee('Thermal receipt preview', false)
        ->assertSee('id="receipt-preview-viewport"', false)
        ->assertSee('id="back-to-checkout" class="back-to-checkout-button"', false)
        ->assertSee("document.getElementById('connect-bluetooth-printer').addEventListener", false)
        ->assertSee("setTextContent(document.getElementById('payment-dialog-title'), 'Smart Preview');", false)
        ->assertSee('id="payment-confirmation-dialog" class="payment-confirmation-dialog"', false)
        ->assertSee('id="confirmation-change-amount"', false)
        ->assertSee('id="confirmation-payment-method"', false)
        ->assertSee('id="confirmation-reference"', false)
        ->assertSee('const changeCents = Math.round(Number(receipt.change_due || 0) * 100);', false)
        ->assertSee('changeRow.hidden = changeCents <= 0;', false)
        ->assertSee('showPaymentConfirmation(receipt);', false)
        ->assertSee('window.location.assign(', false)
        ->assertSee('<th>Description</th><th>Rate</th><th>Qty</th><th>Amount</th>', false)
        ->assertSee('.payment-dialog.is-receipt-preview[open] { box-sizing:border-box;', false)
        ->assertSee('max-width:760px;', false)
        ->assertSee('height:min(95vh,1000px); max-height:95vh;', false)
        ->assertSee('.payment-dialog.is-receipt-preview .payment-options { display:none; }', false)
        ->assertSee('.receipt-paper { background:#fff;', false)
        ->assertSee('max-width:520px; padding:26px 20px; width:100%;', false)
        ->assertSee('<col class="receipt-column-description"><col class="receipt-column-rate"><col class="receipt-column-quantity"><col class="receipt-column-amount">', false)
        ->assertSee('min-width:0; table-layout:fixed; width:100%;', false)
        ->assertSee('overflow-x:hidden; width:100%;', false)
        ->assertSee("if (item.barcode) lines.push(...wrapReceiptText('Barcode: ' + item.barcode, width));", false)
        ->assertSee('min-height:38px; padding:8px 14px; text-transform:uppercase;', false)
        ->assertSee('id="header-sales-sync-status"', false)
        ->assertSee('function refreshHeaderSalesTotal()', false)
        ->assertSee('function scheduleHeaderSalesRefresh()', false)
        ->assertSee('Today’s sales total synced from the sales report.', false)
        ->assertSee("request(salesReportUrl + '?date=' + encodeURIComponent(todaySalesDate))", false)
        ->assertSee("Today's sales total loaded.", false)
        ->assertSee('}, 15000);', false)
        ->assertSee("if (event.resource === 'sale') refreshHeaderSalesTotal();", false)
        ->assertSee("navigator.bluetooth.requestDevice({", false)
        ->assertSee("printerCharacteristic.writeValueWithoutResponse(chunk)", false)
        ->assertSee('id="open-full-receipt" class="receipt-browser-link"', false)
        ->assertDontSee('sale-complete-dialog', false)
        ->assertSee("cashReceivedInput?.addEventListener('input', handleCashReceivedChange);", false)
        ->assertSee("cashReceivedInput?.addEventListener('change', handleCashReceivedChange);", false)
        ->assertSee('function updateCashChange()', false)
        ->assertSee('if (!cashReceivedInput || !cashChange) return;', false)
        ->assertSee("'Change: ' + money((cashCents - dueCents) / 100)", false)
        ->assertSee('function showPaymentError(text)', false)
        ->assertDontSee('Cannot set properties of null', false)
        ->assertSee('paymentError.hidden = true;', false)
        ->assertSee('id="open-shift-from-payment"', false)
        ->assertSee('if (!hasOpenShift) {', false)
        ->assertSee("showPaymentError('Open your cashier shift before completing payment.');", false)
        ->assertSee('button.disabled = !cart?.items?.length || submitting;', false)
        ->assertDontSee('paymentRefreshInProgress', false)
        ->assertDontSee('await refreshCart();', false)
        ->assertSee("button.textContent = 'Adding…';", false)
        ->assertSee('if (row) row.setAttribute(\'aria-busy\', \'true\');', false)
        ->assertSee('const cartScrollTop = cartLines.scrollTop;', false)
        ->assertSee('cartLines.scrollTop = cartScrollTop;', false)
        ->assertSee('.cart-pane { height:440px; max-height:440px; min-height:440px; position:static; }', false)
        ->assertSee('.cashier-app.mobile-cart-focus .cart-pane { height:calc(100vh - 150px);', false)
        ->assertDontSee('id="complete-sale" class="complete-sale-button" type="button" disabled', false)
        ->assertSee("if (paymentMethod === 'cash' && (dueCents <= 0 || cashReceivedCents < dueCents))", false)
        ->assertSee('id="payment-dialog-title">Choose payment method', false)
        ->assertSee('id="complete-sale" class="complete-sale-button" type="button"', false)
        ->assertSee('fullReceiptLink.href = completedSale.receipt_url;', false)
        ->assertSee('if (completedSale) {', false)
        ->assertSee('.catalog-view-switch { display:none; }', false)
        ->assertSee("Today's sales", false)
        ->assertSee('Current sale')
        ->assertDontSee('Apply discount')
        ->assertDontSee('id="discount-panel"', false)
        ->assertSee("select.disabled = !item?.discount_type;", false)
        ->assertSee("amountOption.disabled = item?.discount_type === 'store';", false)
        ->assertSee('Apply a manual discount to any item')
        ->assertSee('payment-dialog', false)
        ->assertSee('id="open-payment-dialog" class="open-payment-button" type="button"', false)
        ->assertSee('paymentDialog.showModal()', false)
        ->assertSee('payment-empty-message', false)
        ->assertSee('Complete payment')
        ->assertSee('GCash')
        ->assertSee('Maya')
        ->assertSee('id="cashier-logout-trigger" class="cashier-back-button" type="button"', false)
        ->assertSee('id="cashier-logout-dialog"', false)
        ->assertSee('Are you sure you want to log out of the cashier account?')
        ->assertSee('class="cashier-logout-form" method="POST" action="'.route('logout').'"', false)
        ->assertSee("document.getElementById('cashier-logout-trigger').addEventListener('click'", false)
        ->assertSee('cashierLogoutDialog.showModal());', false)
        ->assertSee('.cashier-app-shell > .site-sidebar,.cashier-app-shell .site-content > footer { display:none; }', false)
        ->assertDontSee('Checkout</a>', false)
        ->assertSee('QuickScan POS Register')
        ->assertSee('Fruits')
        ->assertSee('Bakery')
        ->assertSee('Green Apple')
        ->assertSee('Fresh Bread')
        ->assertDontSee('Out of Stock Fruit')
        ->assertSee(route('pos.store-qr'), false);

        $this->get(route('cashier-dashboard', ['category' => 'Fruits']))
        ->assertOk()
        ->assertSee('Green Apple')
        ->assertDontSee('Fresh Bread');

        $this->withSession(['pos_cart' => [
        (string) $fruit->id => [
            'product_id' => $fruit->id,
            'quantity' => 1,
            'unit_price' => 3.25,
        ],
        ]])->get(route('cashier-dashboard'))
        ->assertOk()
        ->assertSee('complete-sale-button');

        $this->getJson(route('pos.cart.contents'))
        ->assertOk()
        ->assertJsonPath('cart.items.0.product_id', $fruit->id)
        ->assertJsonPath('cart.items.0.quantity', 1);
    }

    public function test_cashier_dashboard_opens_shift_without_leaving_standalone_pos_screen(): void
    {
        $this->get(route('cashier-dashboard'))
        ->assertOk()
        ->assertSee('Open your cashier shift')
        ->assertSee('Opening fund (₱)');

        $this->post(route('pos.shift.open'), [
        'cashier_dashboard' => 1,
        'opening_cash' => 250,
        ])->assertRedirect(route('cashier-dashboard'));

        $this->assertDatabaseHas('cashier_shifts', [
        'user_id' => auth()->id(),
        'opening_cash' => 250,
        'status' => 'open',
        ]);
        $this->get(route('cashier-dashboard'))
        ->assertOk()
        ->assertSee('SHIFT OPEN')
        ->assertSee('Shift started');
    }

    public function test_cashier_customer_qr_scans_are_recorded_and_reported_on_the_cashier_dashboard(): void
    {
        $product = $this->product('QR-REPORT-1', 'Report Item', 5);
        $cart = CustomerCart::create([
            'token' => 'CART-REPORT-0001',
            'verification_code' => 'VERIFY-REPORT-0001',
            'customer_name' => 'Dashboard Shopper',
            'status' => 'ready_for_checkout',
            'expires_at' => now()->addHour(),
        ]);
        CustomerCartItem::create([
            'customer_cart_id' => $cart->id,
            'product_id' => $product->id,
            'qty' => 2,
            'price' => 2,
        ]);

        $this->postJson(route('pos.scan'), [
            'code' => route('pos.verify', $cart->verification_code),
        ])
            ->assertOk()
            ->assertJsonPath('customer_name', 'Dashboard Shopper');

        $this->assertDatabaseHas('cashier_customer_scans', [
            'cashier_id' => auth()->id(),
            'customer_cart_id' => $cart->id,
            'cart_token' => $cart->token,
            'customer_name' => 'Dashboard Shopper',
            'item_count' => 2,
        ]);

        $this->get(route('cashier-dashboard'))
            ->assertOk()
            ->assertSee('QuickScan POS Register')
            ->assertSee('Customer QR report')
            ->assertSee('Scan Customer QR')
            ->assertSee('customer-qr-dialog', false)
            ->assertSee('customerQrDialog.showModal()')
            ->assertSee('customer-qr-reader', false)
            ->assertSee('formatsToSupport: formats')
            ->assertSee('Dashboard Shopper')
            ->assertSee('CART-REPORT-0001')
            ->assertSee('scan-report-customer-action', false)
            ->assertSee('scan-cart-actions-dialog', false)
            ->assertSee('Display current cart');

        $this->getJson(route('cashier-dashboard.scan-report'))
            ->assertOk()
            ->assertJsonPath('today_count', 1)
            ->assertJsonPath('scans.0.customer', 'Dashboard Shopper')
            ->assertJsonPath('scans.0.item_count', 2)
            ->assertJsonPath('scans.0.activity_url', route('customer-activity.show', $cart))
            ->assertJsonPath('scans.0.delete_url', route('cashier-dashboard.customer-cart.delete', $cart));
    }

    public function test_cashier_can_delete_only_an_eligible_customer_cart_they_scanned(): void
    {
        $product = $this->product('QR-DELETE-1', 'Delete Item', 5);
        $cart = CustomerCart::create([
            'token' => 'CART-DELETE-0001',
            'customer_name' => 'Delete Shopper',
            'status' => 'ready_for_checkout',
            'expires_at' => now()->addHour(),
        ]);
        CustomerCartItem::create([
            'customer_cart_id' => $cart->id,
            'product_id' => $product->id,
            'qty' => 2,
            'price' => 2,
        ]);
        $this->postJson(route('pos.scan'), ['code' => $cart->token])->assertOk();

        $this->deleteJson(route('cashier-dashboard.customer-cart.delete', $cart))
            ->assertOk()
            ->assertJsonPath('message', 'The customer checkout cart was deleted.')
            ->assertJsonPath('cashier_cart_cleared', true);
        $this->assertDatabaseMissing('customer_carts', ['id' => $cart->id]);
        $this->assertDatabaseMissing('customer_cart_items', ['customer_cart_id' => $cart->id]);
        $this->assertDatabaseHas('cashier_customer_scans', [
            'cart_token' => $cart->token,
            'customer_cart_id' => null,
        ]);
        $this->getJson(route('pos.cart.contents'))
            ->assertOk()
            ->assertJsonCount(0, 'cart.items');
        $this->getJson(route('cashier-dashboard.scan-report'))
            ->assertOk()
            ->assertJsonPath('today_count', 1)
            ->assertJsonCount(0, 'scans');

        $paidCart = CustomerCart::create([
            'token' => 'CART-DELETE-PAID1',
            'customer_name' => 'Paid Shopper',
            'status' => 'paid',
            'expires_at' => now()->addHour(),
        ]);
        \App\Models\CashierCustomerScan::create([
            'cashier_id' => auth()->id(),
            'customer_cart_id' => $paidCart->id,
            'cart_token' => $paidCart->token,
            'customer_name' => $paidCart->customer_name,
            'item_count' => 0,
            'scanned_at' => now(),
        ]);

        $this->deleteJson(route('cashier-dashboard.customer-cart.delete', $paidCart))
            ->assertConflict();
        $this->assertDatabaseHas('customer_carts', ['id' => $paidCart->id, 'status' => 'paid']);

        $unassignedCart = CustomerCart::create([
            'token' => 'CART-DELETE-OTHER1',
            'customer_name' => 'Other Register Shopper',
            'status' => 'ready_for_checkout',
            'expires_at' => now()->addHour(),
        ]);
        \App\Models\CashierCustomerScan::create([
            'cashier_id' => User::factory()->create(['role' => 'cashier'])->id,
            'customer_cart_id' => $unassignedCart->id,
            'cart_token' => $unassignedCart->token,
            'customer_name' => $unassignedCart->customer_name,
            'item_count' => 0,
            'scanned_at' => now(),
        ]);

        $this->deleteJson(route('cashier-dashboard.customer-cart.delete', $unassignedCart))
            ->assertNotFound();
        $this->assertDatabaseHas('customer_carts', ['id' => $unassignedCart->id]);
    }

    public function test_cashier_dashboard_sales_report_is_date_filtered_and_scoped_to_the_signed_in_cashier(): void
    {
        $cashier = auth()->user();
        $cashSale = $this->sale('12.50', now());
        $cashSale->update(['payment_method' => 'cash']);
        $walletSale = $this->sale('7.50', now());
        $walletSale->update(['payment_method' => 'gcash']);
        $voidedSale = $this->sale('4.00', now());
        $voidedSale->update(['payment_method' => 'cash', 'status' => 'voided']);

        $otherCashier = User::factory()->create();
        Sale::create([
            'user_id' => $otherCashier->id,
            'subtotal' => 100,
            'tax' => 0,
            'discount' => 0,
            'total' => 100,
            'payment_method' => 'cash',
            'status' => 'completed',
        ]);

        $this->getJson(route('cashier-dashboard.sales-report', ['date' => today()->toDateString()]))
            ->assertOk()
            ->assertJsonPath('transaction_count', 2)
            ->assertJsonPath('revenue', 20)
            ->assertJsonPath('cash_sales', 12.5)
            ->assertJsonPath('digital_sales', 7.5)
            ->assertJsonCount(3, 'transactions')
            ->assertJsonPath('transactions.0.status', 'VOIDED')
            ->assertJsonPath('transactions.0.void_allowed', false);

        $this->getJson(route('cashier-dashboard.sales-summary'))
            ->assertOk()
            ->assertJsonPath('date', today()->toDateString())
            ->assertJsonPath('revenue', 20)
            ->assertJsonMissingPath('transactions');

        $this->get(route('cashier-dashboard'))
            ->assertOk()
            ->assertSee('id="header-sales-total">₱20.00', false);

        $this->getJson(route('cashier-dashboard.sales-report', ['date' => 'not-a-date']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('date');
    }

    public function test_complete_cashier_sales_report_includes_all_transactions_beyond_the_dashboard_preview(): void
    {
        \App\Models\StoreSetting::current()->update([
            'store_name' => 'Market Store',
            'store_address' => '12 Market Road',
        ]);
        for ($index = 0; $index < 35; $index++) {
            $this->sale('2.00', now())->update([
                'payment_method' => $index % 2 === 0 ? 'cash' : 'gcash',
                'payment_reference' => $index % 2 === 0 ? null : 'GC-REF-'.$index,
            ]);
        }

        $this->getJson(route('cashier-dashboard.sales-report', [
            'date' => today()->toDateString(),
        ]))
            ->assertOk()
            ->assertJsonPath('complete', false)
            ->assertJsonCount(30, 'transactions');

        $this->getJson(route('cashier-dashboard.sales-report', [
            'date' => today()->toDateString(),
            'complete' => 1,
        ]))
            ->assertOk()
            ->assertJsonPath('complete', true)
            ->assertJsonPath('cashier', auth()->user()->full_name)
            ->assertJsonPath('store_name', 'Market Store')
            ->assertJsonPath('store_address', '12 Market Road')
            ->assertJsonCount(35, 'transactions')
            ->assertJsonFragment(['payment_reference' => 'GC-REF-33']);
    }

    public function test_checkout_requires_an_open_shift(): void
    {
        $product = $this->product('SHIFT-REQ-1', 'Shift required item', 5);
        $this->postJson(route('pos.scan'), ['code' => $product->barcode])->assertOk();

        $this->postJson(route('pos.checkout'), [
            'payment_method' => 'cash',
            'cash_received' => 10,
        ])->assertStatus(409)
            ->assertJsonPath('message', 'Open a shift and record the opening cash fund before completing a sale.');

        $this->post(route('pos.shift.open'), ['opening_cash' => 100])
            ->assertRedirect(route('cashier-dashboard'));
        $checkout = $this->postJson(route('pos.checkout'), [
            'payment_method' => 'cash',
            'cash_received' => 10,
        ])->assertOk()
            ->assertJsonPath('receipt.change_due', 8)
            ->assertJsonPath('receipt.customer_name', 'Walk-in customer')
            ->assertJsonPath('receipt.items.0.barcode', 'SHIFT-REQ-1')
            ->assertJsonPath('customer_cart_url', null);
        $this->assertDatabaseHas('sales', [
            'id' => $checkout->json('sale_id'),
            'customer_name' => 'Walk-in customer',
        ]);
    }

    public function test_checkout_rejects_a_concurrent_submission_for_the_same_session(): void
    {
        $cashier = auth()->user();
        CashierShift::create(['user_id' => $cashier->id, 'opening_cash' => 100, 'opened_at' => now()]);
        $product = $this->product('LOCKED-CHECKOUT-1', 'Locked checkout item', 5);
        $this->postJson(route('pos.scan'), ['code' => $product->barcode])->assertOk();

        $lock = \Illuminate\Support\Facades\Cache::lock('pos-checkout:cashier:'.$cashier->id, 120);
        $this->assertTrue($lock->get());

        try {
            $this->postJson(route('pos.checkout'), [
                'payment_method' => 'cash',
                'cash_received' => 10,
            ])->assertStatus(409)
                ->assertJsonPath('message', 'A checkout is already being processed. Wait for it to finish before retrying.');
        } finally {
            $lock->release();
        }

        $this->assertDatabaseCount('sales', 0);
        $this->assertSame(5, $product->fresh()->stock_quantity);
    }

    public function test_wallet_checkout_requires_and_records_reference_number(): void
    {
        $cashier = auth()->user();
        CashierShift::create(['user_id' => $cashier->id, 'opening_cash' => 100, 'opened_at' => now()]);
        $product = $this->product('WALLET-REF-1', 'Wallet item', 5);
        $this->postJson(route('pos.scan'), ['code' => $product->barcode])->assertOk();

        $this->postJson(route('pos.checkout'), ['payment_method' => 'gcash'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('payment_reference');

        $checkout = $this->postJson(route('pos.checkout'), [
            'payment_method' => 'gcash',
            'payment_reference' => 'GC-12345',
        ])->assertOk();

        $this->assertDatabaseHas('sales', [
            'id' => $checkout->json('sale_id'),
            'payment_method' => 'gcash',
            'payment_reference' => 'GC-12345',
            'cash_received' => null,
        ]);
    }

    public function test_admin_or_manager_void_restores_stock_and_cashier_is_denied(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        $shift = CashierShift::create(['user_id' => $cashier->id, 'opening_cash' => 50, 'opened_at' => now()]);
        $product = $this->product('VOID-RESTORE-1', 'Void restore item', 4);
        $sale = Sale::create([
            'user_id' => $cashier->id,
            'shift_id' => $shift->id,
            'subtotal' => 2,
            'tax' => 0,
            'discount' => 0,
            'total' => 2,
            'payment_method' => 'cash',
        ]);
        $sale->items()->create([
            'product_id' => $product->id,
            'barcode' => $product->barcode,
            'product_name' => $product->name,
            'quantity' => 1,
            'unit_price' => 2,
            'line_total' => 2,
        ]);

        $this->actingAs($cashier)
            ->post(route('sales.void', $sale), ['void_reason' => 'Cashier entered the wrong item'])
            ->assertForbidden();

        $cashier->update(['role' => 'manager']);
        $this->actingAs($cashier)
            ->post(route('sales.void', $sale), ['void_reason' => 'Cashier entered the wrong item'])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertSame(5, $product->fresh()->stock_quantity);
        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'status' => 'voided',
            'voided_by' => $cashier->id,
            'void_reason' => 'Cashier entered the wrong item',
        ]);
    }

    public function test_shift_closing_saves_expected_actual_and_over_short_with_payment_breakdown(): void
    {
        $cashier = auth()->user();
        $shift = CashierShift::create(['user_id' => $cashier->id, 'opening_cash' => 100, 'opened_at' => now()]);
        foreach ([['cash', 25], ['gcash', 60]] as [$method, $total]) {
            Sale::create([
                'user_id' => $cashier->id,
                'shift_id' => $shift->id,
                'subtotal' => $total,
                'tax' => 0,
                'discount' => 0,
                'total' => $total,
                'payment_method' => $method,
            ]);
        }

        $this->post(route('sales.shift.close'), ['actual_cash' => 124])
            ->assertRedirect(route('sales.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('cashier_shifts', [
            'id' => $shift->id,
            'status' => 'closed',
            'cash_sales' => 25,
            'cash_refunds' => 0,
            'gcash_sales' => 60,
            'expected_cash' => 125,
            'actual_cash' => 124,
            'cash_over_short' => -1,
        ]);
    }

    public function test_cashier_dashboard_can_end_a_shift_and_open_a_new_one(): void
    {
        $cashier = auth()->user();
        $shift = CashierShift::create([
            'user_id' => $cashier->id,
            'opening_cash' => 100,
            'opened_at' => now(),
        ]);

        $this->get(route('cashier-dashboard'))
            ->assertOk()
            ->assertSee('End Shift')
            ->assertSee('cashier-settings-menu', false)
            ->assertSee('Open cashier settings')
            ->assertSee('end-shift-dialog', false)
            ->assertSee('End Shift &amp; Save Z-Reading', false);

        $this->post(route('sales.shift.close'), [
            'actual_cash' => 100,
            'cashier_dashboard' => 1,
        ])
            ->assertRedirect(route('cashier-dashboard'))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('cashier_shifts', [
            'id' => $shift->id,
            'status' => 'closed',
            'actual_cash' => 100,
        ]);

        $this->withSession(['status' => 'Shift closed. Expected cash: ₱100.00.'])
            ->get(route('cashier-dashboard'))
            ->assertOk()
            ->assertSee('SHIFT NOT OPEN')
            ->assertSee('Open your cashier shift')
            ->assertDontSee('Shift closed. Expected cash:');

        $this->post(route('pos.shift.open'), [
            'opening_cash' => 50,
            'cashier_dashboard' => 1,
        ])->assertRedirect(route('cashier-dashboard'));

        $this->assertDatabaseHas('cashier_shifts', [
            'user_id' => $cashier->id,
            'status' => 'open',
            'opening_cash' => 50,
        ]);
    }

    public function test_checkout_records_editable_promo_price_on_receipt(): void
    {
        $cashier = auth()->user();
        CashierShift::create(['user_id' => $cashier->id, 'opening_cash' => 100, 'opened_at' => now()]);
        $product = $this->product('PROMO-PRICE-1', 'Promo cereal', 5);
        $this->postJson(route('pos.scan'), ['code' => $product->barcode])->assertOk();
        $this->postJson(route('pos.cart.update'), [
            'product_id' => $product->id,
            'quantity' => 1,
            'promo_price' => 1.5,
        ])->assertOk()
            ->assertJsonPath('cart.items.0.is_promo', true);

        $checkout = $this->postJson(route('pos.checkout'), [
            'payment_method' => 'cash',
            'cash_received' => 2,
        ])->assertOk()
            ->assertJsonPath('receipt.items.0.is_promo', true)
            ->assertJsonPath('receipt.items.0.promo_unit_price', 1.5);

        $this->assertDatabaseHas('sale_items', [
            'sale_id' => $checkout->json('sale_id'),
            'is_promo' => true,
            'promo_unit_price' => 1.5,
            'discount_amount' => 0.5,
            'line_total' => 1.5,
        ]);
    }

    public function test_cashier_can_apply_percentage_or_per_unit_discount_to_an_individual_item(): void
    {
        config(['pos.vat_rate' => 0]);
        $cashier = auth()->user();
        CashierShift::create(['user_id' => $cashier->id, 'opening_cash' => 100, 'opened_at' => now()]);
        $product = $this->product('MANUAL-LINE-DISCOUNT', 'Discounted item', 5);
        $product->update(['selling_price' => 10]);
        $this->postJson(route('pos.scan'), ['code' => $product->barcode])->assertOk();

        $this->postJson(route('pos.cart.update'), [
            'product_id' => $product->id,
            'quantity' => 2,
            'discount_type' => 'manual',
            'discount_mode' => 'percent',
            'discount_value' => 10,
        ])->assertOk()
            ->assertJsonPath('cart.items.0.discount_amount', 2)
            ->assertJsonPath('cart.items.0.line_total', 18);

        $this->postJson(route('pos.cart.update'), [
            'product_id' => $product->id,
            'quantity' => 2,
            'discount_type' => 'manual',
            'discount_mode' => 'amount',
            'discount_value' => 1,
        ])->assertOk()
            ->assertJsonPath('cart.items.0.discount_mode', 'amount')
            ->assertJsonPath('cart.items.0.discount_value', 1)
            ->assertJsonPath('cart.items.0.discount_amount', 2)
            ->assertJsonPath('cart.items.0.line_total', 18);

        $this->postJson(route('pos.cart.update'), [
            'product_id' => $product->id,
            'quantity' => 2,
            'discount_type' => 'manual',
            'discount_mode' => 'amount',
            'discount_value' => 10.01,
        ])->assertUnprocessable();

        $this->postJson(route('pos.cart.update'), [
            'product_id' => $product->id,
            'quantity' => 2,
            'discount_type' => 'store',
            'discount_mode' => 'percent',
            'discount_value' => 10,
        ])->assertUnprocessable();

        $checkout = $this->postJson(route('pos.checkout'), [
            'payment_method' => 'cash',
            'cash_received' => 20,
        ])->assertOk()
            ->assertJsonPath('receipt.items.0.discount_amount', 2);

        $this->assertDatabaseHas('sale_items', [
            'sale_id' => $checkout->json('sale_id'),
            'discount_type' => 'manual',
            'discount_percent' => 10,
            'discount_amount' => 2,
            'line_total' => 18,
        ]);
    }

    public function test_senior_discount_requires_id_and_exempts_eligible_items_from_vat(): void
    {
        config(['pos.vat_rate' => 12]);
        $cashier = auth()->user();
        CashierShift::create(['user_id' => $cashier->id, 'opening_cash' => 100, 'opened_at' => now()]);
        $product = $this->product('SENIOR-VAT-1', 'Eligible item', 5);
        $product->update(['selling_price' => 112, 'senior_pwd_eligible' => true]);
        $this->postJson(route('pos.scan'), ['code' => $product->barcode])->assertOk();

        $this->postJson(route('pos.checkout'), [
            'payment_method' => 'cash',
            'cash_received' => 80,
            'special_discount_type' => 'senior',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('special_discount_id_number');

        $checkout = $this->postJson(route('pos.checkout'), [
            'payment_method' => 'cash',
            'cash_received' => 80,
            'special_discount_type' => 'senior',
            'special_discount_id_number' => 'SC-123456',
        ])->assertOk()
            ->assertJsonPath('receipt.subtotal', 100)
            ->assertJsonPath('receipt.tax', 0)
            ->assertJsonPath('receipt.discount', 20)
            ->assertJsonPath('receipt.total', 80);

        $this->assertDatabaseHas('sales', [
            'id' => $checkout->json('sale_id'),
            'special_discount_type' => 'senior',
            'special_discount_id_number' => 'SC-123456',
        ]);
    }

    public function test_product_can_be_removed_without_losing_sale_snapshots_or_orphaning_carts(): void
    {
        Storage::fake('public');
        $imagePath = 'products/remove-test.jpg';
        Storage::disk('public')->put($imagePath, 'product image');
        $product = Product::create([
            'barcode' => 'REMOVE-ME-1',
            'name' => 'Removed product',
            'category' => 'Grocery',
            'image_path' => $imagePath,
            'cost_price' => 1,
            'selling_price' => 2,
            'stock_quantity' => 3,
            'is_active' => true,
        ]);
        $sale = $this->sale('2.00', now());
        $saleItem = $sale->items()->create([
            'product_id' => $product->id,
            'barcode' => $product->barcode,
            'product_name' => $product->name,
            'quantity' => 1,
            'unit_price' => 2,
            'line_total' => 2,
        ]);
        $cart = CustomerCart::create([
            'token' => 'CART-REMOVE-TEST1',
            'customer_name' => 'Remove Test',
            'status' => 'shopping',
            'expires_at' => now()->addHour(),
        ]);
        $cartItem = CustomerCartItem::create([
            'customer_cart_id' => $cart->id,
            'product_id' => $product->id,
            'qty' => 1,
            'price' => 2,
        ]);

        $this->delete(route('products.destroy', $product))
            ->assertRedirect(route('products.index'))
            ->assertSessionHas('status', 'Product removed from inventory. Completed sales retain their saved item details.');

        $this->assertDatabaseMissing('products', ['id' => $product->id]);
        $this->assertDatabaseMissing('customer_cart_items', ['id' => $cartItem->id]);
        $this->assertDatabaseHas('sale_items', [
            'id' => $saleItem->id,
            'product_id' => null,
            'barcode' => 'REMOVE-ME-1',
            'product_name' => 'Removed product',
        ]);
        Storage::disk('public')->assertMissing($imagePath);
    }

    private function sale(string $total, \Illuminate\Support\Carbon $createdAt): Sale
    {
        $sale = Sale::create([
            'user_id' => auth()->id(),
            'subtotal' => $total,
            'tax' => 0,
            'discount' => 0,
            'total' => $total,
        ]);
        $sale->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->save();

        return $sale;
    }

    private function saleItem(Sale $sale, string $name, string $barcode, int $quantity, string $total): SaleItem
    {
        return $sale->items()->create([
            'barcode' => $barcode,
            'product_name' => $name,
            'quantity' => $quantity,
            'unit_price' => (float) $total / $quantity,
            'line_total' => $total,
        ]);
    }

    private function product(string $barcode, string $name, int $stock): Product
    {
        return Product::create([
            'barcode' => $barcode,
            'name' => $name,
            'category' => 'Grocery',
            'cost_price' => 1,
            'selling_price' => 2,
            'stock_quantity' => $stock,
            'is_active' => true,
        ]);
    }
}
