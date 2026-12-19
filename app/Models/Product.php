<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Product extends Model
{
    protected $table = 'products';
    protected $primaryKey = 'id';
    public $timestamps = true;

    protected $guarded = [];

    protected $casts = [
        'ranking' => 'integer',
        'shipping_fee_paise' => 'integer',
        'status' => \App\Enums\ProductStatus::class,
        'gst_rate_bps' => 'integer',
        'published_at' => 'datetime',
        'archived_at' => 'datetime',
        'version' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected $appends = [
        'primary_image_url',
        'formatted_price',
    ];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', \App\Enums\ProductStatus::ACTIVE);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id', 'id');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class, 'product_id', 'id')->orderBy('position');
    }

    public function productVariants(): HasMany
    {
        return $this->variants();
    }

    public function defaultVariant(): HasOne
    {
        return $this->hasOne(ProductVariant::class, 'product_id', 'id')->orderBy('position');
    }

    public function primaryVariant(): HasOne
    {
        return $this->hasOne(ProductVariant::class, 'product_id', 'id')->orderBy('position');
    }



    public function options(): HasMany
    {
        return $this->hasMany(ProductOption::class, 'product_id', 'id')->orderBy('position');
    }

    public function productOptions(): HasMany
    {
        return $this->options();
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class, 'product_id', 'id')
            ->where('is_amazon_main_image', false)
            ->orderBy('position');
    }

    public function productImages(): HasMany
    {
        return $this->images();
    }

    public function amazonImages(): HasMany
    {
        return $this->hasMany(ProductImage::class, 'product_id', 'id')
            ->where('is_amazon_main_image', true)
            ->orderBy('position');
    }

    public function allImages(): HasMany
    {
        return $this->hasMany(ProductImage::class, 'product_id', 'id')
            ->orderBy('is_amazon_main_image')
            ->orderBy('position');
    }

    public function primaryImage(): HasOne
    {
        return $this->hasOne(ProductImage::class, 'product_id', 'id')
            ->where('is_amazon_main_image', false)
            ->where('position', 0);
    }

    public function videos(): HasMany
    {
        return $this->hasMany(ProductVideo::class, 'product_id', 'id')->latest();
    }

    public function marketplaceSyncs(): HasMany
    {
        return $this->hasMany(MarketplaceProductSync::class, 'product_id', 'id');
    }

    public function getApprovedVideoAttribute(): ?ProductVideo
    {
        if ($this->relationLoaded('videos')) {
            return $this->videos->first(fn($v) => $v->status === 'completed' && $v->isApproved() && $v->is_primary)
                ?? $this->videos->first(fn($v) => $v->status === 'completed' && $v->isApproved());
        }
        return $this->videos()->where('status', 'completed')->approved()->where('is_primary', true)->latest('id')->first()
            ?? $this->videos()->where('status', 'completed')->approved()->latest('id')->first();
    }

    public function getApprovedVideoForColor(?string $colorName = null): ?ProductVideo
    {
        $allVideos = $this->relationLoaded('videos') ? $this->videos : $this->videos()->where('status', 'completed')->approved()->get();
        if ($allVideos->isEmpty()) {
            return null;
        }

        if (!empty($colorName)) {
            $colorOption = $this->options?->first(fn($o) => in_array(strtolower(trim($o->name ?? '')), ['color', 'colour', 'shade', 'rang', 'design', 'print', 'pattern', 'style'], true));
            $cVal = $colorOption?->values?->first(fn($v) => strcasecmp($v->value ?? '', $colorName) === 0);

            if ($cVal) {
                $colorVideo = $allVideos->first(function ($v) use ($cVal) {
                    return $v->status === 'completed' && $v->isApproved() && $v->isPinnedToOptionValue($cVal->id);
                });
                if ($colorVideo) {
                    return $colorVideo;
                }
            }
        }

        return $this->approved_video;
    }

    public function bestSellerPins(): HasMany
    {
        return $this->hasMany(BestSellerPin::class, 'product_id', 'id');
    }

    public function faqEntries(): HasMany
    {
        return $this->hasMany(FaqEntry::class, 'product_id', 'id');
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class, 'product_id', 'id');
    }

    public function productAttributes(): HasMany
    {
        return $this->hasMany(ProductAttribute::class, 'product_id', 'id');
    }

    public function productContents(): HasMany
    {
        return $this->hasMany(ProductContent::class, 'product_id', 'id');
    }

    public function productContent(): HasOne
    {
        return $this->hasOne(ProductContent::class, 'product_id', 'id');
    }

    public function productMarketplaceValues(): HasMany
    {
        return $this->hasMany(ProductMarketplaceValue::class, 'product_id', 'id');
    }

    public function productSalesEntries(): HasMany
    {
        return $this->hasMany(ProductSalesEntry::class, 'product_id', 'id');
    }

    public function productSalesStats(): HasMany
    {
        return $this->hasMany(ProductSalesStats::class, 'product_id', 'id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class, 'product_id', 'id');
    }

    public function approvedReviews(): HasMany
    {
        return $this->reviews()->where('status', \App\Enums\ReviewStatus::APPROVED);
    }

    public function wishlistItems(): HasMany
    {
        return $this->hasMany(WishlistItem::class, 'product_id', 'id');
    }

    public function getSkuAttribute(): ?string
    {
        return $this->defaultVariant?->sku ?? $this->variants->first()?->sku;
    }

    public function getPrimaryImageUrlAttribute(): ?string
    {
        $img = $this->primaryImage ?? $this->images->first();
        return $img?->url;
    }

    public function getMinPriceRupeesAttribute(): ?float
    {
        $live = $this->variants->whereNull('archived_at');
        $minPositive = $live->where('price_paise', '>', 0)->min('price_paise');
        if ($minPositive !== null) {
            return $minPositive / 100;
        }
        $min = $live->min('price_paise');
        return $min !== null ? $min / 100 : null;
    }

    public function getMaxPriceRupeesAttribute(): ?float
    {
        $max = $this->variants->whereNull('archived_at')->max('price_paise');
        return $max !== null ? $max / 100 : null;
    }

    public function getMrpRupeesAttribute(): ?float
    {
        $mrp = $this->variants->whereNull('archived_at')->max('mrp_paise');
        return $mrp !== null ? $mrp / 100 : null;
    }

    public function getFormattedPriceAttribute(): string
    {
        $min = $this->min_price_rupees;
        $max = $this->max_price_rupees;

        if ($min === null) {
            return '₹0';
        }

        $isAdmin = request()?->is('admin*') ?? false;

        if (!$isAdmin) {
            $store = StoreSettings::current();
            $minCalc = $store->calculateDiscountedPrice($min, $this->mrp_rupees);

            if ($min === $max || $max === null) {
                return $minCalc['formatted_price'];
            }

            $maxCalc = $store->calculateDiscountedPrice($max, $this->mrp_rupees);
            return $minCalc['formatted_price'] . ' - ' . $maxCalc['formatted_price'];
        }

        if ($min === $max || $max === null) {
            return '₹' . number_format($min, 0);
        }

        return '₹' . number_format($min, 0) . ' - ₹' . number_format($max, 0);
    }

    public function getFormattedMrpAttribute(): ?string
    {
        $mrp = $this->mrp_rupees;
        $price = $this->min_price_rupees;

        if ($mrp === null || $price === null) {
            return null;
        }

        $isAdmin = request()?->is('admin*') ?? false;

        if (!$isAdmin) {
            $store = StoreSettings::current();
            $calc = $store->calculateDiscountedPrice($price, $mrp);
            return $calc['formatted_mrp'];
        }

        if ($mrp > $price) {
            return '₹' . number_format($mrp, 0);
        }

        return null;
    }

    public function getDiscountPercentageAttribute(): ?int
    {
        $mrp = $this->mrp_rupees;
        $price = $this->min_price_rupees;

        if ($price === null) {
            return null;
        }

        $isAdmin = request()?->is('admin*') ?? false;

        if (!$isAdmin) {
            $store = StoreSettings::current();
            $calc = $store->calculateDiscountedPrice($price, $mrp);
            return $calc['discount_percentage'];
        }

        if ($mrp !== null && $mrp > $price) {
            return (int) round((($mrp - $price) / $mrp) * 100);
        }

        return null;
    }

    public function getResolvedCardShape(): string
    {
        if (!empty($this->card_shape)) {
            $shape = strtoupper(trim($this->card_shape));
            if (in_array($shape, ['SQUARE', '1:1', 'SQUARE (1:1)'], true)) {
                return 'SQUARE';
            }
            return 'PORTRAIT';
        }

        if ($this->category && !empty($this->category->card_shape)) {
            $catShape = strtoupper(trim($this->category->card_shape));
            if (in_array($catShape, ['SQUARE', '1:1'], true)) {
                return 'SQUARE';
            }
        }

        return 'PORTRAIT';
    }

    public function isSquareCard(): bool
    {
        return $this->getResolvedCardShape() === 'SQUARE';
    }

    public function isBedsheet(): bool
    {
        $catSlug = strtolower($this->category?->slug ?? '');
        if (in_array($catSlug, ['home-essentials', 'smart-gadgets', 'mobile-accessories', 'car-accessories', 'kitchen-essentials', 'home-and-lifestyle'], true)) {
            return false;
        }

        return str_contains($catSlug, 'bedsheet')
            || str_contains(strtolower($this->slug ?? ''), 'bedsheet')
            || str_contains(strtolower($this->name ?? ''), 'bedsheet');
    }

    public function getBedsheetSizeInfo(): ?array
    {
        if (!$this->isBedsheet()) {
            return null;
        }

        $text = strtolower($this->name . ' ' . $this->slug . ' ' . ($this->description ?? ''));
        $sizes = StoreSettings::current()->getBedsheetSizes();

        $normalize = function (array $arr): array {
            $arr['key'] = $arr['key'] ?? $arr['name'] ?? '';
            $arr['name'] = $arr['name'] ?? $arr['key'] ?? '';
            $arr['pillow'] = $arr['pillow'] ?? $arr['pillow_covers'] ?? '2 Pillow Covers (18 × 27 Inches)';
            $arr['description'] = $arr['description'] ?? $arr['mattress'] ?? 'Fits standard mattress with ample drape.';
            return $arr;
        };

        foreach ($sizes as $s) {
            $sizeKey = $s['key'] ?? $s['name'] ?? '';
            if ($sizeKey !== '') {
                $nameClean = str_replace(['x', 'X', ' ', '-'], '', strtolower($sizeKey));
                if (str_contains($text, strtolower($sizeKey)) || str_contains($text, $nameClean) || str_contains(str_replace([' ', '×', '*'], ['x', 'x', 'x'], $text), strtolower($sizeKey))) {
                    return $normalize($s);
                }
            }
            if (!empty($s['badge']) && str_contains($text, strtolower($s['badge']))) {
                return $normalize($s);
            }
        }

        if (str_contains($text, '120')) {
            $match120 = collect($sizes)->first(fn($s) => ($s['key'] ?? '') === '120x120');
            if ($match120) {
                return $normalize($match120);
            }
            return [
                'name' => '120x120',
                'key' => '120x120',
                'label' => 'Super Jumbo (120" × 120")',
                'badge' => 'Super Jumbo King',
                'description' => 'Fits thick mattresses up to 12 inches with ample drape.',
                'dimensions' => '120 × 120 Inches (305 × 305 cm)',
                'pillow' => '2 Pillow Covers (18 × 28 Inches)',
            ];
        }

        if (str_contains($text, '100x108') || str_contains($text, '100 x 108') || str_contains($text, '100')) {
            $matchKing = collect($sizes)->first(fn($s) => ($s['key'] ?? '') === '100x108' || str_contains(strtolower($s['label'] ?? ''), 'king'));
            if ($matchKing) {
                return $normalize($matchKing);
            }
            return [
                'name' => '100x108',
                'key' => '100x108',
                'label' => 'King Size (100" × 108")',
                'badge' => 'King Size 100" × 108"',
                'description' => 'Ideal for standard King mattresses (72 × 78 in).',
                'dimensions' => '100 × 108 Inches (254 × 274 cm)',
                'pillow' => '2 Pillow Covers (18 × 27 Inches)',
            ];
        }

        if (str_contains($text, '108x108') || str_contains($text, '108 x 108')) {
            $match108 = collect($sizes)->first(fn($s) => ($s['key'] ?? '') === '108x108');
            if ($match108) {
                return $normalize($match108);
            }
            return [
                'name' => '108x108',
                'key' => '108x108',
                'label' => 'King Size (108" × 108")',
                'badge' => 'King Size 108" × 108"',
                'description' => 'Ideal for standard King mattresses (72 × 78 in).',
                'dimensions' => '108 × 108 Inches (274 × 274 cm)',
                'pillow' => '2 Pillow Covers (18 × 28 Inches)',
            ];
        }

        if (str_contains($text, '108') || str_contains($text, 'king')) {
            $matchKing = collect($sizes)->first(fn($s) => in_array($s['key'] ?? '', ['100x108', '108x108'], true) || str_contains(strtolower($s['label'] ?? ''), 'king'));
            if ($matchKing) {
                return $normalize($matchKing);
            }
            return [
                'name' => '100x108',
                'key' => '100x108',
                'label' => 'King Size (100" × 108")',
                'badge' => 'King Size 100" × 108"',
                'description' => 'Ideal for standard King mattresses (72 × 78 in).',
                'dimensions' => '100 × 108 Inches (254 × 274 cm)',
                'pillow' => '2 Pillow Covers (18 × 27 Inches)',
            ];
        }

        if (str_contains($text, 'queen') || str_contains($text, '90')) {
            $matchQueen = collect($sizes)->first(fn($s) => ($s['key'] ?? '') === '90x100' || str_contains(strtolower($s['label'] ?? ''), 'queen'));
            if ($matchQueen) {
                return $normalize($matchQueen);
            }
            return [
                'name' => '90x100',
                'key' => '90x100',
                'label' => 'Queen Size (90" × 100")',
                'badge' => 'Queen Size',
                'description' => 'Standard Queen bed fit (60 × 78 in).',
                'dimensions' => '90 × 100 Inches (228 × 254 cm)',
                'pillow' => '2 Pillow Covers (18 × 28 Inches)',
            ];
        }

        return null;
    }
}

