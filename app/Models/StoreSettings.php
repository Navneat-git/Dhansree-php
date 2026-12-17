<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StoreSettings extends Model
{
    protected $table = 'store_settings';
    protected $primaryKey = 'id';
    public $timestamps = true;

    protected $guarded = [];

    protected $casts = [
        'gst_registration_type' => \App\Enums\GstRegistrationType::class,
        'prices_include_tax' => 'boolean',
        'default_gst_rate_bps' => 'integer',
        'whatsapp_enabled' => 'boolean',
        'cod_enabled' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'cod_max_order_paise' => 'integer',
        'cod_min_order_paise' => 'integer',
        'free_shipping_threshold_paise' => 'integer',
        'shipping_flat_rate_paise' => 'integer',
        'bedsheet_shipping_fee_paise' => 'integer',
        'bedsheet_free_shipping_threshold_paise' => 'integer',
        'razorpay_enabled' => 'boolean',
        'package_breadth_cm' => 'integer',
        'package_height_cm' => 'integer',
        'package_length_cm' => 'integer',
        'packaging_weight_grams' => 'integer',
        'shipping_mode' => \App\Enums\ShippingMode::class,
        'shipping_rate_rule' => \App\Enums\ShippingRateRule::class,
        'shiprocket_enabled' => 'boolean',
        'delivery_estimate_enabled' => 'boolean',
        'faq_help_enabled' => 'boolean',
        'newsletter_enabled' => 'boolean',
        'newsletter_min_order_paise' => 'integer',
        'newsletter_popup_enabled' => 'boolean',
        'announcement_bar_enabled' => 'boolean',
        'jewellery_section_enabled' => 'boolean',
        'bedsheet_sizes' => 'array',
        'google_automated_discounts_enabled' => 'boolean',
        'google_min_shipping_addon_paise' => 'integer',
        'google_min_margin_multiplier' => 'float',
        'google_min_profit_paise' => 'integer',
        'google_max_extra_discount_pct' => 'float',
    ];

    public static function current(): self
    {
        return static::findOr(1, function () {
            return static::first() ?? new static(['id' => 1]);
        });
    }

    public function isJewelleryEnabled(): bool
    {
        return (bool) ($this->jewellery_section_enabled ?? false);
    }

    public function getFeaturedCouponCodeAttribute(): string
    {
        return !empty($this->attributes['featured_coupon_code'])
            ? $this->attributes['featured_coupon_code']
            : 'FESTIVE10';
    }

    protected static ?\App\Models\Coupon $cachedDefaultCoupon = null;
    protected static bool $couponResolved = false;

    public static function clearCouponCache(): void
    {
        static::$cachedDefaultCoupon = null;
        static::$couponResolved = false;
    }

    public function getDefaultCoupon(): ?\App\Models\Coupon
    {
        if (static::$couponResolved) {
            return static::$cachedDefaultCoupon;
        }

        $code = strtoupper(trim((string) $this->featured_coupon_code));
        if ($code === '') {
            static::$couponResolved = true;
            static::$cachedDefaultCoupon = null;
            return null;
        }

        $coupon = \App\Models\Coupon::where('code', $code)
            ->where('is_active', true)
            ->first();

        if (!$coupon) {
            static::$couponResolved = true;
            static::$cachedDefaultCoupon = null;
            return null;
        }

        $now = now();
        if ($coupon->starts_at && $now->lt($coupon->starts_at)) {
            static::$couponResolved = true;
            static::$cachedDefaultCoupon = null;
            return null;
        }
        if ($coupon->expires_at && $now->gt($coupon->expires_at)) {
            static::$couponResolved = true;
            static::$cachedDefaultCoupon = null;
            return null;
        }
        if ($coupon->usage_limit !== null && $coupon->times_redeemed >= $coupon->usage_limit) {
            static::$couponResolved = true;
            static::$cachedDefaultCoupon = null;
            return null;
        }

        static::$couponResolved = true;
        static::$cachedDefaultCoupon = $coupon;
        return $coupon;
    }

    /**
     * Get configured or default bedsheet size filter dimensions.
     *
     * @return array<int, array{
     *     key: string,
     *     label: string,
     *     badge: string,
     *     dimensions: string,
     *     bed_size: string,
     *     mattress: string,
     *     pillow_covers: string,
     *     price_hint?: string
     * }>
     */
    public function getBedsheetSizes(): array
    {
        $raw = $this->bedsheet_sizes;
        if (!empty($raw)) {
            $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
            if (is_array($decoded) && !empty($decoded)) {
                return array_map(function ($s) {
                    if (($s['key'] ?? '') === '108x108') {
                        $s['key'] = '100x108';
                        $s['label'] = str_replace('108" × 108"', '100" × 108"', $s['label'] ?? 'King (100" × 108")');
                        $s['badge'] = str_replace('108" × 108"', '100" × 108"', $s['badge'] ?? 'King Size 100" × 108"');
                        $s['dimensions'] = '100" × 108" (254 × 274 cm)';
                        if (empty($s['price_hint']) || $s['price_hint'] === '₹799') {
                            $s['price_hint'] = '₹1,299';
                        }
                    }
                    return $s;
                }, $decoded);
            }
        }

        return [
            [
                'key' => '120x120',
                'label' => 'Super Jumbo (120" × 120")',
                'badge' => 'Super Jumbo King',
                'dimensions' => '120" × 120" (305 × 305 cm)',
                'bed_size' => '6.5×6.5 ft, 7×7 ft Super King Bed',
                'mattress' => 'Up to 10–12 inches deep',
                'pillow_covers' => '18" × 27" (46 × 69 cm)',
                'pillow' => '2 Pillow Covers (18 × 27 Inches)',
                'price_hint' => '₹1,599',
            ],
            [
                'key' => '100x108',
                'label' => 'King (100" × 108")',
                'badge' => 'King Size',
                'dimensions' => '100" × 108" (254 × 274 cm)',
                'bed_size' => '6×6 ft, 6×6.5 ft King Bed',
                'mattress' => 'Up to 8–10 inches deep',
                'pillow_covers' => '18" × 27" (46 × 69 cm)',
                'pillow' => '2 Pillow Covers (18 × 27 Inches)',
                'price_hint' => '₹1,299',
            ],
            [
                'key' => '90x100',
                'label' => 'Queen (90" × 100")',
                'badge' => 'Queen Size',
                'dimensions' => '90" × 100" (228 × 254 cm)',
                'bed_size' => '5×6 ft, 5×6.5 ft Queen Bed',
                'mattress' => 'Up to 6–8 inches deep',
                'pillow_covers' => '18" × 27" (46 × 69 cm)',
                'pillow' => '2 Pillow Covers (18 × 27 Inches)',
                'price_hint' => '₹699',
            ],
        ];
    }

    /**
     * Calculate discounted price, formatted prices, and total discount percentage for storefront display.
     *
     * @return array{
     *     discounted_price: float,
     *     formatted_price: string,
     *     mrp: float|null,
     *     formatted_mrp: string|null,
     *     discount_percentage: int|null,
     *     coupon: \App\Models\Coupon|null
     * }
     */
    public function calculateDiscountedPrice(float|int $sellingPriceRupees, ?float $mrpRupees = null): array
    {
        $sellingPriceRupees = (float) $sellingPriceRupees;
        $mrpRupees = ($mrpRupees !== null && $mrpRupees > 0) ? (float) $mrpRupees : null;

        $coupon = $this->getDefaultCoupon();

        if (!$coupon || $sellingPriceRupees <= 0) {
            $discountPct = ($mrpRupees !== null && $mrpRupees > $sellingPriceRupees)
                ? (int) round((($mrpRupees - $sellingPriceRupees) / $mrpRupees) * 100)
                : null;

            return [
                'discounted_price' => $sellingPriceRupees,
                'formatted_price' => $sellingPriceRupees > 0 ? '₹' . number_format($sellingPriceRupees, 0) : '₹0',
                'mrp' => $mrpRupees,
                'formatted_mrp' => ($mrpRupees !== null && $mrpRupees > $sellingPriceRupees) ? '₹' . number_format($mrpRupees, 0) : null,
                'discount_percentage' => $discountPct,
                'coupon' => null,
            ];
        }

        $discountAmount = 0.0;
        if ($coupon->type === \App\Enums\CouponType::PERCENTAGE) {
            // value is in basis points: e.g. 1000 = 10%
            $pct = (float) $coupon->value / 10000;
            $discountAmount = $sellingPriceRupees * $pct;
        } elseif ($coupon->type === \App\Enums\CouponType::FIXED_AMOUNT) {
            $discountAmount = (float) $coupon->value / 100;
        }

        $discountedPrice = max(1.0, round($sellingPriceRupees - $discountAmount));
        $effectiveMrp = ($mrpRupees !== null && $mrpRupees > $discountedPrice) ? $mrpRupees : null;
        $totalDiscountPct = ($effectiveMrp !== null && $effectiveMrp > 0)
            ? (int) round((($effectiveMrp - $discountedPrice) / $effectiveMrp) * 100)
            : ($coupon->type === \App\Enums\CouponType::PERCENTAGE ? (int) round($coupon->value / 100) : null);

        return [
            'discounted_price' => $discountedPrice,
            'formatted_price' => '₹' . number_format($discountedPrice, 0),
            'mrp' => $mrpRupees,
            'formatted_mrp' => ($mrpRupees !== null && $mrpRupees > $discountedPrice) ? '₹' . number_format($mrpRupees, 0) : null,
            'discount_percentage' => $totalDiscountPct,
            'coupon' => $coupon,
        ];
    }

    public function getPaymentStripUrlAttribute(): ?string
    {
        if (!$this->payment_strip_storage_key) {
            return null;
        }

        if (str_starts_with($this->payment_strip_storage_key, 'http://') || str_starts_with($this->payment_strip_storage_key, 'https://')) {
            return $this->payment_strip_storage_key;
        }

        $base = config('store.media_base_url');
        if ($base) {
            $key = ltrim($this->payment_strip_storage_key, '/');
            if (str_ends_with($base, '/ds-web') && str_starts_with($key, 'ds-web/')) {
                $key = substr($key, 7);
            }
            return rtrim($base, '/') . '/' . ltrim($key, '/');
        }

        return asset('storage/media/' . ltrim($this->payment_strip_storage_key, '/'));
    }

    public function homeHeroProduct(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Product::class, 'home_hero_product_id', 'id');
    }

    public function smartLivingPromoProduct(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Product::class, 'smart_living_promo_product_id', 'id');
    }

    /**
     * Get human-readable active discount text based on default coupon (e.g. "Extra 15% OFF", "15% OFF").
     */
    public function getActiveDiscountText(bool $prefix = true): string
    {
        $coupon = $this->getDefaultCoupon();
        if (!$coupon) {
            return $prefix ? 'Extra 10% OFF' : '10% OFF';
        }

        $isPct = ($coupon->type instanceof \App\Enums\CouponType)
            ? $coupon->type === \App\Enums\CouponType::PERCENTAGE
            : strtoupper((string) $coupon->type) === 'PERCENTAGE';
        $v = (float) $coupon->value;
        $val = ($isPct && $v > 100) ? ($v / 100) : (($v >= 100 && !$isPct) ? ($v / 100) : $v);
        $valStr = rtrim(rtrim(number_format($val, 2), '0'), '.');

        if ($isPct) {
            return $prefix ? "Extra {$valStr}% OFF" : "{$valStr}% OFF";
        }

        return $prefix ? "Flat ₹{$valStr} OFF" : "₹{$valStr} OFF";
    }

    /**
     * Get the list of running announcement bar messages.
     *
     * @return array<int, string>
     */
    public function getAnnouncementMessages(): array
    {
        $raw = $this->announcement_bar_messages ?? null;
        if (!empty($raw)) {
            if (is_array($raw)) {
                $lines = $raw;
            } else {
                $decoded = json_decode((string) $raw, true);
                if (is_array($decoded)) {
                    $lines = $decoded;
                } else {
                    $lines = preg_split('/\r\n|\r|\n/', (string) $raw);
                }
            }

            $messages = array_values(array_filter(array_map('trim', (array) $lines)));
            if (!empty($messages)) {
                return $messages;
            }
        }

        return [
            '🏷️ Special Offer: {discount} on Every Purchase | Use Code: {coupon}',
            '✨ Free Express Delivery on all orders above ₹999',
            '📦 Cash on Delivery (COD) Available Across India',
            '🌸 100% Pure Breathable Fabrics Handcrafted by Artisans',
        ];
    }

    /**
     * Resolve dynamic tokens {discount} and {coupon} in plain text.
     */
    public function formatAnnouncementMessage(?string $message): string
    {
        if ($message === null || $message === '') {
            return '';
        }

        $discount = $this->getActiveDiscountText(true);
        $code = $this->featured_coupon_code;

        return str_replace(
            ['{discount}', '{coupon}'],
            [$discount, $code],
            $message
        );
    }

    /**
     * Resolve dynamic tokens {discount} and {coupon} into styled HTML for storefront continuous marquee.
     */
    public function formatAnnouncementMessageHtml(string $message): string
    {
        $discount = '<strong>' . htmlspecialchars($this->getActiveDiscountText(true)) . '</strong>';
        $code = '<span class="bg-gold-500/20 px-1.5 py-0.5 rounded text-gold-300 font-bold border border-gold-400/40">'
            . htmlspecialchars($this->featured_coupon_code)
            . '</span>';

        return str_replace(
            ['{discount}', '{coupon}'],
            [$discount, $code],
            htmlspecialchars($message, ENT_NOQUOTES)
        );
    }

    /**
     * Compute Google Merchant Center Automated Discounts values (`cost_of_goods_sold` & `auto_pricing_min_price`).
     * Enforces:
     * 1. Minimum floor = max((Cost + Shipping Add-on ₹80) * Margin 1.3x, Cost + Min Profit ₹200)
     * 2. Optional max extra discount cap % below active sale price
     * 3. Google Merchant Center bounds: both COGS and min price must be 5% to 95% lower than current price, and min price >= COGS.
     *
     * @return array{cogs: ?float, min_price: ?float}
     */
    public function computeGoogleAutomatedPricing(float $costRupees, float $salePriceRupees): array
    {
        $enabled = $this->google_automated_discounts_enabled ?? true;
        if (!$enabled || $costRupees <= 0 || $salePriceRupees <= 0) {
            return ['cogs' => null, 'min_price' => null];
        }

        $shippingAddon = max(0.0, (float) (($this->google_min_shipping_addon_paise ?? 8000) / 100));
        $minMarginMultiplier = max(1.0, (float) ($this->google_min_margin_multiplier ?? 1.30));
        $minProfitRupees = max(0.0, (float) (($this->google_min_profit_paise ?? 20000) / 100));
        $maxExtraDiscountPct = $this->google_max_extra_discount_pct !== null
            ? (float) $this->google_max_extra_discount_pct
            : null;

        $floorByShippingMargin = ceil(($costRupees + $shippingAddon) * $minMarginMultiplier);
        $floorByProfit = ceil($costRupees + $minProfitRupees);
        $minPrice = max($floorByShippingMargin, $floorByProfit);

        if ($maxExtraDiscountPct !== null && $maxExtraDiscountPct > 0 && $maxExtraDiscountPct < 95) {
            $floorByDiscountCap = ceil($salePriceRupees * (1 - ($maxExtraDiscountPct / 100)));
            $minPrice = max($minPrice, $floorByDiscountCap);
        }

        // Google validation rule: value must be 5% to 95% lower than the product's current price
        $minAllowed = max($costRupees, round($salePriceRupees * 0.05, 2));
        $maxAllowed = floor($salePriceRupees * 0.95 * 100) / 100;

        $cogsValid = ($costRupees >= round($salePriceRupees * 0.05, 2) && $costRupees <= $maxAllowed);
        $cogsOut = $cogsValid ? round($costRupees, 2) : null;

        $minPriceValid = ($cogsOut !== null && $minPrice >= $minAllowed && $minPrice <= $maxAllowed && $minPrice > 0);
        $minPriceOut = $minPriceValid ? round($minPrice, 2) : null;

        return [
            'cogs' => $cogsOut,
            'min_price' => $minPriceOut,
        ];
    }
}
