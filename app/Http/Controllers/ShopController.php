<?php

namespace App\Http\Controllers;

use App\Models\CustomerCart;
use App\Models\CustomerCartItem;
use App\Models\Product;
use App\Services\CustomerCartPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ShopController extends Controller
{
    private const DEVICE_COOKIE = 'qsp_device';

    public function entry(Request $request): Response
    {
        [$deviceToken, $cookie] = $this->resolveDeviceToken($request);
        $customer = Auth::guard('customer')->user();
        $activeCart = $this->activeCartForDevice($deviceToken, $customer?->id);
        if ($activeCart === null) {
            $activeCart = CustomerCart::create([
                'customer_id' => $customer?->id,
                'device_token' => $deviceToken,
                'token' => $this->newCode('CART-'),
                'customer_name' => $customer?->full_name ?? 'Guest Shopper',
                'status' => 'shopping',
                'expires_at' => now()->addHours(2),
            ]);
        }

        $response = response()->view('shop.entry', [
            'customer' => $customer,
            'activeCart' => $activeCart,
            'activeCartData' => $activeCart ? CustomerCartPresenter::make($activeCart) : null,
        ]);

        if ($cookie !== null) {
            $response->withCookie($cookie);
        }

        return $response;
    }

    public function start(Request $request): RedirectResponse
    {
        [$deviceToken, $cookie] = $this->resolveDeviceToken($request);
        $customer = Auth::guard('customer')->user();
        $validated = $request->validate([
            'customer_name' => ['nullable', 'string', 'max:100'],
            'guest' => ['nullable', 'boolean'],
            'resume' => ['nullable', 'boolean'],
            'new_cart' => ['nullable', 'boolean'],
        ]);
        $guest = $request->boolean('guest') || $customer === null;
        $customerName = trim((string) ($validated['customer_name'] ?? ''));

        $activeCart = $this->activeCartForDevice($deviceToken, $customer?->id);
        if ($request->boolean('resume') && $activeCart !== null) {
            $redirect = to_route('shop.cart', $activeCart->token);
            if ($cookie !== null) {
                $redirect->withCookie($cookie);
            }

            return $redirect;
        }

        if (
            $activeCart !== null
            && $activeCart->status === 'shopping'
            && ! $activeCart->items()->exists()
            && ! $request->boolean('new_cart')
        ) {
            $activeCart->update([
                'customer_id' => $guest ? null : $customer?->id,
                'customer_name' => $guest
                    ? ($customerName !== '' ? $customerName : 'Guest Shopper')
                    : $customer->full_name,
                'expires_at' => now()->addHours(2),
            ]);
            $redirect = to_route('shop.cart', $activeCart->token);
            if ($cookie !== null) {
                $redirect->withCookie($cookie);
            }

            return $redirect;
        }

        $cart = DB::transaction(function () use ($deviceToken, $guest, $customer, $customerName): CustomerCart {
            $previousCarts = CustomerCart::query()
                ->where('device_token', $deviceToken)
                ->whereIn('status', ['shopping', 'ready_for_checkout', 'verified_ready'])
                ->lockForUpdate()
                ->get();

            foreach ($previousCarts as $previousCart) {
                $previousCart->delete();
            }

            return CustomerCart::create([
                'customer_id' => $guest ? null : $customer->id,
                'device_token' => $deviceToken,
                'token' => $this->newCode('CART-'),
                'customer_name' => $guest
                    ? ($customerName !== '' ? $customerName : 'Guest Shopper')
                    : $customer->full_name,
                'status' => 'shopping',
                'expires_at' => now()->addHours(2),
            ]);
        });

        $redirect = to_route('shop.cart', $cart->token);
        if ($cookie !== null) {
            $redirect->withCookie($cookie);
        }

        return $redirect;
    }

    public function show(string $token): View
    {
        $cart = $this->findCart($token);
        $this->expireIfNeeded($cart);

        return view('shop.cart', [
            'cart' => $cart,
            'cartData' => CustomerCartPresenter::make($cart),
        ]);
    }

    public function status(string $token): JsonResponse
    {
        $cart = $this->findCart($token);
        $this->expireIfNeeded($cart);

        return response()->json([
            'cart' => CustomerCartPresenter::make($cart),
        ]);
    }

    public function scan(Request $request, string $token): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:100'],
        ]);

        $cart = $this->shoppingCart($token);
        $code = strtoupper(trim($validated['code']));
        $product = Product::query()
            ->whereRaw('UPPER(barcode) = ?', [$code])
            ->first();

        if ($product === null) {
            return response()->json(['message' => 'No product matches that barcode or printed code.'], 404);
        }

        if (! $product->is_active) {
            return response()->json(['message' => 'This product is inactive.'], 422);
        }

        DB::transaction(function () use ($cart, $product): void {
            $lockedCart = CustomerCart::query()->lockForUpdate()->findOrFail($cart->id);
            $this->assertShopping($lockedCart);

            $lockedProduct = Product::query()->lockForUpdate()->findOrFail($product->id);
            if (! $lockedProduct->is_active || $lockedProduct->stock_quantity < 1) {
                abort(422, 'This product is out of stock.');
            }

            $item = $lockedCart->items()->firstOrNew(['product_id' => $lockedProduct->id]);
            $currentQuantity = (int) ($item->qty ?? 0);
            if ($currentQuantity >= $lockedProduct->stock_quantity) {
                abort(422, 'Cart quantity cannot exceed available stock.');
            }

            $item->qty = $currentQuantity + 1;
            if (! $item->exists) {
                $item->price = $lockedProduct->selling_price;
            }
            $item->checked_qty = 0;
            $item->is_checked = false;
            $item->save();
            $lockedCart->touch();
        });

        return response()->json([
            'message' => 'Added to your cart.',
            'cart' => CustomerCartPresenter::make($cart->fresh()),
        ]);
    }

    public function updateItem(Request $request, string $token, CustomerCartItem $item): JsonResponse
    {
        $validated = $request->validate([
            'qty' => ['required', 'integer', 'min:0'],
        ]);

        $cart = $this->shoppingCart($token);
        abort_unless($item->customer_cart_id === $cart->id, 404);

        DB::transaction(function () use ($cart, $item, $validated): void {
            $lockedCart = CustomerCart::query()->lockForUpdate()->findOrFail($cart->id);
            $this->assertShopping($lockedCart);
            $lockedItem = $lockedCart->items()->lockForUpdate()->findOrFail($item->id);

            if ((int) $validated['qty'] === 0) {
                $lockedItem->delete();
                $lockedCart->touch();

                return;
            }

            $product = Product::query()->lockForUpdate()->findOrFail($lockedItem->product_id);
            if (! $product->is_active || (int) $validated['qty'] > $product->stock_quantity) {
                abort(422, 'Requested quantity exceeds available stock.');
            }

            $lockedItem->update([
                'qty' => (int) $validated['qty'],
                'checked_qty' => 0,
                'is_checked' => false,
            ]);
            $lockedCart->touch();
        });

        return response()->json([
            'cart' => CustomerCartPresenter::make($cart->fresh()),
        ]);
    }

    public function finalize(string $token): JsonResponse
    {
        $cart = $this->shoppingCart($token);

        DB::transaction(function () use ($cart): void {
            $lockedCart = CustomerCart::query()->lockForUpdate()->findOrFail($cart->id);
            $this->expireIfNeeded($lockedCart);
            $this->assertShopping($lockedCart);
            if (! $lockedCart->items()->exists()) {
                abort(422, 'Add at least one item before finishing.');
            }

            $lockedCart->update([
                'verification_code' => $this->newVerificationCode(),
                'is_verified' => false,
                'verified_at' => null,
                'cashier_scanned_at' => null,
                'receipt_printed_at' => null,
                'status' => 'ready_for_checkout',
            ]);
        });

        $cart = $cart->fresh();

        return response()->json([
            'message' => 'Your cashier QR is ready.',
            'qr_value' => $cart->token,
            'qr_url' => route('pos.verify', $cart->verification_code),
            'verification_url' => route('pos.verify', $cart->verification_code),
            'cart' => CustomerCartPresenter::make($cart),
        ]);
    }

    public function rate(Request $request, string $token): JsonResponse
    {
        $cart = $this->findCart($token);
        $this->expireIfNeeded($cart);
        if ($cart->status !== 'paid') {
            return response()->json(['message' => 'You can rate the service after checkout is complete.'], 409);
        }
        if ($cart->rated_at !== null) {
            return response()->json([
                'message' => 'Thank you, your rating has already been recorded.',
                'cart' => CustomerCartPresenter::make($cart),
            ]);
        }

        $validated = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'feedback' => ['nullable', 'string', 'max:1000'],
        ]);

        $cart->update([
            'service_rating' => (int) $validated['rating'],
            'service_feedback' => trim((string) ($validated['feedback'] ?? '')) ?: null,
            'rated_at' => now(),
        ]);

        return response()->json([
            'message' => 'Thank you for rating our service!',
            'cart' => CustomerCartPresenter::make($cart->fresh()),
        ]);
    }

    private function findCart(string $token): CustomerCart
    {
        $cart = CustomerCart::query()
            ->where('token', strtoupper($token))
            ->firstOrFail();

        if ($cart->customer_id !== null) {
            abort_unless((int) $cart->customer_id === (int) Auth::guard('customer')->id(), 404);
        }

        return $cart;
    }

    private function shoppingCart(string $token): CustomerCart
    {
        $cart = $this->findCart($token);
        $this->expireIfNeeded($cart);
        $this->assertShopping($cart);

        return $cart;
    }

    private function expireIfNeeded(CustomerCart $cart): void
    {
        if ($cart->expires_at !== null && $cart->expires_at->isPast() && $cart->status !== 'paid') {
            $cart->update(['status' => 'expired']);
            abort(410, 'This shopping cart has expired.');
        }
    }

    private function assertShopping(CustomerCart $cart): void
    {
        if ($cart->status !== 'shopping') {
            abort(409, 'This cart is no longer open for changes.');
        }
    }

    private function resolveDeviceToken(Request $request): array
    {
        $existing = $request->cookie(self::DEVICE_COOKIE);
        if (is_string($existing) && preg_match('/\A[A-Za-z0-9\-]{20,64}\z/', $existing) === 1) {
            return [$existing, null];
        }

        $token = (string) Str::uuid();
        $cookie = Cookie::make(self::DEVICE_COOKIE, $token, 60 * 24 * 30, '/', null, $request->isSecure(), false, false, 'Lax');

        return [$token, $cookie];
    }

    private function activeCartForDevice(string $deviceToken, ?int $customerId): ?CustomerCart
    {
        $query = CustomerCart::query()
            ->whereIn('status', ['shopping', 'ready_for_checkout', 'verified_ready'])
            ->where(function ($builder) use ($deviceToken, $customerId): void {
                $builder->where('device_token', $deviceToken);
                if ($customerId !== null) {
                    $builder->orWhere('customer_id', $customerId);
                }
            })
            ->where(function ($builder): void {
                $builder->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->latest('updated_at');

        $cart = $query->first();
        if ($cart !== null) {
            $this->expireIfNeededSilently($cart);
            if ($cart->status === 'expired') {
                return null;
            }
        }

        return $cart;
    }

    private function expireIfNeededSilently(CustomerCart $cart): void
    {
        if ($cart->expires_at !== null && $cart->expires_at->isPast() && $cart->status !== 'paid') {
            $cart->update(['status' => 'expired']);
        }
    }

    private function newCode(string $prefix): string
    {
        do {
            $code = $prefix.Str::upper(Str::random(12));
        } while (CustomerCart::query()->where('token', $code)->exists());

        return $code;
    }

    private function newVerificationCode(): string
    {
        do {
            $code = 'VERIFY-'.Str::upper(Str::random(12));
        } while (CustomerCart::query()->where('verification_code', $code)->exists());

        return $code;
    }
}
