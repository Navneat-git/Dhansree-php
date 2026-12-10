@php
    $seoBandContent = $bottomSeoData ?? null;
    $seoBandFaqs = collect($bottomFaqsData ?? ($faqs ?? []));
    $seoBandQuickLinks = $quickLinksData ?? null;
    $showNarrative = !\Illuminate\Support\Facades\View::hasSection('skip_bottom_narrative') && !empty($seoBandContent);
    $showFaq = !\Illuminate\Support\Facades\View::hasSection('skip_bottom_faq') && $seoBandFaqs->isNotEmpty();
    $showQuickLinks = !empty($seoBandQuickLinks) && !empty($seoBandQuickLinks['links']) && count($seoBandQuickLinks['links']) > 0;
@endphp

@if($showNarrative || $showFaq || $showQuickLinks)
<div class="print:hidden mt-12 border-t border-light-gold/70 bg-ivory">

    @if($showNarrative)
        <section class="py-10 md:py-14 bg-warm-beige/35 border-b border-light-gold/60">
            <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">
                @if(!empty($seoBandContent['eyebrow']))
                    <span class="block text-[11px] uppercase tracking-[0.2em] text-gold-600 font-bold text-center">
                        {{ \App\Support\BrandText::formatTrademark($seoBandContent['eyebrow']) }}
                    </span>
                @endif
                @if(!empty($seoBandContent['heading']))
                    <h2 class="font-serif text-2xl sm:text-3xl text-maroon-800 text-center leading-snug">
                        {{ \App\Support\BrandText::formatTrademark($seoBandContent['heading']) }}
                    </h2>
                @endif
                @if(!empty($seoBandContent['body']))
                    @php
                        $rawBody = trim((string) $seoBandContent['body']);
                        $hasHtmlTags = strip_tags($rawBody) !== $rawBody;
                    @endphp
                    <div class="text-xs sm:text-sm text-rich-black/80 leading-relaxed max-w-4xl mx-auto space-y-3 text-center sm:text-left">
                        @if($hasHtmlTags)
                            {!! \App\Support\BrandText::formatTrademarkHtml($rawBody) !!}
                        @else
                            {!! nl2br(e(\App\Support\BrandText::formatTrademark($rawBody))) !!}
                        @endif
                    </div>
                @endif
                @if(!empty($seoBandContent['highlights']) && is_array($seoBandContent['highlights']))
                    <div class="pt-3 flex flex-wrap justify-center items-center gap-x-6 gap-y-2 text-[11px] font-semibold text-maroon-800 uppercase tracking-wider">
                        @foreach($seoBandContent['highlights'] as $idx => $highlight)
                            @if($idx > 0)
                                <span class="text-gold-600 hidden sm:inline">&bull;</span>
                            @endif
                            <span>{{ \App\Support\BrandText::formatTrademark($highlight) }}</span>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>
    @endif

    @if($showFaq)
        <section class="py-10 md:py-14 border-b border-light-gold/60 bg-ivory">
            <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="text-center space-y-2 mb-8">
                    <p class="text-[11px] uppercase tracking-[0.2em] text-gold-600 font-bold">Need Answers?</p>
                    <h2 class="font-serif text-2xl sm:text-3xl text-maroon-800">Frequently Asked Questions</h2>
                    <p class="text-xs text-rich-black/60 max-w-lg mx-auto">
                        Helpful details about fabric quality, sizing, delivery timelines, Cash on Delivery, and easy exchanges.
                    </p>
                </div>

                <div class="space-y-3" x-data="{ openFaq: null }">
                    @foreach($seoBandFaqs as $index => $faq)
                        @php
                            $qText = \App\Support\BrandText::formatTrademark(is_array($faq) ? ($faq['question'] ?? '') : ($faq->question ?? ''));
                            $aText = \App\Support\BrandText::formatTrademark(is_array($faq) ? ($faq['answer'] ?? '') : ($faq->answer ?? ''));
                        @endphp
                        @if($qText !== '' && $aText !== '')
                            <div class="bg-white rounded-xl border border-light-gold/80 shadow-xs overflow-hidden transition-all duration-200">
                                <button type="button"
                                        @click="openFaq = (openFaq === {{ $index }} ? null : {{ $index }})"
                                        class="w-full flex items-center justify-between p-4 sm:p-5 text-left text-rich-black hover:text-maroon-800 transition-colors focus:outline-none cursor-pointer">
                                    <span class="text-xs sm:text-sm font-semibold pr-4">{{ $qText }}</span>
                                    <span class="shrink-0 size-6 rounded-full bg-warm-beige/70 text-maroon-800 flex items-center justify-center transition-transform duration-200"
                                          :class="openFaq === {{ $index }} ? 'rotate-180 bg-maroon-800 text-white' : ''">
                                        <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                        </svg>
                                    </span>
                                </button>
                                <div x-show="openFaq === {{ $index }}"
                                     x-cloak
                                     class="px-4 pb-4 sm:px-5 sm:pb-5 pt-0 text-xs sm:text-sm text-rich-black/75 leading-relaxed border-t border-light-gold/30">
                                    <p class="pt-3">{!! nl2br(e($aText)) !!}</p>
                                </div>
                            </div>
                        @endif
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    @if($showQuickLinks)
        @include('store.partials.quick-links', ['quickLinksData' => $seoBandQuickLinks])
    @endif

</div>
@endif
