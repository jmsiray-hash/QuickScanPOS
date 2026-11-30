@extends('layouts.app')

@section('title', 'QuickScan POS Register')

@section('content')
    <section class="cashier-app">
        <header class="cashier-topbar">
            <button id="cashier-logout-trigger" class="cashier-back-button" type="button" aria-label="Log out of cashier account" title="Log out">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12H5m0 0 7 7m-7-7 7-7"/></svg>
            </button>
            <div class="cashier-title-group">
                <img class="cashier-brand-logo" src="{{ asset('images/quickscanpos-logo.png') }}" alt="">
                <h1>QuickScan POS Register</h1>
            </div>
            <div class="cashier-topbar-actions">
                @if ($activeShift)
                    <span class="shift-open-inline">
                        Shift started {{ $activeShift->opened_at->format('M j, g:i A') }} · Opening fund ₱{{ number_format($activeShift->opening_cash, 2) }}
                    </span>
                @else
                    <form method="POST" action="{{ route('pos.shift.open') }}" class="shift-open-form">
                        @csrf
                        <input type="hidden" name="cashier_dashboard" value="1">
                        <label class="sr-only" for="cashier-opening-fund">Opening fund (₱)</label>
                        <input id="cashier-opening-fund" name="opening_cash" type="number" step="0.01" min="0" required>
                        @error('opening_cash')<p class="shift-form-error">{{ $message }}</p>@enderror
                        <button class="cashier-primary-button" type="submit">Open Shift</button>
                    </form>
                @endif
            </div>
        </header>

        <div id="cashier-notice" class="sr-only" role="status" aria-live="polite"></div>

        <div class="cashier-register-layout">
        <div class="cashier-workspace">
            <section class="catalog-pane">
                <div class="catalog-view-switch" role="tablist" aria-label="Cashier dashboard views">
                    <button class="catalog-view-tab is-active" type="button" role="tab" aria-selected="true" data-cashier-view="catalog">
                        <span aria-hidden="true">▦</span> Product catalog
                    </button>
                    <button class="catalog-view-tab" type="button" role="tab" aria-selected="false" data-cashier-view="scan-report">
                        <span aria-hidden="true">⌁</span> Customer QR report
                        <span class="report-count" id="report-scan-count">{{ $todayScanCount }}</span>
                    </button>
                    <button class="catalog-view-tab" type="button" role="tab" aria-selected="false" data-cashier-view="sales-report">
                        <span aria-hidden="true">₱</span> Sales report
                    </button>
                </div>
                <div id="catalog-view" class="catalog-view">
                <div class="catalog-tools" aria-label="Catalog and scanning tools">
                    <details class="catalog-tool-menu">
                        <summary class="catalog-tool-button" aria-label="Search products" title="Search products"><span aria-hidden="true">⌕</span></summary>
                        <form method="GET" action="{{ route('cashier-dashboard') }}" class="catalog-tool-panel catalog-search">
                            @if ($category !== '')
                                <input type="hidden" name="category" value="{{ $category }}">
                            @endif
                            <label class="sr-only" for="catalog-search">Search products</label>
                            <input id="catalog-search" name="search" value="{{ $search }}" placeholder="Search product name or barcode..." autocomplete="off">
                            <button class="cashier-primary-button" type="submit">Search</button>
                        </form>
                    </details>
                    <button id="voice-search" class="catalog-tool-button" type="button" aria-label="Speak product search" title="Speak product search" hidden><span aria-hidden="true">♪</span></button>
                    <a class="catalog-tool-button" href="{{ route('pos.store-qr') }}" aria-label="Show store entrance QR" title="Show store entrance QR"><span aria-hidden="true">▦</span></a>
                    <details class="catalog-tool-menu">
                        <summary class="catalog-tool-button" aria-label="Enter barcode or cart code" title="Enter barcode or cart code"><span aria-hidden="true">▤</span></summary>
                        <div class="catalog-tool-panel register-code-panel">
                            <label class="sr-only" for="register-code">Product barcode or customer cart code</label>
                            <input id="register-code" type="text" placeholder="Barcode, CART- or VERIFY- code" autocomplete="off">
                            <button id="add-register-code" class="cashier-primary-button" type="button" aria-label="Add entered code">Add</button>
                        </div>
                    </details>
                    <button id="scan-product-code" class="catalog-tool-button" type="button" aria-label="Scan barcode or QR" title="Scan barcode or QR"><span aria-hidden="true">⌗</span></button>
                    <button id="connect-cashier-phone" class="catalog-tool-button" type="button" aria-label="Connect cashier phone" title="Connect cashier phone"><span aria-hidden="true">▯</span></button>
                </div>
                <p id="register-feedback" class="register-feedback" role="status" aria-live="polite" hidden></p>
                <nav class="category-tabs" aria-label="Product categories">
                    <a class="{{ $category === '' ? 'selected' : '' }}" href="{{ route('cashier-dashboard', ['search' => $search]) }}">All products</a>
                    @foreach ($categories as $availableCategory)
                        <a class="{{ $category === $availableCategory ? 'selected' : '' }}"
                           href="{{ route('cashier-dashboard', ['category' => $availableCategory, 'search' => $search]) }}">
                            {{ $availableCategory }}
                        </a>
                    @endforeach
                </nav>

                <div class="product-grid">
                    @forelse ($products as $product)
                        <article class="catalog-product">
                            <div class="catalog-product-image">
                                @if ($product->image_path)
                                    <img src="{{ route('products.image', $product) }}?v={{ hash('sha256', $product->image_path) }}" alt="{{ $product->name }}" loading="lazy" decoding="async"
                                         onerror="this.onerror=null;this.replaceWith(Object.assign(document.createElement('span'),{textContent:'No photo'}));">
                                @else
                                    <span class="product-placeholder" aria-hidden="true">{{ mb_strtoupper(mb_substr($product->name, 0, 1)) }}</span>
                                @endif
                            </div>
                            <div class="catalog-product-details">
                                <span class="catalog-category">{{ $product->category ?: 'Uncategorized' }}</span>
                                <h2>{{ $product->name }}</h2>
                                @if ($product->senior_pwd_eligible)
                                    <span class="eligible-badge">Senior/PWD eligible</span>
                                @endif
                                <p class="catalog-code">{{ $product->barcode }}</p>
                                <div class="catalog-product-bottom">
                                    <strong>₱{{ number_format($product->selling_price, 2) }}</strong>
                                    <small class="{{ $product->stock_quantity <= 5 ? 'product-stock-low' : 'product-stock-ready' }}">
                                        <span aria-hidden="true"></span>{{ $product->stock_quantity }} {{ $product->stock_quantity === 1 ? 'left' : 'in stock' }}
                                    </small>
                                </div>
                                <button class="add-product-button" type="button" data-product-id="{{ $product->id }}"
                                        data-stock="{{ $product->stock_quantity }}" data-price="{{ $product->selling_price }}">
                                    <span aria-hidden="true">＋</span> Add to cart
                                </button>
                            </div>
                        </article>
                    @empty
                        <p class="catalog-empty">No available products match this search or category.</p>
                    @endforelse
                </div>
                {{ $products->links() }}
                </div>
                <section id="scan-report-view" class="scan-report-view" role="tabpanel" hidden>
                    <div class="scan-report-heading">
                        <div>
                            <p class="cashier-kicker">REGISTER ACTIVITY</p>
                            <h2>Customer QR scans</h2>
                            <p>Every customer checkout QR accepted by this register.</p>
                        </div>
                        <div class="scan-report-actions">
                            <button id="scan-customer-qr" class="scan-customer-qr-button" type="button">Scan Customer QR</button>
                            <span class="report-live-indicator"><i></i> Live report</span>
                        </div>
                    </div>
                    <div class="scan-report-summary">
                        <div><span>Scans today</span><strong id="report-today-total">{{ $todayScanCount }}</strong></div>
                        <div><span>Showing latest</span><strong>20 <small>events</small></strong></div>
                        <p id="report-refresh-status">Updated just now</p>
                    </div>
                    <div id="scan-report-list" class="scan-report-list" aria-live="polite"></div>
                    <dialog id="scan-cart-actions-dialog" class="scan-cart-actions-dialog" aria-labelledby="scan-cart-actions-title">
                        <p class="cashier-kicker">CUSTOMER CHECKOUT</p>
                        <h2 id="scan-cart-actions-title">Customer cart</h2>
                        <p id="scan-cart-actions-description"></p>
                        <div class="scan-cart-action-buttons">
                            <a id="scan-cart-view-link" class="scan-cart-view-link" href="#">Display current cart</a>
                            <button id="scan-cart-delete-button" class="scan-cart-delete-button" type="button">Delete cart</button>
                            <button id="scan-cart-actions-close" class="scan-cart-actions-close" type="button">Cancel</button>
                        </div>
                        <p id="scan-cart-actions-status" role="status" hidden></p>
                    </dialog>
                </section>
                <section id="sales-report-view" class="sales-report-view" role="tabpanel" hidden>
                    <div class="sales-report-heading">
                        <div>
                            <p class="sales-report-kicker">REGISTER PERFORMANCE</p>
                            <h2>Today's sales</h2>
                            <p>Completed sales attributed to your cashier account.</p>
                        </div>
                        <a class="sales-full-report" href="{{ route('sales.index') }}">Full sales reports <span aria-hidden="true">↗</span></a>
                    </div>
                    <div class="sales-report-controls">
                        <label for="sales-report-date">Business date</label>
                        <input id="sales-report-date" type="date" value="{{ today()->toDateString() }}">
                        <button id="refresh-sales-report" class="sales-refresh-button" type="button">Refresh</button>
                        <select id="sales-report-paper-width" aria-label="Thermal report paper width">
                            <option value="52">52 mm</option>
                            <option value="80" selected>80 mm</option>
                        </select>
                        <button id="print-sales-report" class="sales-print-button" type="button">Print complete report</button>
                        <button id="browser-print-sales-report" class="sales-browser-print-button" type="button">Browser print</button>
                        <span id="sales-report-state" role="status">Ready</span>
                    </div>
                    <p id="sales-report-print-status" class="sales-report-print-status" role="status" aria-live="polite"></p>
                    <div class="sales-metric-grid">
                        <article class="sales-metric sales-metric-primary"><span>Net completed sales</span><strong id="sales-total">₱0.00</strong></article>
                        <article class="sales-metric"><span>Transactions</span><strong id="sales-count">0</strong></article>
                        <article class="sales-metric"><span>Cash</span><strong id="sales-cash">₱0.00</strong></article>
                        <article class="sales-metric"><span>Digital / card</span><strong id="sales-digital">₱0.00</strong></article>
                    </div>
                    <div class="sales-transaction-heading"><h3>Recent transactions</h3><span>Latest 30 for selected date</span></div>
                    <div id="sales-transaction-list" class="sales-transaction-list" aria-live="polite"></div>
                </section>
            </section>

            <aside class="cart-pane" aria-label="Current sale">
                <div class="cart-heading">
                    <div><p class="cashier-kicker">CURRENT SALE</p><h2>Cart <span id="cart-item-count">0</span></h2></div>
                    <button id="clear-cart" class="text-button" type="button">Clear</button>
                </div>
                <section class="cart-customer-panel" aria-label="Customer selection">
                    <label for="register-customer-search">Customer (optional)</label>
                    <div class="cart-customer-search">
                        <input id="register-customer-search" type="search" maxlength="100" placeholder="Name, email or phone" autocomplete="off">
                        <button id="find-register-customer" type="button">Find</button>
                    </div>
                    <select id="register-customer-results" aria-label="Matching customers" hidden>
                        <option value="">Select a customer</option>
                    </select>
                    <div class="cart-customer-details">
                        <p id="register-customer-info">Guest checkout</p>
                        <button id="clear-register-customer" type="button" hidden>Clear customer</button>
                    </div>
                    <p id="register-customer-message" class="cart-customer-message" role="status" hidden></p>
                    <p id="register-discount-hint" class="cart-discount-hint">Apply a manual discount to any item; Store / loyalty discounts require a selected customer and follow their monthly limit.</p>
                </section>
                <div id="cart-empty" class="cart-empty">
                    <span aria-hidden="true">▤</span>
                    <strong>Your cart is empty</strong>
                    <small>Select a product to start a sale.</small>
                </div>
                <div id="cart-lines" class="cart-lines"></div>
                <div class="cart-calculations">
                    <div><span>Subtotal</span><strong id="cart-subtotal">₱0.00</strong></div>
                    <div><span>Discount</span><strong id="cart-discount">−₱0.00</strong></div>
                    <div><span>Tax</span><strong id="cart-tax">₱0.00</strong></div>
                    <div class="cart-grand-total"><span>Total due</span><strong id="cart-total">₱0.00</strong></div>
                </div>

                <button id="open-payment-dialog" class="open-payment-button" type="button">
                    <span>Payment</span><strong id="payment-button-total">₱0.00</strong>
                </button>
            </aside>
        </div>
        <nav class="cashier-action-tray" aria-label="Cashier quick actions">
            <button type="button" class="tray-action is-selected" data-cashier-view="catalog">
                <span aria-hidden="true">▦</span><span>Catalog</span>
            </button>
            <button type="button" class="tray-action" id="show-mobile-cart">
                <span aria-hidden="true">▤</span><span>Cart</span>
            </button>
            <button type="button" class="tray-action" id="mobile-scan-code">
                <span aria-hidden="true">⌗</span><span>Scan</span>
            </button>
            @if (auth()->user()->isAdmin())
                <a class="tray-action tray-action-products" href="{{ route('products.create') }}" aria-label="Register a new product" title="Register a new product">
                    <span aria-hidden="true">＋</span><span>Add product</span>
                </a>
            @endif
            <button type="button" class="tray-action" data-cashier-view="sales-report" id="today-sales-button" aria-label="Today's sales total: ₱{{ number_format((float) $todaySalesTotal, 2) }}">
                <span aria-hidden="true">₱</span><span>Today's sales <strong id="header-sales-total">₱{{ number_format((float) $todaySalesTotal, 2) }}</strong><span id="header-sales-sync-indicator" class="sales-sync-indicator" aria-hidden="true"></span></span>
                <span id="header-sales-sync-status" class="sr-only" role="status" aria-live="polite">Today's sales total loaded.</span>
            </button>
            <button type="button" class="tray-action" data-cashier-view="scan-report">
                <span aria-hidden="true">⌁</span><span>Customer scans <strong id="header-scan-count">{{ $todayScanCount }}</strong></span>
            </button>
            @if (auth()->user()->role !== 'cashier')
                <a class="tray-action" href="{{ route('ratings.index') }}">
                    <span aria-hidden="true">★</span><span>Ratings</span>
                </a>
                <a class="tray-action" href="{{ route('customer-activity.index') }}">
                    <span aria-hidden="true">◉</span><span>Customer carts</span>
                </a>
            @endif
            <details class="cashier-settings-menu">
                <summary aria-label="Open cashier settings" title="Settings">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M12 15.25A3.25 3.25 0 1 0 12 8.75a3.25 3.25 0 0 0 0 6.5Z"/>
                        <path d="M19.43 15a1.65 1.65 0 0 0 .33 1.82l.06.06-1.91 1.91-.06-.06A1.65 1.65 0 0 0 16 18.39a1.65 1.65 0 0 0-1 .61V19.2h-2.7v-.2a1.65 1.65 0 0 0-1-.61 1.65 1.65 0 0 0-1.82.33l-.06.06-1.91-1.91.06-.06A1.65 1.65 0 0 0 7.91 15a1.65 1.65 0 0 0-.61-1H7.1v-2.7h.2a1.65 1.65 0 0 0 .61-1 1.65 1.65 0 0 0-.33-1.82l-.06-.06L9.43 6.5l.06.06A1.65 1.65 0 0 0 11.31 6a1.65 1.65 0 0 0 1-.61V5.2H15v.19a1.65 1.65 0 0 0 1 .61 1.65 1.65 0 0 0 1.82-.33l.06-.06 1.91 1.91-.06.06A1.65 1.65 0 0 0 19.39 9c.14.4.37.76.61 1h.2v2.7H20a1.65 1.65 0 0 0-.57 1Z"/>
                    </svg>
                </summary>
                <div class="cashier-settings-panel">
                    <div class="cashier-shift-state {{ $activeShift ? 'is-open' : 'is-closed' }}">
                        <span class="shift-dot"></span>
                        {{ $activeShift ? 'SHIFT OPEN' : 'SHIFT NOT OPEN' }}
                    </div>
                    @if ($activeShift)
                        <button id="end-shift-button" class="end-shift-menu-button" type="button">End Shift</button>
                    @else
                        <button class="open-shift-menu-button" type="button" data-focus-open-shift>Open Shift</button>
                    @endif
                    @if (auth()->user()->isAdmin())
                        <a class="store-settings-menu-link" href="{{ route('settings.store.edit') }}">Store Settings</a>
                    @endif
                </div>
            </details>
        </nav>
        </div>

        <dialog id="clear-cart-dialog" class="clear-cart-dialog" aria-labelledby="clear-cart-title">
            <h2 id="clear-cart-title">Clear this cart?</h2>
            <p>All items will be removed from the current order.</p>
            <div class="clear-cart-actions">
                <button id="cancel-clear-cart" class="cashier-secondary-button" type="button">Keep items</button>
                <button id="confirm-clear-cart" class="clear-cart-confirm" type="button">Clear cart</button>
            </div>
        </dialog>
        <dialog id="cashier-logout-dialog" class="clear-cart-dialog" aria-labelledby="cashier-logout-title">
            <h2 id="cashier-logout-title">Log out?</h2>
            <p>Are you sure you want to log out of the cashier account?</p>
            <div class="clear-cart-actions">
                <button id="cancel-cashier-logout" class="cashier-logout-cancel" type="button">Stay logged in</button>
                <form class="cashier-logout-form" method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="clear-cart-confirm" type="submit">Log out</button>
                </form>
            </div>
        </dialog>
        <dialog id="cashier-phone-dialog" class="cashier-phone-dialog" aria-labelledby="cashier-phone-title">
            <header>
                <div><p class="cashier-kicker">OPTIONAL ITEM CHECK</p><h2 id="cashier-phone-title">Connect cashier phone</h2></div>
                <button id="close-cashier-phone-dialog" type="button" aria-label="Close phone connection">×</button>
            </header>
            <p>Scan this QR with the cashier's phone to verify the items against the order. You can still complete payment without this optional check.</p>
            <div id="cashier-phone-qr" aria-label="Cashier phone connection QR code"></div>
            <p id="cashier-phone-status" role="status">Ready to connect.</p>
            <div id="cashier-phone-verified" class="verified-banner" hidden>All expected items have been checked.</div>
            <a id="cashier-phone-link" href="#" target="_blank" rel="noopener" hidden>Open phone verification page</a>
        </dialog>

        <dialog id="payment-dialog" class="payment-dialog" aria-labelledby="payment-dialog-title">
            <header class="payment-dialog-header">
                <div class="payment-dialog-heading">
                    <p class="cashier-kicker">CHECKOUT</p>
                    <h2 id="payment-dialog-title">Choose payment method</h2>
                    <p id="receipt-preview-subtitle" class="receipt-preview-subtitle" hidden>Thermal receipt preview</p>
                </div>
                <div id="receipt-printer-header" class="receipt-printer-header" hidden>
                    <span class="printer-connection-badge">
                        <span class="printer-connection-dot" aria-hidden="true"></span>
                        <span id="printer-connection-label">No printer connected</span>
                    </span>
                    <button id="connect-bluetooth-printer" class="printer-connect-button" type="button" aria-label="Connect Bluetooth printer" title="Connect Bluetooth printer">↻</button>
                </div>
                <button id="close-payment-dialog" class="payment-dialog-close" type="button" aria-label="Close payment">×</button>
            </header>
            <div class="payment-dialog-total"><span>Total due</span><strong id="payment-dialog-total">₱0.00</strong></div>
            <div class="payment-dialog-breakdown">
                <div><span>Subtotal</span><strong id="payment-dialog-subtotal">₱0.00</strong></div>
                <div><span>Discount</span><strong id="payment-dialog-discount">−₱0.00</strong></div>
                <div><span>Tax</span><strong id="payment-dialog-tax">₱0.00</strong></div>
            </div>
            <p id="payment-empty-message" class="payment-empty-message" hidden>Add products to the cart before completing payment.</p>
            <section class="payment-section">
                <div class="payment-options" role="group" aria-label="Payment method">
                    <button type="button" class="payment-option selected" data-method="cash">Cash</button>
                    <button type="button" class="payment-option" data-method="gcash">GCash</button>
                    <button type="button" class="payment-option" data-method="maya">Maya</button>
                    <button type="button" class="payment-option" data-method="card">Card</button>
                </div>
                <div id="cash-payment-fields" class="payment-detail">
                    <label for="cash-received">Cash received (₱)</label>
                    <input id="cash-received" type="number" min="0" step="0.01" inputmode="decimal" placeholder="0.00" aria-describedby="cash-change">
                    <p id="cash-change" role="status" aria-live="polite">Enter the amount received.</p>
                </div>
                <div id="wallet-payment-fields" class="payment-detail" hidden>
                    <label for="payment-reference">Payment reference number</label>
                    <input id="payment-reference" type="text" maxlength="100" autocomplete="off" placeholder="Enter reference number">
                </div>
                @unless ($activeShift)
                    <p class="shift-required-note">
                        Open your shift before completing payment.
                        <button id="open-shift-from-payment" class="open-shift-from-payment" type="button">Open shift</button>
                    </p>
                @endunless
                <p id="payment-error" class="payment-error" role="alert" hidden></p>
                <section id="payment-success" class="payment-success" role="status" aria-label="Completed sale receipt" hidden>
                    <div id="receipt-preview-viewport" class="receipt-preview-viewport">
                        <div id="receipt-preview-content" class="receipt-preview-content"></div>
                    </div>
                    <div class="receipt-preview-tools">
                        <div class="receipt-preview-tools-row">
                            <a id="open-full-receipt" class="receipt-browser-link" href="#" target="_blank" rel="noopener">
                                Open browser print
                            </a>
                            <div class="receipt-printer-controls">
                                <label for="receipt-paper-width">Paper width</label>
                                <select id="receipt-paper-width">
                                    <option value="52">52 mm</option>
                                    <option value="80" selected>80 mm</option>
                                </select>
                            </div>
                        </div>
                    <p id="printer-status" class="printer-status" role="status" aria-live="polite">
                        Print searches for a permitted Bluetooth thermal printer. The browser may ask you to choose one.
                    </p>
                    </div>
                </section>
                <div class="receipt-preview-actions">
                    <button id="back-to-checkout" class="back-to-checkout-button" type="button" hidden>Back to checkout</button>
                    <button id="complete-sale" class="complete-sale-button" type="button">
                        Complete payment · ₱<span id="payment-total">0.00</span>
                    </button>
                </div>
                <p class="cart-footnote">Payments are recorded to your open cashier shift.</p>
            </section>
        </dialog>
        <dialog id="payment-confirmation-dialog" class="payment-confirmation-dialog" aria-labelledby="payment-confirmation-title">
            <div class="payment-confirmation-icon" aria-hidden="true">✓</div>
            <p class="cashier-kicker">RECEIPT SENT</p>
            <h2 id="payment-confirmation-title">Payment complete</h2>
            <p id="confirmation-change" class="confirmation-change" hidden>
                Change to return <strong id="confirmation-change-amount"></strong>
            </p>
            <dl class="payment-confirmation-details">
                <div>
                    <dt>Payment method</dt>
                    <dd id="confirmation-payment-method"></dd>
                </div>
                <div id="confirmation-reference-row" hidden>
                    <dt>Reference number</dt>
                    <dd id="confirmation-reference"></dd>
                </div>
            </dl>
            <button id="return-to-cashier" class="payment-confirmation-button" type="button">Done · Return to cashier</button>
        </dialog>
        <dialog id="customer-qr-dialog" class="customer-qr-dialog" aria-labelledby="customer-qr-title">
            <header class="customer-qr-dialog-header">
                <div>
                    <p class="cashier-kicker">PRODUCT AND CUSTOMER SCAN</p>
                    <h2 id="customer-qr-title">Scan a barcode or QR</h2>
                    <p>Scan a product code, customer cart QR, or verification QR.</p>
                </div>
                <button id="stop-customer-qr" class="customer-qr-dialog-close" type="button" aria-label="Close scanner">×</button>
            </header>
            <div class="customer-qr-viewfinder">
                <div id="customer-qr-reader"></div>
                <div class="customer-qr-frame" aria-hidden="true"><i></i><i></i><i></i><i></i></div>
            </div>
            <p id="customer-qr-status" class="customer-qr-status" role="status" aria-live="polite">Starting camera…</p>
            <p class="customer-qr-hint">Camera access requires HTTPS or localhost.</p>
        </dialog>
        @if ($activeShift)
            <dialog id="end-shift-dialog" class="end-shift-dialog" aria-labelledby="end-shift-title">
                <form method="POST" action="{{ route('sales.shift.close') }}">
                    @csrf
                    <input type="hidden" name="cashier_dashboard" value="1">
                    <p class="cashier-kicker">REGISTER CLOSEOUT</p>
                    <h2 id="end-shift-title">End cashier shift?</h2>
                    <p class="end-shift-description">
                        Count the cash in your drawer. Your sales and payment breakdown will be saved in the Z-reading.
                    </p>
                    <label for="end-shift-actual-cash">Actual cash counted (₱)</label>
                    <input id="end-shift-actual-cash" name="actual_cash" type="number" step="0.01" min="0" max="99999999.99" inputmode="decimal" required>
                    @error('actual_cash')<p class="shift-form-error">{{ $message }}</p>@enderror
                    <div class="end-shift-dialog-actions">
                        <button id="cancel-end-shift" class="end-shift-cancel" type="button">Keep Shift Open</button>
                        <button class="end-shift-confirm" type="submit">End Shift &amp; Save Z-Reading</button>
                    </div>
                </form>
            </dialog>
        @endif
    </section>

    <script src="https://unpkg.com/html5-qrcode"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const csrf = document.querySelector('meta[name="csrf-token"]').content;
            const notice = document.getElementById('cashier-notice');
            const cartLines = document.getElementById('cart-lines');
            const emptyState = document.getElementById('cart-empty');
            const paymentDialog = document.getElementById('payment-dialog');
            const paymentConfirmationDialog = document.getElementById('payment-confirmation-dialog');
            const openPaymentDialogButton = document.getElementById('open-payment-dialog');
            const vatRate = @json((float) config('pos.vat_rate', 0));
            const hasOpenShift = @json($activeShift !== null);
            const scanReportUrl = @json(route('cashier-dashboard.scan-report'));
            const salesSummaryUrl = @json(route('cashier-dashboard.sales-summary'));
            const salesReportUrl = @json(route('cashier-dashboard.sales-report'));
            const todaySalesDate = @json(today()->toDateString());
            const phoneStatusUrlTemplate = @json(route('pos.verify-status', 'VERIFY_CODE'));
            const customerQrReader = document.getElementById('customer-qr-reader');
            const customerQrDialog = document.getElementById('customer-qr-dialog');
            const customerQrStatus = document.getElementById('customer-qr-status');
            const scanCartActionsDialog = document.getElementById('scan-cart-actions-dialog');
            const scanCartViewLink = document.getElementById('scan-cart-view-link');
            const scanCartDeleteButton = document.getElementById('scan-cart-delete-button');
            const scanCartActionsDescription = document.getElementById('scan-cart-actions-description');
            const scanCartActionsStatus = document.getElementById('scan-cart-actions-status');
            const cashierPhoneDialog = document.getElementById('cashier-phone-dialog');
            let customerQrScanner = null;
            let customerQrScanInProgress = false;
            let lastCustomerQrCode = '';
            let lastCustomerQrAt = 0;
            let scanReports = @json($scanReports);
            let activeCashierView = 'catalog';
            let reportPollTimer = null;
            let reportPollInProgress = false;
            let headerSalesPollTimer = null;
            let headerSalesRefreshInProgress = false;
            let headerSalesRefreshPending = false;
            let phoneStatusTimer = null;
            let phoneStatusRequestInProgress = false;
            let customerLookupRequest = 0;
            let cart = null;
            let paymentMethod = 'cash';
            let submitting = false;
            let completedSale = null;

            const money = value => '₱' + Number(value || 0).toFixed(2);
            const cashReceivedInput = document.getElementById('cash-received');
            const cashChange = document.getElementById('cash-change');
            const paymentError = document.getElementById('payment-error');
            const printerStatus = document.getElementById('printer-status');
            const printerConnectionLabel = document.getElementById('printer-connection-label');
            const printerConnectionBadge = document.querySelector('.printer-connection-badge');
            const receiptPaperWidth = document.getElementById('receipt-paper-width');
            let printerDevice = null;
            let printerCharacteristic = null;
            const escapeHtml = value => String(value ?? '').replace(/[&<>"']/g, char => ({
                '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
            })[char]);
            const setTextContent = (element, text) => {
                if (element) element.textContent = text;
            };
            async function request(url, method = 'GET', data = null) {
                const options = { method, headers: { Accept: 'application/json' } };
                if (method !== 'GET') {
                    options.headers['Content-Type'] = 'application/json';
                    options.headers['X-CSRF-TOKEN'] = csrf;
                    options.body = JSON.stringify(data || {});
                }
                const response = await fetch(url, options);
                const result = await response.json();
                if (!response.ok) throw new Error(result.message || 'The request could not be completed.');
                return result;
            }
            function inform(text, isError = false) {
                setTextContent(notice, text);
                notice?.setAttribute('aria-live', isError ? 'assertive' : 'polite');
                if (isError) console.error(text);
            }
            function showPaymentError(text) {
                if (paymentError) {
                    paymentError.textContent = text;
                    paymentError.hidden = false;
                } else {
                    inform(text, true);
                }
            }
            function renderReceiptPreview(receipt) {
                const details = [
                    ['Date', receipt.created_at],
                    ['Cashier', receipt.cashier],
                    ['Sale number', '#' + receipt.id],
                    ['Customer', receipt.customer_name || 'Walk-in customer'],
                    ['Payment', String(receipt.payment_method || '').toUpperCase()],
                ];
                if (receipt.payment_reference) details.push(['Payment reference', receipt.payment_reference]);
                if (receipt.cash_received !== null) {
                    details.push(['Cash received', money(receipt.cash_received)]);
                    details.push(['Change', money(receipt.change_due)]);
                }
                if (receipt.special_discount_type) {
                    details.push([
                        String(receipt.special_discount_type).toUpperCase() + ' ID',
                        receipt.special_discount_id_number || '',
                    ]);
                }

                const detailMarkup = details.map(([label, value]) =>
                    `<div><dt>${escapeHtml(label)}</dt><dd>${escapeHtml(value)}</dd></div>`
                ).join('');
                const itemMarkup = (receipt.items || []).map(item => `
                    <tr>
                        <td>
                            <strong>${escapeHtml(item.name)}${item.is_promo ? ' <span class="receipt-promo-tag">PROMO</span>' : ''}</strong>
                            ${item.barcode ? `<small>Barcode: ${escapeHtml(item.barcode)}</small>` : ''}
                            ${Number(item.discount_amount || 0) > 0 ? `<small>Discount: −${money(item.discount_amount)}</small>` : ''}
                        </td>
                        <td>${money(item.promo_unit_price ?? item.unit_price)}</td>
                        <td>×${Number(item.quantity)}</td>
                        <td>${money(item.line_total)}</td>
                    </tr>
                `).join('');

                return `
                    <article class="receipt-paper">
                        <header class="receipt-paper-header">
                            <h3>${escapeHtml(receipt.store_name || receipt.store || 'QuickScan POS')}</h3>
                            ${receipt.store_address ? `<p>${escapeHtml(receipt.store_address)}</p>` : ''}
                            <h4>Sales receipt</h4>
                        </header>
                        <dl class="receipt-paper-details">${detailMarkup}</dl>
                        <div class="receipt-paper-table-wrap">
                            <table class="receipt-paper-table">
                                <colgroup><col class="receipt-column-description"><col class="receipt-column-rate"><col class="receipt-column-quantity"><col class="receipt-column-amount"></colgroup>
                                <thead><tr><th>Description</th><th>Rate</th><th>Qty</th><th>Amount</th></tr></thead>
                                <tbody>${itemMarkup}</tbody>
                                <tfoot>
                                    <tr><th colspan="3">Items subtotal</th><td>${money(receipt.subtotal)}</td></tr>
                                    <tr><th colspan="3">Tax</th><td>${money(receipt.tax)}</td></tr>
                                    <tr><th colspan="3">Discount</th><td>${money(receipt.discount)}</td></tr>
                                    <tr class="receipt-paper-total"><th colspan="3">Total</th><td>${money(receipt.total)}</td></tr>
                                </tfoot>
                            </table>
                        </div>
                        <p class="receipt-paper-thanks">Thank you for shopping with us.</p>
                    </article>
                `;
            }
            function setPrinterStatus(message, isError = false) {
                if (!printerStatus) return;
                printerStatus.textContent = message;
                printerStatus.classList.toggle('is-error', isError);
                printerStatus.classList.toggle('is-success', !isError);
            }
            function setPrinterConnection(label, isConnected = false) {
                setTextContent(printerConnectionLabel, label);
                printerConnectionBadge?.classList.toggle('is-connected', isConnected);
            }
            function showRegisterFeedback(text, isError = false) {
                const feedback = document.getElementById('register-feedback');
                if (feedback) {
                    feedback.textContent = text;
                    feedback.className = 'register-feedback' + (isError ? ' is-error' : ' is-success');
                    feedback.hidden = false;
                }
                inform(text, isError);
            }
            function renderScanReports(reports, todayCount) {
                scanReports = reports;
                document.getElementById('header-scan-count').textContent = String(todayCount);
                document.getElementById('report-scan-count').textContent = String(todayCount);
                document.getElementById('report-today-total').textContent = String(todayCount);
                const list = document.getElementById('scan-report-list');
                if (!reports.length) {
                    list.innerHTML = '<div class="scan-report-empty"><span aria-hidden="true">⌁</span><strong>No customer scans yet</strong><p>Accepted customer checkout QR codes will appear here.</p></div>';
                    return;
                }
                list.innerHTML = reports.map(scan => `
                    <article class="scan-report-row">
                        <div class="scan-report-avatar" aria-hidden="true">${escapeHtml((scan.customer || '?').trim().charAt(0).toUpperCase())}</div>
                        <div class="scan-report-customer">
                            ${scan.delete_url && scan.activity_url
                                ? `<button class="scan-report-customer-action" type="button" data-scan-customer="${escapeHtml(scan.customer)}" data-scan-token="${escapeHtml(scan.token)}" data-scan-activity-url="${escapeHtml(scan.activity_url)}" data-scan-delete-url="${escapeHtml(scan.delete_url)}"><strong>${escapeHtml(scan.customer)}</strong></button>`
                                : scan.activity_url
                                ? `<a class="scan-report-customer-link" href="${escapeHtml(scan.activity_url)}" aria-label="View ${escapeHtml(scan.customer)} customer activity"><strong>${escapeHtml(scan.customer)}</strong></a>`
                                : `<strong>${escapeHtml(scan.customer)}</strong>`}
                            <span>${escapeHtml(scan.token)} · ${Number(scan.item_count)} ${Number(scan.item_count) === 1 ? 'item' : 'items'}</span>
                        </div>
                        <div class="scan-report-meta">
                            <span class="scan-status ${scan.status === 'PAID' ? 'is-paid' : ''}">${escapeHtml(scan.status)}</span>
                            <time>${escapeHtml(scan.scanned_at)}</time>
                        </div>
                        <div class="scan-report-total">${scan.total === null ? '—' : money(scan.total)}</div>
                        ${scan.delete_url && scan.activity_url
                            ? `<button class="scan-report-open scan-report-open-action" type="button" aria-label="Manage ${escapeHtml(scan.customer)} checkout cart" data-scan-customer="${escapeHtml(scan.customer)}" data-scan-token="${escapeHtml(scan.token)}" data-scan-activity-url="${escapeHtml(scan.activity_url)}" data-scan-delete-url="${escapeHtml(scan.delete_url)}">↗</button>`
                            : scan.activity_url
                            ? `<a class="scan-report-open" href="${escapeHtml(scan.activity_url)}" aria-label="View ${escapeHtml(scan.customer)} customer activity">↗</a>`
                            : '<span class="scan-report-open-placeholder"></span>'}
                    </article>
                `).join('');
            }
            document.getElementById('scan-report-list').addEventListener('click', event => {
                const customerAction = event.target.closest('.scan-report-customer-action, .scan-report-open-action');
                if (!customerAction) return;
                scanCartActionsDescription.textContent = customerAction.dataset.scanCustomer + ' · ' + customerAction.dataset.scanToken;
                scanCartViewLink.href = customerAction.dataset.scanActivityUrl;
                scanCartDeleteButton.dataset.deleteUrl = customerAction.dataset.scanDeleteUrl;
                scanCartActionsStatus.hidden = true;
                scanCartActionsStatus.textContent = '';
                scanCartActionsDialog.showModal();
            });
            document.getElementById('scan-cart-actions-close').addEventListener('click', () => scanCartActionsDialog.close());
            scanCartActionsDialog.addEventListener('click', event => {
                if (event.target === scanCartActionsDialog) scanCartActionsDialog.close();
            });
            scanCartDeleteButton.addEventListener('click', async () => {
                if (!window.confirm('Authorize deletion of this ready-for-checkout cart and all its items? The customer phone will be notified and this cannot be undone.')) return;
                scanCartDeleteButton.disabled = true;
                try {
                    const result = await request(scanCartDeleteButton.dataset.deleteUrl, 'DELETE');
                    scanCartActionsDialog.close();
                    if (result.cashier_cart_cleared) {
                        const currentCart = await request(@json(route('pos.cart.contents')));
                        renderCart(currentCart.cart);
                        inform('Customer cart deleted. Your register cart has been cleared.');
                    }
                    await refreshScanReport();
                } catch (error) {
                    scanCartActionsStatus.textContent = error.message || 'The customer cart could not be deleted.';
                    scanCartActionsStatus.hidden = false;
                } finally {
                    scanCartDeleteButton.disabled = false;
                }
            });
            async function refreshScanReport() {
                const result = await request(scanReportUrl);
                renderScanReports(result.scans, result.today_count);
                document.getElementById('report-refresh-status').textContent = 'Updated just now';
            }
            async function stopCustomerQrCamera() {
                if (customerQrScanner) {
                    const scanner = customerQrScanner;
                    customerQrScanner = null;
                    try {
                        await scanner.stop();
                        scanner.clear();
                    } catch (error) {
                        inform(error.message || 'The camera could not be closed.', true);
                        return false;
                    }
                }
                if (customerQrDialog.open) customerQrDialog.close();
                return true;
            }
            async function acceptScannedCode(code) {
                const now = Date.now();
                if (customerQrScanInProgress || (code === lastCustomerQrCode && now - lastCustomerQrAt < 2000)) return;
                lastCustomerQrCode = code;
                lastCustomerQrAt = now;
                customerQrScanInProgress = true;
                customerQrStatus.textContent = 'Code detected. Adding item or loading cart…';
                try {
                    const result = await request(@json(route('pos.scan')), 'POST', { code });
                    renderCart(result.cart);
                    await stopCustomerQrCamera();
                    customerQrStatus.textContent = result.customer_cart_token
                        ? 'Customer cart loaded.'
                        : (result.message || 'Product added to the cart.');
                    showRegisterFeedback(result.customer_cart_token
                        ? 'Loaded customer cart for ' + (result.customer_name || 'customer') + '. Review the cart and complete payment when ready.'
                        : (result.message || 'Product added to the cart.'));
                    if (cart?.verification_code) startPhoneStatusPolling(cart.verification_code);
                    if (activeCashierView === 'scan-report') refreshActiveReport();
                } catch (error) {
                    customerQrStatus.textContent = error.message || 'Could not read this code. Try manual entry.';
                    showRegisterFeedback(customerQrStatus.textContent, true);
                } finally {
                    customerQrScanInProgress = false;
                }
            }
            async function startCodeCamera(mode, statusText) {
                if (customerQrDialog.open) return;
                if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
                    showRegisterFeedback('Camera access requires HTTPS. Open this page using the forwarded HTTPS URL or localhost.', true);
                    return;
                }
                if (!window.Html5Qrcode || !window.Html5QrcodeSupportedFormats) {
                    showRegisterFeedback('Camera scanner could not load. Enter a product barcode or customer cart code manually.', true);
                    return;
                }
                const formats = mode === 'qr'
                    ? [Html5QrcodeSupportedFormats.QR_CODE]
                    : [
                        Html5QrcodeSupportedFormats.EAN_13,
                        Html5QrcodeSupportedFormats.EAN_8,
                        Html5QrcodeSupportedFormats.UPC_A,
                        Html5QrcodeSupportedFormats.UPC_E,
                        Html5QrcodeSupportedFormats.CODE_128,
                        Html5QrcodeSupportedFormats.CODE_39,
                        Html5QrcodeSupportedFormats.QR_CODE,
                    ];
                customerQrStatus.textContent = statusText;
                try {
                    customerQrDialog.showModal();
                    customerQrScanner = new Html5Qrcode(customerQrReader.id || 'customer-qr-reader');
                    await customerQrScanner.start(
                        { facingMode: 'environment' },
                        {
                            fps: 15,
                            qrbox: (viewfinderWidth, viewfinderHeight) => {
                                const size = Math.min(Math.floor(viewfinderWidth * 0.9), Math.floor(viewfinderHeight * 0.75), 720);
                                return { width: size, height: size };
                            },
                            formatsToSupport: formats,
                        },
                        code => acceptScannedCode(code),
                        () => {},
                    );
                } catch (error) {
                    const detail = error && error.message ? error.message : String(error || '');
                    if (error?.name === 'NotAllowedError' || /permission denied|not allowed/i.test(detail)) {
                        customerQrStatus.textContent = 'Camera permission was denied. Allow camera access for this site, or enter the code manually.';
                    } else if (error?.name === 'NotFoundError') {
                        customerQrStatus.textContent = 'No camera was found. Enter the barcode or cart code manually.';
                    } else if (error?.name === 'NotReadableError') {
                        customerQrStatus.textContent = 'The camera could not start. Close other apps using it and try again.';
                    } else {
                        customerQrStatus.textContent = detail || 'Camera unavailable. Enter the code manually or retry.';
                    }
                    showRegisterFeedback(customerQrStatus.textContent, true);
                    if (customerQrScanner) {
                        customerQrScanner.clear();
                        customerQrScanner = null;
                    }
                }
            }
            document.getElementById('scan-customer-qr').addEventListener('click', () => startCodeCamera(
                'qr',
                "Point the camera at the customer's checkout QR code.",
            ));
            document.getElementById('scan-product-code').addEventListener('click', () => startCodeCamera(
                'any',
                'Scan a product barcode or customer cart QR. Manual code entry is also available.',
            ));
            document.getElementById('mobile-scan-code').addEventListener('click', () => {
                showCashierView('catalog');
                startCodeCamera('any', 'Scan a product barcode or customer cart QR.');
            });
            document.getElementById('stop-customer-qr').addEventListener('click', () => {
                stopCustomerQrCamera();
            });
            customerQrDialog.addEventListener('cancel', event => {
                event.preventDefault();
                stopCustomerQrCamera();
            });
            customerQrDialog.addEventListener('click', event => {
                if (event.target === customerQrDialog) stopCustomerQrCamera();
            });
            window.addEventListener('pagehide', () => {
                if (customerQrScanner) customerQrScanner.stop();
            });
            function renderSalesReport(report) {
                document.getElementById('sales-total').textContent = money(report.revenue);
                if (report.date === todaySalesDate) {
                    updateHeaderSalesTotal(report.revenue, 'Today’s sales total synced from the sales report.');
                }
                document.getElementById('sales-count').textContent = String(report.transaction_count);
                document.getElementById('sales-cash').textContent = money(report.cash_sales);
                document.getElementById('sales-digital').textContent = money(report.digital_sales);
                const list = document.getElementById('sales-transaction-list');
                if (!report.transactions.length) {
                    list.innerHTML = '<div class="sales-report-empty"><span aria-hidden="true">₱</span><strong>No transactions for this date</strong><p>Completed sales from your register will appear here.</p></div>';
                    return;
                }
                list.innerHTML = report.transactions.map(sale => `
                    <article class="sales-transaction-row ${sale.status === 'VOIDED' ? 'is-voided' : ''}">
                        <span class="sales-transaction-id">#${Number(sale.id)}</span>
                        <div class="sales-transaction-customer">
                            <strong>${escapeHtml(sale.customer || 'Walk-in customer')}</strong>
                            <span>${Number(sale.item_count)} ${Number(sale.item_count) === 1 ? 'item' : 'items'} · ${escapeHtml(sale.created_at)}</span>
                        </div>
                        <span class="sales-method">${escapeHtml(sale.payment_method)}</span>
                        <span class="sales-transaction-status">${escapeHtml(sale.status)}</span>
                        <strong class="sales-transaction-total">${money(sale.total)}</strong>
                        <a class="sales-receipt-link" href="${escapeHtml(sale.receipt_url)}" aria-label="View receipt for sale ${Number(sale.id)}">↗</a>
                    </article>
                `).join('');
            }
            function setHeaderSalesSyncStatus(message, isError = false) {
                const status = document.getElementById('header-sales-sync-status');
                const indicator = document.getElementById('header-sales-sync-indicator');
                const button = document.getElementById('today-sales-button');
                if (status) status.textContent = message;
                if (indicator) indicator.classList.toggle('is-error', isError);
                if (button) button.title = isError ? message : 'Today’s cashier sales update automatically.';
            }
            function updateHeaderSalesTotal(revenue, statusMessage) {
                const formattedTotal = money(revenue);
                const total = document.getElementById('header-sales-total');
                const button = document.getElementById('today-sales-button');
                if (total) total.textContent = formattedTotal;
                if (button) button.setAttribute('aria-label', "Today's sales total: " + formattedTotal);
                setHeaderSalesSyncStatus(statusMessage);
            }
            async function refreshHeaderSalesTotal() {
                if (headerSalesRefreshInProgress) {
                    headerSalesRefreshPending = true;
                    return;
                }
                headerSalesRefreshInProgress = true;
                try {
                    const summary = await request(salesSummaryUrl);
                    updateHeaderSalesTotal(summary.revenue, 'Today’s sales total synced just now.');
                } catch (summaryError) {
                    try {
                        const report = await request(salesReportUrl + '?date=' + encodeURIComponent(todaySalesDate));
                        updateHeaderSalesTotal(report.revenue, 'Today’s sales total synced from the sales report.');
                    } catch (reportError) {
                        setHeaderSalesSyncStatus(
                            'Could not sync today’s sales total. Showing the last available amount. '
                                + (summaryError.message || '') + ' ' + (reportError.message || ''),
                            true,
                        );
                    }
                } finally {
                    headerSalesRefreshInProgress = false;
                    if (headerSalesRefreshPending) {
                        headerSalesRefreshPending = false;
                        refreshHeaderSalesTotal();
                    }
                }
            }
            function scheduleHeaderSalesRefresh() {
                if (headerSalesPollTimer) window.clearTimeout(headerSalesPollTimer);
                if (document.visibilityState !== 'visible') return;
                headerSalesPollTimer = window.setTimeout(async () => {
                    headerSalesPollTimer = null;
                    await refreshHeaderSalesTotal();
                    scheduleHeaderSalesRefresh();
                }, 15000);
            }
            async function refreshSalesReport() {
                const state = document.getElementById('sales-report-state');
                state.textContent = 'Refreshing…';
                try {
                    const date = document.getElementById('sales-report-date').value;
                    const result = await request(salesReportUrl + '?date=' + encodeURIComponent(date));
                    renderSalesReport(result);
                    state.textContent = 'Updated just now';
                } catch (error) {
                    state.textContent = error.message || 'Unable to refresh sales report';
                    throw error;
                }
            }
            async function loadCompleteSalesReport() {
                const date = document.getElementById('sales-report-date').value;
                return request(salesReportUrl + '?date=' + encodeURIComponent(date) + '&complete=1');
            }
            async function printCompleteSalesReportToBluetooth() {
                const button = document.getElementById('print-sales-report');
                const status = document.getElementById('sales-report-print-status');
                button.disabled = true;
                status.textContent = 'Connecting to the Bluetooth printer…';
                try {
                    setPrinterConnection('Connecting…');
                    await findBluetoothPrinter();
                    setPrinterConnection(printerDevice.name || 'Bluetooth printer connected', true);
                    status.textContent = 'Loading complete sales report…';
                    const report = await loadCompleteSalesReport();
                    status.textContent = 'Sending ' + report.transactions.length + ' transactions to '
                        + (printerDevice.name || 'the printer') + '…';
                    await writeBluetoothBytes(makeSalesReportBytes(report));
                    status.textContent = 'Complete sales report sent to ' + (printerDevice.name || 'the printer') + '.';
                } catch (error) {
                    if (!printerDevice?.gatt?.connected) setPrinterConnection('No printer connected');
                    status.textContent = error.message || 'The complete sales report could not be printed.';
                } finally {
                    button.disabled = false;
                }
            }
            function browserPrintSalesReport() {
                const printWindow = window.open('', '_blank');
                const status = document.getElementById('sales-report-print-status');
                if (!printWindow) {
                    status.textContent = 'Allow pop-ups to open the printable sales report.';
                    return;
                }

                status.textContent = 'Preparing complete sales report…';
                loadCompleteSalesReport().then(report => {
                    const rows = report.transactions.map(sale => `
                        <tr>
                            <td>#${Number(sale.id)}</td>
                            <td>${escapeHtml(sale.created_at)}</td>
                            <td>${escapeHtml(sale.customer || 'Walk-in customer')}</td>
                            <td>${Number(sale.item_count)}</td>
                            <td>${escapeHtml(sale.payment_method)}</td>
                            <td>${escapeHtml(sale.status)}</td>
                            <td>${escapeHtml(sale.payment_reference || '—')}</td>
                            <td class="amount">${money(sale.total)}</td>
                        </tr>
                    `).join('');
                    printWindow.document.open();
                    printWindow.document.write(`<!doctype html>
                        <html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
                        <title>Cashier Sales Report · ${escapeHtml(report.date)}</title>
                        <style>
                            :root{font-family:Arial,Helvetica,sans-serif;color:#17212b;font-size:12px}
                            *{box-sizing:border-box}body{margin:0 auto;max-width:1100px;padding:32px}
                            header{border-bottom:2px solid #0f766e;margin-bottom:22px;padding-bottom:14px}
                            .brand{color:#0f766e;font-size:11px;font-weight:800;letter-spacing:.14em;text-transform:uppercase}
                            h1{font-size:26px;letter-spacing:-.03em;margin:8px 0 4px}header p{color:#64748b;margin:0}
                            .summary{display:grid;gap:10px;grid-template-columns:repeat(4,1fr);margin:18px 0 26px}
                            .metric{border:1px solid #dbe5e3;border-radius:8px;padding:12px}
                            .metric span{color:#64748b;display:block;font-size:10px;margin-bottom:5px}
                            .metric strong{font-size:17px;font-variant-numeric:tabular-nums}
                            h2{font-size:15px;margin:0 0 10px}
                            table{border-collapse:collapse;table-layout:auto;width:100%}
                            th,td{border-bottom:1px solid #dbe5e3;padding:8px 7px;text-align:left;vertical-align:top}
                            th{background:#f0f7f6;color:#38545a;font-size:9px;letter-spacing:.04em;text-transform:uppercase}
                            tbody tr:nth-child(even){background:#fafcfc}.amount{text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums}
                            footer{border-top:1px solid #dbe5e3;color:#64748b;font-size:10px;margin-top:18px;padding-top:10px}
                            @page{size:A4 landscape;margin:12mm}
                            @media print{body{max-width:none;padding:0}thead{display:table-header-group}tr{break-inside:avoid}}
                            @media screen{body{padding:32px}}
                        </style></head><body>
                        <header><span class="brand">${escapeHtml(report.store_name || 'QuickScan POS')}</span><h1>Cashier Sales Report</h1>
                        <p>${escapeHtml(report.store_address || '')}</p>
                        <p>Business date: ${escapeHtml(report.date)} · Cashier: ${escapeHtml(report.cashier || 'Cashier')}</p></header>
                        <section class="summary">
                            <div class="metric"><span>Net completed sales</span><strong>${money(report.revenue)}</strong></div>
                            <div class="metric"><span>Completed transactions</span><strong>${Number(report.transaction_count)}</strong></div>
                            <div class="metric"><span>Cash sales</span><strong>${money(report.cash_sales)}</strong></div>
                            <div class="metric"><span>Digital / card sales</span><strong>${money(report.digital_sales)}</strong></div>
                        </section>
                        <h2>All transactions (${report.transactions.length})</h2>
                        <table><thead><tr><th>Sale</th><th>Time</th><th>Customer</th><th>Items</th><th>Payment</th><th>Status</th><th>Reference</th><th class="amount">Total</th></tr></thead>
                        <tbody>${rows || '<tr><td colspan="8">No transactions for this date.</td></tr>'}</tbody></table>
                        <footer>Generated by QuickScan POS · ${new Date().toLocaleString()}</footer>
                        </body></html>`);
                    printWindow.document.close();
                    status.textContent = 'Complete report ready to print.';
                    printWindow.focus();
                    printWindow.setTimeout(() => printWindow.print(), 250);
                }).catch(error => {
                    printWindow.close();
                    status.textContent = error.message || 'The complete sales report could not be prepared.';
                });
            }
            async function refreshActiveReport() {
                if (reportPollInProgress || !['scan-report', 'sales-report'].includes(activeCashierView)) return;
                reportPollInProgress = true;
                try {
                    if (activeCashierView === 'scan-report') await refreshScanReport();
                    else await refreshSalesReport();
                } catch (error) {
                    if (activeCashierView === 'scan-report') {
                        document.getElementById('report-refresh-status').textContent = 'Unable to refresh the scan report';
                    }
                } finally {
                    reportPollInProgress = false;
                }
            }
            function scheduleReportRefresh() {
                if (reportPollTimer) window.clearTimeout(reportPollTimer);
                if (document.visibilityState !== 'visible' || !['scan-report', 'sales-report'].includes(activeCashierView)) return;
                reportPollTimer = window.setTimeout(async () => {
                    reportPollTimer = null;
                    await refreshActiveReport();
                    scheduleReportRefresh();
                }, window.Echo ? 15000 : 1000);
            }
            function showCashierView(viewName) {
                activeCashierView = viewName;
                document.querySelector('.cashier-app').classList.toggle('mobile-cart-focus', false);
                document.querySelector('.cashier-app').classList.toggle('mobile-report-focus', viewName !== 'catalog');
                document.getElementById('show-mobile-cart').classList.remove('is-selected');
                const showReport = viewName === 'scan-report';
                const showSales = viewName === 'sales-report';
                document.getElementById('catalog-view').hidden = showReport || showSales;
                document.getElementById('scan-report-view').hidden = !showReport;
                document.getElementById('sales-report-view').hidden = !showSales;
                document.querySelectorAll('.catalog-view-tab').forEach(tab => {
                    const selected = tab.dataset.cashierView === viewName;
                    tab.classList.toggle('is-active', selected);
                    tab.setAttribute('aria-selected', String(selected));
                });
                document.querySelectorAll('.tray-action[data-cashier-view]').forEach(button => {
                    button.classList.toggle('is-selected', button.dataset.cashierView === viewName);
                });
                if (showReport || showSales) refreshActiveReport();
                scheduleReportRefresh();
            }
            let inventoryRefreshPending = false;
            window.Echo?.private('pos-sync').listen('.pos.sync', event => {
                if (event.resource === 'sale') refreshHeaderSalesTotal();
                if (
                    activeCashierView === 'scan-report'
                    && ['cart', 'scan'].includes(event.resource)
                ) refreshActiveReport();
                if (
                    activeCashierView === 'sales-report'
                    && ['sale', 'shift'].includes(event.resource)
                ) refreshActiveReport();
                if (event.resource === 'product') {
                    if (paymentDialog.open) inventoryRefreshPending = true;
                    else window.location.reload();
                }
            });
            paymentDialog.addEventListener('close', () => {
                if (inventoryRefreshPending) window.location.reload();
            });
            function paymentTotals() {
                const items = Array.isArray(cart?.items) ? cart.items : [];
                if (!items.length) return { subtotal: 0, total: 0, discount: 0, tax: 0 };

                const vatDivider = 1 + Number(vatRate || 0) / 100;
                const sumItemCents = field => items.reduce(
                    (sum, item) => sum + Math.round(Number(item[field] || 0) * 100),
                    0,
                );
                const subtotalCents = items.reduce((sum, item) => {
                    const base = Number(item.unit_price || 0) * Number(item.quantity || 0) / vatDivider;
                    return sum + Math.round(base * 100);
                }, 0);
                const subtotal = subtotalCents / 100;
                return {
                    subtotal: Math.max(0, Math.round(subtotal * 100) / 100),
                    total: Math.max(0, sumItemCents('line_total') / 100),
                    discount: Math.max(0, sumItemCents('discount_amount') / 100),
                    tax: Math.max(0, sumItemCents('tax_amount') / 100),
                };
            }
            function renderPaymentSummary(totals) {
                setTextContent(document.getElementById('payment-button-total'), money(totals.total));
                setTextContent(document.getElementById('cart-subtotal'), money(totals.subtotal));
                setTextContent(document.getElementById('cart-discount'), '−' + money(totals.discount));
                setTextContent(document.getElementById('cart-tax'), money(totals.tax));
                setTextContent(document.getElementById('cart-total'), money(totals.total));
                setTextContent(document.getElementById('payment-total'), totals.total.toFixed(2));
                setTextContent(document.getElementById('payment-dialog-total'), money(totals.total));
                setTextContent(document.getElementById('payment-dialog-subtotal'), money(totals.subtotal));
                setTextContent(document.getElementById('payment-dialog-discount'), '−' + money(totals.discount));
                setTextContent(document.getElementById('payment-dialog-tax'), money(totals.tax));
            }
            function updateCashChange() {
                if (!cashReceivedInput || !cashChange) return;

                const cashValue = cashReceivedInput.value.trim();
                if (!cashValue) {
                    cashChange.textContent = 'Enter the amount received.';
                    return;
                }

                const cashCents = Math.round(Number(cashValue) * 100);
                const dueCents = Math.round(paymentTotals().total * 100);
                cashChange.textContent = cashCents >= dueCents
                    ? 'Change: ' + money((cashCents - dueCents) / 100)
                    : 'Amount still needed: ' + money((dueCents - cashCents) / 100);
            }
            function updatePaymentState() {
                const totals = paymentTotals();
                const due = totals.total;
                const button = document.getElementById('complete-sale');
                if (!button) return;

                if (completedSale) {
                    setTextContent(document.getElementById('payment-dialog-total'), money(completedSale.receipt.total));
                    setTextContent(document.getElementById('payment-dialog-subtotal'), money(completedSale.receipt.subtotal));
                    setTextContent(document.getElementById('payment-dialog-discount'), '−' + money(completedSale.receipt.discount));
                    setTextContent(document.getElementById('payment-dialog-tax'), money(completedSale.receipt.tax));
                    paymentDialog.classList.add('is-receipt-preview');
                    setTextContent(document.getElementById('payment-dialog-title'), 'Smart Preview');
                    const previewSubtitle = document.getElementById('receipt-preview-subtitle');
                    if (previewSubtitle) previewSubtitle.hidden = false;
                    const printerHeader = document.getElementById('receipt-printer-header');
                    if (printerHeader) printerHeader.hidden = false;
                    const backToCheckout = document.getElementById('back-to-checkout');
                    if (backToCheckout) backToCheckout.hidden = false;
                    const paymentOptions = document.querySelector('.payment-options');
                    if (paymentOptions) paymentOptions.hidden = true;
                    const cashFields = document.getElementById('cash-payment-fields');
                    if (cashFields) cashFields.hidden = true;
                    const walletFields = document.getElementById('wallet-payment-fields');
                    if (walletFields) walletFields.hidden = true;
                    if (paymentError) paymentError.hidden = true;
                    const paymentSuccess = document.getElementById('payment-success');
                    const receiptPreview = document.getElementById('receipt-preview-content');
                    if (receiptPreview) receiptPreview.innerHTML = renderReceiptPreview(completedSale.receipt);
                    const fullReceiptLink = document.getElementById('open-full-receipt');
                    if (fullReceiptLink) fullReceiptLink.href = completedSale.receipt_url;
                    if (paymentSuccess) paymentSuccess.hidden = false;
                    const printerConnected = Boolean(printerDevice?.gatt?.connected && printerCharacteristic);
                    setPrinterConnection(
                        printerConnected ? (printerDevice.name || 'Bluetooth printer connected') : 'No printer connected',
                        printerConnected,
                    );
                    setPrinterStatus('Use the printer button to connect, or print to choose a Bluetooth printer.');
                    button.disabled = false;
                    button.textContent = 'Print receipt';
                    button.setAttribute('aria-busy', 'false');
                    const emptyMessage = document.getElementById('payment-empty-message');
                    if (emptyMessage) emptyMessage.hidden = true;
                    return;
                }
                renderPaymentSummary(totals);
                updateCashChange();
                button.disabled = !cart?.items?.length || submitting;
                button.textContent = submitting ? 'Processing payment…' : 'Complete payment · ₱' + due.toFixed(2);
                button.setAttribute('aria-busy', String(submitting));
                const emptyMessage = document.getElementById('payment-empty-message');
                if (emptyMessage) emptyMessage.hidden = Boolean(cart?.items?.length);
            }
            function renderCart(nextCart) {
                cart = nextCart;
                const cartScrollTop = cartLines.scrollTop;
                if (completedSale && cart.items?.length) {
                    completedSale = null;
                    paymentDialog.classList.remove('is-receipt-preview');
                    setTextContent(document.getElementById('payment-dialog-title'), 'Choose payment method');
                    const previewSubtitle = document.getElementById('receipt-preview-subtitle');
                    if (previewSubtitle) previewSubtitle.hidden = true;
                    const printerHeader = document.getElementById('receipt-printer-header');
                    if (printerHeader) printerHeader.hidden = true;
                    const backToCheckout = document.getElementById('back-to-checkout');
                    if (backToCheckout) backToCheckout.hidden = true;
                    const paymentOptions = document.querySelector('.payment-options');
                    if (paymentOptions) paymentOptions.hidden = false;
                    const cashFields = document.getElementById('cash-payment-fields');
                    if (cashFields) cashFields.hidden = paymentMethod !== 'cash';
                    const walletFields = document.getElementById('wallet-payment-fields');
                    if (walletFields) walletFields.hidden = !['gcash', 'maya'].includes(paymentMethod);
                    const paymentSuccess = document.getElementById('payment-success');
                    if (paymentSuccess) paymentSuccess.hidden = true;
                }
                const items = cart.items || [];
                emptyState.hidden = items.length > 0;
                cartLines.hidden = items.length === 0;
                cartLines.innerHTML = items.map(item => `
                    <article class="cart-line">
                        <div class="cart-line-main">
                            <strong>${escapeHtml(item.name)}${item.is_promo ? ' <span class="promo-badge">PROMO</span>' : ''}</strong>
                            <small>${escapeHtml(item.barcode)} · ${money(item.unit_price)} each</small>
                            <div class="cart-line-controls">
                                <button type="button" class="quantity-button" data-action="minus" data-id="${item.product_id}" aria-label="Decrease quantity">−</button>
                                <span>${item.quantity}</span>
                                <button type="button" class="quantity-button" data-action="plus" data-id="${item.product_id}" aria-label="Increase quantity">+</button>
                                <button type="button" class="remove-line" data-id="${item.product_id}">Remove</button>
                            </div>
                            ${Number(item.discount_amount || 0) > 0 ? `<small class="cart-line-discount-applied">Savings on this item: −${money(item.discount_amount)}</small>` : ''}
                            <div class="cart-line-discount">
                                <label>
                                    <span>Discount type</span>
                                    <select class="line-discount-type" data-id="${item.product_id}">
                                        <option value="" ${!item.discount_type ? 'selected' : ''}>None</option>
                                        <option value="manual" ${item.discount_type === 'manual' ? 'selected' : ''}>Manual</option>
                                        <option value="store" ${item.discount_type === 'store' ? 'selected' : ''} ${cart.customer_id ? '' : 'disabled'}>Store / loyalty</option>
                                    </select>
                                </label>
                                <label>
                                    <span>Discount unit</span>
                                    <select class="line-discount-mode" data-id="${item.product_id}" ${item.discount_type ? '' : 'disabled'}>
                                        <option value="percent" ${(item.discount_mode || 'percent') === 'percent' ? 'selected' : ''}>Percent (%)</option>
                                        <option value="amount" ${item.discount_mode === 'amount' ? 'selected' : ''} ${item.discount_type === 'store' ? 'disabled' : ''}>Amount per unit (₱)</option>
                                    </select>
                                </label>
                                <label>
                                    <span>Discount value</span>
                                    <input class="line-discount-value" data-id="${item.product_id}" type="number" min="0" max="${item.discount_mode === 'amount' ? Number(item.unit_price) : 100}" step="0.01" value="${Number(item.discount_value ?? item.discount_percent ?? 0)}" ${item.discount_type ? '' : 'disabled'} aria-label="Discount value for ${escapeHtml(item.name)}">
                                </label>
                                <label>
                                    <span>Set promo unit price</span>
                                    <input class="line-promo-price" data-id="${item.product_id}" type="number" min="0" step="0.01" value="${item.promo_price ?? ''}" placeholder="Optional">
                                </label>
                            </div>
                            ${item.senior_pwd_eligible ? '<small class="cart-item-eligibility">Senior/PWD eligible</small>' : ''}
                        </div>
                        <strong class="cart-line-total">${money(item.line_total)}</strong>
                    </article>
                `).join('');
                cartLines.scrollTop = cartScrollTop;
                document.getElementById('cart-item-count').textContent = String(items.reduce((count, item) => count + Number(item.quantity), 0));
                const totals = paymentTotals();
                renderPaymentSummary(totals);
                document.getElementById('register-customer-info').innerHTML = cart.customer_id
                    ? `<strong>${escapeHtml(cart.customer_name || 'Selected customer')}</strong>${cart.customer_discount_id_type
                        ? `<br>${escapeHtml(String(cart.customer_discount_id_type).toUpperCase())} ID: ${escapeHtml(cart.customer_discount_id_number || 'not recorded')}`
                        : ''}${cart.customer_store_discount_reminder
                        ? '<br><span>Usually requests a store discount</span>'
                        : ''}<br>Store discount quota: ${money(cart.monthly_discount_used || 0)} used · ${money(cart.monthly_discount_remaining || 0)} remaining`
                    : (cart.customer_cart_token && cart.customer_name
                        ? `Scan &amp; Go: ${escapeHtml(cart.customer_name)}`
                        : 'Guest checkout');
                const customerIsLocked = Boolean(cart.customer_cart_token && cart.customer_id);
                document.getElementById('clear-register-customer').hidden = !cart.customer_id || customerIsLocked;
                document.getElementById('clear-register-customer').disabled = customerIsLocked;
                if (cart.customer_id) customerResults.value = String(cart.customer_id);
                const discountHint = document.getElementById('register-discount-hint');
                if (discountHint) discountHint.hidden = Boolean(cart.customer_id);
                document.querySelectorAll('.line-discount-mode').forEach(select => {
                    const item = items.find(line => Number(line.product_id) === Number(select.dataset.id));
                    select.disabled = !item?.discount_type;
                    const amountOption = select.querySelector('option[value="amount"]');
                    amountOption.disabled = item?.discount_type === 'store';
                    if (item?.discount_type === 'store' && select.value === 'amount') {
                        select.value = 'percent';
                    }
                });
                document.querySelectorAll('.line-discount-value').forEach(input => {
                    const item = items.find(line => Number(line.product_id) === Number(input.dataset.id));
                    input.disabled = !item?.discount_type;
                    input.max = item?.discount_mode === 'amount' ? Number(item.unit_price) : 100;
                });
                updatePaymentState();
            }
            async function refreshCart() {
                const result = await request(@json(route('pos.cart.contents')));
                renderCart(result.cart);
            }
            async function setQuantity(productId, quantity, trigger = null) {
                const item = cart?.items?.find(line => Number(line.product_id) === Number(productId));
                if (!item) return;
                await updateLine(item, quantity, {}, trigger);
            }
            async function updateLine(item, quantity, overrides = {}, trigger = null) {
                const row = trigger?.closest('.cart-line')
                    || Array.from(cartLines.querySelectorAll('.cart-line'))
                        .find(line => line.querySelector('[data-id]')?.dataset.id === String(item.product_id));
                const controls = row ? Array.from(row.querySelectorAll('button, select, input')) : [];
                const previousDisabledStates = controls.map(control => control.disabled);
                if (row) row.setAttribute('aria-busy', 'true');
                controls.forEach(control => {
                    control.disabled = true;
                });

                try {
                    const result = await request(@json(route('pos.cart.update')), 'POST', {
                        product_id: Number(item.product_id),
                        quantity: Number(quantity),
                        discount_type: Object.prototype.hasOwnProperty.call(overrides, 'discount_type')
                            ? overrides.discount_type
                            : (item.discount_type || null),
                        discount_mode: Object.prototype.hasOwnProperty.call(overrides, 'discount_mode')
                            ? overrides.discount_mode
                            : (item.discount_mode || 'percent'),
                        discount_value: Object.prototype.hasOwnProperty.call(overrides, 'discount_value')
                            ? Number(overrides.discount_value || 0)
                            : Number(item.discount_value ?? item.discount_percent ?? 0),
                        discount_percent: Object.prototype.hasOwnProperty.call(overrides, 'discount_percent')
                            ? Number(overrides.discount_percent || 0)
                            : Number(item.discount_percent || 0),
                        promo_price: Object.prototype.hasOwnProperty.call(overrides, 'promo_price')
                            ? overrides.promo_price
                            : (item.promo_price ?? null),
                    });
                    if (cart?.customer_cart_token) {
                        document.getElementById('cashier-phone-verified').hidden = true;
                    }
                    renderCart(result.cart);
                } catch (error) {
                    showRegisterFeedback(error.message, true);
                } finally {
                    if (row?.isConnected) {
                        row.removeAttribute('aria-busy');
                        controls.forEach((control, index) => {
                            control.disabled = previousDisabledStates[index];
                        });
                    }
                }
            }

            document.querySelectorAll('.add-product-button').forEach(button => {
                button.addEventListener('click', async () => {
                    const productId = Number(button.dataset.productId);
                    const item = cart?.items?.find(line => Number(line.product_id) === productId);
                    const quantity = Number(item?.quantity || 0) + 1;
                    if (quantity > Number(button.dataset.stock)) {
                        inform('This item has reached its available stock limit.', true);
                        return;
                    }
                    const productName = button.closest('.catalog-product')?.querySelector('h2')?.textContent || 'product';
                    const originalLabel = button.innerHTML;
                    button.disabled = true;
                    button.setAttribute('aria-busy', 'true');
                    button.textContent = 'Adding…';
                    try {
                        const result = await request(@json(route('pos.cart.update')), 'POST', {
                            product_id: productId,
                            quantity,
                        });
                        renderCart(result.cart);
                        showRegisterFeedback('Added to cart: ' + productName);
                    } catch (error) {
                        showRegisterFeedback(error.message, true);
                    } finally {
                        button.disabled = false;
                        button.removeAttribute('aria-busy');
                        button.innerHTML = originalLabel;
                    }
                });
            });
            cartLines.addEventListener('click', event => {
                const button = event.target.closest('button[data-id]');
                if (!button || !cart) return;
                const item = cart.items.find(line => Number(line.product_id) === Number(button.dataset.id));
                if (!item) return;
                if (button.classList.contains('remove-line')) {
                    setQuantity(item.product_id, 0, button);
                } else {
                    const nextQuantity = Number(item.quantity) + (button.dataset.action === 'plus' ? 1 : -1);
                    if (nextQuantity < 1 || nextQuantity > Number(item.available_stock)) return;
                    setQuantity(item.product_id, nextQuantity, button);
                }
            });
            cartLines.addEventListener('change', event => {
                const input = event.target.closest('.line-discount-type, .line-discount-mode, .line-discount-value, .line-promo-price');
                if (!input || !cart) return;
                const item = cart.items.find(line => Number(line.product_id) === Number(input.dataset.id));
                if (!item) return;
                const row = input.closest('.cart-line');
                const promoInput = input.classList.contains('line-promo-price');
                const discountType = promoInput && input.value !== ''
                    ? null
                    : row.querySelector('.line-discount-type').value || null;
                let discountMode = row.querySelector('.line-discount-mode').value;
                if (discountType === 'store' && discountMode === 'amount') {
                    discountMode = 'percent';
                }
                const discountValue = Number(row.querySelector('.line-discount-value').value || 0);
                updateLine(item, item.quantity, {
                    discount_type: discountType,
                    discount_mode: discountMode,
                    discount_value: discountValue,
                    discount_percent: discountMode === 'percent' ? discountValue : 0,
                    promo_price: promoInput
                        ? (input.value === '' ? null : Number(input.value))
                        : (discountType ? null : (row.querySelector('.line-promo-price').value === ''
                            ? null
                            : Number(row.querySelector('.line-promo-price').value))),
                }, input);
            });
            const clearCartDialog = document.getElementById('clear-cart-dialog');
            const cashierLogoutDialog = document.getElementById('cashier-logout-dialog');
            document.getElementById('cashier-logout-trigger').addEventListener('click', () => cashierLogoutDialog.showModal());
            document.getElementById('cancel-cashier-logout').addEventListener('click', () => cashierLogoutDialog.close());
            cashierLogoutDialog.addEventListener('click', event => {
                if (event.target === cashierLogoutDialog) cashierLogoutDialog.close();
            });
            document.getElementById('clear-cart').addEventListener('click', async () => {
                if (!cart?.items?.length) return;
                clearCartDialog.showModal();
            });
            document.getElementById('cancel-clear-cart').addEventListener('click', () => clearCartDialog.close());
            document.getElementById('confirm-clear-cart').addEventListener('click', async event => {
                const button = event.currentTarget;
                if (!cart?.items?.length || button.disabled) return;
                button.disabled = true;
                try {
                    for (const item of [...cart.items]) {
                        const result = await request(@json(route('pos.cart.update')), 'POST', {
                            product_id: Number(item.product_id),
                            quantity: 0,
                        });
                        cart = result.cart;
                    }
                    renderCart(cart);
                    clearCartDialog.close();
                    showRegisterFeedback('Cart cleared.');
                } catch (error) {
                    showRegisterFeedback(error.message || 'The cart could not be fully cleared. Review the remaining items and retry.', true);
                } finally {
                    button.disabled = false;
                }
            });
            document.getElementById('show-mobile-cart').addEventListener('click', () => {
                document.querySelector('.cashier-app').classList.add('mobile-cart-focus');
                document.querySelector('.cashier-app').classList.remove('mobile-report-focus');
                document.querySelectorAll('.cashier-action-tray .tray-action').forEach(button => {
                    button.classList.toggle('is-selected', button.id === 'show-mobile-cart');
                });
            });
            document.querySelectorAll('[data-cashier-view="catalog"]').forEach(button => {
                button.addEventListener('click', () => {
                    document.querySelector('.cashier-app').classList.remove('mobile-cart-focus', 'mobile-report-focus');
                });
            });
            document.querySelectorAll('[data-cashier-view="sales-report"], [data-cashier-view="scan-report"]').forEach(button => {
                button.addEventListener('click', () => {
                    document.querySelector('.cashier-app').classList.remove('mobile-cart-focus');
                    document.querySelector('.cashier-app').classList.add('mobile-report-focus');
                });
            });

            const customerSearch = document.getElementById('register-customer-search');
            const customerResults = document.getElementById('register-customer-results');
            const customerInfo = document.getElementById('register-customer-info');
            const customerMessage = document.getElementById('register-customer-message');
            async function searchRegisterCustomer() {
                const search = customerSearch.value.trim();
                if (!search) {
                    customerMessage.textContent = 'Enter a name, email or phone number to search.';
                    customerMessage.hidden = false;
                    return;
                }
                const requestId = ++customerLookupRequest;
                customerMessage.hidden = true;
                customerResults.hidden = false;
                customerResults.disabled = true;
                customerResults.innerHTML = '<option value="">Searching customers…</option>';
                try {
                    const result = await request(@json(route('customers.lookup')) + '?search=' + encodeURIComponent(search));
                    if (requestId !== customerLookupRequest) return;
                    customerResults.innerHTML = '<option value="">Select a customer</option>' + result.customers.map(customer =>
                        `<option value="${Number(customer.id)}">${escapeHtml(customer.full_name)} · ${escapeHtml(customer.email || customer.phone || '')}</option>`
                    ).join('');
                    customerResults.disabled = result.customers.length === 0;
                    if (result.customers.length === 0) {
                        customerMessage.textContent = 'No matching customer found. Guest checkout remains available.';
                        customerMessage.hidden = false;
                    }
                } catch (error) {
                    if (requestId !== customerLookupRequest) return;
                    customerMessage.textContent = error.message || 'Customer search failed.';
                    customerMessage.hidden = false;
                    customerResults.hidden = true;
                } finally {
                    if (requestId === customerLookupRequest) customerResults.disabled = false;
                }
            }
            async function selectRegisterCustomer(customerId) {
                try {
                    const result = await request(@json(route('pos.customer.select')), 'POST', {
                        customer_id: customerId === '' ? null : Number(customerId),
                    });
                    renderCart(result.cart);
                    customerResults.hidden = !customerId;
                    customerResults.value = customerId || '';
                    customerMessage.textContent = result.message;
                    customerMessage.hidden = false;
                    inform(result.message);
                } catch (error) {
                    customerMessage.textContent = error.message || 'Could not update the selected customer.';
                    customerMessage.hidden = false;
                    customerResults.value = cart?.customer_id ? String(cart.customer_id) : '';
                }
            }
            document.getElementById('find-register-customer').addEventListener('click', searchRegisterCustomer);
            customerSearch.addEventListener('keydown', event => {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    searchRegisterCustomer();
                }
            });
            customerResults.addEventListener('change', event => {
                if (event.target.value) selectRegisterCustomer(event.target.value);
            });
            document.getElementById('clear-register-customer').addEventListener('click', () => selectRegisterCustomer(''));
            document.getElementById('register-code').addEventListener('keydown', event => {
                if (event.key !== 'Enter') return;
                event.preventDefault();
                document.getElementById('add-register-code').click();
            });
            document.getElementById('add-register-code').addEventListener('click', async () => {
                const input = document.getElementById('register-code');
                const code = input.value.trim();
                if (!code) {
                    showRegisterFeedback('Enter a product barcode or customer cart code.', true);
                    input.focus();
                    return;
                }
                try {
                    const result = await request(@json(route('pos.scan')), 'POST', { code });
                    renderCart(result.cart);
                    if (result.customer_cart_token) {
                        if (result.verification_code) startPhoneStatusPolling(result.verification_code);
                        showRegisterFeedback('Loaded customer cart for ' + (result.customer_name || 'customer') + '.');
                    } else {
                        showRegisterFeedback(result.message || 'Product added to cart.');
                    }
                    input.value = '';
                } catch (error) {
                    showRegisterFeedback(error.message || 'Could not add that barcode or cart code.', true);
                }
            });
            const cashierPhoneStatus = document.getElementById('cashier-phone-status');
            function stopPhoneStatusPolling() {
                if (phoneStatusTimer) window.clearInterval(phoneStatusTimer);
                phoneStatusTimer = null;
                phoneStatusRequestInProgress = false;
            }
            function startPhoneStatusPolling(code) {
                stopPhoneStatusPolling();
                const statusUrl = phoneStatusUrlTemplate.replace('VERIFY_CODE', encodeURIComponent(code));
                phoneStatusTimer = window.setInterval(async () => {
                    if (!cashierPhoneDialog.open || document.visibilityState !== 'visible' || phoneStatusRequestInProgress) return;
                    phoneStatusRequestInProgress = true;
                    try {
                        const result = await request(statusUrl);
                        const verified = result.is_verified || result.cart?.is_verified;
                        cashierPhoneStatus.textContent = verified
                            ? 'All expected items are verified.'
                            : 'Waiting for the cashier phone to check each item…';
                        document.getElementById('cashier-phone-verified').hidden = !verified;
                    } catch (error) {
                        cashierPhoneStatus.textContent = error.message || 'Could not refresh verification status.';
                        if (/expired|not found/i.test(cashierPhoneStatus.textContent)) stopPhoneStatusPolling();
                    } finally {
                        phoneStatusRequestInProgress = false;
                    }
                }, 1000);
            }
            document.getElementById('connect-cashier-phone').addEventListener('click', async () => {
                cashierPhoneDialog.showModal();
                cashierPhoneStatus.textContent = 'Creating a secure phone connection…';
                document.getElementById('cashier-phone-qr').replaceChildren();
                document.getElementById('cashier-phone-link').hidden = true;
                try {
                    const result = await request(@json(route('pos.verification.create')), 'POST');
                    const link = document.getElementById('cashier-phone-link');
                    link.href = result.verification_url;
                    link.hidden = false;
                    if (window.QRCode) {
                        new QRCode(document.getElementById('cashier-phone-qr'), {
                            text: result.verification_url,
                            width: 220,
                            height: 220,
                        });
                    } else {
                        cashierPhoneStatus.textContent = 'QR library unavailable. Open the phone link below.';
                    }
                    if (result.verification_code) startPhoneStatusPolling(result.verification_code);
                    document.getElementById('cashier-phone-verified').hidden = true;
                    cashierPhoneStatus.textContent = window.QRCode
                        ? result.message || 'Scan the QR code with the cashier phone.'
                        : cashierPhoneStatus.textContent;
                } catch (error) {
                    cashierPhoneStatus.textContent = error.message || 'Could not connect the cashier phone. Retry.';
                    inform(cashierPhoneStatus.textContent, true);
                }
            });
            document.getElementById('close-cashier-phone-dialog').addEventListener('click', () => {
                cashierPhoneDialog.close();
                stopPhoneStatusPolling();
            });
            cashierPhoneDialog.addEventListener('close', stopPhoneStatusPolling);
            document.querySelectorAll('.payment-option').forEach(button => {
                button.addEventListener('click', () => {
                    paymentMethod = button.dataset.method;
                    document.querySelectorAll('.payment-option').forEach(option => option.classList.toggle('selected', option === button));
                    const cashFields = document.getElementById('cash-payment-fields');
                    if (cashFields) cashFields.hidden = paymentMethod !== 'cash';
                    const walletFields = document.getElementById('wallet-payment-fields');
                    if (walletFields) walletFields.hidden = !['gcash', 'maya'].includes(paymentMethod);
                    updatePaymentState();
                });
            });
            function handleCashReceivedChange() {
                if (paymentError) paymentError.hidden = true;
                updateCashChange();
                updatePaymentState();
            }
            cashReceivedInput?.addEventListener('input', handleCashReceivedChange);
            cashReceivedInput?.addEventListener('change', handleCashReceivedChange);
            document.getElementById('payment-reference')?.addEventListener('input', updatePaymentState);
            const openShiftFromPayment = document.getElementById('open-shift-from-payment');
            if (openShiftFromPayment) {
                openShiftFromPayment.addEventListener('click', () => {
                    paymentDialog.close();
                    document.getElementById('cashier-opening-fund')?.focus();
                });
            }
            openPaymentDialogButton.addEventListener('click', async () => {
                if (paymentDialog.open) return;
                if (paymentError) paymentError.hidden = true;
                paymentDialog.showModal();
                updatePaymentState();
                if (paymentMethod === 'cash') cashReceivedInput?.focus();
                else if (['gcash', 'maya'].includes(paymentMethod)) document.getElementById('payment-reference')?.focus();
            });
            function ascii(value) {
                return String(value ?? '')
                    .normalize('NFD')
                    .replace(/[\u0300-\u036f]/g, '')
                    .replace(/[^\x20-\x7E]/g, '?');
            }
            function wrapReceiptText(value, width) {
                const words = ascii(value).split(/\s+/);
                const lines = [];
                let line = '';
                for (const word of words) {
                    if (!word) continue;
                    if (word.length > width) {
                        if (line) lines.push(line);
                        line = '';
                        for (let offset = 0; offset < word.length; offset += width) {
                            lines.push(word.slice(offset, offset + width));
                        }
                    } else if (line && line.length + word.length + 1 > width) {
                        lines.push(line);
                        line = word;
                    } else {
                        line = line ? line + ' ' + word : word;
                    }
                }
                if (line) lines.push(line);
                return lines;
            }
            function receiptColumns(left, right, width) {
                const leftWidth = Math.max(0, width - right.length - 1);
                return ascii(left).slice(0, leftWidth).padEnd(leftWidth) + ' ' + right;
            }
            function makeSalesReportBytes(report) {
                const width = Number(document.getElementById('sales-report-paper-width').value) === 52 ? 32 : 48;
                const rule = '-'.repeat(width);
                const lines = [
                    '\x1B@',
                    '\x1BM\x00',
                    '\x1Ba\x01',
                    '\x1BE\x01',
                    ...wrapReceiptText(ascii(report.store_name || 'QUICKSCAN POS'), width),
                    ...wrapReceiptText(ascii(report.store_address || ''), width),
                    '\x1BE\x00',
                    'CASHIER SALES REPORT',
                    'Business date: ' + ascii(report.date),
                    'Cashier: ' + ascii(report.cashier || 'Cashier'),
                    rule,
                    receiptColumns('Completed sales', 'PHP ' + Number(report.revenue).toFixed(2), width),
                    receiptColumns('Transactions', String(report.transaction_count), width),
                    receiptColumns('Cash', 'PHP ' + Number(report.cash_sales).toFixed(2), width),
                    receiptColumns('Digital / card', 'PHP ' + Number(report.digital_sales).toFixed(2), width),
                    rule,
                    'TRANSACTIONS',
                    '',
                ];
                for (const sale of report.transactions || []) {
                    lines.push(
                        receiptColumns('#' + Number(sale.id), 'PHP ' + Number(sale.total).toFixed(2), width),
                        ...wrapReceiptText(ascii(sale.customer || 'Walk-in customer'), width),
                        ascii(sale.created_at) + ' | ' + ascii(sale.payment_method) + ' | ' + ascii(sale.status),
                        String(Number(sale.item_count)) + (Number(sale.item_count) === 1 ? ' item' : ' items'),
                    );
                    if (sale.payment_reference) {
                        lines.push(...wrapReceiptText('Ref: ' + ascii(sale.payment_reference), width));
                    }
                    lines.push('');
                }
                if (!report.transactions?.length) lines.push('No transactions for this date.');
                lines.push(rule, '\x1Ba\x01', 'END OF REPORT', '\x1Ba\x00', '\x1Bd\x03');
                return new TextEncoder().encode(lines.join('\n') + '\n');
            }
            async function writeBluetoothBytes(bytes) {
                const chunkSize = 20;
                for (let offset = 0; offset < bytes.length; offset += chunkSize) {
                    const chunk = bytes.slice(offset, offset + chunkSize);
                    if (printerCharacteristic.properties.writeWithoutResponse) {
                        await printerCharacteristic.writeValueWithoutResponse(chunk);
                        await new Promise(resolve => window.setTimeout(resolve, 12));
                    } else if (printerCharacteristic.writeValueWithResponse) {
                        await printerCharacteristic.writeValueWithResponse(chunk);
                    } else {
                        await printerCharacteristic.writeValue(chunk);
                    }
                }
            }
            function makeReceiptBytes(receipt) {
                const width = Number(receiptPaperWidth?.value) === 52 ? 32 : 48;
                const rule = '-'.repeat(width);
                const lines = [
                    '\x1B@',
                    '\x1BM\x00',
                    '\x1Ba\x01',
                    '\x1BE\x01',
                    ascii(receipt.store_name || receipt.store || 'QuickScan POS'),
                    ...wrapReceiptText(receipt.store_address || '', width),
                    'SALES RECEIPT',
                    '\x1BE\x00',
                    '\x1Ba\x00',
                    '',
                    'Sale #' + receipt.id,
                    ascii(receipt.created_at),
                    'Cashier: ' + ascii(receipt.cashier),
                    'Customer: ' + ascii(receipt.customer_name || 'Walk-in customer'),
                    'Payment: ' + ascii(String(receipt.payment_method || '').toUpperCase()),
                    receipt.special_discount_type
                        ? ascii(String(receipt.special_discount_type).toUpperCase() + ' ID: ' + receipt.special_discount_id_number)
                        : '',
                    receipt.payment_reference ? 'Reference: ' + ascii(receipt.payment_reference) : '',
                    receipt.cash_received !== null ? 'Cash received: PHP ' + Number(receipt.cash_received).toFixed(2) : '',
                    receipt.cash_received !== null ? 'Change: PHP ' + Number(receipt.change_due).toFixed(2) : '',
                    rule,
                ];
                for (const item of receipt.items || []) {
                    lines.push(...wrapReceiptText(item.name + (item.is_promo ? ' [PROMO]' : ''), width));
                    if (item.barcode) lines.push(...wrapReceiptText('Barcode: ' + item.barcode, width));
                    lines.push(receiptColumns(
                        Number(item.quantity) + ' x PHP ' + Number(item.promo_unit_price ?? item.unit_price).toFixed(2),
                        Number(item.line_total).toFixed(2),
                        width,
                    ));
                    if (Number(item.discount_amount || 0) > 0) {
                        lines.push(receiptColumns('Discount', '-' + Number(item.discount_amount).toFixed(2), width));
                    }
                }
                lines.push(
                    rule,
                    receiptColumns('Subtotal', 'PHP ' + Number(receipt.subtotal).toFixed(2), width),
                    receiptColumns('Tax', 'PHP ' + Number(receipt.tax).toFixed(2), width),
                    receiptColumns('Discount', 'PHP ' + Number(receipt.discount).toFixed(2), width),
                    '\x1BE\x01',
                    receiptColumns('TOTAL', 'PHP ' + Number(receipt.total).toFixed(2), width),
                    '\x1BE\x00',
                    rule,
                    '',
                    '\x1Ba\x01',
                    'Thank you for shopping!',
                    '\x1Ba\x00',
                    '\x1Bd\x03',
                );
                return new TextEncoder().encode(lines.join('\n') + '\n');
            }
            function resetPrinterConnection() {
                printerDevice = null;
                printerCharacteristic = null;
                setPrinterConnection('No printer connected');
            }
            async function connectPrinterDevice(device) {
                if (!device?.gatt) throw new Error('This device does not provide a BLE GATT connection.');
                const server = device.gatt.connected ? device.gatt : await device.gatt.connect();
                for (const service of await server.getPrimaryServices()) {
                    const writable = (await service.getCharacteristics()).find(characteristic =>
                        characteristic.properties.write || characteristic.properties.writeWithoutResponse,
                    );
                    if (writable) {
                        printerDevice = device;
                        printerCharacteristic = writable;
                        device.addEventListener('gattserverdisconnected', resetPrinterConnection, { once: true });
                        return;
                    }
                }
                device.gatt.disconnect();
                throw new Error('No writable BLE printer service was found. Use a BLE ESC/POS-compatible thermal printer.');
            }
            async function findBluetoothPrinter() {
                if (!navigator.bluetooth) {
                    throw new Error('Bluetooth printing requires Chrome or Edge over HTTPS and a BLE thermal printer. Open the full receipt for browser printing.');
                }
                if (printerDevice?.gatt?.connected && printerCharacteristic) return;

                const optionalServices = [
                    '000018f0-0000-1000-8000-00805f9b34fb',
                    '0000ffe0-0000-1000-8000-00805f9b34fb',
                    '0000ffe5-0000-1000-8000-00805f9b34fb',
                    '0000ff00-0000-1000-8000-00805f9b34fb',
                    '6e400001-b5a3-f393-e0a9-e50e24dcca9e',
                ];
                let lastConnectionError = null;
                if (typeof navigator.bluetooth.getDevices === 'function') {
                    try {
                        for (const device of await navigator.bluetooth.getDevices()) {
                            try {
                                await connectPrinterDevice(device);
                                return;
                            } catch (error) {
                                lastConnectionError = error;
                            }
                        }
                    } catch (error) {
                        lastConnectionError = error;
                    }
                }
                try {
                    const device = await navigator.bluetooth.requestDevice({
                        acceptAllDevices: true,
                        optionalServices,
                    });
                    await connectPrinterDevice(device);
                } catch (error) {
                    if (error?.name === 'NotFoundError' && lastConnectionError) throw lastConnectionError;
                    throw error;
                }
            }
            async function printReceiptToBluetooth(receipt) {
                const button = document.getElementById('complete-sale');
                button.disabled = true;
                button.setAttribute('aria-busy', 'true');
                try {
                    setPrinterStatus('Searching for an authorized Bluetooth printer…');
                    setPrinterConnection('Connecting…');
                    await findBluetoothPrinter();
                    setPrinterConnection(printerDevice.name || 'Bluetooth printer connected', true);
                    setPrinterStatus('Connected to ' + (printerDevice.name || 'Bluetooth printer') + '. Sending receipt…');
                    await writeBluetoothBytes(makeReceiptBytes(receipt));
                    setPrinterStatus('Receipt sent to ' + (printerDevice.name || 'Bluetooth printer') + '.');
                    if (completedSale?.receipt_printed_url) {
                        try {
                            await request(completedSale.receipt_printed_url, 'POST');
                            setPrinterStatus('Receipt sent to ' + (printerDevice.name || 'Bluetooth printer') + '. Customer phone updated.');
                        } catch (error) {
                            setPrinterStatus('Receipt sent to the printer, but customer phone status could not be updated: ' + error.message, true);
                        }
                    }
                    showPaymentConfirmation(receipt);
                } catch (error) {
                    if (!printerDevice?.gatt?.connected) setPrinterConnection('No printer connected');
                    setPrinterStatus(error.message || 'Could not connect to or print on the Bluetooth printer.', true);
                } finally {
                    button.disabled = false;
                    button.setAttribute('aria-busy', 'false');
                }
            }
            function showPaymentConfirmation(receipt) {
                const changeCents = Math.round(Number(receipt.change_due || 0) * 100);
                const changeRow = document.getElementById('confirmation-change');
                const reference = String(receipt.payment_reference || '').trim();
                setTextContent(document.getElementById('confirmation-payment-method'), String(receipt.payment_method || '').toUpperCase());
                setTextContent(document.getElementById('confirmation-reference'), reference);
                document.getElementById('confirmation-reference-row').hidden = !reference;
                changeRow.hidden = changeCents <= 0;
                if (changeCents > 0) {
                    setTextContent(document.getElementById('confirmation-change-amount'), money(changeCents / 100));
                }
                paymentDialog.close();
                paymentConfirmationDialog.showModal();
            }
            document.getElementById('return-to-cashier').addEventListener('click', () => {
                window.location.assign(@json(route('cashier-dashboard')));
            });
            document.getElementById('close-payment-dialog').addEventListener('click', () => paymentDialog.close());
            document.getElementById('back-to-checkout').addEventListener('click', () => paymentDialog.close());
            document.getElementById('connect-bluetooth-printer').addEventListener('click', async event => {
                const button = event.currentTarget;
                button.disabled = true;
                setPrinterConnection('Connecting…');
                setPrinterStatus('Searching for an authorized Bluetooth printer…');
                try {
                    await findBluetoothPrinter();
                    setPrinterConnection(printerDevice.name || 'Bluetooth printer connected', true);
                    setPrinterStatus('Connected to ' + (printerDevice.name || 'Bluetooth printer') + '.');
                } catch (error) {
                    if (!printerDevice?.gatt?.connected) setPrinterConnection('No printer connected');
                    setPrinterStatus(error.message || 'Could not connect to the Bluetooth printer.', true);
                } finally {
                    button.disabled = false;
                }
            });
            paymentDialog.addEventListener('click', event => {
                if (event.target === paymentDialog) paymentDialog.close();
            });
            document.getElementById('complete-sale').addEventListener('click', async () => {
                if (completedSale) {
                    await printReceiptToBluetooth(completedSale.receipt);
                    return;
                }
                if (submitting) return;
                const cashReceivedInput = document.getElementById('cash-received');
                const paymentReferenceInput = document.getElementById('payment-reference');
                const dueCents = Math.round(paymentTotals().total * 100);
                const cashReceivedCents = Math.round(Number(cashReceivedInput?.value || 0) * 100);

                if (!cart?.items?.length) {
                    showPaymentError('Add at least one product before completing payment.');
                    return;
                }
                if (!hasOpenShift) {
                    showPaymentError('Open your cashier shift before completing payment.');
                    return;
                }
                if (paymentMethod === 'cash' && (dueCents <= 0 || cashReceivedCents < dueCents)) {
                    showPaymentError('Cash received must be at least ' + money(dueCents / 100) + '.');
                    cashReceivedInput?.focus();
                    return;
                }
                if (['gcash', 'maya'].includes(paymentMethod) && !paymentReferenceInput?.value.trim()) {
                    showPaymentError('Enter the payment reference number before completing payment.');
                    paymentReferenceInput?.focus();
                    return;
                }
                if (paymentError) paymentError.hidden = true;
                submitting = true;
                updatePaymentState();
                try {
                    const result = await request(@json(route('pos.checkout')), 'POST', {
                        payment_method: paymentMethod,
                        cash_received: paymentMethod === 'cash' ? cashReceivedInput?.value : null,
                        payment_reference: ['gcash', 'maya'].includes(paymentMethod)
                            ? document.getElementById('payment-reference').value.trim()
                            : null,
                    });
                    completedSale = result;
                    refreshHeaderSalesTotal();
                    renderCart(result.cart);
                    if (cashReceivedInput) cashReceivedInput.value = '';
                    if (paymentReferenceInput) paymentReferenceInput.value = '';
                    paymentMethod = 'cash';
                    document.querySelectorAll('.payment-option').forEach(option => option.classList.toggle('selected', option.dataset.method === 'cash'));
                    const cashFields = document.getElementById('cash-payment-fields');
                    if (cashFields) cashFields.hidden = false;
                    const walletFields = document.getElementById('wallet-payment-fields');
                    if (walletFields) walletFields.hidden = true;
                } catch (error) {
                    showPaymentError(error.message || 'Payment failed. Your cart is still available; correct the issue and try again.');
                } finally {
                    submitting = false;
                    updatePaymentState();
                }
            });
            const endShiftDialog = document.getElementById('end-shift-dialog');
            const endShiftButton = document.getElementById('end-shift-button');
            if (endShiftDialog && endShiftButton) {
                endShiftButton.addEventListener('click', () => {
                    endShiftButton.closest('details')?.removeAttribute('open');
                    endShiftDialog.showModal();
                });
                document.getElementById('cancel-end-shift').addEventListener('click', () => endShiftDialog.close());
                endShiftDialog.addEventListener('click', event => {
                    if (event.target === endShiftDialog) endShiftDialog.close();
                });
                @if ($errors->has('actual_cash'))
                    endShiftDialog.showModal();
                @endif
            }
            document.querySelectorAll('[data-focus-open-shift]').forEach(button => {
                button.addEventListener('click', () => {
                    button.closest('details')?.removeAttribute('open');
                    document.getElementById('cashier-opening-fund')?.focus();
                });
            });

            document.querySelectorAll('[data-cashier-view]').forEach(button => {
                button.addEventListener('click', () => showCashierView(button.dataset.cashierView));
            });
            const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
            const voiceButton = document.getElementById('voice-search');
            if (SpeechRecognition) {
                voiceButton.hidden = false;
                voiceButton.addEventListener('click', () => {
                    const recognition = new SpeechRecognition();
                    recognition.lang = document.documentElement.lang || 'en';
                    recognition.interimResults = false;
                    recognition.maxAlternatives = 1;
                    voiceButton.disabled = true;
                    voiceButton.textContent = 'Listening…';
                    inform('Listening for a product or category.');
                    recognition.onresult = event => {
                        const spoken = String(event.results[0][0].transcript || '').trim();
                        if (!spoken) {
                            inform('No search phrase was recognized. Try again.', true);
                            return;
                        }
                        const matchingCategory = Array.from(document.querySelectorAll('.category-tabs a'))
                            .find(link => link.textContent.trim().toLowerCase() === spoken.toLowerCase());
                        if (matchingCategory) {
                            window.location.assign(matchingCategory.href);
                            return;
                        }
                        document.getElementById('catalog-search').value = spoken;
                        document.querySelector('.catalog-search').requestSubmit();
                    };
                    recognition.onerror = event => inform('Voice search failed: ' + event.error + '. You can type in the product search.', true);
                    recognition.onend = () => {
                        voiceButton.disabled = false;
                        voiceButton.textContent = 'Speak';
                    };
                    try {
                        recognition.start();
                    } catch (error) {
                        voiceButton.disabled = false;
                        voiceButton.textContent = 'Speak';
                        inform(error.message || 'Voice search could not start. You can type in the product search.', true);
                    }
                });
            }
            document.getElementById('refresh-sales-report').addEventListener('click', () => refreshActiveReport());
            document.getElementById('sales-report-date').addEventListener('change', () => refreshActiveReport());
            document.getElementById('print-sales-report').addEventListener('click', printCompleteSalesReportToBluetooth);
            document.getElementById('browser-print-sales-report').addEventListener('click', browserPrintSalesReport);
            renderScanReports(scanReports, {{ $todayScanCount }});
            document.addEventListener('visibilitychange', () => {
                if (document.visibilityState === 'visible') refreshHeaderSalesTotal();
                scheduleHeaderSalesRefresh();
                scheduleReportRefresh();
            });
            window.addEventListener('pagehide', () => {
                if (reportPollTimer) window.clearTimeout(reportPollTimer);
                if (headerSalesPollTimer) window.clearTimeout(headerSalesPollTimer);
            });
            refreshHeaderSalesTotal();
            scheduleHeaderSalesRefresh();
            refreshCart().catch(error => inform(error.message, true));
        });
    </script>

    <style>
        body.cashier-app-body { background:radial-gradient(ellipse at 18% -10%,rgba(13,148,136,.18),transparent 42%),#08121c; color:#e7eef6; height:100vh; min-height:0; overflow:hidden; }
        @supports (height:100dvh) { body.cashier-app-body { height:100dvh; } }
        @supports (height:100dvh) { .cashier-app-shell .site-content { height:100dvh; } }
        .cashier-app-shell { display:block; height:100vh; max-width:none; overflow:hidden; padding:0; width:100%; }
        .cashier-app-shell > .site-sidebar,.cashier-app-shell .site-content > footer { display:none; }
        .cashier-app-shell .site-content { height:100vh; min-height:0; overflow:hidden; padding:8px 14px 14px; }
        @supports (height:100dvh) { .cashier-app-shell { height:100dvh; } }
        .cashier-back-button { align-items:center; background:linear-gradient(135deg,#182b39,#11212d); border:1px solid #294253; border-radius:9px; color:#e7eef6; cursor:pointer; display:inline-flex; flex:none; height:34px; justify-content:center; padding:0; width:36px; }
        .cashier-back-button:hover,.cashier-back-button:focus { background:#263b4e; border-color:#14b8a6; }
        .cashier-back-button svg { fill:none; height:20px; stroke:#5eead4; stroke-linecap:round; stroke-linejoin:round; stroke-width:2; width:20px; }
        .cashier-app-main { background:transparent; border:0; border-radius:0; display:flex; flex:1; flex-direction:column; height:100%; min-height:0; overflow:hidden; padding:0; }
        .cashier-app-main > .alert { flex:none; margin:0 0 6px; padding:6px 10px; }
        .cashier-app .button { font:inherit; }
        .cashier-app .pagination { color:#d5e0e9; margin-top:14px; }
        .cashier-app .pagination a { color:#d5e0e9; }
        .cashier-app { display:flex; flex:1; flex-direction:column; min-height:0; }
        .cashier-topbar { align-items:center; display:flex; flex:none; gap:10px; justify-content:space-between; margin-bottom:7px; min-height:38px; }
        .cashier-title-group { align-items:center; display:flex; flex:none; gap:8px; min-width:155px; white-space:nowrap; }
        .cashier-brand-logo { background:#fff; border:1px solid #405363; border-radius:7px; flex:none; height:30px; object-fit:cover; width:30px; }
        .cashier-kicker { color:#74e4d3; font-size:.56rem; font-weight:800; letter-spacing:.1em; margin:0; }
        .cashier-topbar h1 { color:#f8fafc; font-size:1.2rem; letter-spacing:-.035em; margin:0; }
        .cashier-topbar-actions { align-items:center; display:flex; flex:1; gap:6px; justify-content:flex-end; min-width:0; white-space:nowrap; }
        .shift-open-inline { color:#8edbc9; font-size:.62rem; font-variant-numeric:tabular-nums; white-space:nowrap; }
        .cashier-shift-state { align-items:center; border:1px solid #334155; border-radius:999px; display:flex; font-size:.63rem; font-weight:800; gap:7px; padding:7px 11px; }
        .cashier-shift-state.is-open { background:#0f2c2d; border-color:#115e59; color:#99f6e4; }
        .cashier-shift-state.is-closed { background:#34251d; border-color:#854d0e; color:#fde68a; }
        .cashier-settings-menu { position:relative; }
        .cashier-settings-menu summary { align-items:center; background:linear-gradient(135deg,#132935,#10212c); border:1px solid #294253; border-radius:9px; cursor:pointer; display:flex; height:34px; justify-content:center; list-style:none; width:36px; }
        .cashier-settings-menu summary::-webkit-details-marker { display:none; }
        .cashier-settings-menu summary:hover,.cashier-settings-menu[open] summary { background:#1c3943; border-color:#27b9a7; }
        .cashier-settings-menu summary svg { fill:none; height:19px; stroke:#9cead9; stroke-linecap:round; stroke-linejoin:round; stroke-width:1.8; width:19px; }
        .cashier-settings-panel { background:#13232f; border:1px solid #385164; border-radius:9px; bottom:42px; box-shadow:0 14px 32px rgba(0,0,0,.38); display:grid; gap:7px; min-width:180px; padding:8px; position:absolute; right:0; z-index:20; }
        .cashier-settings-panel .cashier-shift-state { justify-content:center; border-radius:7px; }
        .end-shift-menu-button,.open-shift-menu-button,.store-settings-menu-link { border-radius:7px; cursor:pointer; font:inherit; font-size:.68rem; font-weight:800; padding:8px 10px; text-align:center; text-decoration:none; }
        .end-shift-menu-button { background:#35231f; border:1px solid #805044; color:#ffd0c3; }
        .end-shift-menu-button:hover { background:#4a2d27; border-color:#b56a58; }
        .open-shift-menu-button { background:#103b38; border:1px solid #1a7267; color:#b8f4df; }
        .store-settings-menu-link { background:#1a303d; border:1px solid #385264; color:#d9e7ed; }
        .store-settings-menu-link:hover { background:#254451; }
        .shift-dot { background:#34d399; border-radius:50%; height:8px; width:8px; }
        .is-closed .shift-dot { background:#f59e0b; }
        .shift-open-form { align-items:center; display:flex; flex:none; flex-wrap:wrap; gap:6px; justify-content:flex-end; margin:0; min-width:0; white-space:nowrap; }
        .shift-open-form label { color:#b8c7d2; font-size:.68rem; }
        .shift-open-form input,.payment-detail input { background:#101e2a; border:1px solid #3c5264; border-radius:6px; color:#f8fafc; font:inherit; min-width:0; padding:6px 8px; }
        .shift-open-form input { flex:0 1 100px; padding:5px 7px; }
        .shift-open-form .cashier-primary-button { font-size:.7rem; padding:6px 9px; }
        .shift-form-error { color:#fca5a5; flex-basis:100%; font-size:.62rem; margin:0; text-align:right; }
        .end-shift-dialog { background:linear-gradient(155deg,#172b38,#0d1822); border:1px solid #405767; border-radius:14px; box-shadow:0 24px 80px rgba(0,0,0,.5); color:#e7eef6; margin:auto; max-width:470px; padding:22px; width:calc(100% - 32px); }
        .end-shift-dialog::backdrop { background:rgba(2,8,15,.78); backdrop-filter:blur(5px); }
        .end-shift-dialog h2 { color:#f4fafb; font-size:1.25rem; margin:0; }
        .end-shift-description { color:#a3b4c0; font-size:.76rem; line-height:1.5; margin:7px 0 16px; }
        .end-shift-dialog label { color:#d5e1e7; display:block; font-size:.72rem; font-weight:700; margin-bottom:5px; }
        .end-shift-dialog input { background:#101e2a; border:1px solid #3c5264; border-radius:7px; color:#f8fafc; font:inherit; padding:10px; width:100%; }
        .end-shift-dialog-actions { display:flex; gap:8px; justify-content:flex-end; margin-top:17px; }
        .end-shift-cancel,.end-shift-confirm { border-radius:7px; cursor:pointer; font:inherit; font-size:.68rem; font-weight:700; padding:9px 12px; }
        .end-shift-cancel { background:#1b303d; border:1px solid #385366; color:#d2e0e6; }
        .end-shift-confirm { background:#783b32; border:1px solid #a35445; color:#fff1ec; }
        .end-shift-confirm:hover { background:#91483c; }
        .cashier-primary-button,.cashier-secondary-button { align-items:center; background:#0f9f8f; border:0; border-radius:7px; color:#fff; cursor:pointer; display:inline-flex; font:inherit; font-size:.8rem; font-weight:700; justify-content:center; padding:7px 11px; text-decoration:none; }
        .cashier-primary-button:hover,.cashier-primary-button:focus { background:#0d887c; }
        .cashier-primary-button:disabled { background:#425360; cursor:not-allowed; }
        .cashier-secondary-button { background:#263b4e; border:1px solid #42576b; }
        .cashier-register-layout { display:grid; flex:1; gap:9px 16px; grid-template-columns:minmax(0,1.2fr) minmax(0,1fr); grid-template-rows:minmax(0,1fr) auto; min-height:0; }
        .cashier-workspace { display:contents; }
        .catalog-pane,.cart-pane { background:linear-gradient(145deg,rgba(20,34,47,.97),rgba(14,26,37,.98)); border:1px solid #294051; border-radius:13px; box-shadow:0 18px 42px rgba(0,0,0,.2),inset 0 1px rgba(255,255,255,.025); min-height:0; min-width:0; }
        .cashier-register-layout .catalog-pane { grid-column:1; grid-row:1; }
        .cashier-register-layout .cart-pane { grid-column:2; grid-row:1 / 3; }
        .catalog-pane { display:flex; flex-direction:column; overflow:hidden; padding:14px; }
        .catalog-view { display:flex; flex:1; flex-direction:column; min-height:0; }
        .catalog-view[hidden],.scan-report-view[hidden],.sales-report-view[hidden] { display:none; }
        .catalog-view-switch { display:none; }
        .catalog-view-tab { align-items:center; background:transparent; border:1px solid transparent; border-radius:7px; color:#9eafbc; cursor:pointer; display:inline-flex; font:inherit; font-size:.76rem; gap:8px; padding:8px 11px; transition:background .18s,color .18s,border-color .18s; }
        .catalog-view-tab:hover { background:#1a2c39; color:#eaf4f5; }
        .catalog-view-tab.is-active { background:#0e3938; border-color:#176d65; color:#baffed; }
        .report-count { background:#263c49; border-radius:999px; color:#bfeee3; font-size:.6rem; min-width:20px; padding:1px 6px; text-align:center; }
        .catalog-tools { align-items:center; display:flex; flex:none; flex-wrap:nowrap; gap:7px; margin-bottom:8px; min-width:0; overflow:visible; padding:2px; position:relative; }
        .catalog-tool-menu { flex:none; position:relative; }
        .catalog-tool-button { align-items:center; background:#1c3041; border:1px solid #30485d; border-radius:7px; color:#a7f3d0; cursor:pointer; display:inline-flex; flex:none; font:inherit; font-size:1.05rem; height:36px; justify-content:center; padding:0; text-decoration:none; width:38px; }
        .catalog-tool-button[hidden] { display:none; }
        .catalog-tool-button:hover,.catalog-tool-menu[open]>.catalog-tool-button { background:#194747; border-color:#159e8e; color:#d5fff3; }
        .catalog-tool-button::-webkit-details-marker { display:none; }
        .catalog-tool-menu>summary { list-style:none; }
        .catalog-tool-menu>summary::-webkit-details-marker { display:none; }
        .catalog-tool-panel { background:#132936; border:1px solid #385366; border-radius:8px; box-shadow:0 12px 28px rgba(0,0,0,.35); left:0; max-width:calc(100vw - 64px); padding:9px; position:absolute; top:calc(100% + 6px); width:330px; z-index:12; }
        .catalog-search { align-items:center; display:flex; flex:none; gap:7px; min-width:0; }
        .catalog-search input,.register-code-panel input { background:#0c1822; border:1px solid #2c4052; border-radius:7px; color:#f8fafc; flex:1; font:inherit; min-width:0; padding:9px 10px; }
        .catalog-search input::placeholder,.register-code-panel input::placeholder { color:#8394a5; }
        .register-code-panel { align-items:center; display:flex; gap:7px; }
        .register-code-panel .cashier-primary-button { flex:none; }
        .register-feedback { border-radius:6px; flex:none; font-size:.7rem; margin:5px 0 0; padding:6px 9px; }
        .register-feedback[hidden] { display:none; }
        .register-feedback.is-success { background:#103a34; border:1px solid #1d7162; color:#aaf1d9; }
        .register-feedback.is-error { background:#422a2b; border:1px solid #8e4a49; color:#ffd2cc; }
        .category-tabs { display:flex; flex:none; gap:6px; margin:9px 0; overflow-x:auto; padding-bottom:2px; }
        .category-tabs a { background:#1a2936; border:1px solid #2a3c4c; border-radius:999px; color:#c6d2de; flex:none; font-size:.75rem; padding:6px 10px; text-decoration:none; }
        .category-tabs a:hover,.category-tabs a.selected { background:#0e625b; border-color:#159e8e; color:#effdfa; }
        .product-grid { align-content:start; display:grid; flex:1; gap:12px; grid-auto-rows:max-content; grid-template-columns:repeat(3,minmax(0,1fr)); min-height:0; overflow-y:auto; padding:1px 5px 8px 1px; }
        .catalog-product { background:linear-gradient(155deg,#fff,#f6fbfa); border:1px solid #d5e0e8; border-radius:12px; box-shadow:0 5px 14px rgba(2,12,22,.12); color:#17212b; min-width:0; overflow:hidden; transition:border-color .18s,transform .18s,box-shadow .18s; }
        .catalog-product:hover { border-color:#83cbb9; box-shadow:0 12px 24px rgba(2,12,22,.22); transform:translateY(-2px); }
        .catalog-product-image { align-items:center; background:radial-gradient(ellipse at 50% 110%,#c9e8e1,#eaf2f3 72%); display:flex; height:clamp(82px,13vh,145px); justify-content:center; overflow:hidden; }
        .catalog-product-image img { height:100%; object-fit:cover; transition:transform .25s; width:100%; }
        .catalog-product:hover .catalog-product-image img { transform:scale(1.035); }
        .product-placeholder { align-items:center; background:linear-gradient(145deg,#d9f8ef,#a8e7d5); border:1px solid #9edbca; border-radius:18px; box-shadow:0 5px 14px rgba(15,118,110,.12); color:#115e59; display:flex; font-size:1.6rem; font-weight:800; height:54px; justify-content:center; width:54px; }
        .catalog-product-details { padding:10px 11px 11px; }
        .catalog-category { background:#e8f6f2; border-radius:999px; color:#0f766e; display:inline-block; font-size:.59rem; font-weight:800; letter-spacing:.045em; max-width:100%; overflow:hidden; padding:3px 7px; text-overflow:ellipsis; text-transform:uppercase; white-space:nowrap; }
        .eligible-badge { background:#dcfce7; border:1px solid #b9e8c8; border-radius:999px; color:#166534; display:inline-block; font-size:.58rem; font-weight:700; margin-top:4px; padding:2px 6px; }
        .catalog-product h2 { color:#18232d; font-size:.91rem; line-height:1.25; margin:7px 0 3px; min-height:2.2em; overflow-wrap:anywhere; }
        .catalog-code { color:#85929e; font-size:.64rem; margin:0; overflow-wrap:anywhere; }
        .catalog-product-bottom { align-items:center; border-top:1px solid #e8efef; display:flex; flex-wrap:wrap; gap:3px 5px; justify-content:space-between; margin:8px 0 7px; padding-top:7px; }
        .catalog-product-bottom strong { color:#0f766e; font-size:1rem; font-variant-numeric:tabular-nums; }
        .catalog-product-bottom small { align-items:center; color:#697987; display:inline-flex; font-size:.62rem; gap:5px; }
        .catalog-product-bottom small span { background:#23a487; border-radius:50%; height:6px; width:6px; }
        .catalog-product-bottom small.product-stock-low { color:#a45a11; }
        .catalog-product-bottom small.product-stock-low span { background:#e6a23c; }
        .add-product-button { background:linear-gradient(105deg,#e1f6ef,#d4f0e6); border:1px solid #a7e4d1; border-radius:7px; color:#116454; cursor:pointer; font:inherit; font-size:.73rem; font-weight:800; padding:8px; transition:background .16s,border-color .16s,transform .16s; width:100%; }
        .add-product-button:hover { background:linear-gradient(105deg,#c9f0e2,#b8e9d8); border-color:#79ceb3; transform:translateY(-1px); }
        .add-product-button:disabled { cursor:wait; opacity:.65; }
        .catalog-empty { color:#cbd5e1; grid-column:1/-1; padding:24px; }
        .cart-pane { background:linear-gradient(155deg,#fff,#f3f8f7); border-color:#d5e5e3; color:#1e333b; display:flex; flex-direction:column; overflow:hidden; padding:18px; }
        .cart-heading { align-items:center; display:flex; justify-content:space-between; }
        .cart-heading h2 { align-items:center; color:#1b3038; display:flex; font-size:1.25rem; gap:9px; margin:0; }
        .cart-heading h2 span { align-items:center; background:#e5f2ef; border-radius:50%; color:#087d70; display:inline-flex; font-size:.75rem; height:27px; justify-content:center; width:27px; }
        .cart-customer-panel { background:#f6faf9; border:1px solid #d5e5e3; border-radius:8px; flex:none; margin:8px 0 4px; padding:8px; }
        .cart-customer-panel>label { color:#43585e; display:block; font-size:.7rem; font-weight:800; margin-bottom:4px; }
        .cart-customer-search { display:flex; gap:5px; }
        .cart-customer-search input,.cart-customer-panel select { background:#fff; border:1px solid #c8d9d7; border-radius:5px; color:#263b40; font:inherit; font-size:.72rem; min-width:0; padding:7px; width:100%; }
        .cart-customer-search button,.cart-customer-details button { background:#e4f3ef; border:1px solid #bddbd3; border-radius:5px; color:#176d62; cursor:pointer; flex:none; font:inherit; font-size:.68rem; font-weight:700; padding:6px 9px; }
        .cart-customer-details { align-items:center; display:flex; gap:7px; justify-content:space-between; }
        .cart-customer-details p { color:#53686e; font-size:.67rem; line-height:1.35; margin:5px 0 0; overflow-wrap:anywhere; }
        .cart-customer-details p strong { color:#1e4445; }
        .cart-customer-details button[hidden] { display:none; }
        .cart-customer-message { color:#647b80; font-size:.66rem; margin:4px 0 0; }
        .cart-customer-message[hidden] { display:none; }
        .text-button { background:transparent; border:0; color:#b44848; cursor:pointer; font:inherit; font-size:.82rem; }
        .cart-empty { align-items:center; color:#63777d; display:flex; flex:1 1 0; flex-direction:column; gap:6px; justify-content:center; min-height:115px; text-align:center; }
        .cart-empty[hidden] { display:none; }
        .cart-empty span { color:#88aaa4; font-size:2rem; }
        .cart-empty strong { color:#30484e; font-size:.95rem; }
        .cart-empty small { font-size:.82rem; }
        .cart-lines { flex:1 1 0; height:auto; max-height:none; min-height:180px; overflow-y:auto; }
        .cart-lines[hidden] { display:none; }
        .cart-line { align-items:flex-start; background:rgba(239,247,245,.75); border-bottom:1px solid #dce9e7; display:flex; gap:12px; justify-content:space-between; min-height:76px; padding:8px 10px; }
        .cart-line-main { min-width:0; }
        .cart-line-main>strong { color:#253c43; display:block; font-size:.84rem; overflow-wrap:anywhere; }
        .cart-line-main>small { color:#71848a; font-size:.68rem; }
        .cart-line-total { color:#1c3e42; flex:none; font-size:.82rem; }
        .promo-badge { background:#fff1c7; border-radius:4px; color:#805b09; font-size:.65rem; padding:2px 5px; }
        .cart-line-controls { align-items:center; display:flex; gap:6px; margin-top:5px; }
        .cart-line[aria-busy="true"] .cart-line-controls::after { color:#60777a; content:"Saving…"; font-size:.65rem; }
        .quantity-button { background:#fff; border:1px solid #bdd8d2; border-radius:5px; color:#176d62; cursor:pointer; height:25px; width:28px; }
        .cart-line-controls>span { color:#233b40; font-size:.76rem; min-width:18px; text-align:center; }
        .remove-line { background:transparent; border:0; color:#b44848; cursor:pointer; font-size:.67rem; margin-left:3px; }
        .cart-line-discount { display:grid; gap:5px; grid-template-columns:repeat(2,minmax(0,1fr)); margin-top:6px; }
        .cart-line-discount label { color:#6b7e83; display:grid; font-size:.58rem; gap:2px; min-width:0; }
        .cart-line-discount select,.cart-line-discount input { background:#fff; border:1px solid #d1e0de; border-radius:4px; color:#354c51; font:inherit; font-size:.63rem; min-width:0; padding:4px; width:100%; }
        .cart-line-discount :disabled { opacity:.58; }
        .cart-line-discount-applied { color:#14745f; display:block; font-size:.66rem; font-weight:700; margin-top:4px; }
        .cart-item-eligibility { color:#397963; display:block; font-size:.61rem; margin-top:4px; }
        .cart-calculations { border-top:1px solid #d2e1df; flex:none; margin-top:5px; padding-top:4px; }
        .cart-calculations>div { align-items:center; color:#53686e; display:flex; font-size:.72rem; justify-content:space-between; padding:2px 0; }
        .cart-calculations strong { color:#293e43; font-variant-numeric:tabular-nums; }
        .cart-calculations .cart-grand-total { border-top:1px solid #d2e1df; color:#253d42; font-size:.86rem; margin-top:3px; padding-top:5px; }
        .cart-grand-total strong { color:#0b8d7e; font-size:1.08rem; }
        .cart-discount-hint { color:#71848a; font-size:.62rem; margin:4px 0 0; }
        .cart-discount-hint[hidden] { display:none; }
        .payment-detail label { color:#43585e; font-size:.78rem; font-weight:700; }
        .payment-detail input { width:100%; }
        .payment-detail input { background:#fff; border:1px solid #c8d9d7; color:#263b40; }
        .payment-section { border-top:1px solid #d2e1df; flex:none; margin-top:10px; padding-top:10px; }
        .payment-section h3 { color:#293e43; font-size:.95rem; margin:0 0 8px; }
        .payment-options { display:grid; gap:7px; grid-template-columns:repeat(4,minmax(0,1fr)); }
        .payment-option { background:#f1f6f5; border:1px solid #d3e1df; border-radius:7px; color:#53686e; cursor:pointer; font:inherit; font-size:.73rem; padding:9px 4px; }
        .payment-option.selected { background:#0d8175; border-color:#0d8175; color:#fff; }
        .payment-detail { display:grid; gap:5px; margin-top:9px; }
        .payment-detail[hidden] { display:none; }
        .payment-detail p { color:#72e6c6; font-size:.75rem; margin:0; text-align:right; }
        .open-payment-button { align-items:center; background:linear-gradient(105deg,#18b69e,#0d8279); border:1px solid rgba(123,255,222,.18); border-radius:8px; box-shadow:0 7px 18px rgba(7,128,112,.18); color:#fff; cursor:pointer; display:flex; flex:none; font:inherit; font-size:.9rem; font-weight:800; justify-content:space-between; margin-top:9px; padding:11px 13px; width:100%; }
        .open-payment-button:hover { filter:brightness(1.07); }
        .open-payment-button:disabled { background:#829895; box-shadow:none; cursor:not-allowed; }
        .open-payment-button strong { font-size:1.03rem; }
        .complete-sale-button { background:linear-gradient(105deg,#18b69e,#0d8279); border:1px solid rgba(123,255,222,.18); border-radius:8px; box-shadow:0 7px 18px rgba(7,128,112,.18); color:#fff; cursor:pointer; font:inherit; font-size:.9rem; font-weight:800; margin-top:9px; padding:12px; width:100%; }
        .complete-sale-button:hover { filter:brightness(1.07); }
        .complete-sale-button:disabled { background:#415361; cursor:not-allowed; }
        .shift-required-note,.cart-footnote { color:#6f8388; flex:none; font-size:.7rem; margin:6px 0 0; text-align:center; }
        .sale-dialog { background:#14232f; border:1px solid #315164; border-radius:14px; color:#e7eef6; max-width:410px; padding:26px; text-align:center; width:calc(100% - 30px); }
        .sale-dialog::backdrop { background:rgba(2,8,15,.72); backdrop-filter:blur(3px); }
        .sale-dialog-icon { align-items:center; background:#0e5447; border:1px solid #20b89c; border-radius:50%; color:#9af3d4; display:flex; font-size:2rem; height:60px; justify-content:center; margin:0 auto 13px; width:60px; }
        .sale-dialog h2 { color:#f8fafc; margin:0; }
        .sale-dialog p { color:#b5c3cf; }
        .sale-dialog-actions { display:flex; flex-wrap:wrap; gap:10px; justify-content:center; }
        .clear-cart-dialog,.cashier-phone-dialog { background:linear-gradient(155deg,#fff,#f1f8f6); border:1px solid #cadeda; border-radius:14px; box-shadow:0 24px 80px rgba(0,0,0,.4); color:#20373d; margin:auto; max-width:440px; padding:22px; width:calc(100% - 28px); }
        .clear-cart-dialog::backdrop,.cashier-phone-dialog::backdrop { background:rgba(2,8,15,.74); backdrop-filter:blur(4px); }
        .payment-confirmation-dialog { background:linear-gradient(155deg,#fff,#f1f8f6); border:1px solid #cadeda; border-radius:18px; box-shadow:0 24px 80px rgba(0,0,0,.45); color:#20373d; margin:auto; max-width:420px; padding:28px; text-align:center; width:calc(100% - 32px); }
        .payment-confirmation-dialog::backdrop { background:rgba(2,8,15,.78); backdrop-filter:blur(5px); }
        .payment-confirmation-icon { align-items:center; background:#e2f8ed; border:1px solid #80d7ad; border-radius:50%; color:#16814f; display:flex; font-size:2rem; height:58px; justify-content:center; margin:0 auto 12px; width:58px; }
        .payment-confirmation-dialog .cashier-kicker { color:#148168; font-size:.65rem; font-weight:800; letter-spacing:.12em; margin:0 0 5px; }
        .payment-confirmation-dialog h2 { color:#20373d; font-size:1.35rem; margin:0; }
        .confirmation-change { background:#eaf8f1; border:1px solid #b5e5ca; border-radius:10px; color:#315b47; margin:18px 0 10px; padding:12px; }
        .confirmation-change[hidden],.payment-confirmation-details [hidden] { display:none; }
        .confirmation-change strong { color:#126c43; display:block; font-size:1.65rem; margin-top:3px; }
        .payment-confirmation-details { background:#f6faf9; border:1px solid #dce8e5; border-radius:10px; margin:14px 0 18px; padding:4px 14px; text-align:left; }
        .payment-confirmation-details>div { border-bottom:1px solid #e3ecea; padding:9px 0; }
        .payment-confirmation-details>div:last-child { border-bottom:0; }
        .payment-confirmation-details dt { color:#73868a; font-size:.68rem; font-weight:700; text-transform:uppercase; }
        .payment-confirmation-details dd { color:#243b40; font-size:.92rem; font-weight:800; margin:2px 0 0; overflow-wrap:anywhere; }
        .payment-confirmation-button { background:linear-gradient(105deg,#18b69e,#0d8279); border:0; border-radius:9px; color:#fff; cursor:pointer; font:inherit; font-size:.9rem; font-weight:800; min-height:46px; padding:10px 16px; width:100%; }
        .clear-cart-dialog h2,.cashier-phone-dialog h2 { color:#20373d; font-size:1.2rem; margin:0; }
        .clear-cart-dialog p,.cashier-phone-dialog>p { color:#586f74; font-size:.8rem; }
        .clear-cart-actions { display:flex; gap:8px; justify-content:flex-end; margin-top:16px; }
        .clear-cart-confirm { background:#a43c36; border:1px solid #a43c36; border-radius:7px; color:#fff; cursor:pointer; font:inherit; font-size:.78rem; font-weight:700; padding:8px 12px; }
        .cashier-logout-form { margin:0; }
        .cashier-logout-cancel { background:#fff; border:1px solid #cbd9d7; border-radius:7px; color:#42585d; cursor:pointer; font:inherit; font-size:.78rem; padding:8px 12px; }
        .cashier-phone-dialog>header { align-items:flex-start; display:flex; justify-content:space-between; }
        .cashier-phone-dialog>header button { background:#e9f1ef; border:1px solid #cbd9d7; border-radius:8px; color:#42585d; cursor:pointer; font:inherit; font-size:1.4rem; height:36px; width:36px; }
        #cashier-phone-qr { display:flex; justify-content:center; margin:14px auto; min-height:1px; }
        #cashier-phone-status { color:#176d62; font-size:.78rem; text-align:center; }
        #cashier-phone-link { display:block; font-size:.78rem; text-align:center; }
        #cashier-phone-link[hidden] { display:none; }
        .payment-dialog { background:linear-gradient(155deg,#fff,#f1f8f6); border:1px solid #cadeda; border-radius:16px; box-shadow:0 24px 80px rgba(0,0,0,.45); color:#20373d; margin:auto; max-height:92vh; max-width:900px; overflow-y:auto; padding:22px; width:calc(100% - 32px); }
        .payment-dialog::backdrop { background:rgba(2,8,15,.76); backdrop-filter:blur(5px); }
        .payment-dialog-header { align-items:flex-start; display:flex; justify-content:space-between; }
        .payment-dialog-header h2 { color:#20373d; font-size:1.25rem; margin:0; }
        .payment-dialog-close { align-items:center; background:#e9f1ef; border:1px solid #cbd9d7; border-radius:8px; color:#42585d; cursor:pointer; display:flex; font:inherit; font-size:1.4rem; height:36px; justify-content:center; width:36px; }
        .payment-dialog-total { align-items:center; background:#eaf5f2; border:1px solid #d3e4e0; border-radius:9px; color:#496166; display:flex; justify-content:space-between; margin-top:16px; padding:12px 14px; }
        .payment-dialog-total strong { color:#078675; font-size:1.45rem; }
        .payment-dialog-breakdown { display:grid; gap:4px; margin:8px 1px 3px; }
        .payment-dialog-breakdown>div { color:#60777a; display:flex; font-size:.73rem; justify-content:space-between; }
        .payment-dialog-breakdown strong { color:#32494d; font-variant-numeric:tabular-nums; }
        .payment-empty-message { background:#fff8e6; border:1px solid #ecd7a4; border-radius:7px; color:#765b21; font-size:.78rem; margin:9px 0 0; padding:9px 11px; }
        .payment-empty-message[hidden] { display:none; }
        .payment-error { background:#fff1f0; border:1px solid #f0c2bd; border-radius:6px; color:#9f302a; font-size:.74rem; margin:8px 0 0; padding:8px; }
        .payment-error[hidden] { display:none; }
        .payment-dialog .payment-section { border:0; margin-top:0; padding-top:14px; }
        .payment-dialog .payment-options { grid-template-columns:repeat(4,minmax(0,1fr)); }
        .payment-dialog .payment-detail label { color:#40565c; }
        .payment-dialog .payment-detail input { font:inherit; padding:10px; }
        .payment-success[hidden] { display:none; }
        .receipt-preview-subtitle { color:#71848a; font-size:.95rem; margin:6px 0 0; }
        .receipt-printer-header { align-items:center; display:flex; gap:10px; margin-left:auto; }
        .printer-connection-badge { align-items:center; background:#fff; border:1px solid #dce7e5; border-radius:999px; color:#61777b; display:flex; font-size:.8rem; font-weight:700; gap:9px; padding:10px 14px; white-space:nowrap; }
        .printer-connection-dot { background:#89999b; border-radius:50%; height:9px; width:9px; }
        .printer-connection-badge.is-connected { color:#14745f; }
        .printer-connection-badge.is-connected .printer-connection-dot { background:#16a36d; }
        .printer-connect-button { align-items:center; background:#fff; border:1px solid #dce7e5; border-radius:50%; color:#32796f; cursor:pointer; display:flex; font:inherit; font-size:1.2rem; height:48px; justify-content:center; width:48px; }
        .printer-connect-button:disabled { cursor:wait; opacity:.6; }
        .payment-dialog.is-receipt-preview[open] { box-sizing:border-box; display:flex; flex-direction:column; height:min(95vh,1000px); max-height:95vh; max-width:760px; overflow:hidden; padding:20px; width:calc(100% - 32px); }
        .payment-dialog.is-receipt-preview .payment-dialog-header { align-items:center; flex:none; gap:12px; margin-bottom:18px; }
        .payment-dialog.is-receipt-preview .payment-dialog-header .cashier-kicker,
        .payment-dialog.is-receipt-preview .payment-dialog-total,
        .payment-dialog.is-receipt-preview .payment-dialog-breakdown,
        .payment-dialog.is-receipt-preview #payment-empty-message,
        .payment-dialog.is-receipt-preview .shift-required-note { display:none; }
        .payment-dialog.is-receipt-preview .payment-options { display:none; }
        .payment-dialog.is-receipt-preview .payment-dialog-header h2 { font-size:2rem; font-weight:500; letter-spacing:-.04em; }
        .payment-dialog.is-receipt-preview .payment-section { display:flex; flex:1; flex-direction:column; min-height:0; padding:0; }
        .payment-dialog.is-receipt-preview .payment-success:not([hidden]) { display:flex; flex:1; flex-direction:column; gap:12px; min-height:0; }
        .receipt-preview-viewport { background:#e9f1ef; border:1px solid #dce8e5; border-radius:20px; flex:1; min-height:0; overflow:auto; padding:14px; }
        .receipt-preview-content { margin:0 auto; max-width:520px; }
        .receipt-paper { background:#fff; box-shadow:0 6px 22px rgba(24,52,48,.12); box-sizing:border-box; color:#171717; font-family:Arial,Helvetica,sans-serif; margin:0 auto; max-width:520px; padding:26px 20px; width:100%; }
        .receipt-paper-header { border-bottom:2px solid #222; min-width:0; padding:0 0 16px; text-align:center; }
        .receipt-paper-header h3 { color:#111; font-size:2rem; line-height:1.1; margin:8px 0; overflow-wrap:anywhere; }
        .receipt-paper-header p { color:#222; font-size:1.1rem; font-weight:700; margin:5px 0; overflow-wrap:anywhere; white-space:pre-line; }
        .receipt-paper-header h4 { color:#111; font-size:1.15rem; margin:14px 0 0; text-transform:uppercase; }
        .receipt-paper-details { border-bottom:1px solid #333; display:grid; gap:12px 20px; grid-template-columns:repeat(2,minmax(0,1fr)); margin:14px 0 0; padding:0 0 14px; }
        .receipt-paper-details dt { color:#5f6969; font-size:.78rem; font-weight:700; }
        .receipt-paper-details dd { color:#151a1a; font-size:.95rem; font-weight:800; margin:3px 0 0; overflow-wrap:anywhere; }
        .receipt-paper-table-wrap { min-width:0; overflow-x:hidden; width:100%; }
        .receipt-paper-table { border-collapse:collapse; font-size:.88rem; min-width:0; table-layout:fixed; width:100%; }
        .receipt-column-description { width:43%; }
        .receipt-column-rate { width:20%; }
        .receipt-column-quantity { width:12%; }
        .receipt-column-amount { width:25%; }
        .receipt-paper-table th,.receipt-paper-table td { border-bottom:1px solid #aaa; overflow-wrap:anywhere; padding:9px 4px; text-align:left; vertical-align:top; white-space:normal; }
        .receipt-paper-table thead th { border-bottom:2px solid #222; color:#111; font-size:.9rem; }
        .receipt-paper-table td:nth-child(n+2),.receipt-paper-table tfoot td { font-variant-numeric:tabular-nums; }
        .receipt-paper-table td:first-child strong,.receipt-paper-table td:first-child small { display:block; }
        .receipt-paper-table td:first-child small { color:#505858; font-size:.78rem; margin-top:3px; }
        .receipt-paper-table tfoot th { color:#222; text-align:right; }
        .receipt-paper-table .receipt-paper-total th,.receipt-paper-table .receipt-paper-total td { border-top:2px solid #222; color:#111; font-size:1.3rem; font-weight:900; }
        .receipt-promo-tag { background:#fef3c7; border-radius:4px; color:#805b09; font:700 .65rem Arial,sans-serif; padding:2px 4px; }
        .receipt-paper-thanks { color:#4e5e5e; font-family:Arial,sans-serif; font-size:.9rem; margin:22px 0 0; text-align:center; }
        .receipt-preview-tools { flex:none; }
        .receipt-preview-tools-row { align-items:center; display:flex; justify-content:space-between; }
        .receipt-printer-controls { align-items:center; display:flex; flex:none; gap:8px; justify-content:flex-end; }
        .receipt-printer-controls label { color:#43585e; font-size:.76rem; font-weight:700; }
        .receipt-printer-controls select { background:#fff; border:1px solid #c8d9d7; border-radius:6px; color:#263b40; font:inherit; padding:7px; }
        .printer-status { background:transparent; border-radius:6px; color:#71848a; font-size:.7rem; margin:3px 0 0; min-height:1em; padding:2px 0; }
        .printer-status.is-success { color:#166534; }
        .printer-status.is-error { background:#fee2e2; color:#991b1b; padding:8px; }
        .receipt-browser-link { color:#087d70; display:inline-block; font-size:.76rem; font-weight:700; margin:2px 0; }
        .receipt-preview-actions { display:flex; flex:none; gap:10px; }
        .back-to-checkout-button { background:#fff; border:1px solid #cfddda; border-radius:999px; color:#28766c; cursor:pointer; flex:1; font:inherit; font-size:.78rem; font-weight:800; letter-spacing:.04em; padding:8px 14px; text-transform:uppercase; }
        .receipt-preview-actions .complete-sale-button { flex:1.1; margin-top:0; }
        .payment-dialog.is-receipt-preview .complete-sale-button { border-radius:999px; box-shadow:0 6px 16px rgba(7,128,112,.24); font-size:.78rem; letter-spacing:.04em; min-height:38px; padding:8px 14px; text-transform:uppercase; }
        .payment-dialog.is-receipt-preview .cart-footnote { flex:none; margin-top:5px; }
        .receipt-preview-subtitle[hidden],.receipt-printer-header[hidden] { display:none; }
        .payment-dialog .payment-detail p { color:#078675; }
        .payment-dialog .shift-required-note,.payment-dialog .cart-footnote { color:#63777d; }
        .cashier-action-tray { align-items:center; background:linear-gradient(100deg,#10212c,#132936); border:1px solid #2b4351; border-radius:10px; box-shadow:0 10px 24px rgba(0,0,0,.2); display:flex; flex:none; flex-wrap:wrap; gap:6px; grid-column:1; grid-row:2; justify-content:flex-start; margin:0; min-width:0; padding:5px; }
        .tray-action { align-items:center; background:transparent; border:1px solid transparent; border-radius:7px; color:#aebdc8; cursor:pointer; display:flex; flex:none; font:inherit; font-size:.65rem; gap:6px; justify-content:center; min-width:105px; padding:6px 10px; text-decoration:none; }
        .tray-action>span:first-child { color:#70deca; font-size:.95rem; }
        .tray-action:hover,.tray-action.is-selected { background:#1b3441; border-color:#335161; color:#f0f8fa; }
        .tray-action-primary { background:linear-gradient(110deg,#16a991,#0e8178); color:#fff; font-weight:800; }
        .tray-action-primary>span:first-child { color:#d5fff3; }
        .tray-action-primary:hover { background:linear-gradient(110deg,#1bbda1,#11958b); border-color:#4ac7ae; }
        .sales-sync-indicator { background:#20b89c; border-radius:50%; display:inline-block; height:6px; margin-left:4px; vertical-align:middle; width:6px; }
        .sales-sync-indicator.is-error { background:#f59e0b; }
        .tray-action-products { color:#c8f4e7; }
        .tray-action-products>span:first-child { align-items:center; background:#174c47; border-radius:50%; color:#91f0d2; display:inline-flex; height:19px; justify-content:center; width:19px; }
        .tray-action-products:hover { background:#173c3b; border-color:#27766c; }
        .scan-report-view { display:flex; flex:1; flex-direction:column; min-height:0; overflow:hidden; }
        .scan-report-heading { align-items:center; display:flex; flex:none; justify-content:space-between; padding:5px 4px 10px; }
        .scan-report-heading h2 { color:#f4fafb; font-size:1.15rem; letter-spacing:-.02em; margin:0; }
        .scan-report-heading p:not(.cashier-kicker) { color:#8ea1b1; font-size:.68rem; margin:2px 0 0; }
        .scan-report-actions { align-items:center; display:flex; gap:8px; }
        .scan-customer-qr-button { background:#0d605a; border:1px solid #168b7d; border-radius:7px; color:#d5fff3; cursor:pointer; font:inherit; font-size:.63rem; font-weight:700; padding:7px 10px; }
        .scan-customer-qr-button:hover { background:#11756b; }
        .scan-customer-qr-button:disabled { cursor:wait; opacity:.65; }
        .customer-qr-dialog { background:linear-gradient(155deg,#152a38,#0c1722); border:1px solid #315164; border-radius:16px; box-shadow:0 24px 80px rgba(0,0,0,.5); color:#e7eef6; margin:auto; max-height:calc(100vh - 32px); max-width:880px; overflow:auto; padding:20px; width:calc(100% - 32px); }
        @supports (height:100dvh) { .customer-qr-dialog { max-height:calc(100dvh - 32px); } }
        .customer-qr-dialog[open] { animation:customer-qr-dialog-in .18s ease-out; }
        .customer-qr-dialog::backdrop { background:rgba(2,8,15,.78); backdrop-filter:blur(5px); }
        .customer-qr-dialog-header { align-items:flex-start; display:flex; justify-content:space-between; margin-bottom:16px; }
        .customer-qr-dialog-header h2 { color:#f4fafb; font-size:1.35rem; margin:0; }
        .customer-qr-dialog-header p:not(.cashier-kicker) { color:#9cb0bc; font-size:.78rem; margin:4px 0 0; }
        .customer-qr-dialog-close { align-items:center; background:#1b303d; border:1px solid #385366; border-radius:8px; color:#dce9ef; cursor:pointer; display:flex; font:inherit; font-size:1.5rem; height:38px; justify-content:center; line-height:1; width:38px; }
        .customer-qr-dialog-close:hover { background:#284252; }
        .customer-qr-viewfinder { background:#050b10; border:1px solid #345365; border-radius:12px; min-height:200px; overflow:hidden; position:relative; }
        #customer-qr-reader { margin:auto; max-width:100%; width:100%; }
        #customer-qr-reader video { height:auto !important; max-height:62vh !important; max-width:100% !important; object-fit:contain; width:100% !important; }
        .customer-qr-viewfinder #customer-qr-reader__dashboard { display:none !important; }
        .customer-qr-frame { border:0; height:min(64%,360px); left:50%; pointer-events:none; position:absolute; top:50%; transform:translate(-50%,-50%); width:min(64%,360px); }
        .customer-qr-frame i { border-color:#74f1d2; border-style:solid; height:25px; position:absolute; width:25px; }
        .customer-qr-frame i:nth-child(1) { border-width:3px 0 0 3px; left:0; top:0; }
        .customer-qr-frame i:nth-child(2) { border-width:3px 3px 0 0; right:0; top:0; }
        .customer-qr-frame i:nth-child(3) { border-width:0 0 3px 3px; bottom:0; left:0; }
        .customer-qr-frame i:nth-child(4) { border-width:0 3px 3px 0; bottom:0; right:0; }
        .customer-qr-status { color:#d8e8ed; font-size:.82rem; margin:14px 0 0; text-align:center; }
        .customer-qr-hint { color:#8299a7; font-size:.68rem; margin:5px 0 0; text-align:center; }
        @keyframes customer-qr-dialog-in { from { opacity:0; transform:translateY(8px) scale(.98); } to { opacity:1; transform:translateY(0) scale(1); } }
        .report-live-indicator { align-items:center; background:#0d302d; border:1px solid #1a5d53; border-radius:999px; color:#9cebd5; display:inline-flex; font-size:.62rem; gap:6px; padding:5px 9px; }
        .report-live-indicator i { background:#43d6a5; border-radius:50%; box-shadow:0 0 10px rgba(67,214,165,.65); height:6px; width:6px; }
        .scan-report-summary { align-items:center; background:linear-gradient(105deg,#132a35,#11232e); border:1px solid #294352; border-radius:9px; display:flex; flex:none; gap:28px; margin:0 0 9px; padding:8px 11px; }
        .scan-report-summary div { display:grid; gap:1px; }
        .scan-report-summary span { color:#8da1af; font-size:.59rem; }
        .scan-report-summary strong { color:#e9fbf5; font-size:.95rem; line-height:1.1; }
        .scan-report-summary strong small { color:#91a5b2; font-size:.59rem; font-weight:500; }
        .scan-report-summary>p { color:#7f929f; font-size:.6rem; margin:0 0 0 auto; }
        .scan-report-list { flex:1; min-height:0; overflow-y:auto; }
        .scan-report-row { align-items:center; border-bottom:1px solid #253a49; display:grid; gap:10px; grid-template-columns:34px minmax(0,1fr) auto 84px 27px; min-height:56px; padding:7px 5px; }
        .scan-report-row:hover { background:rgba(38,67,78,.28); }
        .scan-report-avatar { align-items:center; background:linear-gradient(145deg,#175b55,#173a46); border:1px solid #2d746c; border-radius:50%; color:#bff9e7; display:flex; font-size:.78rem; font-weight:800; height:31px; justify-content:center; width:31px; }
        .scan-report-customer { display:grid; min-width:0; }
        .scan-report-customer-link { min-width:0; text-decoration:none; }
        .scan-report-customer-link:hover strong,.scan-report-customer-link:focus-visible strong { color:#65e8c1; text-decoration:underline; }
        .scan-report-customer-action { background:transparent; border:0; cursor:pointer; font:inherit; min-width:0; padding:0; text-align:left; }
        .scan-report-customer-action:hover strong,.scan-report-customer-action:focus-visible strong { color:#65e8c1; text-decoration:underline; }
        .scan-report-customer strong { color:#e7f0f4; font-size:.72rem; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
        .scan-report-customer span,.scan-report-meta time { color:#8397a5; font-size:.6rem; }
        .scan-report-meta { align-items:flex-end; display:flex; flex-direction:column; gap:3px; }
        .scan-status { background:#203442; border:1px solid #344d5c; border-radius:999px; color:#b2c2cc; font-size:.53rem; font-weight:800; letter-spacing:.03em; padding:2px 6px; }
        .scan-status.is-paid { background:#0d342e; border-color:#1b6658; color:#8ce5c8; }
        .scan-report-total { color:#d9f7ed; font-size:.7rem; font-variant-numeric:tabular-nums; text-align:right; }
        .scan-report-open { align-items:center; background:transparent; border:1px solid #345162; border-radius:6px; color:#92d8c8; cursor:pointer; display:flex; font-family:inherit; font-size:.8rem; height:25px; justify-content:center; padding:0; text-decoration:none; width:25px; }
        .scan-report-open:hover { background:#14574f; border-color:#24a28f; }
        .scan-report-open-placeholder { width:25px; }
        .scan-report-empty { align-items:center; color:#8498a7; display:flex; flex:1; flex-direction:column; justify-content:center; min-height:190px; text-align:center; }
        .scan-cart-actions-dialog { background:#12212d; border:1px solid #315164; border-radius:16px; color:#e7eef6; max-width:380px; padding:24px; width:calc(100% - 28px); }
        .scan-cart-actions-dialog::backdrop { backdrop-filter:blur(3px); background:rgba(2,8,15,.72); }
        .scan-cart-actions-dialog h2 { margin:2px 0 8px; }
        .scan-cart-actions-dialog>p:not(.cashier-kicker) { color:#9cb0bc; overflow-wrap:anywhere; }
        .scan-cart-action-buttons { display:grid; gap:9px; margin-top:18px; }
        .scan-cart-view-link,.scan-cart-delete-button,.scan-cart-actions-close { align-items:center; border:1px solid #345162; border-radius:8px; cursor:pointer; display:flex; font:inherit; font-size:.85rem; font-weight:750; justify-content:center; min-height:42px; padding:9px 12px; text-decoration:none; }
        .scan-cart-view-link { background:#087e70; border-color:#159b88; color:#fff; }
        .scan-cart-delete-button { background:#48282c; border-color:#8a4548; color:#ffd7d8; }
        .scan-cart-actions-close { background:#1b2b37; color:#d5e0e7; }
        #scan-cart-actions-status { color:#ffb7b7; font-size:.8rem; margin-bottom:0; }
        .scan-report-empty>span { color:#4e8d82; font-size:2rem; }
        .scan-report-empty strong { color:#d3e2e8; font-size:.85rem; }
        .scan-report-empty p { font-size:.68rem; margin:3px 0; }
        .sales-report-view { background:linear-gradient(145deg,#fff,#f3f8f8); border:1px solid #d5e5e3; border-radius:11px; box-shadow:0 12px 30px rgba(2,12,22,.14); color:#17212b; display:flex; flex:1; flex-direction:column; min-height:0; overflow:hidden; padding:14px; }
        .sales-report-heading { align-items:center; display:flex; flex:none; justify-content:space-between; padding:1px 2px 9px; }
        .sales-report-kicker { color:#0f766e; font-size:.56rem; font-weight:800; letter-spacing:.13em; margin:0 0 2px; }
        .sales-report-heading h2 { color:#142a34; font-size:1.13rem; letter-spacing:-.02em; margin:0; }
        .sales-report-heading p:not(.sales-report-kicker) { color:#71818a; font-size:.66rem; margin:2px 0 0; }
        .sales-full-report { background:#e9f7f3; border:1px solid #b8e3d8; border-radius:7px; color:#11685d; font-size:.65rem; font-weight:700; padding:6px 9px; text-decoration:none; }
        .sales-report-controls { align-items:center; background:#f0f7f7; border:1px solid #d9e8e7; border-radius:8px; display:flex; flex:none; gap:7px; margin-bottom:9px; padding:6px 8px; }
        .sales-report-controls label { color:#50636c; font-size:.63rem; font-weight:700; }
        .sales-report-controls input { background:white; border:1px solid #cbd9d8; border-radius:5px; color:#24353d; font:inherit; font-size:.67rem; padding:5px 7px; }
        .sales-report-controls select { background:#fff; border:1px solid #cbd9d8; border-radius:5px; color:#24353d; font:inherit; font-size:.65rem; padding:5px 7px; }
        .sales-refresh-button { background:#e3f5ef; border:1px solid #b2dfd1; border-radius:5px; color:#126657; cursor:pointer; font:inherit; font-size:.64rem; font-weight:700; padding:5px 8px; }
        .sales-print-button,.sales-browser-print-button { border:1px solid #0f766e; border-radius:5px; cursor:pointer; font:inherit; font-size:.64rem; font-weight:800; padding:6px 9px; }
        .sales-print-button { background:#0f766e; color:#fff; }
        .sales-browser-print-button { background:#fff; color:#11685d; }
        .sales-print-button:disabled { cursor:wait; opacity:.65; }
        .sales-report-controls>span { color:#71838b; font-size:.6rem; margin-left:auto; }
        .sales-report-print-status { color:#087c6c; flex:none; font-size:.64rem; margin:-5px 2px 6px; min-height:0; }
        .sales-report-print-status:empty { display:none; }
        .sales-metric-grid { display:grid; flex:none; gap:7px; grid-template-columns:1.25fr repeat(3,minmax(0,1fr)); margin-bottom:10px; }
        .sales-metric { background:#fff; border:1px solid #dce8e7; border-radius:8px; display:grid; gap:3px; padding:8px 10px; }
        .sales-metric-primary { background:linear-gradient(125deg,#e7faf4,#f4fbfa); border-color:#afe1d4; }
        .sales-metric span { color:#667b82; font-size:.58rem; }
        .sales-metric strong { color:#263942; font-size:1rem; font-variant-numeric:tabular-nums; }
        .sales-metric-primary strong { color:#087c6c; font-size:1.16rem; }
        .sales-transaction-heading { align-items:center; display:flex; flex:none; justify-content:space-between; padding:0 2px 5px; }
        .sales-transaction-heading h3 { color:#253943; font-size:.74rem; margin:0; }
        .sales-transaction-heading span { color:#829198; font-size:.57rem; }
        .sales-transaction-list { flex:1; min-height:0; overflow:auto; }
        .sales-transaction-row { align-items:center; border-bottom:1px solid #e3eceb; display:grid; gap:8px; grid-template-columns:38px minmax(0,1fr) 64px 76px 76px 26px; min-height:47px; padding:5px 3px; }
        .sales-transaction-row:hover { background:#f0f9f7; }
        .sales-transaction-row.is-voided { background:#fff4f3; }
        .sales-transaction-id { color:#638078; font-size:.64rem; font-weight:800; }
        .sales-transaction-customer { display:grid; min-width:0; }
        .sales-transaction-customer strong { color:#273a42; font-size:.66rem; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
        .sales-transaction-customer span { color:#839197; font-size:.56rem; }
        .sales-method { color:#567078; font-size:.57rem; font-weight:700; }
        .sales-transaction-status { background:#e8f7ef; border-radius:999px; color:#16734f; font-size:.52rem; font-weight:800; justify-self:start; padding:2px 6px; }
        .is-voided .sales-transaction-status { background:#fde4e2; color:#a7332c; }
        .sales-transaction-total { color:#1e3d41; font-size:.66rem; font-variant-numeric:tabular-nums; text-align:right; }
        .sales-receipt-link { align-items:center; border:1px solid #cbdedb; border-radius:5px; color:#157264; display:flex; font-size:.75rem; height:23px; justify-content:center; text-decoration:none; width:23px; }
        .sales-report-empty { align-items:center; color:#829198; display:flex; flex-direction:column; justify-content:center; min-height:145px; text-align:center; }
        .sales-report-empty>span { color:#65a89c; font-size:1.7rem; }
        .sales-report-empty strong { color:#40565e; font-size:.74rem; }
        .sales-report-empty p { font-size:.62rem; margin:2px 0; }
        .sr-only { height:1px; margin:-1px; overflow:hidden; position:absolute; width:1px; clip:rect(0,0,0,0); }
        @media(max-width:1100px) and (min-width:741px) {
            .cashier-register-layout { grid-template-columns:minmax(0,1fr) minmax(0,1.1fr); }
            .product-grid { grid-template-columns:repeat(2,minmax(0,1fr)); }
        }
        @media(max-height:700px) and (min-width:741px) {
            .cashier-topbar { margin-bottom:4px; min-height:36px; }
            .cashier-topbar h1 { font-size:1.15rem; }
            .cashier-topbar-actions { gap:5px; }
            .cashier-action-tray { margin-top:6px; }
            .catalog-pane,.cart-pane { padding:8px; }
            .catalog-product-image { height:72px; }
            .catalog-product-details { padding:7px; }
            .cart-calculations { margin-top:3px; padding-top:3px; }
            .payment-section { margin-top:5px; padding-top:5px; }
        }
        @media(max-width:1100px) {
            .cashier-title-group { gap:6px; }
            .cashier-topbar { align-items:center; }
        }
        @media(max-width:740px) {
            body.cashier-app-body { height:auto; min-height:100vh; overflow:auto; }
            .cashier-app-shell { height:auto; min-height:100vh; overflow:visible; padding:0; }
            .cashier-app-shell .site-content { height:auto; min-height:calc(100vh - 130px); overflow:visible; padding:12px; }
            .cashier-app-main { height:auto; min-height:calc(100vh - 54px); overflow:visible; }
            .cashier-app { min-height:calc(100vh - 54px); }
            .cashier-topbar { flex-wrap:nowrap; gap:5px; }
            .cashier-back-button { height:30px; width:30px; }
            .cashier-title-group { flex:0 1 auto; gap:4px; min-width:0; }
            .cashier-brand-logo { height:24px; width:24px; }
            .cashier-topbar h1 { font-size:.84rem; min-width:0; overflow:hidden; text-overflow:ellipsis; }
            .cashier-topbar-actions { flex:0 1 auto; justify-content:flex-end; }
            .shift-open-form { flex-wrap:nowrap; gap:4px; }
            .shift-open-form input { flex-basis:68px; padding:4px 5px; }
            .shift-open-form .cashier-primary-button { font-size:.62rem; padding:5px 6px; }
            .cashier-register-layout { display:flex; flex-direction:column; }
            .cashier-workspace { display:grid; flex:none; grid-template-columns:1fr; }
            .cashier-app.mobile-cart-focus .cashier-workspace { display:block; }
            .cashier-app.mobile-cart-focus .catalog-pane,.cashier-app.mobile-report-focus .cart-pane { display:none; }
            .catalog-pane { max-height:65vh; min-height:360px; }
            .scan-report-view { min-height:360px; }
            .sales-report-view { min-height:360px; }
            .scan-report-row { grid-template-columns:32px minmax(0,1fr) auto 70px 26px; }
            .sales-metric-grid { grid-template-columns:repeat(2,minmax(0,1fr)); }
            .sales-transaction-row { grid-template-columns:34px minmax(0,1fr) 54px 66px 68px 24px; }
            .sales-report-controls { flex-wrap:wrap; }
            .sales-report-controls>span { margin-left:0; }
            .product-grid { grid-template-columns:repeat(2,minmax(0,1fr)); }
            .cart-pane { height:440px; max-height:440px; min-height:440px; position:static; }
            .cart-lines { flex:1 1 0; height:auto; max-height:none; min-height:0; }
            .cashier-app.mobile-cart-focus .cart-pane { height:calc(100vh - 150px); height:calc(100dvh - 150px); max-height:calc(100vh - 150px); max-height:calc(100dvh - 150px); min-height:0; position:sticky; top:0; }
            .cashier-app.mobile-cart-focus .cart-lines { flex:1 1 0; height:auto; max-height:none; min-height:0; }
            .cashier-app.mobile-report-focus .catalog-pane { max-height:none; min-height:calc(100vh - 140px); }
            .catalog-product-image { height:90px; }
            .payment-dialog.is-receipt-preview[open] { max-width:760px; width:calc(100% - 24px); }
            .payment-dialog.is-receipt-preview .payment-dialog-header { flex-wrap:wrap; }
            .receipt-printer-header { margin-left:auto; }
            .receipt-preview-viewport { border-radius:16px; }
            .receipt-paper { padding:24px 18px; }
        }
        @media(max-width:520px) {
            .cashier-app-shell { padding-left:0; padding-right:0; }
            .cashier-topbar { align-items:center; flex-wrap:nowrap; gap:4px; }
            .cashier-title-group { flex:0 1 auto; flex-direction:row; flex-wrap:nowrap; gap:3px; }
            .cashier-brand-logo { height:20px; width:20px; }
            .cashier-topbar h1 { font-size:.72rem; min-width:0; overflow:hidden; text-overflow:ellipsis; }
            .shift-open-form { align-items:center; flex-direction:row; flex-wrap:nowrap; }
            .shift-open-form input { width:68px; }
            .cashier-shift-actions { flex-wrap:wrap; justify-content:flex-start; }
            .end-shift-dialog-actions { flex-direction:column-reverse; }
            .end-shift-cancel,.end-shift-confirm { min-height:42px; width:100%; }
            .product-grid { grid-template-columns:repeat(2,minmax(0,1fr)); }
            .catalog-pane,.cart-pane { padding:10px; }
            .catalog-product-image { height:82px; }
            .cashier-app-main { padding:0; }
            .cashier-topbar-actions { flex-wrap:nowrap; justify-content:flex-end; }
            .catalog-view-switch { overflow-x:auto; }
            .catalog-view-tab { flex:none; }
            .cashier-action-tray { bottom:0; justify-content:space-around; margin:8px -2px 0; position:sticky; z-index:5; }
            .cashier-action-tray { flex-wrap:nowrap; justify-content:flex-start; overflow-x:auto; }
            .tray-action { flex:0 0 68px; min-width:68px; padding:7px 2px; }
            .tray-action span:last-child { font-size:.57rem; }
            .tray-action-products { flex:0 0 34px; min-width:34px; }
            .tray-action-products>span:last-child { display:none; }
            .cashier-action-tray .cashier-settings-menu { flex:none; }
            .cashier-action-tray .cashier-settings-panel { bottom:42px; position:fixed; right:10px; }
            .sales-transaction-row { grid-template-columns:31px minmax(0,1fr) auto 60px 24px; }
            .sales-method { display:none; }
            .scan-report-actions { align-items:flex-end; flex-direction:column-reverse; }
            .customer-qr-dialog { padding:15px; }
            #customer-qr-reader video { max-height:58vh !important; }
            .customer-qr-frame { height:58%; width:72%; }
            .payment-dialog.is-receipt-preview[open] { border-radius:22px; max-height:96vh; padding:12px; width:calc(100% - 18px); }
            .payment-dialog.is-receipt-preview .payment-dialog-header { gap:8px; margin-bottom:10px; }
            .payment-dialog.is-receipt-preview .payment-dialog-header h2 { font-size:1.55rem; }
            .receipt-preview-subtitle { font-size:.82rem; }
            .receipt-printer-header { gap:6px; }
            .printer-connection-badge { font-size:.68rem; gap:6px; padding:8px 10px; }
            .printer-connect-button { font-size:1rem; height:40px; width:40px; }
            .receipt-preview-viewport { border-radius:14px; padding:8px; }
            .receipt-paper { padding:20px 13px; }
            .receipt-paper-header h3 { font-size:1.5rem; }
            .receipt-paper-header p { font-size:.9rem; }
            .receipt-paper-header h4 { font-size:.95rem; }
            .receipt-paper-details { gap:8px 12px; }
            .receipt-paper-details dt { font-size:.68rem; }
            .receipt-paper-details dd { font-size:.78rem; }
            .receipt-paper-table { font-size:.68rem; }
            .receipt-paper-table th,.receipt-paper-table td { padding:7px 2px; }
            .receipt-paper-table thead th { font-size:.62rem; }
            .receipt-paper-table td:first-child small { font-size:.65rem; }
            .receipt-paper-table .receipt-paper-total th,.receipt-paper-table .receipt-paper-total td { font-size:1rem; }
            .receipt-preview-tools-row { gap:8px; }
            .receipt-preview-actions { gap:7px; }
            .back-to-checkout-button,.payment-dialog.is-receipt-preview .complete-sale-button { font-size:.64rem; min-height:34px; padding:7px 6px; }
            .payment-dialog.is-receipt-preview .cart-footnote { font-size:.62rem; }
        }
        @media(prefers-reduced-motion:reduce) {
            .catalog-product,.catalog-product-image img,.add-product-button,.catalog-view-tab { transition:none; }
        }
    </style>
@endsection
