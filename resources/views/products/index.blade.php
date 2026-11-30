@extends('layouts.app')

@section('title', 'Inventory | QuickScanPos')

@section('content')
    <section class="inventory-page">
        <header class="inventory-header">
            <div>
                <p class="inventory-eyebrow">STOCK CONTROL</p>
                <h1>Inventory</h1>
                <p class="inventory-subtitle">Monitor stock, receive deliveries, and keep products ready for sale.</p>
            </div>
            <a class="button inventory-add-button" href="{{ route('products.create') }}">＋ Register product</a>
        </header>

        <section class="inventory-metrics" aria-label="Inventory overview">
            <a class="inventory-metric" href="{{ route('inventory.index') }}">
                <span>Active products</span><strong>{{ number_format($activeProducts) }}</strong><small>Available in the register</small>
            </a>
            <a class="inventory-metric" href="{{ route('inventory.index') }}">
                <span>Units on hand</span><strong>{{ number_format($unitsInStock) }}</strong><small>Across active products</small>
            </a>
            <a class="inventory-metric inventory-metric-warning" href="{{ route('inventory.index', ['stock' => 'low']) }}">
                <span>Low stock</span><strong>{{ number_format($lowStockProducts) }}</strong><small>1–5 units · review reorder</small>
            </a>
            <a class="inventory-metric inventory-metric-critical" href="{{ route('inventory.index', ['stock' => 'out']) }}">
                <span>Out of stock</span><strong>{{ number_format($outOfStockProducts) }}</strong><small>Needs replenishment</small>
            </a>
            <article class="inventory-metric inventory-metric-value">
                <span>Stock cost value</span><strong>₱{{ number_format($inventoryCostValue, 2) }}</strong><small>Active stock × unit cost</small>
            </article>
        </section>

        <section class="inventory-card">
            <div class="inventory-section-heading">
                <div>
                    <h2>Stock overview</h2>
                    <p>Search products, check stock health, or receive new stock.</p>
                </div>
                <span class="inventory-live-label"><i aria-hidden="true"></i> Current stock</span>
            </div>

            <form method="GET" action="{{ route('inventory.index') }}" class="inventory-filters">
                <label class="inventory-search">
                    <span>Search inventory</span>
                    <input id="inventory-search" name="search" value="{{ $search }}" placeholder="Product, barcode, or category">
                </label>
                <label>
                    <span>Stock status</span>
                    <select id="stock-filter" name="stock">
                        <option value="all" @selected($stockFilter === 'all')>All stock</option>
                        <option value="low" @selected($stockFilter === 'low')>Low stock (1–5)</option>
                        <option value="out" @selected($stockFilter === 'out')>Out of stock</option>
                    </select>
                </label>
                <button class="button inventory-filter-button" type="submit">Apply filters</button>
                @if ($search !== '' || $stockFilter !== 'all')
                    <a class="inventory-clear-link" href="{{ route('inventory.index') }}">Clear</a>
                @endif
            </form>

            <div class="inventory-table-wrap">
                <table class="inventory-table">
                    <thead>
                        <tr><th>Product</th><th>Category</th><th>Unit cost</th><th>Retail price</th><th>On hand</th><th>Status</th><th>Actions</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($products as $product)
                            @php
                                $stockState = $product->stock_quantity === 0 ? 'out' : ($product->stock_quantity <= 5 ? 'low' : 'healthy');
                            @endphp
                            <tr>
                                <td>
                                    <div class="inventory-product">
                                        @if ($product->image_path)
                                            <img src="{{ route('products.image', $product) }}?v={{ hash('sha256', $product->image_path) }}" alt="" loading="lazy" decoding="async">
                                        @else
                                            <span class="inventory-product-placeholder" aria-hidden="true">{{ mb_strtoupper(mb_substr($product->name, 0, 1)) }}</span>
                                        @endif
                                        <span><strong>{{ $product->name }}</strong><small>{{ $product->barcode }}</small></span>
                                    </div>
                                </td>
                                <td>{{ $product->category ?: 'Uncategorized' }}</td>
                                <td>₱{{ number_format($product->cost_price, 2) }}</td>
                                <td>₱{{ number_format($product->selling_price, 2) }}</td>
                                <td><strong class="inventory-on-hand inventory-on-hand-{{ $stockState }}">{{ number_format($product->stock_quantity) }}</strong></td>
                                <td><span class="inventory-status inventory-status-{{ $stockState }}">{{ $stockState === 'out' ? 'Out of stock' : ($stockState === 'low' ? 'Low stock' : 'In stock') }}</span></td>
                                <td>
                                    <div class="inventory-row-actions">
                                        @if (auth()->user()->isAdmin())
                                            <button
                                                class="inventory-receive-button"
                                                type="button"
                                                data-receive-url="{{ route('inventory.receive-stock', $product) }}"
                                                data-product-name="{{ $product->name }}"
                                                data-product-barcode="{{ $product->barcode }}"
                                                data-stock="{{ $product->stock_quantity }}"
                                            >Receive stock</button>
                                        @endif
                                        <a href="{{ route('products.edit', $product) }}">Edit</a>
                                        <a href="{{ route('products.qr', $product) }}">QR</a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td class="inventory-empty" colspan="7">No products match these filters. Try changing your search or stock status.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="inventory-pagination">{{ $products->links() }}</div>
        </section>

        <section class="inventory-card inventory-activity">
            <div class="inventory-section-heading">
                <div><h2>Recent stock receipts</h2><p>Delivery entries that increased on-hand stock.</p></div>
                <span class="inventory-receipt-count">Latest {{ $recentReceipts->count() }}</span>
            </div>
            <div class="inventory-table-wrap">
                <table class="inventory-table inventory-receipt-table">
                    <thead><tr><th>Received</th><th>Product</th><th>Reference</th><th>Received by</th><th>Before</th><th>Added</th><th>After</th></tr></thead>
                    <tbody>
                        @forelse ($recentReceipts as $receipt)
                            <tr>
                                <td>{{ $receipt->created_at->format('M j, Y · g:i A') }}</td>
                                <td><strong>{{ $receipt->product_name }}</strong><small class="inventory-barcode">{{ $receipt->barcode }}</small></td>
                                <td>{{ $receipt->reference ?: '—' }}</td>
                                <td>{{ $receipt->receiver?->full_name ?: 'Former user' }}</td>
                                <td>{{ number_format($receipt->stock_before) }}</td>
                                <td><strong class="inventory-received-quantity">+{{ number_format($receipt->quantity_received) }}</strong></td>
                                <td><strong>{{ number_format($receipt->stock_after) }}</strong></td>
                            </tr>
                        @empty
                            <tr><td class="inventory-empty" colspan="7">No stock receipts recorded yet. Use Receive stock when a delivery arrives.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </section>

    @if (auth()->user()->isAdmin())
        <dialog id="receive-stock-dialog" class="receive-stock-dialog" aria-labelledby="receive-stock-title">
            <form id="receive-stock-form" method="POST">
                @csrf
                <p class="inventory-eyebrow">DELIVERY RECEIVING</p>
                <h2 id="receive-stock-title">Receive stock</h2>
                <p id="receive-stock-product" class="receive-stock-product"></p>
                <label for="quantity_received">Quantity received</label>
                <input id="quantity_received" name="quantity_received" type="number" min="1" max="1000000" step="1" required>
                <label for="reference">Supplier / delivery reference <span>(optional)</span></label>
                <input id="reference" name="reference" type="text" maxlength="100" placeholder="Supplier name or invoice number">
                <label for="notes">Notes <span>(optional)</span></label>
                <textarea id="notes" name="notes" rows="3" maxlength="500" placeholder="Condition, batch, or receiving notes"></textarea>
                <div class="receive-stock-actions">
                    <button id="cancel-receive-stock" class="button button-secondary" type="button">Cancel</button>
                    <button class="button" type="submit">Add stock &amp; record receipt</button>
                </div>
            </form>
        </dialog>
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const dialog = document.getElementById('receive-stock-dialog');
                const form = document.getElementById('receive-stock-form');
                document.querySelectorAll('.inventory-receive-button').forEach(button => {
                    button.addEventListener('click', () => {
                        form.action = button.dataset.receiveUrl;
                        document.getElementById('receive-stock-product').textContent =
                            button.dataset.productName + ' · ' + button.dataset.productBarcode
                            + ' · Current stock: ' + button.dataset.stock;
                        form.reset();
                        dialog.showModal();
                        document.getElementById('quantity_received').focus();
                    });
                });
                document.getElementById('cancel-receive-stock').addEventListener('click', () => dialog.close());
                dialog.addEventListener('click', event => {
                    if (event.target === dialog) dialog.close();
                });
            });
        </script>
    @endif

    <style>
        .inventory-page { display:grid; gap:18px; margin:0 auto; max-width:1420px; }
        .inventory-header { align-items:center; display:flex; gap:16px; justify-content:space-between; }
        .inventory-eyebrow { color:#0f766e; font-size:.7rem; font-weight:800; letter-spacing:.14em; margin:0 0 4px; }
        .inventory-header h1 { font-size:clamp(1.8rem,4vw,2.4rem); margin:0; }
        .inventory-subtitle { color:#64748b; margin:5px 0 0; }
        .inventory-add-button { border-radius:9px; font-weight:800; white-space:nowrap; }
        .inventory-metrics { display:grid; gap:12px; grid-template-columns:repeat(5,minmax(0,1fr)); }
        .inventory-metric { background:#fff; border:1px solid #e0e8e7; border-radius:12px; color:inherit; display:grid; gap:4px; min-width:0; padding:15px; text-decoration:none; }
        .inventory-metric:hover,.inventory-metric:focus-visible { border-color:#14a18e; box-shadow:0 5px 18px rgba(15,118,110,.08); }
        .inventory-metric>span { color:#64748b; font-size:.78rem; font-weight:700; }
        .inventory-metric>strong { color:#18333a; font-size:1.55rem; font-variant-numeric:tabular-nums; letter-spacing:-.03em; overflow-wrap:anywhere; }
        .inventory-metric>small { color:#839098; font-size:.68rem; }
        .inventory-metric-warning { background:#fffbeb; border-color:#f5dfa4; }
        .inventory-metric-warning>strong { color:#a26108; }
        .inventory-metric-critical { background:#fff5f4; border-color:#f3c9c4; }
        .inventory-metric-critical>strong { color:#b63830; }
        .inventory-metric-value { background:#f0fdfa; border-color:#c1e9df; }
        .inventory-metric-value>strong { color:#0f766e; font-size:1.25rem; }
        .inventory-card { background:#fff; border:1px solid #e0e8e7; border-radius:14px; box-shadow:0 8px 26px rgba(15,35,42,.04); min-width:0; padding:18px; }
        .inventory-section-heading { align-items:center; display:flex; gap:12px; justify-content:space-between; margin-bottom:15px; }
        .inventory-section-heading h2 { color:#18333a; font-size:1.08rem; margin:0; }
        .inventory-section-heading p { color:#71818a; font-size:.78rem; margin:3px 0 0; }
        .inventory-live-label { align-items:center; color:#0f766e; display:flex; font-size:.7rem; font-weight:700; gap:7px; }
        .inventory-live-label i { background:#16a36d; border-radius:50%; height:8px; width:8px; }
        .inventory-filters { align-items:end; background:#f7faf9; border:1px solid #e5eeec; border-radius:10px; display:flex; flex-wrap:wrap; gap:10px; margin:0 0 14px; padding:12px; }
        .inventory-filters label { display:grid; gap:5px; }
        .inventory-filters label span,.receive-stock-dialog label { color:#425860; font-size:.72rem; font-weight:750; }
        .inventory-search { flex:1 1 270px; }
        .inventory-filters input,.inventory-filters select,.receive-stock-dialog input,.receive-stock-dialog textarea { background:#fff; border:1px solid #cbd8d7; border-radius:7px; color:#1e333a; font:inherit; min-height:40px; padding:8px 10px; }
        .inventory-search input { width:100%; }
        .inventory-filter-button { border-radius:7px; font-size:.8rem; font-weight:750; min-height:40px; }
        .inventory-clear-link { color:#557077; font-size:.78rem; padding:9px 5px; }
        .inventory-table-wrap { overflow:auto; }
        .inventory-table { border-collapse:collapse; font-size:.8rem; margin:0; min-width:860px; width:100%; }
        .inventory-table th,.inventory-table td { border-bottom:1px solid #e7eeed; padding:11px 9px; vertical-align:middle; }
        .inventory-table th { background:#f6faf9; color:#62747a; font-size:.65rem; letter-spacing:.06em; white-space:nowrap; }
        .inventory-table tbody tr:hover { background:#f8fbfa; }
        .inventory-product { align-items:center; display:flex; gap:10px; min-width:205px; }
        .inventory-product img,.inventory-product-placeholder { align-items:center; background:#e8f5f2; border:1px solid #d5e9e4; border-radius:9px; color:#0f766e; display:flex; flex:none; height:42px; justify-content:center; object-fit:cover; width:42px; }
        .inventory-product>span:last-child { display:grid; min-width:0; }
        .inventory-product strong { color:#20373e; font-size:.8rem; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
        .inventory-product small,.inventory-barcode { color:#7b8b91; font-size:.66rem; margin-top:2px; }
        .inventory-on-hand { font-variant-numeric:tabular-nums; }
        .inventory-on-hand-low { color:#a26108; }
        .inventory-on-hand-out { color:#b63830; }
        .inventory-status { border-radius:999px; display:inline-flex; font-size:.64rem; font-weight:800; padding:4px 8px; white-space:nowrap; }
        .inventory-status-healthy { background:#e7f7ee; color:#18734d; }
        .inventory-status-low { background:#fff5dc; color:#98600a; }
        .inventory-status-out { background:#ffebe9; color:#ad382f; }
        .inventory-row-actions { align-items:center; display:flex; gap:10px; white-space:nowrap; }
        .inventory-row-actions a { color:#47666d; font-size:.72rem; font-weight:700; }
        .inventory-receive-button { background:#e8f7f3; border:1px solid #b9e5d9; border-radius:6px; color:#11685d; cursor:pointer; font:inherit; font-size:.7rem; font-weight:800; padding:6px 8px; }
        .inventory-receive-button:hover { background:#d5f1e8; }
        .inventory-empty { color:#71818a; padding:30px!important; text-align:center; }
        .inventory-pagination { margin-top:14px; }
        .inventory-receipt-count { background:#f0f7f6; border-radius:999px; color:#4c6a70; font-size:.68rem; font-weight:750; padding:5px 9px; }
        .inventory-receipt-table { min-width:760px; }
        .inventory-received-quantity { color:#14804f; font-variant-numeric:tabular-nums; }
        .receive-stock-dialog { background:#fff; border:1px solid #d5e3e1; border-radius:16px; box-shadow:0 24px 80px rgba(8,24,32,.25); color:#20373e; margin:auto; max-width:460px; padding:24px; width:calc(100% - 28px); }
        .receive-stock-dialog::backdrop { background:rgba(8,22,30,.62); backdrop-filter:blur(3px); }
        .receive-stock-dialog form { display:grid; gap:9px; }
        .receive-stock-dialog h2 { color:#18333a; margin:0; }
        .receive-stock-dialog .inventory-eyebrow { margin:0; }
        .receive-stock-product { background:#f0f7f6; border-radius:8px; color:#526a70; font-size:.76rem; margin:0 0 5px; padding:9px; }
        .receive-stock-dialog textarea { min-height:74px; resize:vertical; }
        .receive-stock-dialog label span { color:#839098; font-weight:400; }
        .receive-stock-actions { display:flex; gap:8px; justify-content:flex-end; margin-top:8px; }
        .receive-stock-actions .button { font-size:.76rem; font-weight:750; }
        @media(max-width:1000px) { .inventory-metrics { grid-template-columns:repeat(3,minmax(0,1fr)); } }
        @media(max-width:640px) {
            .inventory-page { gap:12px; }
            .inventory-header { align-items:flex-start; flex-direction:column; }
            .inventory-add-button { width:100%; }
            .inventory-metrics { gap:8px; grid-template-columns:repeat(2,minmax(0,1fr)); }
            .inventory-metric { padding:11px; }
            .inventory-metric>strong { font-size:1.3rem; }
            .inventory-card { border-radius:11px; padding:12px; }
            .inventory-filters>* { flex:1 1 100%; }
            .inventory-filter-button { width:100%; }
            .inventory-row-actions { gap:7px; }
            .receive-stock-actions { flex-direction:column-reverse; }
            .receive-stock-actions .button { min-height:42px; width:100%; }
        }
    </style>
@endsection
