@extends('layouts.store')

@section('has_page_quick_links', '1')

@section('title', $seoTitle ?? "Customer Reviews & Ratings — {$product->name} | Dhansree")
@section('meta_description', $seoDescription ?? '')

@push('head')
@php
    $crumbItems = [
        ['name' => 'Home', 'url' => url('/')],
    ];
    if ($product->category) {
        $crumbItems[] = ['name' => $product->category->name, 'url' => url('/' . $product->category->slug)];
    }
    $crumbItems[] = ['name' => $product->name, 'url' => url('/product/' . $product->slug)];
    $crumbItems[] = ['name' => 'Reviews & Ratings', 'url' => route('store.product.reviews', $product->slug)];
    $reviewBreadcrumbSchema = \App\Support\Seo\SchemaBuilder::breadcrumbs($crumbItems);
    $reviewWebPageSchema = \App\Support\Seo\SchemaBuilder::webPage(
        'WebPage',
        $seoTitle ?? ($product->name . ' Reviews'),
        url()->current(),
        $seoDescription ?? null,
        $seoImage ?? null
    );
@endphp
<script type="application/ld+json">
{!! json_encode($reviewBreadcrumbSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
</script>
<script type="application/ld+json">
{!! json_encode($reviewWebPageSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
</script>
@endpush

@section('content')
@include('store.partials.quick-links')

<div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-8 md:py-12 space-y-8">
    <!-- Breadcrumbs -->
    <nav class="flex items-center flex-wrap gap-2 text-xs text-rich-black/55">
        <a href="{{ url('/') }}" class="hover:text-maroon-800 transition-colors">Home</a>
        <span>/</span>
        @if($product->category)
            <a href="{{ url('/' . $product->category->slug) }}" class="hover:text-maroon-800 transition-colors">{{ $product->category->name }}</a>
            <span>/</span>
        @endif
        <a href="{{ url('/product/' . $product->slug) }}" class="hover:text-maroon-800 transition-colors truncate max-w-xs">{{ $product->name }}</a>
        <span>/</span>
        <span class="text-rich-black font-medium">Customer Reviews</span>
    </nav>

    <!-- Product Summary Header Bar -->
    <div class="bg-white rounded-2xl border border-light-gold/80 p-4 sm:p-5 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="flex items-center gap-4 min-w-0">
            @if($product->primary_image_url)
                <a href="{{ url('/product/' . $product->slug) }}" class="shrink-0 w-16 h-20 rounded-xl overflow-hidden bg-warm-beige border border-light-gold/60">
                    <img src="{{ $product->primary_image_url }}" alt="{{ $product->name }}" class="w-full h-full object-cover">
                </a>
            @endif
            <div class="min-w-0 space-y-1">
                <p class="text-[11px] uppercase tracking-widest text-gold-600 font-bold">Reviews &amp; Ratings</p>
                <h1 class="font-serif text-xl sm:text-2xl text-maroon-800 font-normal leading-snug">
                    {{ $product->name }}
                </h1>
                <div class="flex items-center gap-2 text-xs">
                    <span class="font-bold text-maroon-800">{{ $product->formatted_price }}</span>
                    @if($product->formatted_mrp)
                        <del class="text-rich-black/40">{{ $product->formatted_mrp }}</del>
                    @endif
                </div>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <a href="{{ url('/product/' . $product->slug) }}"
               class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl border border-maroon-800 text-maroon-800 hover:bg-maroon-800 hover:text-white text-xs font-semibold transition-colors">
                <span>&larr;</span>
                <span>Back to Product</span>
            </a>
        </div>
    </div>

    @if(!empty($reviewSummary))
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-8 items-start">
            <!-- Left Sticky Rating Summary & Star Filter -->
            <aside class="lg:col-span-4 bg-white rounded-2xl border border-light-gold p-6 shadow-xs lg:sticky lg:top-28 space-y-5">
                <div class="text-center pb-4 border-b border-light-gold/60 space-y-1.5">
                    <div class="font-serif text-5xl font-bold text-maroon-800">
                        {{ number_format($reviewSummary['average'], 1) }}
                    </div>
                    <div class="flex items-center justify-center text-amber-400 text-lg tracking-wide">
                        @for($i = 1; $i <= 5; $i++)
                            <span>{{ $i <= round($reviewSummary['average']) ? '★' : '☆' }}</span>
                        @endfor
                    </div>
                    <p class="text-xs text-rich-black/60 font-medium">
                        Based on {{ $reviewSummary['count'] }} {{ Str::plural('rating', $reviewSummary['count']) }}
                    </p>
                </div>

                <!-- Star Filter Bars -->
                <div class="space-y-2">
                    <div class="flex items-center justify-between text-[11px] font-bold uppercase tracking-wider text-rich-black/60 mb-1">
                        <span>Filter by Rating</span>
                        @if($ratingFilter !== null)
                            <a href="{{ route('store.product.reviews', $product->slug) }}" class="text-maroon-800 hover:underline normal-case">Show All</a>
                        @endif
                    </div>

                    @foreach([5, 4, 3, 2, 1] as $star)
                        @php
                            $starCount = $reviewSummary['breakdown'][$star] ?? 0;
                            $percentage = $reviewSummary['count'] > 0 ? round(($starCount / $reviewSummary['count']) * 100) : 0;
                            $isSelected = $ratingFilter === $star;
                        @endphp
                        <a href="{{ $isSelected ? route('store.product.reviews', $product->slug) : route('store.product.reviews', ['slug' => $product->slug, 'rating' => $star]) }}"
                           class="flex items-center gap-2.5 text-xs px-2 py-1 rounded-lg transition-colors {{ $isSelected ? 'bg-amber-50 ring-1 ring-amber-400 font-semibold' : 'hover:bg-ivory' }}">
                            <span class="w-12 text-rich-black/75 shrink-0">{{ $star }} ★</span>
                            <div class="flex-1 h-2 rounded-full bg-slate-100 overflow-hidden">
                                <div class="h-full bg-amber-400 rounded-full" style="width: {{ $percentage }}%"></div>
                            </div>
                            <span class="w-8 text-right text-rich-black/55 tabular-nums shrink-0">{{ $starCount }}</span>
                        </a>
                    @endforeach
                </div>
            </aside>

            <!-- Right Reviews List + Pagination -->
            <div class="lg:col-span-8 space-y-4">
                <div class="flex items-center justify-between text-xs text-rich-black/60 px-1">
                    <span>
                        @if($ratingFilter !== null)
                            Showing <strong>{{ count($reviews) }}</strong> of <strong>{{ $totalFiltered }}</strong> {{ $ratingFilter }}-star {{ Str::plural('review', $totalFiltered) }}
                        @else
                            Showing page <strong>{{ $currentPage }}</strong> of <strong>{{ $lastPage }}</strong> ({{ $totalFiltered }} verified {{ Str::plural('review', $totalFiltered) }})
                        @endif
                    </span>
                </div>

                @if(empty($reviews))
                    <div class="p-8 text-center rounded-2xl bg-white border border-light-gold/70 space-y-3">
                        <p class="text-sm font-semibold text-rich-black">No {{ $ratingFilter }}-star reviews yet</p>
                        <a href="{{ route('store.product.reviews', $product->slug) }}"
                           class="inline-block px-4 py-2 rounded-xl bg-maroon-800 text-white text-xs font-semibold hover:bg-maroon-900 transition-colors">
                            View All Reviews
                        </a>
                    </div>
                @else
                    <div class="space-y-3.5">
                        @foreach($reviews as $rev)
                            @include('store.partials.review-card', ['rev' => $rev])
                        @endforeach
                    </div>

                    @if($lastPage > 1)
                        <nav aria-label="Reviews Pagination" class="pt-4 flex flex-wrap items-center justify-between gap-3 border-t border-light-gold/60">
                            <div>
                                @if($currentPage > 1)
                                    <a href="{{ route('store.product.reviews', array_filter(['slug' => $product->slug, 'rating' => $ratingFilter, 'page' => $currentPage - 1])) }}"
                                       class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white border border-light-gold text-xs font-semibold text-rich-black hover:border-maroon-800 hover:text-maroon-800 transition-colors">
                                        &larr; Previous
                                    </a>
                                @endif
                            </div>

                            <div class="flex items-center gap-1.5 flex-wrap">
                                @for($p = 1; $p <= $lastPage; $p++)
                                    <a href="{{ route('store.product.reviews', array_filter(['slug' => $product->slug, 'rating' => $ratingFilter, 'page' => $p])) }}"
                                       class="min-w-8 h-8 px-2.5 rounded-lg text-xs font-semibold flex items-center justify-center transition-colors {{ $p === $currentPage ? 'bg-maroon-800 text-white shadow-xs' : 'bg-white border border-light-gold text-rich-black/75 hover:border-maroon-800 hover:text-maroon-800' }}">
                                        {{ $p }}
                                    </a>
                                @endfor
                            </div>

                            <div>
                                @if($currentPage < $lastPage)
                                    <a href="{{ route('store.product.reviews', array_filter(['slug' => $product->slug, 'rating' => $ratingFilter, 'page' => $currentPage + 1])) }}"
                                       class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white border border-light-gold text-xs font-semibold text-rich-black hover:border-maroon-800 hover:text-maroon-800 transition-colors">
                                        Next &rarr;
                                    </a>
                                @endif
                            </div>
                        </nav>
                    @endif
                @endif
            </div>
        </div>
    @else
        <div class="p-10 text-center rounded-2xl bg-white border border-light-gold/70 space-y-3">
            <div class="w-12 h-12 mx-auto rounded-full bg-gold-200/40 text-gold-600 flex items-center justify-center font-bold text-xl">★</div>
            <h2 class="font-serif text-xl text-rich-black">No Reviews Yet</h2>
            <p class="text-xs text-rich-black/60 max-w-md mx-auto">Be the first to share feedback on {{ $product->name }} once your order arrives.</p>
            <a href="{{ url('/product/' . $product->slug) }}"
               class="inline-block px-5 py-2.5 rounded-xl bg-maroon-800 text-white text-xs font-semibold hover:bg-maroon-900 transition-colors">
                View Product Details
            </a>
        </div>
    @endif
</div>
@endsection
