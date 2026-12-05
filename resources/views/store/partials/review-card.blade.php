@props(['rev'])

<article class="p-4 sm:p-5 rounded-2xl bg-white border border-light-gold/70 shadow-2xs hover:border-gold-400/70 transition-colors space-y-2.5">
    <div class="flex items-start justify-between gap-3">
        <div class="flex items-center gap-2.5 min-w-0">
            <div class="w-8 h-8 rounded-full bg-maroon-50 border border-maroon-200 text-maroon-800 font-bold text-xs flex items-center justify-center shrink-0 uppercase">
                {{ mb_substr($rev['author_name'], 0, 1) }}
            </div>
            <div class="min-w-0">
                <div class="font-semibold text-xs text-rich-black truncate">
                    {{ $rev['author_name'] }}
                </div>
                <div class="mt-0.5">
                    @if(!empty($rev['verified_purchase']))
                        <span class="inline-flex items-center gap-1 text-[10px] font-semibold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-full border border-emerald-200">
                            <svg class="w-2.5 h-2.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                            Verified Purchase
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1 text-[10px] font-semibold text-rich-black/60 bg-cream px-2 py-0.5 rounded-full border border-light-gold">
                            Customer Feedback
                        </span>
                    @endif
                </div>
            </div>
        </div>

        <time class="text-[11px] text-rich-black/45 whitespace-nowrap shrink-0" datetime="{{ $rev['published_at'] }}">
            {{ \Carbon\Carbon::parse($rev['published_at'])->format('d M Y') }}
        </time>
    </div>

    <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
        <div class="flex items-center gap-0.5 text-amber-400 text-sm leading-none" aria-label="{{ $rev['rating'] }} out of 5 stars">
            @for($i = 1; $i <= 5; $i++)
                <span>{{ $i <= $rev['rating'] ? '★' : '☆' }}</span>
            @endfor
        </div>
        @if(!empty($rev['variant_title']))
            <span class="text-[11px] text-rich-black/50 bg-ivory px-2 py-0.5 rounded-md border border-light-gold/50">
                {{ $rev['variant_title'] }}
            </span>
        @endif
    </div>

    @if(!empty($rev['title']))
        <h3 class="font-semibold text-rich-black text-sm leading-snug">{{ $rev['title'] }}</h3>
    @endif

    <p class="text-xs sm:text-[13px] text-rich-black/75 leading-relaxed whitespace-pre-line">{{ $rev['body'] }}</p>
</article>
