<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\CashierShift;
use App\Models\CashierCustomerScan;
use App\Models\CustomerCart;
use App\Models\Sale;
use App\Models\StoreSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class CashierDashboardController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:100'],
        ]);
        $search = trim((string) ($validated['search'] ?? ''));
        $category = trim((string) ($validated['category'] ?? ''));

        $availableProducts = Product::query()
            ->where('is_active', true)
            ->where('stock_quantity', '>', 0);

        $categories = (clone $availableProducts)
            ->whereNotNull('category')
            ->where('category', '<>', '')
            ->distinct()
            ->orderBy('category')
            ->pluck('category');

        $products = (clone $availableProducts)
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('barcode', 'like', '%'.$search.'%')
                        ->orWhere('category', 'like', '%'.$search.'%');
                });
            })
            ->when($category !== '', fn ($query) => $query->where('category', $category))
            ->orderBy('name')
            ->paginate(24)
            ->withQueryString();

        $cartQuantities = collect(session('pos_cart', []))
            ->mapWithKeys(static fn (array $item, string $productId): array => [$productId => (int) $item['quantity']])
            ->all();

        $activeShift = CashierShift::query()
            ->where('user_id', $request->user()->id)
            ->where('status', 'open')
            ->first();
        $scanReports = $this->scanReports($request->user()->id);
        $todayScanCount = CashierCustomerScan::query()
            ->where('cashier_id', $request->user()->id)
            ->whereDate('scanned_at', today())
            ->count();
        $todaySalesTotal = Sale::query()
            ->where('user_id', $request->user()->id)
            ->where('status', 'completed')
            ->whereBetween('created_at', [today()->startOfDay(), today()->endOfDay()])
            ->sum('total');

        return view('cashier-dashboard.index', compact(
            'products',
            'categories',
            'search',
            'category',
            'cartQuantities',
            'activeShift',
            'scanReports',
            'todayScanCount',
            'todaySalesTotal',
        ));
    }

    public function scanReport(Request $request): JsonResponse
    {
        $cashierId = $request->user()->id;

        return response()->json([
            'scans' => $this->scanReports($cashierId),
            'today_count' => CashierCustomerScan::query()
                ->where('cashier_id', $cashierId)
                ->whereDate('scanned_at', today())
                ->count(),
        ]);
    }

    public function deleteCustomerCart(Request $request, CustomerCart $customerCart): JsonResponse
    {
        abort_unless(
            CashierCustomerScan::query()
                ->where('cashier_id', $request->user()->id)
                ->where('customer_cart_id', $customerCart->id)
                ->exists(),
            404,
        );

        DB::transaction(function () use ($customerCart): void {
            $cart = CustomerCart::query()->lockForUpdate()->findOrFail($customerCart->id);
            abort_unless(in_array($cart->status, ['ready_for_checkout', 'verified_ready'], true), 409);

            $cart->delete();
        });

        $cashierCartCleared = (int) session('customer_cart_id') === (int) $customerCart->id;
        if ($cashierCartCleared) {
            session()->forget([
                'pos_cart',
                'customer_cart_id',
                'customer_cart_token',
                'pos_verification_code',
                'pos_customer_id',
            ]);
        }

        return response()->json([
            'message' => 'The customer checkout cart was deleted.',
            'cashier_cart_cleared' => $cashierCartCleared,
        ]);
    }

    public function salesSummary(Request $request): JsonResponse
    {
        $start = today()->startOfDay();
        $end = today()->endOfDay();
        $revenue = Sale::query()
            ->where('user_id', $request->user()->id)
            ->where('status', 'completed')
            ->whereBetween('created_at', [$start, $end])
            ->sum('total');

        return response()->json([
            'date' => today()->toDateString(),
            'revenue' => (float) $revenue,
        ]);
    }

    public function salesReport(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'complete' => ['nullable', 'boolean'],
        ]);
        $date = $validated['date'] ?? today()->toDateString();
        $complete = (bool) ($validated['complete'] ?? false);
        $start = Carbon::parse($date)->startOfDay();
        $end = Carbon::parse($date)->endOfDay();
        $cashierId = $request->user()->id;

        $salesForDate = Sale::query()
            ->where('user_id', $cashierId)
            ->whereBetween('created_at', [$start, $end]);
        $summary = (clone $salesForDate)
            ->where('status', 'completed')
            ->selectRaw(
                'COUNT(*) as transaction_count,
                COALESCE(SUM(total), 0) as revenue,
                COALESCE(SUM(CASE WHEN payment_method = ? THEN total ELSE 0 END), 0) as cash_sales,
                COALESCE(SUM(CASE WHEN payment_method <> ? THEN total ELSE 0 END), 0) as digital_sales',
                ['cash', 'cash'],
            )
            ->first();

        $transactions = (clone $salesForDate)
            ->with(['customer'])
            ->withCount('items')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->when(! $complete, static fn ($query) => $query->limit(30))
            ->get()
            ->map(static fn (Sale $sale): array => [
                'id' => $sale->id,
                'customer' => $sale->customer_name ?: $sale->customer?->full_name,
                'created_at' => $sale->created_at->format('g:i A'),
                'payment_method' => strtoupper((string) $sale->payment_method),
                'status' => strtoupper((string) $sale->status),
                'total' => (float) $sale->total,
                'item_count' => (int) $sale->items_count,
                'payment_reference' => $sale->payment_reference,
                'receipt_url' => route('sales.show', $sale),
                'void_allowed' => request()->user()->canVoidSales() && $sale->status === 'completed',
            ])
            ->values();
        $storeSettings = StoreSetting::current();

        return response()->json([
            'date' => $date,
            'cashier' => $request->user()->full_name ?: $request->user()->username,
            'store_name' => $storeSettings->store_name,
            'store_address' => $storeSettings->store_address,
            'transaction_count' => (int) $summary->transaction_count,
            'revenue' => (float) $summary->revenue,
            'cash_sales' => (float) $summary->cash_sales,
            'digital_sales' => (float) $summary->digital_sales,
            'complete' => $complete,
            'transactions' => $transactions,
        ]);
    }

    private function scanReports(int $cashierId): array
    {
        return CashierCustomerScan::query()
            ->with('customerCart.sale')
            ->where('cashier_id', $cashierId)
            ->whereNotNull('customer_cart_id')
            ->latest('scanned_at')
            ->limit(20)
            ->get()
            ->map(static fn (CashierCustomerScan $scan): array => [
                'id' => $scan->id,
                'customer' => $scan->customer_name,
                'token' => $scan->cart_token,
                'item_count' => $scan->item_count,
                'scanned_at' => $scan->scanned_at->format('M j, g:i A'),
                'status' => strtoupper(str_replace('_', ' ', $scan->customerCart?->status ?? 'recorded')),
                'total' => $scan->customerCart?->sale?->total,
                'activity_url' => $scan->customer_cart_id !== null
                    ? route('customer-activity.show', $scan->customer_cart_id)
                    : null,
                'delete_url' => $scan->customerCart !== null
                    && in_array($scan->customerCart->status, ['ready_for_checkout', 'verified_ready'], true)
                    ? route('cashier-dashboard.customer-cart.delete', $scan->customerCart)
                    : null,
            ])
            ->all();
    }
}
