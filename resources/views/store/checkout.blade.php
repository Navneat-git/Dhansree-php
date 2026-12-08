@extends('layouts.store')

@push('head')
@if($razorpayEnabled)
    <!-- Razorpay Checkout JS SDK -->
    <script src="https://checkout.razorpay.com/v1/checkout.js"></script>
@endif
@endpush

@section('content')
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 md:py-14"
     x-data="checkoutApp()">
    
    <div class="mb-8">
        <h1 class="font-serif text-3xl sm:text-4xl text-maroon-800 font-normal">Express Checkout</h1>
        <p class="text-xs sm:text-sm text-rich-black/60 mt-1">Please enter your shipping and delivery details to complete your order.</p>
    </div>

    @if(session('success'))
        <div class="mb-6 p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs sm:text-sm flex items-center gap-2.5">
            <svg class="w-4 h-4 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    @if(session('notice'))
        <div class="mb-6 p-4 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-xs sm:text-sm flex items-center gap-2.5">
            <svg class="w-4 h-4 text-amber-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            <span>{{ session('notice') }}</span>
        </div>
    @endif

    @if(session('error'))
        <div class="mb-6 p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs sm:text-sm flex items-center gap-2.5">
            <svg class="w-4 h-4 text-rose-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
            <span>{{ session('error') }}</span>
        </div>
    @endif

    <!-- Error Alert Banner -->
    <template x-if="errorMessage">
        <div class="mb-6 p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs sm:text-sm flex items-center justify-between">
            <div class="flex items-center gap-2">
                <span>⚠️</span>
                <span x-text="errorMessage"></span>
            </div>
            <button type="button" @click="errorMessage = ''" class="font-bold text-rose-800">✕</button>
        </div>
    </template>

    <form @submit.prevent="submitOrder">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-12 items-start">
            
            <!-- Left Column: Form Fields -->
            <div class="lg:col-span-7 space-y-8">
                
                <!-- 1. Customer Information -->
                <div class="bg-white p-6 sm:p-8 rounded-2xl border border-light-gold shadow-xs space-y-4">
                    <div class="flex items-center justify-between pb-3 border-b border-light-gold/60">
                        <div class="flex items-center gap-2">
                            <span class="w-6 h-6 rounded-full bg-maroon-800 text-white text-xs font-bold flex items-center justify-center">1</span>
                            <h2 class="font-serif text-lg sm:text-xl font-bold text-rich-black">Contact Information</h2>
                        </div>
                        @if(!empty($customer))
                            <span class="inline-flex items-center gap-1.5 text-xs text-emerald-700 bg-emerald-50 px-2.5 py-1 rounded-full border border-emerald-200 font-medium">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                <span>Signed in as {{ $customer->name }}</span>
                            </span>
                        @endif
                    </div>

                    @if(empty($customer))
                        <!-- Express Social Sign-In Banner for Checkout -->
                        <div class="p-3.5 rounded-xl bg-ivory border border-gold-300 space-y-2.5">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-semibold text-rich-black">
                                    Already have an account? Sign in for faster checkout:
                                </span>
                                <a href="{{ route('storefront.account.login', ['next' => '/checkout']) }}" class="text-[0.6875rem] font-semibold text-maroon-800 hover:underline">
                                    Sign in with OTP &rarr;
                                </a>
                            </div>

                            <div class="grid grid-cols-2 gap-2 sm:gap-3">
                                <a href="{{ route('storefront.account.social', ['provider' => 'google', 'next' => '/checkout']) }}"
                                   class="py-2 px-3 rounded-lg border border-rich-black/15 bg-white hover:bg-neutral-50 text-rich-black font-medium text-xs flex items-center justify-center gap-2 transition-colors shadow-2xs">
                                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24">
                                        <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
                                        <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
                                        <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l2.85-2.22.81-.63z"/>
                                        <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.52 6.16-4.52z"/>
                                    </svg>
                                    <span>Google</span>
                                </a>

                                <a href="{{ route('storefront.account.social', ['provider' => 'facebook', 'next' => '/checkout']) }}"
                                   class="py-2 px-3 rounded-lg border border-[#1877F2]/25 bg-[#1877F2]/5 hover:bg-[#1877F2]/10 text-[#1877F2] font-medium text-xs flex items-center justify-center gap-2 transition-colors shadow-2xs">
                                    <svg class="w-3.5 h-3.5 fill-current" viewBox="0 0 24 24">
                                        <path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/>
                                    </svg>
                                    <span>Facebook</span>
                                </a>
                            </div>

                            <p class="text-[0.625rem] text-rich-black/50 text-center">
                                Or continue as guest below &mdash; an account will be created automatically to track your order.
                            </p>
                        </div>
                    @endif

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                        <div class="sm:col-span-2">
                            <label for="name" class="block font-semibold text-rich-black/80 mb-1">Full Name *</label>
                            <input type="text"
                                   id="name"
                                   x-model="form.name"
                                   required
                                   placeholder="e.g. Priya Sharma"
                                   class="w-full px-3.5 py-2.5 rounded-lg border border-light-gold bg-ivory/30 text-rich-black focus:border-maroon-800 focus:ring-1 focus:ring-maroon-800 outline-none">
                        </div>

                        <div>
                            <label for="email" class="block font-semibold text-rich-black/80 mb-1">Email Address *</label>
                            <input type="email"
                                   id="email"
                                   x-model="form.email"
                                   required
                                   placeholder="priya@example.com"
                                   class="w-full px-3.5 py-2.5 rounded-lg border border-light-gold bg-ivory/30 text-rich-black focus:border-maroon-800 focus:ring-1 focus:ring-maroon-800 outline-none">
                            <span class="text-[0.625rem] text-rich-black/50">For order confirmation &amp; live tracking.</span>
                        </div>

                        <div>
                            <label for="phone" class="block font-semibold text-rich-black/80 mb-1">Mobile Number (10 digits) *</label>
                            <div class="flex items-center">
                                <span class="px-3 py-2.5 bg-warm-beige border border-r-0 border-light-gold rounded-l-lg text-rich-black/70 font-semibold">+91</span>
                                <input type="tel"
                                       id="phone"
                                       x-model="form.phone"
                                       required
                                       maxlength="10"
                                       placeholder="9876543210"
                                       class="w-full px-3.5 py-2.5 rounded-r-lg border border-light-gold bg-ivory/30 text-rich-black focus:border-maroon-800 focus:ring-1 focus:ring-maroon-800 outline-none">
                            </div>
                            <span class="text-[0.625rem] text-rich-black/50">Required for courier delivery coordination.</span>
                        </div>
                    </div>
                </div>

                <!-- 2. Shipping Address -->
                <div class="bg-white p-6 sm:p-8 rounded-2xl border border-light-gold shadow-xs space-y-4">
                    <div class="flex items-center gap-2 pb-3 border-b border-light-gold/60">
                        <span class="w-6 h-6 rounded-full bg-maroon-800 text-white text-xs font-bold flex items-center justify-center">2</span>
                        <h2 class="font-serif text-lg sm:text-xl font-bold text-rich-black">Delivery Address</h2>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                        <div class="sm:col-span-2">
                            <label for="line1" class="block font-semibold text-rich-black/80 mb-1">House / Flat / Street Address *</label>
                            <input type="text"
                                   id="line1"
                                   x-model="form.line1"
                                   required
                                   placeholder="House No., Building Name, Street"
                                   class="w-full px-3.5 py-2.5 rounded-lg border border-light-gold bg-ivory/30 text-rich-black focus:border-maroon-800 focus:ring-1 focus:ring-maroon-800 outline-none">
                        </div>

                        <div>
                            <label for="line2" class="block font-semibold text-rich-black/80 mb-1">Area / Colony (Optional)</label>
                            <input type="text"
                                   id="line2"
                                   x-model="form.line2"
                                   placeholder="Area, Sector, Colony"
                                   class="w-full px-3.5 py-2.5 rounded-lg border border-light-gold bg-ivory/30 text-rich-black focus:border-maroon-800 focus:ring-1 focus:ring-maroon-800 outline-none">
                        </div>

                        <div>
                            <label for="landmark" class="block font-semibold text-rich-black/80 mb-1">Landmark (Optional)</label>
                            <input type="text"
                                   id="landmark"
                                   x-model="form.landmark"
                                   placeholder="Near Temple, Opposite School..."
                                   class="w-full px-3.5 py-2.5 rounded-lg border border-light-gold bg-ivory/30 text-rich-black focus:border-maroon-800 focus:ring-1 focus:ring-maroon-800 outline-none">
                        </div>

                        <div>
                            <label for="city" class="block font-semibold text-rich-black/80 mb-1">City / Town *</label>
                            <input type="text"
                                   id="city"
                                   x-model="form.city"
                                   required
                                   placeholder="City"
                                   class="w-full px-3.5 py-2.5 rounded-lg border border-light-gold bg-ivory/30 text-rich-black focus:border-maroon-800 focus:ring-1 focus:ring-maroon-800 outline-none">
                        </div>

                        <div>
                            <label for="postal_code" class="block font-semibold text-rich-black/80 mb-1">PIN Code (6 digits) *</label>
                            <input type="text"
                                   id="postal_code"
                                   x-model="form.postal_code"
                                   @blur="recalculateQuote"
                                   required
                                   maxlength="6"
                                   placeholder="302001"
                                   class="w-full px-3.5 py-2.5 rounded-lg border border-light-gold bg-ivory/30 text-rich-black focus:border-maroon-800 focus:ring-1 focus:ring-maroon-800 outline-none">
                        </div>

                        <div class="sm:col-span-2">
                            <label for="state_code" class="block font-semibold text-rich-black/80 mb-1">State / Union Territory *</label>
                            <select id="state_code"
                                    x-model="form.state_code"
                                    @change="recalculateQuote"
                                    required
                                    class="w-full px-3.5 py-2.5 rounded-lg border border-light-gold bg-ivory/30 text-rich-black focus:border-maroon-800 focus:ring-1 focus:ring-maroon-800 outline-none">
                                @foreach($states as $code => $name)
                                    <option value="{{ $code }}">{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>

                <!-- 3. Payment Method -->
                <div class="bg-white p-6 sm:p-8 rounded-2xl border border-light-gold shadow-xs space-y-4">
                    <div class="flex items-center gap-2 pb-3 border-b border-light-gold/60">
                        <span class="w-6 h-6 rounded-full bg-maroon-800 text-white text-xs font-bold flex items-center justify-center">3</span>
                        <h2 class="font-serif text-lg sm:text-xl font-bold text-rich-black">Payment Method</h2>
                    </div>

                    <div class="space-y-3">
                        <!-- Online Payment (Razorpay) - Default / Recommended -->
                        <label class="flex items-start gap-3 p-4 rounded-xl border cursor-pointer transition-all"
                               :class="form.payment_method === 'ONLINE' ? 'border-maroon-800 bg-maroon-50/40 ring-1 ring-maroon-800' : 'border-light-gold hover:bg-slate-50'">
                            <input type="radio"
                                   name="payment_method"
                                   value="ONLINE"
                                   x-model="form.payment_method"
                                   @change="recalculateQuote"
                                   class="mt-1 text-maroon-800 focus:ring-maroon-800">
                            <div class="space-y-1">
                                <div class="flex items-center gap-2 font-bold text-xs text-rich-black">
                                    <span>⚡ Online Payment (UPI, Cards, NetBanking)</span>
                                    <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[0.625rem] font-semibold">Recommended • Fast &amp; Secure</span>
                                </div>
                                <p class="text-[0.6875rem] text-rich-black/60">Instant verification via Razorpay • Google Pay, PhonePe, Paytm, Cards &amp; NetBanking.</p>
                                <div class="pt-2 flex flex-wrap items-center gap-1.5">
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded border border-light-gold/70 bg-white shadow-2xs">
                                        <img src="{{ asset('payments/upi.png') }}" alt="UPI" class="h-3 w-auto object-contain">
                                    </span>
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded border border-light-gold/70 bg-white shadow-2xs">
                                        <img src="{{ asset('payments/google-pay.png') }}" alt="Google Pay" class="h-3.5 w-auto object-contain">
                                    </span>
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded border border-light-gold/70 bg-white shadow-2xs">
                                        <img src="{{ asset('payments/phonepe.png') }}" alt="PhonePe" class="h-3 w-auto object-contain">
                                    </span>
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded border border-light-gold/70 bg-white shadow-2xs">
                                        <img src="{{ asset('payments/paytm.png') }}" alt="Paytm" class="h-3 w-auto object-contain">
                                    </span>
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded border border-light-gold/70 bg-white shadow-2xs">
                                        <img src="{{ asset('payments/visa.png') }}" alt="Visa" class="h-2.5 w-auto object-contain">
                                    </span>
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded border border-light-gold/70 bg-white shadow-2xs">
                                        <img src="{{ asset('payments/mastercard.png') }}" alt="Mastercard" class="h-3.5 w-auto object-contain">
                                    </span>
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded border border-light-gold/70 bg-white shadow-2xs">
                                        <img src="{{ asset('payments/rupay.png') }}" alt="RuPay" class="h-2.5 w-auto object-contain">
                                    </span>
                                </div>
                            </div>
                        </label>

                        <!-- Cash on Delivery (COD) -->
                        <label class="flex items-start gap-3 p-4 rounded-xl border cursor-pointer transition-all"
                               :class="form.payment_method === 'COD' ? 'border-maroon-800 bg-maroon-50/40 ring-1 ring-maroon-800' : 'border-light-gold hover:bg-slate-50'">
                            <input type="radio"
                                   name="payment_method"
                                   value="COD"
                                   x-model="form.payment_method"
                                   @change="recalculateQuote"
                                   class="mt-1 text-maroon-800 focus:ring-maroon-800">
                            <div class="space-y-1">
                                <div class="flex items-center gap-2 font-bold text-xs text-rich-black">
                                    <span>💵 Cash on Delivery (COD)</span>
                                    <span class="px-2 py-0.5 rounded-full bg-slate-100 text-rich-black/70 text-[0.625rem] font-semibold">Pay at Doorstep</span>
                                </div>
                                <p class="text-[0.6875rem] text-rich-black/60">Pay in cash or UPI when your parcel arrives at your doorstep.</p>
                            </div>
                        </label>
                    </div>

                    <!-- Customer delivery note -->
                    <div class="pt-2">
                        <label for="customer_note" class="block font-semibold text-xs text-rich-black/70 mb-1">Order Notes (Optional)</label>
                        <textarea id="customer_note"
                                  x-model="form.customer_note"
                                  rows="2"
                                  placeholder="Special delivery instructions or gate code..."
                                  class="w-full px-3.5 py-2 rounded-lg border border-light-gold bg-ivory/30 text-xs text-rich-black focus:border-maroon-800 focus:ring-1 focus:ring-maroon-800 outline-none"></textarea>
                    </div>
                </div>

            </div>

            <!-- Right Column: Order Summary Sidebar -->
            <div class="lg:col-span-5 bg-white p-6 sm:p-8 rounded-2xl border border-light-gold shadow-md space-y-6 sticky top-28">
                <div class="flex items-center justify-between pb-3 border-b border-light-gold">
                    <h2 class="font-serif text-xl font-bold text-rich-black">Order Summary</h2>
                    <span class="text-xs text-rich-black/60 font-medium" x-text="quote.item_count + ' items'"></span>
                </div>

                <!-- Item thumbnails row -->
                <div class="max-h-60 overflow-y-auto space-y-3 pr-1 divide-y divide-light-gold/50">
                    <template x-for="item in quote.items" :key="item.variant.id">
                        <div class="pt-3 first:pt-0 flex items-center justify-between gap-3 text-xs">
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="w-12 h-14 rounded-lg bg-warm-beige overflow-hidden shrink-0 border border-light-gold">
                                    <img :src="item.image_url || item.variant?.product?.primary_image_url || (item.variant?.product?.images && item.variant.product.images[0] ? item.variant.product.images[0].url : '')"
                                         class="w-full h-full object-cover"
                                         alt="">
                                </div>
                                <div class="min-w-0">
                                    <h4 class="font-semibold text-rich-black truncate" x-text="item.variant.product.name"></h4>
                                    <p class="text-[0.6875rem] text-rich-black/50" x-text="'Qty: ' + item.quantity"></p>
                                </div>
                            </div>
                            <div class="text-right shrink-0">
                                <span class="font-bold text-rich-black block" x-text="'₹' + (item.line_total_paise / 100).toFixed(0)"></span>
                                <del class="text-[11px] text-rich-black/40 line-through block"
                                     x-show="item.discount_paise > 0"
                                     x-text="'₹' + ((item.line_subtotal_paise || (item.line_total_paise + item.discount_paise)) / 100).toFixed(0)"></del>
                            </div>
                        </div>
                    </template>
                </div>

                <!-- Coupon Input -->
                <div class="pt-4 border-t border-light-gold/60 space-y-2">
                    <div class="flex gap-2">
                        <input type="text"
                               x-model="form.coupon_code"
                               placeholder="Have a coupon? e.g. {{ $store->featured_coupon_code ?? 'FESTIVE10' }}"
                               class="flex-1 px-3 py-2 rounded-lg border border-light-gold bg-ivory/40 text-xs uppercase font-mono tracking-wider text-rich-black focus:border-maroon-800 outline-none">
                        <button type="button"
                                @click="recalculateQuote"
                                :disabled="calculating"
                                class="px-4 py-2 rounded-lg bg-maroon-800 text-white text-xs font-semibold hover:bg-maroon-900 transition-colors disabled:opacity-50">
                            Apply
                        </button>
                    </div>
                    <template x-if="couponMessage">
                        <p class="text-xs" :class="quote.discount_paise > 0 ? 'text-emerald-700 font-semibold' : 'text-rose-600'" x-text="couponMessage"></p>
                    </template>
                </div>

                <!-- Calculation details -->
                <div class="space-y-2.5 text-xs pt-4 border-t border-light-gold/60 divide-y divide-light-gold/40">
                    <div class="flex justify-between py-1 text-rich-black/70">
                        <span>Items Subtotal</span>
                        <strong class="text-rich-black" x-text="'₹' + quote.subtotal_rupees"></strong>
                    </div>

                    <template x-if="quote.discount_paise > 0">
                        <div class="flex justify-between py-1 text-emerald-700 font-semibold">
                            <span>Coupon Discount</span>
                            <span x-text="'−₹' + quote.discount_rupees"></span>
                        </div>
                    </template>

                    <div class="flex justify-between py-1 text-rich-black/70">
                        <span>Express Delivery</span>
                        <span class="font-bold" :class="quote.is_free_shipping ? 'text-emerald-700' : 'text-rich-black'"
                              x-text="quote.is_free_shipping ? 'FREE' : '₹' + quote.shipping_rupees"></span>
                    </div>

                    <div class="flex justify-between pt-3 text-base font-bold text-rich-black">
                        <span>Total Payable</span>
                        <span class="text-xl text-maroon-800" x-text="'₹' + quote.total_rupees"></span>
                    </div>
                </div>

                <p class="text-[0.6875rem] text-rich-black/50 text-center">
                    All prices inclusive of applicable GST taxes.
                </p>

                <!-- Place Order Button -->
                <button type="submit"
                        :disabled="submitting || calculating"
                        class="w-full py-4 rounded-xl bg-maroon-800 text-white text-xs font-bold uppercase tracking-wider hover:bg-maroon-900 transition-all shadow-md disabled:opacity-60 flex items-center justify-center gap-2">
                    <span x-show="!submitting">
                        <span x-text="form.payment_method === 'COD' ? 'Confirm Order (Cash on Delivery) ➔' : 'Proceed to Pay with Razorpay ➔'"></span>
                    </span>
                    <span x-show="submitting">Processing your order...</span>
                </button>

                <!-- Trust Badges & Supported Payment Marks -->
                <div class="pt-4 border-t border-light-gold/60 space-y-3 text-[0.6875rem] text-rich-black/60 text-center">
                    <p>🔒 256-Bit SSL Encrypted Checkout • 100% Authentic Quality Guaranteed</p>
                    <div class="flex flex-wrap items-center justify-center gap-2 pt-1 opacity-80">
                        <img src="{{ asset('payments/upi.png') }}" alt="UPI" class="h-3 w-auto object-contain">
                        <img src="{{ asset('payments/google-pay.png') }}" alt="Google Pay" class="h-3.5 w-auto object-contain">
                        <img src="{{ asset('payments/phonepe.png') }}" alt="PhonePe" class="h-3.5 w-auto object-contain">
                        <img src="{{ asset('payments/paytm.png') }}" alt="Paytm" class="h-3.5 w-auto object-contain">
                        <img src="{{ asset('payments/visa.png') }}" alt="Visa" class="h-2.5 w-auto object-contain">
                        <img src="{{ asset('payments/mastercard.png') }}" alt="Mastercard" class="h-3.5 w-auto object-contain">
                        <img src="{{ asset('payments/rupay.png') }}" alt="RuPay" class="h-2.5 w-auto object-contain">
                    </div>
                </div>

            </div>

        </div>
    </form>
</div>

<script>
    function checkoutApp() {
        return {
            submitting: false,
            calculating: false,
            errorMessage: '',
            couponMessage: '{{ ($quote['coupon'] && $quote['discount_paise'] > 0) ? 'Coupon ' . $quote['coupon']->code . ' applied automatically!' : '' }}',

            form: {
                name: @json($customer?->name ?? old('name', '')),
                email: @json($customer?->email ?? old('email', '')),
                phone: @json(!empty($customerPhone) ? $customerPhone : old('phone', '')),
                line1: @json($defaultAddress?->line1 ?? old('line1', '')),
                line2: @json($defaultAddress?->line2 ?? old('line2', '')),
                landmark: @json($defaultAddress?->landmark ?? old('landmark', '')),
                city: @json($defaultAddress?->city ?? old('city', '')),
                state_code: @json($defaultAddress?->state_code ?? old('state_code', '08')),
                postal_code: @json($defaultAddress?->postal_code ?? old('postal_code', '')),
                payment_method: '{{ $razorpayEnabled ? "ONLINE" : "COD" }}',
                coupon_code: '{{ $quote['coupon']?->code ?? '' }}',
                customer_note: ''
            },

            quote: @json($quote),

            paymentInfoTracked: false,

            buildTrackItems() {
                return (this.quote && Array.isArray(this.quote.items)) ? this.quote.items.map(i => {
                    const v = i.variant || {};
                    const id = v.sku || ('DS-' + (v.product_id || '') + '-' + (v.id || ''));
                    const name = (v.product && v.product.name) ? v.product.name : (v.sku || 'Product');
                    const unitPrice = +(((i.unit_price_paise || 0) / 100).toFixed(2));
                    return {
                        id: id,
                        name: name,
                        quantity: Number(i.quantity || 1),
                        item_price: unitPrice
                    };
                }) : [];
            },

            init() {
                if (typeof window.dhansreeTrack === 'function') {
                    const items = this.buildTrackItems();
                    window.dhansreeTrack('begin_checkout', {
                        value: this.quote ? +((this.quote.total_paise / 100).toFixed(2)) : 0,
                        currency: 'INR',
                        content_type: 'product',
                        content_ids: items.map(i => i.id),
                        contents: items,
                        num_items: this.quote ? Number(this.quote.item_count || 0) : 0
                    });
                }
            },

            async recalculateQuote() {
                if (this.calculating) return;
                this.calculating = true;
                this.errorMessage = '';
                this.couponMessage = '';

                try {
                    const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
                    const res = await fetch('{{ url('/checkout/quote') }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': token
                        },
                        body: JSON.stringify({
                            postal_code: this.form.postal_code,
                            state_code: this.form.state_code,
                            coupon_code: this.form.coupon_code,
                            payment_method: this.form.payment_method
                        })
                    });

                    const data = await res.json();
                    if (res.ok && data.success) {
                        this.quote = data.quote;
                        if (this.form.coupon_code && this.quote.discount_paise > 0) {
                            this.couponMessage = 'Coupon ' + (this.quote.coupon ? this.quote.coupon.code : this.form.coupon_code) + ' applied successfully!';
                        } else if (!this.form.coupon_code) {
                            this.couponMessage = '';
                        }
                    } else {
                        if (this.form.coupon_code) {
                            this.couponMessage = data.message || 'Invalid coupon code.';
                        } else {
                            this.couponMessage = '';
                        }
                    }
                } catch (e) {
                    console.error('Quote recalculation failed', e);
                } finally {
                    this.calculating = false;
                }
            },

            async submitOrder() {
                if (this.submitting) return;
                this.submitting = true;
                this.errorMessage = '';

                if (!this.paymentInfoTracked && typeof window.dhansreeTrack === 'function') {
                    this.paymentInfoTracked = true;
                    const items = this.buildTrackItems();
                    window.dhansreeTrack('add_payment_info', {
                        value: this.quote ? +((this.quote.total_paise / 100).toFixed(2)) : 0,
                        currency: 'INR',
                        content_type: 'product',
                        content_ids: items.map(i => i.id),
                        contents: items,
                        payment_type: this.form.payment_method
                    });
                }

                try {
                    const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
                    const res = await fetch('{{ url('/checkout/place') }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': token
                        },
                        body: JSON.stringify(this.form)
                    });

                    const data = await res.json();

                    if (!res.ok || !data.success) {
                        let errorText = data.message;
                        if (!errorText && data.error) {
                            if (Array.isArray(data.error.details) && data.error.details.length > 0) {
                                errorText = data.error.details.map(d => d.message).join(' • ');
                            } else if (typeof data.error === 'string') {
                                errorText = data.error;
                            } else if (data.error.message) {
                                errorText = data.error.message;
                            }
                        }
                        if (!errorText && data.errors) {
                            const errorList = Object.values(data.errors).flat();
                            if (errorList.length > 0) {
                                errorText = errorList.join(' • ');
                            }
                        }
                        this.errorMessage = errorText || 'Unable to place order. Please check your details or select Cash on Delivery.';
                        this.submitting = false;
                        return;
                    }

                    // Cash on Delivery -> Redirect directly to confirmation
                    if (!data.is_online) {
                        window.location.href = data.redirect_url;
                        return;
                    }

                    // Online Payment -> Trigger Razorpay Checkout Modal
                    if (data.is_online && typeof Razorpay !== 'undefined') {
                        const options = {
                            key: data.key_id,
                            amount: data.amount_paise,
                            currency: data.currency,
                            name: 'Dhansree Trends',
                            description: 'Order #' + data.order_number,
                            order_id: data.razorpay_order.id,
                            prefill: {
                                name: data.customer.name,
                                email: data.customer.email,
                                contact: data.customer.phone
                            },
                            theme: {
                                color: '#7B1C1C'
                            },
                            handler: async (response) => {
                                // Payment completed, verify on server
                                const verifyRes = await fetch('{{ url('/checkout/razorpay/verify') }}', {
                                    method: 'POST',
                                    headers: {
                                        'Content-Type': 'application/json',
                                        'Accept': 'application/json',
                                        'X-CSRF-TOKEN': token
                                    },
                                    body: JSON.stringify({
                                        order_number: data.order_number,
                                        razorpay_order_id: response.razorpay_order_id,
                                        razorpay_payment_id: response.razorpay_payment_id,
                                        razorpay_signature: response.razorpay_signature
                                    })
                                });

                                const verifyData = await verifyRes.json();
                                if (verifyRes.ok && verifyData.success) {
                                    window.location.href = verifyData.redirect_url;
                                } else {
                                    this.errorMessage = (verifyData && verifyData.message ? verifyData.message : 'Payment verification failed.')
                                        + ' Reference Payment ID: ' + response.razorpay_payment_id;
                                    this.submitting = false;
                                }
                            },
                            modal: {
                                ondismiss: () => {
                                    this.submitting = false;
                                    this.errorMessage = 'Payment was cancelled. You can retry Online Payment or choose Cash on Delivery.';
                                }
                            }
                        };

                        const rzp = new Razorpay(options);
                        rzp.on('payment.failed', (resp) => {
                            this.submitting = false;
                            this.errorMessage = (resp && resp.error && resp.error.description)
                                ? ('Payment failed: ' + resp.error.description)
                                : 'Online payment failed. Please try again or choose Cash on Delivery.';
                        });
                        rzp.open();
                    } else {
                        this.errorMessage = 'Payment gateway could not be loaded. Please refresh and try again, or choose Cash on Delivery.';
                        this.submitting = false;
                    }

                } catch (e) {
                    console.error('Order placement failed', e);
                    this.errorMessage = 'A network error occurred. Please try again.';
                    this.submitting = false;
                }
            }
        };
    }
</script>
@endsection
