@extends('layouts.store')

@section('has_page_quick_links', '1')

@push('head')
    <meta name="robots" content="noindex, nofollow">
@endpush

@section('content')
<div class="min-h-screen bg-ivory/60 py-8 sm:py-12 px-4 sm:px-6 lg:px-8">
    <div class="max-w-2xl mx-auto space-y-6">

        <!-- Header -->
        <div class="text-center space-y-2">
            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-gold-200/70 border border-gold-400 text-maroon-900 text-[11px] font-bold uppercase tracking-wider">
                <span>★</span>
                <span>Dhansree™ Customer Feedback</span>
            </span>
            <h1 class="font-serif text-3xl sm:text-4xl text-maroon-800 font-normal">
                Share Your Product Review
            </h1>
            <p class="text-xs sm:text-sm text-rich-black/65">
                No sign-in required. Your feedback helps fellow shoppers choose with confidence.
            </p>
        </div>

        @if(session('error'))
            <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-medium">
                {{ session('error') }}
            </div>
        @endif

        @if($errors->any())
            <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs space-y-1">
                @foreach($errors->all() as $err)
                    <p>{{ $err }}</p>
                @endforeach
            </div>
        @endif

        @if(session('review_submitted'))
            <!-- Thank You Card -->
            <div class="bg-white rounded-2xl border border-light-gold shadow-sm p-8 text-center space-y-4">
                <div class="w-16 h-16 mx-auto rounded-full bg-emerald-50 border border-emerald-200 text-emerald-600 flex items-center justify-center text-3xl">
                    ✓
                </div>
                <h2 class="font-serif text-2xl text-maroon-800">Thank You for Your Review!</h2>
                <p class="text-xs sm:text-sm text-rich-black/70 max-w-md mx-auto leading-relaxed">
                    {{ session('success') }}
                </p>
                @if($product)
                    <div class="pt-3 flex flex-wrap items-center justify-center gap-3">
                        <a href="{{ url('/product/' . $product->slug) }}"
                           class="px-5 py-2.5 rounded-xl bg-maroon-800 hover:bg-maroon-900 text-white text-xs font-semibold transition-colors shadow-xs">
                            View Product Page
                        </a>
                        <a href="{{ url('/') }}"
                           class="px-5 py-2.5 rounded-xl border border-light-gold text-rich-black text-xs font-semibold hover:border-maroon-800 transition-colors">
                            Continue Shopping
                        </a>
                    </div>
                @endif
            </div>
        @else
            <!-- Product Context Card -->
            @if($product)
                <div class="bg-white rounded-2xl border border-light-gold/80 shadow-xs p-4 sm:p-5 flex items-center gap-4">
                    <a href="{{ url('/product/' . $product->slug) }}" class="w-20 h-24 rounded-xl overflow-hidden bg-warm-beige border border-light-gold/50 shrink-0">
                        @if($product->primary_image_url)
                            <img src="{{ $product->primary_image_url }}" alt="{{ $product->name }}" class="w-full h-full object-cover">
                        @endif
                    </a>
                    <div class="min-w-0 flex-1 space-y-1">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-gold-600">
                            {{ $product->category?->name ?? 'Dhansree Trends' }}
                        </span>
                        <h2 class="font-serif text-lg sm:text-xl text-rich-black font-semibold leading-snug">
                            <a href="{{ url('/product/' . $product->slug) }}" class="hover:text-maroon-800 transition-colors">
                                {{ $product->name }}
                            </a>
                        </h2>
                        @if($invite->variant_label)
                            <p class="text-xs text-rich-black/60">Purchased variant: <strong>{{ $invite->variant_label }}</strong></p>
                        @endif
                    </div>
                </div>
            @endif

            <!-- Guest Review Submission Form -->
            <form action="{{ route('store.review-invite.submit', $invite->token) }}"
                  method="POST"
                  x-data="{
                      rating: {{ (int) old('rating', 5) }},
                      hoverRating: 0
                  }"
                  class="bg-white rounded-2xl border border-light-gold/80 shadow-sm p-5 sm:p-8 space-y-5">
                @csrf

                <!-- Star Rating -->
                <div>
                    <label class="block text-xs font-semibold text-rich-black/80 mb-2">
                        Overall Rating <span class="text-rose-600">*</span>
                    </label>
                    <div class="flex items-center gap-2">
                        <template x-for="star in [1, 2, 3, 4, 5]" :key="star">
                            <button type="button"
                                    @click="rating = star"
                                    @mouseenter="hoverRating = star"
                                    @mouseleave="hoverRating = 0"
                                    class="text-3xl leading-none transition-transform hover:scale-110 focus:outline-none cursor-pointer"
                                    :class="star <= (hoverRating || rating) ? 'text-amber-400' : 'text-slate-300'">★</button>
                        </template>
                        <input type="hidden" name="rating" :value="rating">
                        <span class="text-xs font-semibold text-rich-black/70 ml-2" x-text="rating + ' / 5 Stars'"></span>
                    </div>
                </div>

                <!-- Name & Email -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="reviewer_name" class="block text-xs font-semibold text-rich-black/80 mb-1">
                            Your Name <span class="text-rose-600">*</span>
                        </label>
                        <input type="text"
                               id="reviewer_name"
                               name="reviewer_name"
                               value="{{ old('reviewer_name', $invite->customer_name) }}"
                               required
                               minlength="2"
                               maxlength="100"
                               placeholder="e.g. Priya Sharma"
                               class="w-full px-3.5 py-2.5 text-sm bg-ivory/40 border border-light-gold rounded-xl text-rich-black focus:outline-none focus:border-maroon-800 focus:ring-1 focus:ring-maroon-800">
                    </div>

                    <div>
                        <label for="reviewer_email" class="block text-xs font-semibold text-rich-black/80 mb-1">
                            Your Email Address <span class="text-rich-black/45 font-normal">(Optional)</span>
                        </label>
                        <input type="email"
                               id="reviewer_email"
                               name="reviewer_email"
                               value="{{ old('reviewer_email', $invite->customer_email) }}"
                               maxlength="191"
                               placeholder="e.g. priya@example.com"
                               class="w-full px-3.5 py-2.5 text-sm bg-ivory/40 border border-light-gold rounded-xl text-rich-black focus:outline-none focus:border-maroon-800 focus:ring-1 focus:ring-maroon-800">
                    </div>
                </div>

                <!-- Size / Variant -->
                <div>
                    <label for="variant_label" class="block text-xs font-semibold text-rich-black/80 mb-1">
                        Size / Color Purchased <span class="text-rich-black/45 font-normal">(Optional)</span>
                    </label>
                    <input type="text"
                           id="variant_label"
                           name="variant_label"
                           list="variant-suggestions"
                           value="{{ old('variant_label', $invite->variant_label) }}"
                           maxlength="120"
                           placeholder="e.g. Size M · Yellow, or King Size 100×108"
                           class="w-full px-3.5 py-2.5 text-sm bg-ivory/40 border border-light-gold rounded-xl text-rich-black focus:outline-none focus:border-maroon-800 focus:ring-1 focus:ring-maroon-800">
                    @if(!empty($variantLabels))
                        <datalist id="variant-suggestions">
                            @foreach($variantLabels as $vLabel)
                                <option value="{{ $vLabel }}"></option>
                            @endforeach
                        </datalist>
                    @endif
                </div>

                <!-- Headline -->
                <div>
                    <label for="title" class="block text-xs font-semibold text-rich-black/80 mb-1">
                        Review Headline <span class="text-rich-black/45 font-normal">(Optional)</span>
                    </label>
                    <input type="text"
                           id="title"
                           name="title"
                           value="{{ old('title') }}"
                           maxlength="80"
                           placeholder="e.g. Beautiful fabric and comfortable fit!"
                           class="w-full px-3.5 py-2.5 text-sm bg-ivory/40 border border-light-gold rounded-xl text-rich-black focus:outline-none focus:border-maroon-800 focus:ring-1 focus:ring-maroon-800">
                </div>

                <!-- Review Body -->
                <div>
                    <label for="body" class="block text-xs font-semibold text-rich-black/80 mb-1">
                        Your Review <span class="text-rose-600">*</span>
                    </label>
                    <textarea id="body"
                              name="body"
                              rows="4"
                              required
                              minlength="10"
                              maxlength="2000"
                              placeholder="Tell us about the fabric quality, color, fitting, and delivery experience..."
                              class="w-full px-3.5 py-2.5 text-sm bg-ivory/40 border border-light-gold rounded-xl text-rich-black focus:outline-none focus:border-maroon-800 focus:ring-1 focus:ring-maroon-800">{{ old('body') }}</textarea>
                    <p class="text-[11px] text-rich-black/50 mt-1">Minimum 10 characters.</p>
                </div>

                <div class="pt-2">
                    <button type="submit"
                            class="w-full py-3.5 rounded-xl bg-maroon-800 hover:bg-maroon-900 text-white text-xs sm:text-sm font-bold uppercase tracking-wider transition-all shadow-md cursor-pointer">
                        Submit My Review
                    </button>
                </div>
            </form>
        @endif

    </div>
</div>
@endsection
