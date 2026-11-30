@extends('layouts.app')

@section('title', 'Start Shopping | QuickScanPos')

@section('content')
    <section class="shop-panel">
        <header class="shop-entry-heading">
            <span class="shop-entry-eyebrow">QUICKSCANPOS · SCAN &amp; GO</span>
            <h1>Welcome to the store</h1>
            <p>Continue as a guest, or sign in to keep your purchase history.</p>
        </header>

        @if ($activeCart && $activeCart->items->isNotEmpty())
            <div class="resume-cart">
                <p>You have a cart in progress.</p>
                <form action="{{ route('shop.start') }}" method="POST">
                    @csrf
                    <input type="hidden" name="resume" value="1">
                    <button class="button button-secondary" type="submit">Continue Current Cart</button>
                </form>
            </div>
        @endif

        @if ($customer)
            <form class="account-continue" action="{{ route('shop.start') }}" method="POST">
                @csrf
                @if ($activeCart && $activeCart->items->isNotEmpty())
                    <input type="hidden" name="new_cart" value="1">
                @endif
                <button class="button" type="submit">Continue as {{ $customer->full_name }}</button>
            </form>
        @endif

        <form class="guest-form" action="{{ route('shop.start') }}" method="POST">
            @csrf
            <input type="hidden" name="guest" value="1">
            @if ($activeCart && $activeCart->items->isNotEmpty())
                <input type="hidden" name="new_cart" value="1">
            @endif
            <div class="field">
                <label for="customer_name">Guest name <span>(optional)</span></label>
                <input id="customer_name" name="customer_name" maxlength="100" autocomplete="name" value="{{ old('customer_name') }}" placeholder="Enter your name">
                @error('customer_name')<p class="error">{{ $message }}</p>@enderror
            </div>
            <button class="button" type="submit">{{ $activeCart && $activeCart->items->isNotEmpty() ? 'Start New Guest Cart' : 'Continue as Guest' }}</button>
        </form>

        <section class="account-options" aria-label="Customer account options">
            <p class="account-options-title">Want purchase history on your account?</p>
            <a class="button button-secondary create-account" href="{{ route('shop.register') }}">Create Account</a>
            @unless ($customer)
                <details class="sign-in-option" @if ($errors->has('email') || $errors->has('password')) open @endif>
                    <summary>Sign In</summary>
                    <form class="sign-in-form" action="{{ route('shop.login') }}" method="POST">
                        @csrf
                        <div class="field">
                            <label for="email">Email</label>
                            <input id="email" name="email" type="email" value="{{ old('email') }}" maxlength="100" required autocomplete="email">
                            @error('email')<p class="error">{{ $message }}</p>@enderror
                        </div>
                        <div class="field">
                            <label for="password">Password</label>
                            <input id="password" name="password" type="password" required autocomplete="current-password">
                            @error('password')<p class="error">{{ $message }}</p>@enderror
                        </div>
                        <button class="button" type="submit">Sign In</button>
                    </form>
                </details>
            @else
                <form action="{{ route('shop.logout') }}" method="POST">
                    @csrf
                    <button class="text-button" type="submit">Sign out of {{ $customer->full_name }}</button>
                </form>
            @endunless
        </section>
    </section>

    <style>
        .shop-entry-shell { display:block; min-height:100vh; }
        .shop-entry-shell .site-content { padding:0; }
        .shop-entry-main { background:transparent; border:0; border-radius:0; padding:clamp(16px,5vw,40px); }
        .shop-panel { background:#fff; border:1px solid #e2e8f0; border-radius:20px; box-shadow:0 16px 40px rgba(15,23,42,.08); margin:0 auto; max-width:440px; padding:clamp(22px,6vw,32px); }
        .shop-entry-heading { margin-bottom:22px; text-align:center; }
        .shop-entry-eyebrow { color:#0f766e; font-size:.68rem; font-weight:800; letter-spacing:.12em; }
        .shop-entry-heading h1 { font-size:clamp(1.7rem,7vw,2.1rem); margin:8px 0; }
        .shop-entry-heading p { color:#64748b; font-size:.92rem; line-height:1.45; margin:0; }
        .resume-cart { background:#f0fdfa; border:1px solid #99f6e4; border-radius:12px; margin-bottom:16px; padding:12px; text-align:center; }
        .resume-cart p { color:#115e59; font-size:.86rem; font-weight:700; margin:0 0 8px; }
        .guest-form, .sign-in-form { display:grid; gap:13px; }
        .field { gap:5px; }
        .field label { font-size:.86rem; }
        .field label span { color:#64748b; font-weight:400; }
        .field input { border-color:#cbd5e1; border-radius:10px; min-height:48px; }
        .shop-panel .button { border-radius:10px; font-size:.94rem; font-weight:700; min-height:46px; text-align:center; width:100%; }
        .shop-panel .button-secondary { align-items:center; display:flex; justify-content:center; }
        .account-continue { margin-bottom:12px; }
        .account-options { border-top:1px solid #e2e8f0; display:grid; gap:10px; margin-top:22px; padding-top:16px; }
        .account-options-title { color:#475569; font-size:.82rem; margin:0; text-align:center; }
        .sign-in-option { border:1px solid #e2e8f0; border-radius:10px; }
        .sign-in-option summary { color:#0f766e; cursor:pointer; font-size:.92rem; font-weight:700; list-style:none; padding:11px 14px; text-align:center; }
        .sign-in-option summary::-webkit-details-marker { display:none; }
        .sign-in-form { border-top:1px solid #e2e8f0; padding:14px; }
        .text-button { background:none; border:0; color:#475569; cursor:pointer; font:inherit; font-size:.82rem; text-decoration:underline; width:100%; }
        @media(max-width:640px) {
            .shop-entry-main { padding:16px; }
            .shop-panel { border-radius:16px; }
        }
    </style>
@endsection
