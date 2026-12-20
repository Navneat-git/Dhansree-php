<!DOCTYPE html>
<html lang="en-IN" class="h-full scroll-smooth overflow-x-hidden">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    @php
        $storeSettings = $store ?? \App\Models\StoreSettings::current();
        $siteVerification = config('services.google.site_verification') ?: ($storeSettings?->seo_google_verification ?? null);
        $facebookDomainVerification = ($storeSettings?->facebook_domain_verification ?? null) ?: (config('services.meta.domain_verification') ?: 'jaur6cwxsewazavl4qh5goy7ylgewz');
        $analyticsId = config('services.google.analytics_id') ?: ($storeSettings?->analytics_google_measurement_id ?? null);
        $gtmId = config('services.google.gtm_id') ?: ($storeSettings?->gtm_container_id ?? null);
        $googleAdsId = ($storeSettings?->google_ads_id ?? null) ?: (config('services.google.ads_id') ?: 'AW-18539949937');
        $metaPixelId = ($storeSettings?->ads_meta_pixel_id ?? null) ?: (config('services.meta.pixel_id') ?: '1783488586189258');
        $metaCapiEnabled = !empty(($storeSettings?->meta_capi_access_token ?? null) ?: config('services.meta.capi_access_token'));
        $clarityId = ($storeSettings?->microsoft_clarity_id ?? null) ?: config('services.microsoft_clarity.project_id');
        $topBarCouponCode = $storeSettings?->featured_coupon_code ?? 'FESTIVE10';
        $topBarDiscount = $storeSettings ? $storeSettings->getActiveDiscountText(true) : 'Extra 10% OFF';
        $announcementMessages = $storeSettings ? $storeSettings->getAnnouncementMessages() : [];
        $announcementBarEnabled = (bool) ($storeSettings?->announcement_bar_enabled ?? true);
        $resolvedSeoTitle = $seoTitle ?? 'Dhansree Trends — Ethnic Elegance Timeless You';
        $resolvedSeoDesc = $seoDescription ?? 'Discover premium handcrafted women ethnic wear, kurties, and Jaipuri pure cotton bedsheets at Dhansree Trends.';
        $resolvedOgImage = \App\Support\Seo\SchemaBuilder::absoluteUrl($seoImage ?? null)
            ?: \App\Support\Seo\SchemaBuilder::defaultOgImage($storeSettings);
    @endphp

    <title>{{ $resolvedSeoTitle }}</title>
    <meta name="description" content="{{ $resolvedSeoDesc }}">
    @php
        $resolvedSeoRobots = $seoRobots ?? null;
        if (empty($resolvedSeoRobots) && !($storeSettings?->isJewelleryEnabled() ?? false)) {
            $reqSlug = trim((string) request()->path(), '/');
            if (
                request()->is('jewellery*')
                || request()->is('artificial-jewellery*')
                || in_array($reqSlug, \App\Services\Storefront\CatalogBrowsingService::JEWELLERY_SLUGS, true)
            ) {
                $resolvedSeoRobots = 'noindex, nofollow';
            }
        }
    @endphp
    @if(!empty($resolvedSeoRobots))
        <meta name="robots" content="{{ $resolvedSeoRobots }}">
    @endif
    <link rel="canonical" href="{{ url()->current() }}">

    <!-- Open Graph / Facebook -->
    <meta property="og:type" content="@yield('og_type', 'website')">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:title" content="{{ $resolvedSeoTitle }}">
    <meta property="og:description" content="{{ $resolvedSeoDesc }}">
    <meta property="og:site_name" content="Dhansree Trends">
    <meta property="og:locale" content="en_IN">
    @if(!\Illuminate\Support\Facades\View::hasSection('custom_og_image') && !empty($resolvedOgImage))
        <meta property="og:image" content="{{ $resolvedOgImage }}">
        <meta property="og:image:secure_url" content="{{ $resolvedOgImage }}">
        <meta property="og:image:alt" content="{{ $resolvedSeoTitle }}">
        <meta name="thumbnail" content="{{ $resolvedOgImage }}">
    @endif

    <!-- Twitter -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $resolvedSeoTitle }}">
    <meta name="twitter:description" content="{{ $resolvedSeoDesc }}">
    @if(!\Illuminate\Support\Facades\View::hasSection('custom_og_image') && !empty($resolvedOgImage))
        <meta name="twitter:image" content="{{ $resolvedOgImage }}">
    @endif

    <!-- Organization & WebSite Schema.org JSON-LD -->
    <script type="application/ld+json">
    {!! json_encode(\App\Support\Seo\SchemaBuilder::organization($storeSettings, $resolvedOgImage), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
    </script>
    <script type="application/ld+json">
    {!! json_encode(\App\Support\Seo\SchemaBuilder::website(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
    </script>

    <!-- Favicons -->
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}">
    <link rel="manifest" href="{{ asset('site.webmanifest') }}">

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,400;0,500;0,600;0,700;1,400;1,600;1,700&family=Plus+Jakarta+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <!-- Styles -->
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.8/dist/cdn.min.js"></script>

    @if($siteVerification)
        <meta name="google-site-verification" content="{{ $siteVerification }}">
    @endif

    @if($facebookDomainVerification)
        <meta name="facebook-domain-verification" content="{{ $facebookDomainVerification }}" />
    @endif

    @if($clarityId)
        <!-- Microsoft Clarity -->
        <script type="text/javascript">
            (function(c,l,a,r,i,t,y){
                c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};
                t=l.createElement(r);t.async=1;t.src="https://www.clarity.ms/tag/"+i;
                y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);
            })(window, document, "clarity", "script", @js($clarityId));
            @if(auth('customer')->check())
                window.clarity("set", "customer_status", "logged_in");
            @endif
        </script>
        <!-- End Microsoft Clarity -->
    @endif

    @if($gtmId)
        <!-- Google Tag Manager -->
        <script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':
        new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],
        j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src=
        'https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);
        })(window,document,'script','dataLayer','{{ $gtmId }}');</script>
        <!-- End Google Tag Manager -->
    @endif

    @if($googleAdsId)
        <!-- Google tag (gtag.js) for Google Ads -->
        <script async src="https://www.googletagmanager.com/gtag/js?id={{ $googleAdsId }}"></script>
        <script>
            window.dataLayer = window.dataLayer || [];
            function gtag(){dataLayer.push(arguments);}
            gtag('js', new Date());
            gtag('config', '{{ $googleAdsId }}');
        </script>
    @endif

    @if($analyticsId && $analyticsId !== $googleAdsId)
        <!-- Google tag (gtag.js) for GA4 -->
        <script async src="https://www.googletagmanager.com/gtag/js?id={{ $analyticsId }}"></script>
        <script>
            window.dataLayer = window.dataLayer || [];
            function gtag(){dataLayer.push(arguments);}
            gtag('js', new Date());
            gtag('config', '{{ $analyticsId }}');
        </script>
    @endif

    <script>
        window.__dsMetaCapiEnabled = {{ $metaCapiEnabled ? 'true' : 'false' }};
        window.__dsGenerateEventId = function(prefix) {
            if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
                return (prefix ? prefix + '_' : '') + crypto.randomUUID();
            }
            return (prefix ? prefix + '_' : '') + Date.now() + '_' + Math.random().toString(36).slice(2, 10);
        };
        window.__dsPageViewId = window.__dsGenerateEventId('pv');

        window.__dsSendMetaCapi = function(eventName, eventId, customData) {
            if (!window.__dsMetaCapiEnabled || !eventName || !eventId) return;
            try {
                const csrfMeta = document.querySelector('meta[name="csrf-token"]');
                const token = csrfMeta ? csrfMeta.getAttribute('content') : '';
                fetch('{{ url('/tracking/meta-event') }}', {
                    method: 'POST',
                    keepalive: true,
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': token
                    },
                    body: JSON.stringify({
                        event_name: eventName,
                        event_id: eventId,
                        event_source_url: window.location.href,
                        custom_data: customData || {}
                    })
                }).catch(function () {});
            } catch (e) {}
        };
    </script>

    @if($metaPixelId)
        <!-- Meta Pixel Code -->
        <script>
            !function(f,b,e,v,n,t,s)
            {if(f.fbq)return;n=f.fbq=function(){n.callMethod?
            n.callMethod.apply(n,arguments):n.queue.push(arguments)};
            if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';
            n.queue=[];t=b.createElement(e);t.async=!0;
            t.src=v;s=b.getElementsByTagName(e)[0];
            s.parentNode.insertBefore(t,s)}(window, document,'script',
            'https://connect.facebook.net/en_US/fbevents.js');
            fbq('init', '{{ $metaPixelId }}');
            fbq('track', 'PageView', {}, { eventID: window.__dsPageViewId });
        </script>
        <noscript>
            <img height="1" width="1" style="display:none"
                 src="https://www.facebook.com/tr?id={{ $metaPixelId }}&ev=PageView&noscript=1"/>
        </noscript>
        <!-- End Meta Pixel Code -->
        <script>
            if (window.__dsMetaCapiEnabled) {
                window.__dsSendMetaCapi('PageView', window.__dsPageViewId, {});
            }
        </script>
    @endif

    <!-- Universal E-Commerce Event Tracker Bridge -->
    <script>
        window.dhansreeTrack = function(eventName, payload, options) {
            payload = payload || {};
            options = options || {};
            const eventId = options.event_id || payload.event_id || window.__dsGenerateEventId(eventName);

            window.dataLayer = window.dataLayer || [];
            window.dataLayer.push(Object.assign({ event: eventName, event_id: eventId }, payload));

            if (typeof window.gtag === 'function') {
                const gtagPayload = Object.assign({}, payload);
                delete gtagPayload.event_id;
                if (payload.contents && !payload.items) {
                    gtagPayload.items = payload.contents.map(c => ({
                        id: c.id,
                        item_id: c.id,
                        item_name: payload.content_name || c.name || c.id,
                        price: c.item_price,
                        quantity: c.quantity
                    }));
                }
                window.gtag('event', eventName, gtagPayload);
            }

            const metaMap = {
                'view_item': 'ViewContent',
                'search': 'Search',
                'add_to_cart': 'AddToCart',
                'begin_checkout': 'InitiateCheckout',
                'add_payment_info': 'AddPaymentInfo',
                'add_to_wishlist': 'AddToWishlist',
                'purchase': 'Purchase'
            };
            const fbEvent = metaMap[eventName] || eventName;

            const metaPayload = {};
            if (payload.currency) metaPayload.currency = payload.currency;
            if (payload.value !== undefined && payload.value !== null && !Number.isNaN(Number(payload.value))) {
                metaPayload.value = Number(payload.value);
            }
            if (payload.content_type) metaPayload.content_type = payload.content_type;
            if (payload.content_name) metaPayload.content_name = payload.content_name;
            if (Array.isArray(payload.content_ids) && payload.content_ids.length) {
                metaPayload.content_ids = payload.content_ids;
            }
            if (Array.isArray(payload.contents) && payload.contents.length) {
                metaPayload.contents = payload.contents.map(c => ({
                    id: c.id,
                    quantity: c.quantity || 1,
                    item_price: Number(c.item_price || 0)
                }));
            }
            if (payload.num_items !== undefined && payload.num_items !== null) metaPayload.num_items = Number(payload.num_items);
            if (payload.order_id) metaPayload.order_id = String(payload.order_id);
            if (payload.search_string) metaPayload.search_string = String(payload.search_string);

            if (typeof window.fbq === 'function') {
                window.fbq('track', fbEvent, metaPayload, { eventID: eventId });
            }

            // Server CAPI Purchase is sent atomically from CheckoutController (never from client bridge)
            if (window.__dsMetaCapiEnabled && fbEvent !== 'Purchase' && !options.skipCapi) {
                window.__dsSendMetaCapi(fbEvent, eventId, metaPayload);
            }

            if (typeof window.clarity === 'function') {
                try {
                    window.clarity('event', eventName);
                    if (payload.content_name) {
                        window.clarity('set', 'product', String(payload.content_name).slice(0, 100));
                    }
                    if (payload.value !== undefined && payload.value !== null) {
                        window.clarity('set', 'order_value_inr', String(payload.value));
                    }
                } catch (e) {}
            }
        };

        window.dhansreeTrackCartAdd = function(cart, variantId, quantity) {
            if (typeof window.dhansreeTrack !== 'function') return;
            quantity = Number(quantity || 1);
            const items = (cart && Array.isArray(cart.items)) ? cart.items : [];
            const addedItem = items.find(i => Number(i.variant_id) === Number(variantId));
            const catalogId = addedItem
                ? (addedItem.sku || ('DS-' + addedItem.product_id + '-' + addedItem.variant_id))
                : ('DS-VAR-' + variantId);
            const unitPrice = addedItem
                ? Number(addedItem.discounted_price_rupees || addedItem.price_rupees || (addedItem.price_paise / 100) || 0)
                : 0;
            const title = addedItem
                ? (addedItem.product_name + (addedItem.variant_title ? ' - ' + addedItem.variant_title : ''))
                : 'Product';

            window.dhansreeTrack('add_to_cart', {
                content_name: title,
                content_ids: [catalogId],
                content_type: 'product',
                value: +(unitPrice * quantity).toFixed(2),
                currency: 'INR',
                contents: [{
                    id: catalogId,
                    quantity: quantity,
                    item_price: unitPrice
                }]
            });
        };
    </script>

    @php
        $layoutBrowsingService = app(\App\Services\Storefront\CatalogBrowsingService::class);
        $isCheckoutOrAuthLayout = request()->is('checkout*', 'account/login*', 'account/register*', 'account/auth*');
        $layoutFaqs = isset($faqs) ? collect($faqs) : (!$isCheckoutOrAuthLayout ? $layoutBrowsingService->resolveStoreFaqs(8) : collect());
        $layoutQuickLinks = isset($quickLinksData) ? $quickLinksData : (!$isCheckoutOrAuthLayout ? $layoutBrowsingService->resolveGlobalQuickLinks() : null);
        $layoutBottomSeo = $bottomSeoData ?? null;
    @endphp

    @if(!$isCheckoutOrAuthLayout && !\Illuminate\Support\Facades\View::hasSection('has_custom_faq_schema') && $layoutFaqs->isNotEmpty())
        @php
            $autoLayoutFaqSchema = \App\Support\Seo\SchemaBuilder::faqPage($layoutFaqs);
        @endphp
        @if($autoLayoutFaqSchema)
            <script type="application/ld+json">
            {!! json_encode($autoLayoutFaqSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
            </script>
        @endif
    @endif

    @stack('head')
</head>
<body class="min-h-full flex flex-col font-sans antialiased text-rich-black bg-ivory selection:bg-gold-500 selection:text-white overflow-x-hidden w-full max-w-full"
      x-data="dhansreeStore()"
      x-init="initCart()">

    @if($gtmId)
        <!-- Google Tag Manager (noscript) -->
        <noscript><iframe src="https://www.googletagmanager.com/ns.html?id={{ $gtmId }}"
        height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
        <!-- End Google Tag Manager (noscript) -->
    @endif

    @if($announcementBarEnabled && !empty($announcementMessages))
    <!-- Continuous Running Announcement Bar -->
    <div class="marquee-container w-full max-w-full overflow-hidden overflow-x-hidden whitespace-nowrap {{ ($isSmartLivingHub ?? false) ? 'bg-tech-dark text-gold-300' : 'bg-maroon-800 text-gold-200' }} py-2 text-xs font-medium tracking-wide border-b {{ ($isSmartLivingHub ?? false) ? 'border-tech-border' : 'border-maroon-900' }}">
        <div class="inline-flex items-center gap-10 pr-10 animate-marquee">
            @foreach($announcementMessages as $idx => $msg)
                @if($idx > 0)
                    <span class="text-gold-500/50">•</span>
                @endif
                <span class="inline-flex items-center gap-1.5">{!! $storeSettings->formatAnnouncementMessageHtml($msg) !!}</span>
            @endforeach
        </div>
        <div class="inline-flex items-center gap-10 pr-10 animate-marquee" aria-hidden="true">
            @foreach($announcementMessages as $idx => $msg)
                @if($idx > 0)
                    <span class="text-gold-500/50">•</span>
                @endif
                <span class="inline-flex items-center gap-1.5">{!! $storeSettings->formatAnnouncementMessageHtml($msg) !!}</span>
            @endforeach
        </div>
    </div>
    @endif

    <!-- Main Navigation Header (Left Prominent Logo™, Centered Mega Menu, Right Utilities) -->
    <header class="sticky top-0 z-40 bg-ivory/95 backdrop-blur-md border-b border-light-gold/60 transition-shadow duration-300"
            :class="{ 'shadow-sm': scrolled }"
            x-data="{ activeMega: null }">

        <div class="w-full px-3 sm:px-6 lg:px-8 xl:px-12 relative">
            <div class="flex h-16 sm:h-[74px] items-center justify-between gap-2 lg:grid lg:grid-cols-[auto_1fr_auto] lg:gap-4 xl:gap-8 w-full">

                <!-- Column 1 (Left): Mobile Hamburger + Prominent Brand Logo with ™ -->
                <div class="flex items-center gap-2 sm:gap-3 shrink-0 min-w-0">
                    <button type="button"
                            @click="mobileNavOpen = true"
                            class="lg:hidden p-1.5 -ml-1 text-rich-black hover:text-maroon-800 focus:outline-none shrink-0"
                            aria-label="Open mobile menu">
                        <svg class="w-5 h-5 sm:w-6 sm:h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5"/>
                        </svg>
                    </button>

                    <a href="{{ url('/') }}" class="inline-flex items-center group py-1 shrink-0" aria-label="DHANSREE Home">
                        <span class="sr-only">DHANSREE — Ethnic Elegance</span>
                        @include('store.partials.brand-logo', [
                            'imgClass' => 'h-9 sm:h-11 lg:h-12 xl:h-[54px] w-auto object-contain transition-transform duration-300 group-hover:scale-[1.02]',
                        ])
                    </a>
                </div>

                <!-- Column 2 (Center): Centered Desktop Mega Menu -->
                <nav class="hidden lg:flex items-center justify-center gap-4 xl:gap-7 h-full" aria-label="Main navigation">
                    <!-- Mega Menu Trigger 1: Ethnic Wear -->
                    <div class="relative h-full flex items-center"
                         @mouseenter="activeMega = 'ethnic'"
                         @mouseleave="activeMega = null">
                        <a href="{{ url('/women-fashion') }}"
                           class="inline-flex items-center gap-1 text-[11px] xl:text-xs uppercase tracking-[0.09em] font-semibold py-2 border-b-2 whitespace-nowrap transition-colors {{ request()->is('women-fashion*') ? 'border-maroon-800 text-maroon-800' : 'border-transparent text-rich-black/85 hover:text-maroon-800 hover:border-maroon-800/40' }}">
                            <span>Ethnic Wear</span>
                            <svg class="w-3 h-3 opacity-60 transition-transform" :class="activeMega === 'ethnic' ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m19.5 8.25-7.5 7.5-7.5-7.5"/></svg>
                        </a>

                        <!-- Mega Menu Dropdown Panel -->
                        <div x-show="activeMega === 'ethnic'"
                             x-cloak
                             x-transition:enter="transition ease-out duration-150"
                             x-transition:enter-start="opacity-0 translate-y-1"
                             x-transition:enter-end="opacity-100 translate-y-0"
                             class="fixed left-1/2 -translate-x-1/2 top-[73px] w-[min(860px,92vw)] bg-ivory border border-light-gold rounded-b-2xl shadow-2xl p-6 z-50">
                            <div class="grid grid-cols-4 gap-6 text-left">
                                <div>
                                    <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-gold-600 mb-3">By Silhouette</p>
                                    <ul class="space-y-2 text-xs font-medium text-rich-black/80">
                                        <li><a href="{{ url('/women-suit-set') }}" class="hover:text-maroon-800 block py-0.5">3-Piece Suit Sets</a></li>
                                        <li><a href="{{ url('/anarkali-kurta-sets') }}" class="hover:text-maroon-800 block py-0.5">Anarkali Sets</a></li>
                                        <li><a href="{{ url('/kurta-set') }}" class="hover:text-maroon-800 block py-0.5">Cotton Kurta Sets</a></li>
                                        <li><a href="{{ url('/women-two-piece-sets-co-ord') }}" class="hover:text-maroon-800 block py-0.5">Modern Co-ord Sets</a></li>
                                        <li><a href="{{ url('/women-fashion') }}" class="text-maroon-800 font-bold hover:underline block pt-1">Shop All Ethnic Wear &rarr;</a></li>
                                    </ul>
                                </div>
                                <div>
                                    <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-gold-600 mb-3">Shop By Craft</p>
                                    <ul class="space-y-2 text-xs font-medium text-rich-black/80">
                                        <li><a href="{{ url('/search?q=60%2F60') }}" class="hover:text-maroon-800 block py-0.5">Pure 60&times;60 Cotton</a></li>
                                        <li><a href="{{ url('/search?q=farshi') }}" class="hover:text-maroon-800 block py-0.5">Farshi Salwar Suits</a></li>
                                        <li><a href="{{ url('/search?q=ajrakh') }}" class="hover:text-maroon-800 block py-0.5">Ajrakh &amp; Mirror Work</a></li>
                                        <li><a href="{{ url('/search?q=mulmul') }}" class="hover:text-maroon-800 block py-0.5">Mulmul Dupatta Sets</a></li>
                                    </ul>
                                </div>
                                <div>
                                    <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-gold-600 mb-3">By Occasion</p>
                                    <ul class="space-y-2 text-xs font-medium text-rich-black/80">
                                        <li><a href="{{ url('/anarkali-kurta-sets') }}" class="hover:text-maroon-800 block py-0.5">Festive &amp; Wedding Edit</a></li>
                                        <li><a href="{{ url('/kurta-set') }}" class="hover:text-maroon-800 block py-0.5">Office &amp; Everyday Comfort</a></li>
                                        <li><a href="{{ url('/women-two-piece-sets-co-ord') }}" class="hover:text-maroon-800 block py-0.5">Brunch &amp; Resort Co-ords</a></li>
                                        <li><a href="{{ url('/instragram') }}" class="hover:text-maroon-800 block py-0.5">Watch Video Reels 🎬</a></li>
                                    </ul>
                                </div>
                                <div class="rounded-xl overflow-hidden bg-warm-beige border border-light-gold p-4 flex flex-col justify-between">
                                    <div>
                                        <span class="text-[10px] uppercase tracking-widest font-bold text-maroon-800">Jaipur Atelier</span>
                                        <p class="font-serif text-xl font-semibold text-rich-black mt-1 leading-snug">Extra {{ $topBarDiscount }}</p>
                                        <p class="text-[11px] text-rich-black/70 mt-1">Code <strong class="text-maroon-800">{{ $topBarCouponCode }}</strong> applied at checkout.</p>
                                    </div>
                                    <a href="{{ url('/women-fashion') }}" class="mt-3 inline-flex items-center justify-center px-3 py-2 rounded-lg bg-maroon-800 text-white text-[11px] font-bold uppercase tracking-wider hover:bg-maroon-900">
                                        Explore Edit &rarr;
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>

                    <a href="{{ url('/kurta-set') }}" class="text-[11px] xl:text-xs uppercase tracking-[0.09em] font-semibold whitespace-nowrap py-2 border-b-2 transition-colors {{ request()->is('kurta-set*') ? 'border-maroon-800 text-maroon-800' : 'border-transparent text-rich-black/85 hover:text-maroon-800 hover:border-maroon-800/40' }}">
                        Kurta Sets
                    </a>
                    <a href="{{ url('/women-suit-set') }}" class="text-[11px] xl:text-xs uppercase tracking-[0.09em] font-semibold whitespace-nowrap py-2 border-b-2 transition-colors {{ request()->is('women-suit-set*') ? 'border-maroon-800 text-maroon-800' : 'border-transparent text-rich-black/85 hover:text-maroon-800 hover:border-maroon-800/40' }}">
                        Suit Sets
                    </a>
                    <a href="{{ url('/anarkali-kurta-sets') }}" class="text-[11px] xl:text-xs uppercase tracking-[0.09em] font-semibold whitespace-nowrap py-2 border-b-2 transition-colors {{ request()->is('anarkali-kurta-sets*') ? 'border-maroon-800 text-maroon-800' : 'border-transparent text-rich-black/85 hover:text-maroon-800 hover:border-maroon-800/40' }}">
                        Anarkali
                    </a>
                    <a href="{{ url('/women-two-piece-sets-co-ord') }}" class="text-[11px] xl:text-xs uppercase tracking-[0.09em] font-semibold whitespace-nowrap py-2 border-b-2 transition-colors {{ request()->is('women-two-piece-sets-co-ord*') ? 'border-maroon-800 text-maroon-800' : 'border-transparent text-rich-black/85 hover:text-maroon-800 hover:border-maroon-800/40' }}">
                        Co-ords
                    </a>

                    <!-- Mega Menu Trigger 2: Jaipuri Bedsheets -->
                    <div class="relative h-full flex items-center"
                         @mouseenter="activeMega = 'bedsheets'"
                         @mouseleave="activeMega = null">
                        <a href="{{ url('/jaipuri-bedsheets') }}"
                           class="inline-flex items-center gap-1 text-[11px] xl:text-xs uppercase tracking-[0.09em] font-bold whitespace-nowrap py-2 border-b-2 transition-colors {{ request()->is('jaipuri-bedsheets*') || request()->is('bedsheets*') ? 'border-maroon-800 text-maroon-800' : 'border-transparent text-rich-black/85 hover:text-maroon-800 hover:border-maroon-800/40' }}">
                            <span>Jaipuri Bedsheets</span>
                            <span class="text-[9px] uppercase tracking-wider font-extrabold bg-amber-600 text-white px-1.5 py-0.5 rounded-full">New</span>
                        </a>

                        <div x-show="activeMega === 'bedsheets'"
                             x-cloak
                             x-transition:enter="transition ease-out duration-150"
                             x-transition:enter-start="opacity-0 translate-y-1"
                             x-transition:enter-end="opacity-100 translate-y-0"
                             class="absolute left-1/2 -translate-x-1/2 top-full w-72 bg-ivory border border-light-gold rounded-b-xl shadow-xl p-4 z-50 text-left">
                            <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-gold-600 mb-2">Pure Cotton Bedding</p>
                            <ul class="space-y-1.5 text-xs font-medium text-rich-black/85">
                                <li><a href="{{ url('/jaipuri-bedsheets') }}" class="hover:text-maroon-800 block py-1">All Jaipuri Bedsheets</a></li>
                                <li><a href="{{ url('/super-jumbo-bedsheets') }}" class="hover:text-maroon-800 block py-1">Super Jumbo (120" &times; 120")</a></li>
                                <li><a href="{{ url('/king-size-bedsheets') }}" class="hover:text-maroon-800 block py-1">King Size (100" &times; 108")</a></li>
                                <li><a href="{{ url('/sanganeri-bedsheets') }}" class="hover:text-maroon-800 block py-1">Sanganeri Handblock Prints</a></li>
                                <li><a href="{{ url('/bagru-bedsheets') }}" class="hover:text-maroon-800 block py-1">Bagru Natural Dyes</a></li>
                            </ul>
                        </div>
                    </div>

                    @if($storeSettings?->isJewelleryEnabled())
                        <!-- Mega Menu Trigger 3: Artificial Jewellery -->
                        <div class="relative h-full flex items-center"
                             @mouseenter="activeMega = 'jewellery'"
                             @mouseleave="activeMega = null">
                            <a href="{{ url('/jewellery') }}"
                               class="inline-flex items-center gap-1 text-[11px] xl:text-xs uppercase tracking-[0.09em] font-bold whitespace-nowrap py-2 border-b-2 transition-colors {{ request()->is('jewellery*') || request()->is('artificial-jewellery*') || request()->is('kundan-jewellery*') || request()->is('american-diamond-necklace-set*') || request()->is('ladies-*') ? 'border-amber-600 text-amber-800' : 'border-transparent text-rich-black/85 hover:text-amber-800 hover:border-amber-600/50' }}">
                                <span>Jewellery</span>
                                <span class="text-[9px] uppercase tracking-wider font-extrabold bg-[#191614] text-[#f5d88e] px-1.5 py-0.5 rounded-full">New</span>
                            </a>

                            <div x-show="activeMega === 'jewellery'"
                                 x-cloak
                                 x-transition:enter="transition ease-out duration-150"
                                 x-transition:enter-start="opacity-0 translate-y-1"
                                 x-transition:enter-end="opacity-100 translate-y-0"
                                 class="absolute left-1/2 -translate-x-1/2 top-full w-[420px] bg-ivory border border-light-gold rounded-b-xl shadow-xl p-5 z-50 text-left">
                                <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-gold-600 mb-3">Imitation &amp; Bridal Jewellery</p>
                                <div class="grid grid-cols-2 gap-x-4 gap-y-1 text-xs font-medium text-rich-black/85">
                                    <a href="{{ url('/jewellery') }}" class="hover:text-maroon-800 block py-1 font-bold text-maroon-900 col-span-2 border-b border-light-gold/60 pb-1.5 mb-1">All Artificial Jewellery &rarr;</a>
                                    <a href="{{ url('/jewellery/kundan-jewellery') }}" class="hover:text-maroon-800 block py-1">Kundan Jewellery</a>
                                    <a href="{{ url('/jewellery/american-diamond-necklace-set') }}" class="hover:text-maroon-800 block py-1">AD Necklace Set</a>
                                    <a href="{{ url('/jewellery/ladies-necklace-set') }}" class="hover:text-maroon-800 block py-1">Ladies Necklace Set</a>
                                    <a href="{{ url('/jewellery/ladies-choker-set') }}" class="hover:text-maroon-800 block py-1">Ladies Choker Set</a>
                                    <a href="{{ url('/jewellery/ladies-earrings') }}" class="hover:text-maroon-800 block py-1">Ladies Earrings</a>
                                    <a href="{{ url('/jewellery/ladies-mangalsutra') }}" class="hover:text-maroon-800 block py-1">Ladies Mangalsutra</a>
                                    <a href="{{ url('/jewellery/ladies-necklace') }}" class="hover:text-maroon-800 block py-1">Ladies Necklace</a>
                                    <a href="{{ url('/jewellery/ladies-bangles') }}" class="hover:text-maroon-800 block py-1">Ladies Bangles</a>
                                    <a href="{{ url('/jewellery/ladies-finger-ring') }}" class="hover:text-maroon-800 block py-1">Ladies Finger Ring</a>
                                    <a href="{{ url('/jewellery/ladies-pendant-set') }}" class="hover:text-maroon-800 block py-1">Ladies Pendant Set</a>
                                    <a href="{{ url('/jewellery/ladies-neck-chain') }}" class="hover:text-maroon-800 block py-1">Ladies Neck Chain</a>
                                </div>
                            </div>
                        </div>
                    @endif

                    <a href="{{ url('/catalogue') }}" class="text-[11px] xl:text-xs uppercase tracking-[0.09em] font-bold whitespace-nowrap py-2 border-b-2 transition-colors {{ request()->is('catalogue*') || request()->is('catalog*') ? 'border-amber-600 text-amber-700' : 'border-transparent text-amber-700 hover:border-amber-700/60' }}">
                        Catalogue
                    </a>
                </nav>

                <!-- Column 3 (Right): Utility Actions (Search Overlay Trigger, Account, Wishlist, Bag) -->
                <div class="flex items-center justify-end gap-1 sm:gap-2 shrink-0">
                    <!-- Universal Search Modal Trigger (Clean on all viewports) -->
                    <button type="button"
                            @click="searchOpen = true; $nextTick(() => $refs.searchInput.focus())"
                            class="inline-flex items-center gap-1.5 p-2 xl:px-3 xl:py-1.5 text-rich-black/80 hover:text-maroon-800 rounded-full xl:border xl:border-light-gold/80 xl:bg-white/80 hover:bg-gold-200/40 transition-colors cursor-pointer"
                            aria-label="Search catalog">
                        <svg class="w-4 h-4 sm:w-5 sm:h-5 xl:w-4 xl:h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z"/>
                        </svg>
                        <span class="hidden xl:inline text-[11px] font-medium text-rich-black/60">Search</span>
                    </button>

                    <!-- Customer Account Link -->
                    <a href="{{ auth('customer')->check() ? route('storefront.account.dashboard') : route('storefront.account.login') }}"
                       class="p-1.5 sm:p-2 text-rich-black/80 hover:text-maroon-800 rounded-full hover:bg-gold-200/40 transition-colors flex items-center"
                       aria-label="{{ auth('customer')->check() ? 'My Account' : 'Sign in' }}"
                       title="{{ auth('customer')->check() ? 'My Account (' . auth('customer')->user()->name . ')' : 'Sign In' }}">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z" />
                        </svg>
                    </a>

                    <!-- Wishlist Trigger with Dynamic Badge -->
                    <a href="{{ route('storefront.wishlist.index') }}"
                       class="relative p-1.5 sm:p-2 text-rich-black/80 hover:text-rose-600 rounded-full hover:bg-gold-200/40 transition-colors flex items-center"
                       aria-label="My Wishlist"
                       title="My Wishlist">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M21 8.25c0-2.485-2.099-4.5-4.688-4.5-1.935 0-3.597 1.126-4.312 2.733-.715-1.607-2.377-2.733-4.313-2.733C5.1 3.75 3 5.765 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12Z" />
                        </svg>
                        <span x-show="wishlistCount > 0"
                              x-cloak
                              x-text="wishlistCount"
                              class="absolute -top-0.5 -right-0.5 w-4 h-4 sm:w-5 sm:h-5 rounded-full bg-rose-600 text-white text-[0.5625rem] sm:text-[0.625rem] font-bold flex items-center justify-center ring-2 ring-ivory">
                        </span>
                    </a>

                    <!-- Cart Drawer Trigger with Dynamic Badge -->
                    <button type="button"
                            @click="cartDrawerOpen = true"
                            class="relative p-1.5 sm:p-2 text-rich-black/80 hover:text-maroon-800 rounded-full hover:bg-gold-200/40 transition-colors flex items-center cursor-pointer"
                            aria-label="Shopping bag">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M15.75 10.5V6a3.75 3.75 0 1 0-7.5 0v4.5m11.356-1.993 1.263 12c.07.665-.45 1.243-1.119 1.243H4.25c-.669 0-1.189-.578-1.119-1.243l1.264-12A1.125 1.125 0 0 1 5.513 7.5h12.974c.576 0 1.059.435 1.119 1.007ZM8.625 10.5a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm7.5 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z"/>
                        </svg>
                        <span x-show="cart.total_quantity > 0"
                              x-cloak
                              x-text="cart.total_quantity"
                              class="absolute -top-0.5 -right-0.5 w-4 h-4 sm:w-5 sm:h-5 rounded-full bg-maroon-800 text-white text-[0.5625rem] sm:text-[0.625rem] font-bold flex items-center justify-center ring-2 ring-ivory">
                        </span>
                    </button>
                </div>
            </div>
        </div>
    </header>

    <!-- Mobile Drawer Navigation -->
    <div x-show="mobileNavOpen"
         x-cloak
         class="fixed inset-0 z-50 lg:hidden"
         role="dialog"
         aria-modal="true">
        <!-- Backdrop -->
        <div x-show="mobileNavOpen"
             x-transition:enter="transition-opacity ease-linear duration-300"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="transition-opacity ease-linear duration-300"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             @click="mobileNavOpen = false"
             class="fixed inset-0 bg-rich-black/50 backdrop-blur-xs"></div>

        <!-- Slide-out panel -->
        <div x-show="mobileNavOpen"
             x-transition:enter="transition ease-in-out duration-300 transform"
             x-transition:enter-start="-translate-x-full"
             x-transition:enter-end="translate-x-0"
             x-transition:leave="transition ease-in-out duration-300 transform"
             x-transition:leave-start="translate-x-0"
             x-transition:leave-end="-translate-x-full"
             class="relative flex flex-col w-full max-w-xs h-full bg-ivory shadow-xl overflow-y-auto">
            
            <div class="flex items-center justify-between p-4 border-b border-light-gold/60">
                @include('store.partials.brand-logo', [
                    'imgClass' => 'h-8 w-auto object-contain',
                    'tmSizeClass' => 'text-[8px]',
                    'padClass' => 'pr-2.5',
                ])
                <button type="button"
                        @click="mobileNavOpen = false"
                        class="p-1 text-rich-black/60 hover:text-rich-black"
                        aria-label="Close menu">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>

            <div class="flex-1 px-4 py-6 space-y-6">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-maroon-800 mb-3">Women's Ethnic Fashion</p>
                    <div class="space-y-3">
                        <a href="{{ url('/kurta-set') }}" class="block text-sm text-rich-black hover:text-maroon-800 font-medium">Kurta Sets</a>
                        <a href="{{ url('/women-two-piece-sets-co-ord') }}" class="block text-sm text-rich-black hover:text-maroon-800 font-medium">Co-ord Sets</a>
                        <a href="{{ url('/women-suit-set') }}" class="block text-sm text-rich-black hover:text-maroon-800 font-medium">Suit Sets</a>
                        <a href="{{ url('/anarkali-kurta-sets') }}" class="block text-sm text-rich-black hover:text-maroon-800 font-medium">Anarkali Sets</a>
                        <a href="{{ url('/women-fashion') }}" class="block text-sm text-rich-black hover:text-maroon-800 font-medium">All Ethnic Collections</a>
                        <a href="{{ url('/jaipuri-bedsheets') }}" class="flex items-center justify-between text-sm text-maroon-900 hover:text-maroon-800 font-bold bg-amber-50/70 px-3 py-2 rounded-xl border border-amber-200/80 shadow-2xs">
                            <span class="flex items-center gap-1.5">
                                <span>🛏️</span>
                                <span>Jaipuri Pure Cotton Bedsheets</span>
                            </span>
                            <span class="text-[9.5px] uppercase tracking-wider font-extrabold bg-amber-600 text-white px-2 py-0.5 rounded-full">New</span>
                        </a>
                        @if($storeSettings?->isJewelleryEnabled())
                            <a href="{{ url('/jewellery') }}" class="flex items-center justify-between text-sm text-[#f5d88e] hover:text-white font-bold bg-[#170c12] px-3 py-2 rounded-xl border border-[#d4af37]/50 shadow-2xs">
                                <span class="flex items-center gap-1.5">
                                    <span>✨</span>
                                    <span>Artificial &amp; Bridal Jewellery</span>
                                </span>
                                <span class="text-[9.5px] uppercase tracking-wider font-extrabold bg-[#d4af37] text-[#170c12] px-2 py-0.5 rounded-full">New</span>
                            </a>
                        @endif
                        <a href="{{ url('/catalogue') }}" class="flex items-center justify-between text-sm text-amber-900 hover:text-maroon-800 font-bold bg-amber-50 px-3 py-2 rounded-xl border border-amber-200/80 shadow-2xs">
                            <span class="flex items-center gap-1.5">
                                <span>📖</span>
                                <span>Digital Catalogue (Prices &amp; COD)</span>
                            </span>
                            <span class="text-[9.5px] uppercase tracking-wider font-extrabold bg-amber-600 text-white px-2 py-0.5 rounded-full">New</span>
                        </a>
                    </div>
                </div>

                <a href="{{ auth('customer')->check() ? route('storefront.account.dashboard') : route('storefront.account.login') }}"
                   class="flex items-center gap-2.5 py-2.5 px-3 rounded-xl bg-gold-200/50 border border-gold-400 text-maroon-900 text-xs font-semibold">
                    <svg class="w-4 h-4 text-maroon-800 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                    <span>{{ auth('customer')->check() ? 'My Account (' . (auth('customer')->user()->name) . ')' : 'Sign In / My Account' }}</span>
                </a>

                <a href="{{ route('storefront.wishlist.index') }}"
                   class="flex items-center justify-between py-2.5 px-3 rounded-xl bg-white border border-light-gold text-rich-black text-xs font-semibold hover:border-rose-400 transition-colors">
                    <span class="flex items-center gap-2.5">
                        <svg class="w-4 h-4 text-rose-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 8.25c0-2.485-2.099-4.5-4.688-4.5-1.935 0-3.597 1.126-4.312 2.733-.715-1.607-2.377-2.733-4.313-2.733C5.1 3.75 3 5.765 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12Z" />
                        </svg>
                        <span>My Wishlist</span>
                    </span>
                    <span x-show="wishlistCount > 0" x-text="wishlistCount" class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-700 text-[10px] font-bold"></span>
                </a>

                <hr class="border-light-gold/60">

                <div class="space-y-3 text-sm text-rich-black/70 font-medium">
                    <a href="{{ url('/about') }}" class="block hover:text-maroon-800">Our Story &amp; Craft</a>
                    <a href="{{ url('/contact') }}" class="block hover:text-maroon-800">Help &amp; Contact Us</a>
                    <a href="{{ url('/faq') }}" class="block hover:text-maroon-800">FAQs</a>
                    <a href="{{ url('/shipping-policy') }}" class="block hover:text-maroon-800">Shipping Policy</a>
                    <a href="{{ url('/return-policy') }}" class="block hover:text-maroon-800">Returns &amp; Exchanges</a>
                </div>
            </div>
        </div>
    </div>

    <!-- Search Overlay Drawer -->
    <div x-show="searchOpen"
         x-cloak
         class="fixed inset-0 z-50 overflow-y-auto"
         role="dialog"
         aria-modal="true"
         @keydown.escape.window="searchOpen = false">
        
        <!-- Backdrop -->
        <div x-show="searchOpen"
             x-transition:enter="ease-out duration-200"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="ease-in duration-150"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             @click="searchOpen = false"
             class="fixed inset-0 bg-rich-black/70"></div>

        <div class="relative z-10 min-h-full px-4 text-center flex items-start justify-center pt-16 sm:pt-24">
            <div x-show="searchOpen"
                 x-transition:enter="ease-out duration-200"
                 x-transition:enter-start="opacity-0 scale-95 -translate-y-4"
                 x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                 x-transition:leave="ease-in duration-150"
                 x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                 x-transition:leave-end="opacity-0 scale-95 -translate-y-4"
                 @click.stop
                 class="w-full max-w-2xl text-left bg-white rounded-2xl shadow-2xl overflow-hidden border border-light-gold">
                
                <form action="{{ url('/search') }}" method="GET" class="relative flex items-center p-4 border-b border-light-gold gap-2">
                    <svg class="w-5 h-5 text-maroon-800 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z"/>
                    </svg>
                    <input type="text"
                           name="q"
                           x-ref="searchInput"
                           placeholder="Search kurties, suit sets, anarkalis, co-ords..."
                           class="w-full text-sm sm:text-base bg-transparent border-none outline-none focus:ring-0 text-rich-black placeholder-rich-black/40">
                    <button type="submit"
                            class="px-4 py-2 rounded-lg bg-maroon-800 text-white text-xs font-semibold hover:bg-maroon-900 transition-colors shrink-0 shadow-xs">
                        Search
                    </button>
                    <button type="button"
                            @click="searchOpen = false"
                            class="p-1.5 text-rich-black/40 hover:text-rich-black shrink-0"
                            aria-label="Close search">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </form>

                <div class="p-6 bg-warm-beige/30">
                    <p class="text-xs font-semibold uppercase tracking-wider text-rich-black/60 mb-3">Popular Searches</p>
                    <div class="flex flex-wrap gap-2 text-xs">
                        <a href="{{ url('/search?q=kurta') }}" class="px-3 py-1.5 rounded-full bg-white border border-light-gold hover:border-maroon-800 hover:text-maroon-800 transition-colors">Cotton Kurta</a>
                        <a href="{{ url('/search?q=co-ord') }}" class="px-3 py-1.5 rounded-full bg-white border border-light-gold hover:border-maroon-800 hover:text-maroon-800 transition-colors">Floral Co-ord</a>
                        <a href="{{ url('/search?q=suit') }}" class="px-3 py-1.5 rounded-full bg-white border border-light-gold hover:border-maroon-800 hover:text-maroon-800 transition-colors">Suit Set with Dupatta</a>
                        <a href="{{ url('/search?q=anarkali') }}" class="px-3 py-1.5 rounded-full bg-white border border-light-gold hover:border-maroon-800 hover:text-maroon-800 transition-colors">Anarkali Kurta Set</a>
                        <a href="{{ url('/search?q=pure+cotton') }}" class="px-3 py-1.5 rounded-full bg-white border border-light-gold hover:border-maroon-800 hover:text-maroon-800 transition-colors">Pure Cotton</a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Slide-out Shopping Bag Cart Drawer -->
    <div x-show="cartDrawerOpen"
         x-cloak
         class="fixed inset-0 z-50 overflow-hidden"
         role="dialog"
         aria-modal="true"
         @keydown.escape.window="cartDrawerOpen = false">
        
        <div x-show="cartDrawerOpen"
             x-transition:enter="ease-in-out duration-300"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="ease-in-out duration-300"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             @click="cartDrawerOpen = false"
             class="fixed inset-0 bg-rich-black/50 backdrop-blur-xs transition-opacity"></div>

        <div class="fixed inset-y-0 right-0 max-w-full flex">
            <div x-show="cartDrawerOpen"
                 x-transition:enter="transform transition ease-in-out duration-300"
                 x-transition:enter-start="translate-x-full"
                 x-transition:enter-end="translate-x-0"
                 x-transition:leave="transform transition ease-in-out duration-300"
                 x-transition:leave-start="translate-x-0"
                 x-transition:leave-end="translate-x-full"
                 class="w-full sm:w-[420px] max-w-full bg-ivory shadow-2xl flex flex-col h-full">
                
                <!-- Drawer Header -->
                <div class="p-4 sm:p-5 border-b border-light-gold flex items-center justify-between bg-white shrink-0">
                    <div class="flex items-center gap-2">
                        <p class="font-serif text-lg sm:text-xl font-semibold text-rich-black">Shopping Bag</p>
                        <span class="text-xs px-2 py-0.5 rounded-full bg-maroon-800/10 text-maroon-800 font-semibold"
                              x-text="'(' + cart.total_quantity + ')'"></span>
                    </div>
                    <button type="button"
                            @click="cartDrawerOpen = false"
                            class="p-2 -mr-1 text-rich-black/70 hover:text-maroon-800 hover:bg-black/5 rounded-full transition-colors cursor-pointer"
                            aria-label="Close bag"
                            title="Close Shopping Bag">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </div>

                <!-- Free Shipping Progress Tracker -->
                <div class="px-4 sm:px-6 py-3 bg-warm-beige/40 border-b border-light-gold text-xs">
                    <template x-if="cart.has_bedsheet">
                        <div class="flex items-center justify-between text-rich-black/90 font-medium">
                            <div class="flex items-center gap-1.5">
                                <span>🛏️</span>
                                <span>Bedsheet courier delivery: <strong>₹<span x-text="cart.shipping_rupees"></span></strong></span>
                            </div>
                            <span class="text-[10px] font-bold text-amber-900 bg-amber-100 px-2 py-0.5 rounded">Heavy Item</span>
                        </div>
                    </template>
                    <template x-if="!cart.has_bedsheet && cart.is_free_shipping">
                        <div class="flex items-center gap-1.5 text-emerald-800 font-medium">
                            <span>🎉</span>
                            <span>You've unlocked <strong>FREE Express Shipping</strong>!</span>
                        </div>
                    </template>
                    <template x-if="!cart.has_bedsheet && !cart.is_free_shipping">
                        <div>
                            <div class="flex justify-between items-center mb-1.5">
                                <span class="text-rich-black/80 font-medium">
                                    Add <strong class="text-maroon-800" x-text="'₹' + cart.remaining_for_free_shipping_rupees"></strong> more for <strong>FREE Delivery</strong>
                                </span>
                                <span class="font-semibold text-gold-600" x-text="cart.free_shipping_progress_percentage + '%'"></span>
                            </div>
                            <div class="w-full h-1.5 bg-light-gold/50 rounded-full overflow-hidden">
                                <div class="h-full bg-gold-500 rounded-full transition-all duration-300"
                                     :style="'width: ' + cart.free_shipping_progress_percentage + '%'"></div>
                            </div>
                        </div>
                    </template>
                </div>

                <!-- Cart Line Items -->
                <div class="flex-1 overflow-y-auto p-4 sm:p-6 space-y-4">
                    <template x-if="cart.items.length === 0">
                        <div class="text-center py-12 space-y-4">
                            <div class="w-16 h-16 mx-auto rounded-full bg-gold-200/50 flex items-center justify-center text-maroon-800">
                                <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M15.75 10.5V6a3.75 3.75 0 1 0-7.5 0v4.5m11.356-1.993 1.263 12c.07.665-.45 1.243-1.119 1.243H4.25c-.669 0-1.189-.578-1.119-1.243l1.264-12A1.125 1.125 0 0 1 5.513 7.5h12.974c.576 0 1.059.435 1.119 1.007ZM8.625 10.5a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm7.5 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z"/>
                                </svg>
                            </div>
                            <p class="font-serif text-lg font-medium text-rich-black">A little room for something lovely</p>
                            <p class="text-xs text-rich-black/60 max-w-xs mx-auto">Your shopping bag is empty. Explore our latest arrivals and festive collections.</p>
                            <a href="{{ url('/') }}"
                               @click="cartDrawerOpen = false"
                               class="inline-block mt-2 px-5 py-2.5 rounded-lg bg-maroon-800 text-white text-xs font-semibold tracking-wide hover:bg-maroon-900 transition-colors shadow-xs">
                                Discover Women's Fashion
                            </a>
                        </div>
                    </template>

                    <template x-for="item in cart.items" :key="item.variant_id">
                        <div class="flex gap-4 p-3 bg-white rounded-xl border border-light-gold/80 shadow-xs relative">
                            <!-- Image -->
                            <div class="w-16 h-20 bg-warm-beige rounded-lg overflow-hidden shrink-0">
                                <img :src="item.image_url" :alt="item.product_name" class="w-full h-full object-cover">
                            </div>

                            <!-- Details -->
                            <div class="flex-1 min-w-0 flex flex-col justify-between">
                                <div>
                                    <p class="text-xs font-medium text-rich-black truncate" x-text="item.product_name"></p>
                                    <p class="text-[0.6875rem] text-rich-black/60" x-text="'Size: ' + item.variant_title"></p>
                                </div>

                                <div class="flex items-center justify-between mt-2">
                                    <!-- Stepper -->
                                    <div class="flex items-center border border-light-gold rounded-md">
                                        <button type="button"
                                                @click="updateCartQty(item.variant_id, item.quantity - 1)"
                                                class="px-2 py-0.5 text-xs text-rich-black/60 hover:text-maroon-800 font-bold">−</button>
                                        <span class="px-2 text-xs font-semibold" x-text="item.quantity"></span>
                                        <button type="button"
                                                @click="updateCartQty(item.variant_id, item.quantity + 1)"
                                                class="px-2 py-0.5 text-xs text-rich-black/60 hover:text-maroon-800 font-bold">+</button>
                                    </div>

                                    <!-- Price -->
                                    <div class="text-right">
                                        <div class="flex items-baseline justify-end gap-1.5 flex-wrap">
                                            <span class="text-xs sm:text-sm font-bold text-maroon-800 whitespace-nowrap"
                                                  x-text="'₹' + (item.line_discounted_total_rupees || item.line_total_rupees)"></span>
                                            <del class="text-[11px] text-rich-black/40 line-through whitespace-nowrap"
                                                 x-show="item.line_discounted_total_rupees && item.line_discounted_total_rupees < item.line_total_rupees"
                                                 x-text="'₹' + item.line_total_rupees"></del>
                                            <del class="text-[11px] text-rich-black/40 line-through whitespace-nowrap"
                                                 x-show="(!item.line_discounted_total_rupees || item.line_discounted_total_rupees >= item.line_total_rupees) && item.line_mrp_total_rupees && item.line_mrp_total_rupees > item.line_total_rupees"
                                                 x-text="'₹' + item.line_mrp_total_rupees"></del>
                                        </div>
                                        <template x-if="item.discount_percentage">
                                            <span class="text-[10px] font-bold text-emerald-700 block"
                                                  x-text="item.discount_percentage + '% OFF'"></span>
                                        </template>
                                    </div>
                                </div>
                            </div>

                            <!-- Delete button -->
                            <button type="button"
                                    @click="removeCartItem(item.variant_id)"
                                    class="p-1 text-rich-black/30 hover:text-rose-600 transition-colors self-start cursor-pointer"
                                    aria-label="Remove item">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0"/>
                                </svg>
                            </button>
                        </div>
                    </template>
                </div>

                <!-- Drawer Footer & Checkout CTA -->
                <div x-show="cart.items.length > 0" class="p-4 sm:p-5 bg-white border-t border-light-gold space-y-3 shrink-0">
                    <div class="flex items-center justify-between text-sm">
                        <span class="text-rich-black/70 font-medium">Subtotal</span>
                        <div class="text-right">
                            <strong class="text-base text-rich-black whitespace-nowrap"
                                    x-text="'₹' + (cart.effective_subtotal_rupees || cart.subtotal_rupees)"></strong>
                            <del class="text-xs text-rich-black/40 line-through block"
                                 x-show="cart.discount_rupees > 0"
                                 x-text="'₹' + cart.subtotal_rupees"></del>
                        </div>
                    </div>
                    <template x-if="cart.discount_rupees > 0">
                        <div class="flex items-center justify-between text-xs text-emerald-700 font-medium">
                            <span x-text="'Coupon ' + (cart.coupon_code || 'Discount')"></span>
                            <span class="font-semibold" x-text="'−₹' + cart.discount_rupees"></span>
                        </div>
                    </template>
                    <div class="flex items-center justify-between text-xs text-rich-black/60">
                        <span class="font-medium" x-text="cart.shipping_label || 'Shipping'">Shipping</span>
                        <span class="font-semibold whitespace-nowrap" :class="cart.is_free_shipping ? 'text-emerald-700 font-bold' : 'text-rich-black'" x-text="cart.is_free_shipping ? 'FREE' : '₹' + cart.shipping_rupees"></span>
                    </div>
                    <p class="text-[0.6875rem] text-rich-black/50 text-center">Taxes included. Discounts applied at checkout.</p>
                    
                    <div class="grid grid-cols-2 gap-2 pt-1">
                        <a href="{{ url('/cart') }}"
                           class="py-3 text-center rounded-lg border border-maroon-800 text-maroon-800 text-xs font-semibold tracking-wide hover:bg-maroon-50 transition-colors">
                            View Bag
                        </a>
                        <a href="{{ url('/checkout') }}"
                           class="py-3 text-center rounded-lg bg-maroon-800 text-white text-xs font-semibold tracking-wide hover:bg-maroon-900 transition-colors shadow-sm">
                            Checkout
                        </a>
                    </div>
                    <div class="text-center pt-0.5">
                        <button type="button"
                                @click="cartDrawerOpen = false"
                                class="text-xs text-rich-black/60 hover:text-maroon-800 transition-colors cursor-pointer">
                            ← Continue Shopping
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- 5-Second Homepage Promo Newsletter Modal -->
    <div x-show="promoModalOpen"
         x-cloak
         class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4"
         role="dialog"
         aria-modal="true"
         @keydown.escape.window="promoModalOpen = false">
        
        <div x-show="promoModalOpen"
             x-transition:enter="ease-out duration-300"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="ease-in duration-200"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             @click="promoModalOpen = false"
             class="fixed inset-0 bg-rich-black/60 backdrop-blur-xs transition-opacity"></div>

        <div x-show="promoModalOpen"
             x-transition:enter="ease-out duration-300"
             x-transition:enter-start="opacity-0 scale-95 translate-y-4"
             x-transition:enter-end="opacity-100 scale-100 translate-y-0"
             x-transition:leave="ease-in duration-200"
             x-transition:leave-start="opacity-100 scale-100 translate-y-0"
             x-transition:leave-end="opacity-0 scale-95 translate-y-4"
             class="relative w-full max-w-md bg-ivory rounded-2xl p-6 sm:p-8 shadow-2xl border-t-4 border-gold-500 border border-light-gold text-center overflow-hidden">
            
            <button type="button"
                    @click="promoModalOpen = false; localStorage.setItem('dhansree_modal_dismissed', '1')"
                    class="absolute top-4 right-4 p-1 text-rich-black/40 hover:text-rich-black rounded-lg"
                    aria-label="Close dialog">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>

            <!-- Decorative envelope icon -->
            <div class="w-12 h-12 mx-auto rounded-full bg-gold-200/50 flex items-center justify-center text-maroon-800 mb-4">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75"/>
                </svg>
            </div>

            <p class="font-serif text-2xl font-bold text-maroon-800 mb-2">Get ₹50 Off Your First Order</p>
            <p class="text-xs text-rich-black/70 mb-5 leading-relaxed">
                Join our private VIP circle for insider drops, handpicked festive edits, and enjoy an instant <strong>₹50 discount</strong> on orders above ₹799.
            </p>

            <template x-if="newsletterSuccess">
                <div class="p-4 bg-emerald-50 border border-emerald-200 rounded-xl text-emerald-900 text-xs text-left mb-4">
                    <p class="font-bold mb-1">🎉 You're on the list!</p>
                    <p class="mb-2" x-text="newsletterMessage"></p>
                    <div class="flex items-center justify-between p-2 bg-white rounded border border-emerald-300 font-mono font-bold text-maroon-800">
                        <span x-text="newsletterCode"></span>
                        <span class="text-[0.625rem] text-emerald-700 uppercase font-sans">Active</span>
                    </div>
                </div>
            </template>

            <template x-if="!newsletterSuccess">
                <form @submit.prevent="submitNewsletter" class="space-y-4 text-left">
                    <div>
                        <label for="newsletter-email" class="block text-xs font-semibold text-rich-black/80 mb-1">Email Address</label>
                        <input type="email"
                               id="newsletter-email"
                               x-model="newsletterEmail"
                               required
                               placeholder="you@domain.com"
                               class="w-full px-3.5 py-2.5 rounded-lg border border-light-gold bg-white text-xs text-rich-black placeholder-rich-black/40 focus:border-maroon-800 focus:ring-1 focus:ring-maroon-800 outline-none">
                    </div>

                    <div class="flex items-start gap-2">
                        <input type="checkbox"
                               id="newsletter-consent"
                               x-model="newsletterConsent"
                               required
                               class="mt-0.5 rounded border-light-gold text-maroon-800 focus:ring-maroon-800">
                        <label for="newsletter-consent" class="text-[0.6875rem] text-rich-black/70 leading-snug">
                            I agree to receive personalized updates and offers from Dhansree™. Unsubscribe anytime.
                        </label>
                    </div>

                    <template x-if="newsletterError">
                        <p class="text-xs text-rose-600 font-medium" x-text="newsletterError"></p>
                    </template>

                    <button type="submit"
                            :disabled="newsletterSubmitting || !newsletterConsent"
                            class="w-full py-3 rounded-lg bg-maroon-800 text-white text-xs font-semibold tracking-wider uppercase hover:bg-maroon-900 disabled:opacity-50 transition-colors shadow-sm">
                        <span x-show="!newsletterSubmitting">Subscribe &amp; Get ₹50 Off</span>
                        <span x-show="newsletterSubmitting">Subscribing...</span>
                    </button>

                    <div class="text-center pt-2">
                        <button type="button"
                                @click="promoModalOpen = false; localStorage.setItem('dhansree_modal_dismissed', '1')"
                                class="text-[0.6875rem] text-rich-black/50 hover:text-rich-black underline">
                            No thanks, I'll keep browsing
                        </button>
                    </div>
                </form>
            </template>
        </div>
    </div>

    <!-- Fullscreen Watch in Motion Fashion Reel Lightbox Modal -->
    <div x-show="globalReelModalOpen"
         x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-6 bg-black/90 backdrop-blur-md"
         role="dialog"
         aria-modal="true"
         @keydown.escape.window="closeReel()">
        
        <!-- Backdrop click closes modal -->
        <div class="fixed inset-0 cursor-pointer" @click="closeReel()"></div>

        <div class="relative max-w-sm sm:max-w-md w-full max-h-[92vh] flex flex-col items-center justify-center bg-black rounded-3xl overflow-hidden shadow-2xl border border-amber-400/50 z-10"
             @click.stop>
            
            <!-- Close Button -->
            <button type="button"
                    @click="closeReel()"
                    class="absolute top-4 right-4 z-30 size-9 rounded-full bg-black/75 hover:bg-black text-white flex items-center justify-center transition-all border border-white/20 cursor-pointer shadow-lg"
                    aria-label="Close video reel"
                    title="Close Reel (Esc)">
                <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>

            <!-- Top Left AI Disclaimer Indicator with Tooltip -->
            <div x-show="Boolean(activeReel.isAi)"
                 class="absolute top-4 left-4 z-30 pointer-events-auto"
                 x-data="{ showModalDisclaimer: false }"
                 @click.outside="showModalDisclaimer = false">
                <div class="relative inline-flex"
                     @mouseenter="showModalDisclaimer = true"
                     @mouseleave="showModalDisclaimer = false">
                    <button type="button"
                            @click.stop="showModalDisclaimer = !showModalDisclaimer"
                            title="AI-generated video for illustration purposes only."
                            aria-label="AI Video Disclaimer"
                            class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-black/85 hover:bg-black text-amber-300 border border-amber-400/70 text-xs font-bold shadow-xl cursor-pointer transition-all backdrop-blur-md">
                        <span class="size-3.5 rounded-full bg-amber-400/20 text-amber-300 border border-amber-400/60 flex items-center justify-center text-[9px] font-serif italic">i</span>
                        <span class="text-[11px]">AI Video</span>
                    </button>

                    <div :class="showModalDisclaimer ? 'opacity-100 visible' : 'opacity-0 invisible'"
                         @click.stop
                         class="transition-all duration-200 ease-out absolute left-0 top-full pt-2 w-72 sm:w-80 z-40">
                        <div class="p-3 rounded-xl bg-slate-950/98 text-slate-100 backdrop-blur-md border border-amber-500/60 text-xs leading-relaxed shadow-2xl">
                            AI-generated video for illustration purposes only. Actual product details may vary; please refer to the actual product images.
                        </div>
                    </div>
                </div>
            </div>

            <!-- Video Player in 9:16 vertical ratio -->
            <div class="w-full h-full max-h-[92vh] aspect-[9/16] relative bg-black flex items-center justify-center overflow-hidden">
                <video x-ref="globalReelVideo"
                       :poster="activeReel.poster"
                       :src="activeReel.videoUrl"
                       playsinline
                       loop
                       controls
                       autoplay
                       class="w-full h-full object-contain">
                </video>
            </div>

            <!-- Bottom Floating Tagged Product Details Glass Card -->
            <div class="absolute p-3 sm:p-3.5 rounded-2xl z-30 pointer-events-auto"
                 style="bottom: 12px; left: 10px; right: 10px; background-color: rgba(0, 0, 0, 0.45); backdrop-filter: blur(8px); -webkit-backdrop-filter: blur(8px); border: 1px solid rgba(255, 255, 255, 0.22); box-shadow: 0 8px 30px rgba(0, 0, 0, 0.4);">
                <div class="flex items-center justify-between gap-3">
                    <div class="min-w-0 flex-1">
                        <span class="inline-block text-[10px] uppercase tracking-wider font-bold mb-0.5"
                              style="color: #fbbf24 !important; text-shadow: 0 1px 3px rgba(0, 0, 0, 0.9);">
                            Featured in Reel
                        </span>
                        <a :href="activeReel.productUrl"
                           class="block text-xs sm:text-sm font-bold leading-snug line-clamp-2 break-words hover:underline"
                           style="color: #ffffff !important; text-shadow: 0 1px 3px rgba(0, 0, 0, 0.95);"
                           x-text="activeReel.productName">
                        </a>
                        <div class="flex items-baseline gap-2 mt-1 flex-wrap">
                            <span class="text-sm sm:text-base font-black"
                                  style="color: #fbbf24 !important; text-shadow: 0 1px 3px rgba(0, 0, 0, 0.95);"
                                  x-text="activeReel.price">
                            </span>
                            <span class="text-xs line-through"
                                  style="color: #cbd5e1 !important; text-shadow: 0 1px 2px rgba(0, 0, 0, 0.9);"
                                  x-text="activeReel.mrp"
                                  x-show="activeReel.mrp">
                            </span>
                            <span class="text-[11px] font-bold"
                                  style="color: #34d399 !important; text-shadow: 0 1px 2px rgba(0, 0, 0, 0.9);"
                                  x-text="activeReel.discount"
                                  x-show="activeReel.discount">
                            </span>
                        </div>
                    </div>

                    <!-- Buy Now Button -->
                    <div class="flex flex-col gap-1 shrink-0 self-center">
                        <button type="button"
                                @click="buyNowFromGlobalReel()"
                                class="px-4 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-400 active:bg-amber-600 text-slate-950 text-xs font-black shadow-lg transition-all cursor-pointer whitespace-nowrap flex items-center gap-1.5 justify-center">
                            <span>Buy Now</span>
                            <span class="text-xs">➔</span>
                        </button>
                        <a :href="activeReel.productUrl"
                           class="text-[10px] text-center text-white/80 hover:text-white underline">
                            View Details
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Content Slot -->
    <main class="flex-1 w-full max-w-full overflow-x-hidden">
        @if(!\Illuminate\Support\Facades\View::hasSection('has_page_quick_links') && !$isCheckoutOrAuthLayout)
            @include('store.partials.quick-links', ['quickLinksData' => $layoutQuickLinks])
        @endif
        @yield('content')
        @if(!$isCheckoutOrAuthLayout && !\Illuminate\Support\Facades\View::hasSection('hide_bottom_seo_band'))
            @include('store.partials.seo-bottom-band', [
                'bottomSeoData' => $layoutBottomSeo,
                'bottomFaqsData' => $layoutFaqs,
                'quickLinksData' => $layoutQuickLinks,
            ])
        @endif
    </main>

    <!-- Jaipur Heritage Store Footer -->
    @php
        $footerSettings = $storeSettings ?? ($store ?? \App\Models\StoreSettings::current());
        $socialMediaLinks = array_filter([
            'instagram' => [
                'url' => $footerSettings->instagram_url ?? null,
                'label' => 'Instagram',
                'svg' => '<path d="M12 2.2c3.2 0 3.6 0 4.9.07 1.2.05 1.8.25 2.2.42.56.22.96.48 1.38.9.42.42.68.82.9 1.38.17.4.37 1 .42 2.2.06 1.3.07 1.7.07 4.9s0 3.6-.07 4.9c-.05 1.2-.25 1.8-.42 2.2a3.7 3.7 0 0 1-.9 1.38c-.42.42-.82.68-1.38.9-.4.17-1 .37-2.2.42-1.3.06-1.7.07-4.9.07s-3.6 0-4.9-.07c-1.2-.05-1.8-.25-2.2-.42a3.7 3.7 0 0 1-1.38-.9 3.7 3.7 0 0 1-.9-1.38c-.17-.4-.37-1-.42-2.2C2.2 15.6 2.2 15.2 2.2 12s0-3.6.07-4.9c.05-1.2.25-1.8.42-2.2.22-.56.48-.96.9-1.38.42-.42.82-.68 1.38-.9.4-.17 1-.37 2.2-.42C8.4 2.2 8.8 2.2 12 2.2Zm0 1.8c-3.14 0-3.5.01-4.74.07-.9.04-1.38.19-1.7.31-.43.17-.73.37-1.05.69-.32.32-.52.62-.69 1.05-.12.32-.27.8-.31 1.7C3.45 8.86 3.44 9.2 3.44 12s.01 3.14.07 4.38c.04.9.19 1.38.31 1.7.17.43.37.73.69 1.05.32.32.62.52 1.05.69.32.12.8.27 1.7.31 1.24.06 1.6.07 4.74.07s3.5-.01 4.74-.07c.9-.04 1.38-.19 1.7-.31.43-.17.73-.37 1.05-.69.32-.32.52-.62.69-1.05.12-.32.27-.8.31-1.7.06-1.24.07-1.58.07-4.38s-.01-3.14-.07-4.38c-.04-.9-.19-1.38-.31-1.7a2.8 2.8 0 0 0-.69-1.05 2.8 2.8 0 0 0-1.05-.69c-.32-.12-.8-.27-1.7-.31C15.5 4.01 15.14 4 12 4Zm0 3.06a4.94 4.94 0 1 1 0 9.88 4.94 4.94 0 0 1 0-9.88Zm0 1.8a3.14 3.14 0 1 0 0 6.28 3.14 3.14 0 0 0 0-6.28Zm5.14-.94a1.15 1.15 0 1 1 0-2.3 1.15 1.15 0 0 1 0 2.3Z"/>',
            ],
            'facebook' => [
                'url' => $footerSettings->facebook_url ?? null,
                'label' => 'Facebook',
                'svg' => '<path d="M22 12.06C22 6.5 17.52 2 12 2S2 6.5 2 12.06c0 5.02 3.66 9.18 8.44 9.94v-7.03H7.9v-2.9h2.54V9.85c0-2.52 1.5-3.9 3.77-3.9 1.1 0 2.24.19 2.24.19v2.46h-1.26c-1.24 0-1.63.78-1.63 1.57v1.89h2.78l-.45 2.9h-2.33V22c4.78-.76 8.44-4.92 8.44-9.94Z"/>',
            ],
            'youtube' => [
                'url' => $footerSettings->youtube_url ?? null,
                'label' => 'YouTube',
                'svg' => '<path d="M21.58 7.19a2.5 2.5 0 0 0-1.77-1.77C18.25 5 12 5 12 5s-6.25 0-7.81.42A2.5 2.5 0 0 0 2.42 7.2C2 8.75 2 12 2 12s0 3.25.42 4.81a2.5 2.5 0 0 0 1.77 1.77C5.75 19 12 19 12 19s6.25 0 7.81-.42a2.5 2.5 0 0 0 1.77-1.77C22 15.25 22 12 22 12s0-3.25-.42-4.81ZM10 15.02V8.98L15.2 12 10 15.02Z"/>',
            ],
            'pinterest' => [
                'url' => $footerSettings->pinterest_url ?? null,
                'label' => 'Pinterest',
                'svg' => '<path d="M12 2a10 10 0 0 0-3.65 19.31c-.09-.78-.17-1.98.03-2.83.19-.78 1.2-4.97 1.2-4.97s-.3-.61-.3-1.52c0-1.42.82-2.48 1.85-2.48.87 0 1.3.66 1.3 1.45 0 .88-.57 2.2-.86 3.43-.24 1.02.52 1.86 1.53 1.86 1.84 0 3.25-1.94 3.25-4.73 0-2.47-1.78-4.2-4.31-4.2-2.94 0-4.66 2.2-4.66 4.48 0 .89.34 1.84.77 2.36.08.1.1.19.07.29-.08.32-.25.98-.28 1.12-.05.19-.15.23-.35.14-1.3-.6-2.11-2.5-2.11-4.03 0-3.28 2.38-6.29 6.87-6.29 3.6 0 6.41 2.57 6.41 6 0 3.58-2.26 6.47-5.4 6.47-1.05 0-2.04-.55-2.38-1.2l-.65 2.47c-.23.9-.86 2.04-1.29 2.73A10 10 0 1 0 12 2Z"/>',
            ],
            'x' => [
                'url' => $footerSettings->x_url ?? null,
                'label' => 'X (formerly Twitter)',
                'svg' => '<path d="M17.53 3h3.04l-6.64 7.59L21.75 21h-6.12l-4.79-6.27L5.26 21H2.22l7.1-8.12L2.25 3h6.27l4.33 5.73L17.53 3Zm-1.07 16.17h1.69L7.62 4.74H5.81l10.65 14.43Z"/>',
            ],
        ], fn($item) => !empty(trim((string)($item['url'] ?? ''))));
    @endphp
    <footer class="ds-jpr-footer" style="--ds-jpr-bg: url('{{ asset('images/heritage/hawa-mahal-footer.webp') }}');">
        <!-- Craft Assurance Bar -->
        <div class="ds-jpr-strip">
            <div class="ds-jpr-strip-inner">
                <div class="ds-jpr-strip-item"><span class="ds-jpr-strip-diamond">✦</span> Handcrafted in Jaipur, Rajasthan</div>
                <div class="ds-jpr-strip-item"><span class="ds-jpr-strip-diamond">✦</span> Authentic Sanganeri &amp; Bagru Craft</div>
                <div class="ds-jpr-strip-item"><span class="ds-jpr-strip-diamond">✦</span> 100% Pure Breathable Cotton</div>
                <div class="ds-jpr-strip-item"><span class="ds-jpr-strip-diamond">✦</span> Pan-India Express Shipping &amp; COD</div>
            </div>
        </div>

        <div class="ds-jpr-canvas">
            <div class="ds-jpr-scrim" aria-hidden="true"></div>

            <div class="ds-jpr-container">
                <!-- Top Brand Heritage Intro & Royal Dispatch -->
                <div class="ds-jpr-top-row">
                    <div class="ds-jpr-brand-cluster">
                        <a href="{{ url('/') }}" class="ds-logo-plaque" aria-label="Dhansree™ Home">
                            @include('store.partials.brand-logo', [
                                'imgClass' => 'h-7 sm:h-8 w-auto object-contain',
                                'tmSizeClass' => 'text-[8px] sm:text-[9px]',
                            ])
                        </a>
                        <div class="ds-jpr-atelier-tag">
                            <span class="ds-jpr-atelier-pill">❖ Pink City Heritage Craft • Est. Jaipur</span>
                            <span class="ds-jpr-atelier-sub">Graceful Indian silhouettes &amp; pure cotton home linen from the heart of Rajasthan.</span>
                        </div>
                    </div>

                    <div class="ds-jpr-newsletter">
                        <span class="ds-jpr-news-label">Join the Royal Jaipur Dispatch — New Prints &amp; Festive Previews</span>
                        <template x-if="!footerNewsletterSuccess">
                            <form @submit.prevent="submitFooterNewsletter()" class="ds-jpr-news-form">
                                <input type="email"
                                       x-model="footerNewsletterEmail"
                                       class="ds-jpr-news-input"
                                       placeholder="Enter your email for festive drops..."
                                       aria-label="Email address for Royal Jaipur Dispatch"
                                       required>
                                <button type="submit" :disabled="footerNewsletterSubmitting" class="ds-jpr-news-btn">
                                    <span x-show="!footerNewsletterSubmitting">Subscribe</span>
                                    <span x-show="footerNewsletterSubmitting" x-cloak>Joining...</span>
                                </button>
                            </form>
                        </template>
                        <template x-if="footerNewsletterSuccess">
                            <div class="rounded-full border border-gold-400/50 bg-black/35 px-4 py-2 text-xs text-gold-200 flex items-center justify-between gap-2">
                                <span x-text="footerNewsletterMessage"></span>
                                <span class="font-bold tracking-wider text-gold-300 shrink-0" x-text="footerNewsletterCode"></span>
                            </div>
                        </template>
                        <template x-if="footerNewsletterError">
                            <p class="text-xs text-amber-200 font-medium pl-2" x-text="footerNewsletterError"></p>
                        </template>
                    </div>
                </div>

                <!-- 4-Column Desktop Grid -->
                <div class="ds-jpr-columns">
                    <!-- Col 1: Brand Provenance -->
                    <div class="ds-jpr-col">
                        <h3 class="ds-jpr-heading">Jaipur Provenance</h3>
                        <p class="ds-jpr-story">
                            Dhansree™ brings authenticity, quality, and direct-to-consumer value — celebrating timeless Rajasthani artistry, heritage Sanganeri florals, breathable Mulmul &amp; 60×60 pure cotton weaves from our <strong>Jaipur studio</strong> straight to your wardrobe &amp; home.
                        </p>
                        <div class="ds-jpr-atelier-box">
                            <div class="ds-jpr-atelier-box-title">Craft Studio &amp; Dispatch Center</div>
                            <div>Jaipur, Rajasthan — 302039, India</div>
                            <div style="opacity:0.84; font-size:12px;">Every parcel is quality-checked &amp; folded with care in the Pink City.</div>
                        </div>
                    </div>

                    <!-- Col 2: Collections -->
                    <div class="ds-jpr-col">
                        <h3 class="ds-jpr-heading">Collections</h3>
                        <ul class="ds-jpr-links">
                            <li><a href="{{ url('/kurta-set') }}" class="ds-jpr-link">Women Kurta Sets</a></li>
                            <li><a href="{{ url('/women-two-piece-sets-co-ord') }}" class="ds-jpr-link">Co-ord Sets</a></li>
                            <li><a href="{{ url('/women-suit-set') }}" class="ds-jpr-link">Suit Sets with Dupatta</a></li>
                            <li><a href="{{ url('/anarkali-kurta-sets') }}" class="ds-jpr-link">Anarkali Sets</a></li>
                            <li><a href="{{ url('/women-fashion') }}" class="ds-jpr-link">All Ethnic Wear</a></li>
                            <li><a href="{{ url('/jaipuri-bedsheets') }}" class="ds-jpr-link">Jaipuri Bedsheets (100% Cotton)</a></li>
                            @if($storeSettings?->isJewelleryEnabled())
                                <li><a href="{{ url('/jewellery') }}" class="ds-jpr-link">Artificial &amp; Kundan Jewellery</a></li>
                            @endif
                            <li><a href="{{ url('/catalogue') }}" class="ds-jpr-link">Digital Catalogue (Prices &amp; COD)</a></li>
                        </ul>
                    </div>

                    <!-- Col 3: Help & Policies -->
                    <div class="ds-jpr-col">
                        <h3 class="ds-jpr-heading">Help &amp; Policies</h3>
                        <ul class="ds-jpr-links">
                            <li><a href="{{ url('/about') }}" class="ds-jpr-link">About Us</a></li>
                            <li><a href="{{ url('/track-order') }}" class="ds-jpr-link">Track Your Order</a></li>
                            <li><a href="{{ url('/faq') }}" class="ds-jpr-link">Frequently Asked Questions (FAQ)</a></li>
                            <li><a href="{{ url('/contact') }}" class="ds-jpr-link">Contact Support</a></li>
                            <li><a href="{{ url('/shipping-policy') }}" class="ds-jpr-link">Shipping &amp; Delivery</a></li>
                            <li><a href="{{ url('/return-policy') }}" class="ds-jpr-link">Return &amp; Exchange</a></li>
                            <li><a href="{{ url('/privacy-policy') }}" class="ds-jpr-link">Privacy Policy</a></li>
                            <li><a href="{{ url('/terms') }}" class="ds-jpr-link">Terms of Service</a></li>
                        </ul>
                    </div>

                    <!-- Col 4: Customer Support Concierge Card -->
                    <div class="ds-jpr-col">
                        <h3 class="ds-jpr-heading">Jaipur Concierge</h3>
                        <div class="ds-jpr-concierge-card">
                            <div class="ds-jpr-contact-item">
                                <div class="ds-jpr-contact-label">WhatsApp Order &amp; Styling Help</div>
                                <a href="https://wa.me/919887776777?text=Hi%20Dhansree%20Support" target="_blank" rel="noopener noreferrer" class="ds-jpr-contact-val">+91 9887776777</a>
                            </div>
                            <div class="ds-jpr-contact-item">
                                <div class="ds-jpr-contact-label">Customer Care Email</div>
                                <a href="mailto:info@dhansree.com" class="ds-jpr-contact-val">info@dhansree.com</a>
                            </div>
                            <div class="ds-jpr-contact-item">
                                <div class="ds-jpr-contact-label">Atelier Support Hours</div>
                                <div class="ds-jpr-contact-val">Monday – Saturday</div>
                                <div class="ds-jpr-contact-sub">10:00 AM – 7:00 PM IST</div>
                            </div>
                            <a href="https://wa.me/919887776777?text=Hi%20Dhansree%20Support" target="_blank" rel="noopener noreferrer" class="ds-jpr-wa-btn">
                                💬 Chat on WhatsApp Concierge
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Mobile Accordions (Visible only on <=989px) -->
                <div class="ds-jpr-mobile-accordions" x-data="{ openAcc: 'collections' }">
                    <div class="ds-jpr-acc-item">
                        <button type="button"
                                class="ds-jpr-acc-trigger"
                                :aria-expanded="openAcc === 'collections' ? 'true' : 'false'"
                                @click="openAcc = openAcc === 'collections' ? '' : 'collections'">
                            <span>Collections</span>
                            <svg class="ds-jpr-acc-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                        </button>
                        <div class="ds-jpr-acc-panel" x-show="openAcc === 'collections'">
                            <ul class="ds-jpr-links">
                                <li><a href="{{ url('/kurta-set') }}" class="ds-jpr-link">Women Kurta Sets</a></li>
                                <li><a href="{{ url('/women-two-piece-sets-co-ord') }}" class="ds-jpr-link">Co-ord Sets</a></li>
                                <li><a href="{{ url('/women-suit-set') }}" class="ds-jpr-link">Suit Sets with Dupatta</a></li>
                                <li><a href="{{ url('/anarkali-kurta-sets') }}" class="ds-jpr-link">Anarkali Sets</a></li>
                                <li><a href="{{ url('/women-fashion') }}" class="ds-jpr-link">All Ethnic Wear</a></li>
                                <li><a href="{{ url('/jaipuri-bedsheets') }}" class="ds-jpr-link">Jaipuri Bedsheets (100% Cotton)</a></li>
                                @if($storeSettings?->isJewelleryEnabled())
                                    <li><a href="{{ url('/jewellery') }}" class="ds-jpr-link">Artificial &amp; Kundan Jewellery</a></li>
                                @endif
                                <li><a href="{{ url('/catalogue') }}" class="ds-jpr-link">Digital Catalogue (Prices &amp; COD)</a></li>
                            </ul>
                        </div>
                    </div>

                    <div class="ds-jpr-acc-item">
                        <button type="button"
                                class="ds-jpr-acc-trigger"
                                :aria-expanded="openAcc === 'policies' ? 'true' : 'false'"
                                @click="openAcc = openAcc === 'policies' ? '' : 'policies'">
                            <span>Help &amp; Policies</span>
                            <svg class="ds-jpr-acc-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                        </button>
                        <div class="ds-jpr-acc-panel" x-show="openAcc === 'policies'" x-cloak>
                            <ul class="ds-jpr-links">
                                <li><a href="{{ url('/about') }}" class="ds-jpr-link">About Us</a></li>
                                <li><a href="{{ url('/track-order') }}" class="ds-jpr-link">Track Your Order</a></li>
                                <li><a href="{{ url('/faq') }}" class="ds-jpr-link">Frequently Asked Questions (FAQ)</a></li>
                                <li><a href="{{ url('/contact') }}" class="ds-jpr-link">Contact Support</a></li>
                                <li><a href="{{ url('/shipping-policy') }}" class="ds-jpr-link">Shipping &amp; Delivery</a></li>
                                <li><a href="{{ url('/return-policy') }}" class="ds-jpr-link">Return &amp; Exchange</a></li>
                                <li><a href="{{ url('/privacy-policy') }}" class="ds-jpr-link">Privacy Policy</a></li>
                                <li><a href="{{ url('/terms') }}" class="ds-jpr-link">Terms of Service</a></li>
                            </ul>
                        </div>
                    </div>

                    <div class="ds-jpr-acc-item">
                        <button type="button"
                                class="ds-jpr-acc-trigger"
                                :aria-expanded="openAcc === 'atelier' ? 'true' : 'false'"
                                @click="openAcc = openAcc === 'atelier' ? '' : 'atelier'">
                            <span>Jaipur Atelier</span>
                            <svg class="ds-jpr-acc-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                        </button>
                        <div class="ds-jpr-acc-panel" x-show="openAcc === 'atelier'" x-cloak>
                            <p class="ds-jpr-story" style="font-size:12.5px; margin-bottom:6px;">
                                Rooted in Jaipur, Rajasthan (302039) — authentic Sanganeri prints, breathable pure cotton, and direct-to-consumer value crafted with care.
                            </p>
                        </div>
                    </div>

                    <div class="ds-jpr-concierge-mobile-wrap">
                        <div class="ds-jpr-concierge-card">
                            <div class="ds-jpr-contact-item">
                                <div class="ds-jpr-contact-label">Jaipur Concierge • WhatsApp</div>
                                <a href="https://wa.me/919887776777?text=Hi%20Dhansree%20Support" target="_blank" rel="noopener noreferrer" class="ds-jpr-contact-val">+91 9887776777</a>
                            </div>
                            <div class="ds-jpr-contact-item">
                                <div class="ds-jpr-contact-label">Email &amp; Studio Hours</div>
                                <a href="mailto:info@dhansree.com" class="ds-jpr-contact-val">info@dhansree.com</a>
                                <div class="ds-jpr-contact-sub">Mon – Sat • 10:00 AM – 7:00 PM IST</div>
                            </div>
                            <a href="https://wa.me/919887776777?text=Hi%20Dhansree%20Support" target="_blank" rel="noopener noreferrer" class="ds-jpr-wa-btn">
                                💬 Chat on WhatsApp
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Bottom Copyright, Social Circles & Payment Badges -->
                <div class="ds-jpr-bottom">
                    <div class="ds-jpr-copy">
                        © {{ date('Y') }} <strong>Dhansree™ Trends. All rights reserved.</strong> Crafted with Royal Heritage in <strong>Jaipur, Rajasthan</strong>.
                    </div>

                    <div class="ds-jpr-socials" aria-label="Dhansree social media and WhatsApp links">
                        @foreach($socialMediaLinks as $network => $social)
                            <a href="{{ $social['url'] }}" target="_blank" rel="noopener noreferrer" aria-label="Dhansree on {{ $social['label'] }}" class="ds-jpr-social-btn">
                                <svg viewBox="0 0 24 24">{!! $social['svg'] !!}</svg>
                            </a>
                        @endforeach
                        <a href="https://wa.me/919887776777?text=Hi%20Dhansree%20Support" target="_blank" rel="noopener noreferrer" aria-label="Dhansree on WhatsApp" class="ds-jpr-social-btn">
                            <svg viewBox="0 0 24 24"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm5.6 14.1c-.2.7-1.4 1.3-1.9 1.4-.5.1-1.1.1-1.8-.1-.4-.1-1-.3-1.7-.6-3-1.3-4.9-4.3-5.1-4.5-.1-.2-1.2-1.6-1.2-3 0-1.5.8-2.2 1-2.5.3-.3.6-.3.8-.3h.6c.2 0 .4 0 .6.5.2.5.8 1.9.9 2.1.1.2.1.4 0 .6-.1.2-.2.4-.3.5l-.5.6c-.1.2-.3.3-.1.6.2.3.7 1.2 1.6 2 1.1 1 2 1.3 2.3 1.5.3.1.5.1.7-.1.2-.2.8-.9 1-1.2.2-.3.4-.3.7-.2.3.1 1.8.8 2.1 1 .3.2.5.2.6.4.1.2.1.9-.1 1.6Z"/></svg>
                        </a>
                    </div>

                    @if(!empty($footerSettings->payment_strip_url))
                        <div class="h-6 max-w-[20rem] shrink-0">
                            <img src="{{ $footerSettings->payment_strip_url }}" alt="Secure Payments" class="h-full w-auto object-contain">
                        </div>
                    @else
                        <div class="ds-jpr-payments" aria-label="Ways to pay">
                            <span class="ds-pay-pill"><img src="{{ asset('payments/visa.png') }}" alt="Visa" loading="lazy"></span>
                            <span class="ds-pay-pill"><img src="{{ asset('payments/mastercard.png') }}" alt="Mastercard" loading="lazy"></span>
                            <span class="ds-pay-pill"><img src="{{ asset('payments/rupay.png') }}" alt="RuPay" loading="lazy"></span>
                            <span class="ds-pay-pill"><img src="{{ asset('payments/upi.png') }}" alt="UPI" loading="lazy"></span>
                            <span class="ds-pay-pill"><img src="{{ asset('payments/google-pay.png') }}" alt="Google Pay" loading="lazy"></span>
                            <span class="ds-pay-pill"><img src="{{ asset('payments/phonepe.png') }}" alt="PhonePe" loading="lazy"></span>
                            <span class="ds-pay-pill"><img src="{{ asset('payments/paytm.png') }}" alt="Paytm" loading="lazy"></span>
                            <span class="ds-pay-cod">COD Available</span>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <!-- Bottom Carved Sandstone Arch Trim -->
        <div class="ds-jpr-arch-border" aria-hidden="true">
            <svg width="100%" height="18" preserveAspectRatio="none">
                <defs>
                    <pattern id="archTrimLive" width="26" height="18" patternUnits="userSpaceOnUse">
                        <path d="M1,18 L1,9 Q13,1 25,9 L25,18" fill="none" stroke="rgba(232,207,136,0.45)" stroke-width="1.1"/>
                    </pattern>
                </defs>
                <rect width="100%" height="18" fill="url(#archTrimLive)" />
            </svg>
        </div>
        <div class="ds-photo-credit">
            Hawa Mahal photograph by Prajeshdutta ·
            <a href="https://commons.wikimedia.org/wiki/File:Hawa_Mahal_in_Jaipur,_India.jpg" target="_blank" rel="noopener noreferrer">Wikimedia Commons</a> ·
            <a href="https://creativecommons.org/licenses/by-sa/4.0/" target="_blank" rel="noopener noreferrer">CC BY-SA 4.0</a> · Image darkened for this design.
        </div>
    </footer>

    <!-- Alpine.js Storefront State Manager -->
    <script>
        function dhansreeStore() {
            return {
                scrolled: false,
                mobileNavOpen: false,
                searchOpen: false,
                cartDrawerOpen: false,
                promoModalOpen: false,

                // Global Watch in Motion Reel modal state
                globalReelModalOpen: false,
                activeReel: {
                    videoUrl: '',
                    webmUrl: '',
                    poster: '',
                    productName: '',
                    productUrl: '#',
                    price: '',
                    mrp: '',
                    discount: '',
                    isAi: false,
                    variantId: null
                },

                // Newsletter state
                newsletterEmail: '',
                newsletterConsent: false,
                newsletterSubmitting: false,
                newsletterSuccess: false,
                newsletterMessage: '',
                newsletterCode: '',
                newsletterError: null,
                footerNewsletterEmail: '',
                footerNewsletterSubmitting: false,
                footerNewsletterSuccess: false,
                footerNewsletterMessage: '',
                footerNewsletterCode: '',
                footerNewsletterError: null,

                // Wishlist state
                wishlist: [],
                wishlistCount: 0,

                // Cart state
                cart: {
                    items: [],
                    total_quantity: 0,
                    subtotal_paise: 0,
                    subtotal_rupees: 0.0,
                    discount_paise: 0,
                    discount_rupees: 0.0,
                    effective_subtotal_paise: 0,
                    effective_subtotal_rupees: 0.0,
                    coupon_code: null,
                    remaining_for_free_shipping_rupees: 999.0,
                    free_shipping_progress_percentage: 0,
                    is_free_shipping: false,
                    shipping_rupees: 0.0,
                    total_rupees: 0.0
                },

                initCart() {
                    this.fetchCart();
                    this.fetchWishlist();

                    // Listen for global reel modal requests
                    window.addEventListener('open-dhansree-reel', (e) => {
                        this.openReel(e.detail);
                    });

                    // Scroll listener for sticky header styling
                    window.addEventListener('scroll', () => {
                        this.scrolled = window.scrollY > 20;
                    });

                    // 5-second promo popup on homepage
                    @if(request()->is('/'))
                        setTimeout(() => {
                            if (!localStorage.getItem('dhansree_modal_dismissed')) {
                                this.promoModalOpen = true;
                            }
                        }, 5000);
                    @endif
                },

                openReel(data) {
                    this.activeReel = Object.assign({
                        videoUrl: '',
                        webmUrl: '',
                        poster: '',
                        productName: '',
                        productUrl: '#',
                        price: '',
                        mrp: '',
                        discount: '',
                        isAi: false,
                        variantId: null
                    }, data || {});
                    this.globalReelModalOpen = true;
                    this.$nextTick(() => {
                        const v = this.$refs.globalReelVideo;
                        if (v) {
                            v.currentTime = 0;
                            v.muted = false;
                            const playPromise = v.play();
                            if (playPromise !== undefined) {
                                playPromise.catch(() => {
                                    v.muted = true;
                                    v.play().catch(e => console.log('Reel autoplay fallback', e));
                                });
                            }
                        }
                    });
                },

                closeReel() {
                    this.globalReelModalOpen = false;
                    const v = this.$refs.globalReelVideo;
                    if (v) {
                        v.pause();
                    }
                },

                async buyNowFromGlobalReel() {
                    if (this.activeReel.variantId) {
                        await this.addToCart(this.activeReel.variantId, 1, true);
                    } else if (this.activeReel.productUrl && this.activeReel.productUrl !== '#') {
                        window.location.href = this.activeReel.productUrl;
                    }
                },

                async fetchCart() {
                    try {
                        const res = await fetch('{{ url('/cart/data') }}', { credentials: 'same-origin' });
                        if (res.ok) {
                            this.cart = await res.json();
                        }
                    } catch (e) {
                        console.error('Failed to load cart', e);
                    }
                },

                async addToCart(variantId, quantity = 1, redirectToCheckout = false) {
                    try {
                        const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
                        const res = await fetch('{{ url('/cart/add') }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': token
                            },
                            body: JSON.stringify({ variant_id: variantId, quantity: quantity })
                        });
                        const data = await res.json();
                        if (res.ok && data.success) {
                            this.cart = data.cart;
                            if (typeof window.dhansreeTrackCartAdd === 'function') {
                                window.dhansreeTrackCartAdd(this.cart, variantId, quantity);
                            }
                            if (redirectToCheckout) {
                                window.location.href = '{{ url('/checkout') }}';
                                return;
                            }
                            this.cartDrawerOpen = true;
                        } else {
                            alert(data.message || 'Unable to add item to bag.');
                        }
                    } catch (e) {
                        console.error('Add to cart failed', e);
                    }
                },

                async buyNow(variantId, quantity = 1) {
                    await this.addToCart(variantId, quantity, true);
                },

                async updateCartQty(variantId, qty) {
                    try {
                        const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
                        const res = await fetch('{{ url('/cart/update') }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': token
                            },
                            body: JSON.stringify({ variant_id: variantId, quantity: qty })
                        });
                        const data = await res.json();
                        if (res.ok && data.success) {
                            this.cart = data.cart;
                        }
                    } catch (e) {
                        console.error('Update cart failed', e);
                    }
                },

                async removeCartItem(variantId) {
                    try {
                        const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
                        const res = await fetch('{{ url('/cart/remove') }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': token
                            },
                            body: JSON.stringify({ variant_id: variantId })
                        });
                        const data = await res.json();
                        if (res.ok && data.success) {
                            this.cart = data.cart;
                        }
                    } catch (e) {
                        console.error('Remove item failed', e);
                    }
                },

                async fetchWishlist() {
                    try {
                        const res = await fetch('{{ route('storefront.wishlist.ids') }}', { credentials: 'same-origin' });
                        if (res.ok) {
                            const data = await res.json();
                            this.wishlist = data.ids || [];
                            this.wishlistCount = data.count || 0;
                        }
                    } catch (e) {
                        console.error('Failed to load wishlist', e);
                    }
                },

                isInWishlist(productId) {
                    return this.wishlist.includes(Number(productId));
                },

                async toggleWishlist(productId) {
                    try {
                        const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
                        const res = await fetch('{{ route('storefront.wishlist.toggle') }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': token
                            },
                            body: JSON.stringify({ product_id: productId })
                        });
                        const data = await res.json();
                        if (res.ok && data.success) {
                            this.wishlist = data.ids || [];
                            this.wishlistCount = data.count || 0;
                            if (data.added && data.item && typeof window.dhansreeTrack === 'function') {
                                const itemPrice = Number(data.item.price || 0);
                                window.dhansreeTrack('add_to_wishlist', {
                                    content_name: data.item.name,
                                    content_ids: [data.item.id],
                                    content_type: 'product',
                                    value: itemPrice,
                                    currency: 'INR',
                                    contents: [{ id: data.item.id, quantity: 1, item_price: itemPrice }],
                                });
                            }
                        }
                    } catch (e) {
                        console.error('Wishlist toggle failed', e);
                    }
                },

                async _postNewsletter(email, consent, source) {
                    const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
                    const res = await fetch('{{ url('/newsletter/subscribe') }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': token
                        },
                        body: JSON.stringify({ email, consent, source })
                    });
                    const data = await res.json();
                    return { ok: res.ok && data.success, data };
                },

                async submitNewsletter() {
                    this.newsletterSubmitting = true;
                    this.newsletterError = null;
                    try {
                        const { ok, data } = await this._postNewsletter(this.newsletterEmail, this.newsletterConsent, 'POPUP');
                        if (ok) {
                            this.newsletterSuccess = true;
                            this.newsletterMessage = data.message;
                            this.newsletterCode = data.code || 'WELCOME50';
                            localStorage.setItem('dhansree_modal_dismissed', '1');
                        } else {
                            this.newsletterError = data.message || 'Please check your email address and consent.';
                        }
                    } catch (e) {
                        this.newsletterError = 'An error occurred. Please try again.';
                    } finally {
                        this.newsletterSubmitting = false;
                    }
                },

                async submitFooterNewsletter() {
                    this.footerNewsletterSubmitting = true;
                    this.footerNewsletterError = null;
                    try {
                        const { ok, data } = await this._postNewsletter(this.footerNewsletterEmail, true, 'FOOTER');
                        if (ok) {
                            this.footerNewsletterSuccess = true;
                            this.footerNewsletterMessage = data.message;
                            this.footerNewsletterCode = data.code || 'WELCOME50';
                        } else {
                            this.footerNewsletterError = data.message || 'Please enter a valid email address.';
                        }
                    } catch (e) {
                        this.footerNewsletterError = 'Unable to subscribe right now. Please try again.';
                    } finally {
                        this.footerNewsletterSubmitting = false;
                    }
                }
            };
        }

        window.dhansreeOpenReel = function(data) {
            window.dispatchEvent(new CustomEvent('open-dhansree-reel', { detail: data }));
        };
    </script>
</body>
</html>
