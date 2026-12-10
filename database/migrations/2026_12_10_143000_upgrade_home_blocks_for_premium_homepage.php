<?php

declare(strict_types=1);

use App\Enums\HomeBlockType;
use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\HomeBlock;
use App\Models\HomeBlockItem;
use App\Models\Product;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('home_blocks')) {
            return;
        }

        // Convert ENUM type to flexible VARCHAR(60) so new sections never hit SQL truncation
        try {
            DB::statement('ALTER TABLE home_blocks MODIFY COLUMN type VARCHAR(60) NOT NULL');
        } catch (\Throwable $e) {
        }

        // Drop legacy unique index on image_storage_key so admins can reuse images across cards safely
        if (Schema::hasTable('home_block_items')) {
            try {
                DB::statement('ALTER TABLE home_block_items DROP INDEX home_block_items_image_storage_key_key');
            } catch (\Throwable $e) {
            }
        }

        // Helper to resolve nth active product image for a category slug
        $resolveCatImg = static function (string $slug, int $offset = 0): ?string {
            try {
                $cat = Category::where('slug', $slug)->first();
                if (!$cat) {
                    return null;
                }
                $prods = Product::with('primaryImage')
                    ->where('status', ProductStatus::ACTIVE)
                    ->where('category_id', $cat->id)
                    ->orderBy('ranking')
                    ->orderByDesc('id')
                    ->take(5)
                    ->get();
                $prod = $prods->get($offset) ?? $prods->first();
                return $prod?->primaryImage?->storage_key ?: $prod?->primary_image_url;
            } catch (\Throwable $e) {
                return null;
            }
        };

        // 1. PROMO_CAROUSEL -> Position 0, Visible
        $carousel = HomeBlock::where('type', HomeBlockType::PROMO_CAROUSEL)->first();
        if ($carousel) {
            $carousel->update(['position' => 0, 'is_visible' => true]);
        } else {
            HomeBlock::create([
                'type' => HomeBlockType::PROMO_CAROUSEL,
                'position' => 0,
                'is_visible' => true,
                'heading' => 'Hero Banner Carousel',
            ]);
        }

        // 2. STORY_RAIL -> Position 1, Visible
        $storyBlock = HomeBlock::firstOrCreate(
            ['type' => HomeBlockType::STORY_RAIL],
            [
                'position' => 1,
                'is_visible' => true,
                'eyebrow' => 'Browse By Collection',
                'heading' => 'Trending Silhouettes',
                'layout_width' => 'FULL',
            ]
        );
        $storyBlock->update(['position' => 1, 'is_visible' => true]);

        if (Schema::hasTable('home_block_items') && $storyBlock->homeBlockItems()->count() < 4) {
            $storyBlock->homeBlockItems()->delete();
            $storySeeds = [
                ['label' => 'New Arrivals', 'link_path' => '/women-fashion', 'img' => $resolveCatImg('women-suit-set', 0) ?? $resolveCatImg('kurta-set', 0)],
                ['label' => 'Anarkali Suits', 'link_path' => '/anarkali-kurta-sets', 'img' => $resolveCatImg('anarkali-kurta-sets', 0)],
                ['label' => 'Farshi Suit Sets', 'link_path' => '/women-suit-set', 'img' => $resolveCatImg('women-suit-set', 1) ?? $resolveCatImg('women-suit-set', 0)],
                ['label' => 'Kurta Sets', 'link_path' => '/kurta-set', 'img' => $resolveCatImg('kurta-set', 0)],
                ['label' => 'Co-ord Sets', 'link_path' => '/women-two-piece-sets-co-ord', 'img' => $resolveCatImg('women-two-piece-sets-co-ord', 0)],
                ['label' => 'Ajrakh & Mirror', 'link_path' => '/anarkali-kurta-sets', 'img' => $resolveCatImg('anarkali-kurta-sets', 1) ?? $resolveCatImg('anarkali-kurta-sets', 0)],
                ['label' => 'Jaipuri Bedsheets', 'link_path' => '/jaipuri-bedsheets', 'img' => '/images/bedsheets/sanganeri_indigo.webp'],
                ['label' => 'Shop Reels ✨', 'link_path' => '/instragram', 'img' => $resolveCatImg('women-suit-set', 2) ?? '/images/bedsheets/jaipur_pink.webp'],
            ];
            foreach ($storySeeds as $i => $s) {
                HomeBlockItem::create([
                    'block_id' => $storyBlock->id,
                    'position' => $i,
                    'label' => $s['label'],
                    'link_path' => $s['link_path'],
                    'image_storage_key' => $s['img'],
                    'image_alt_text' => $s['label'],
                ]);
            }
        }

        // 3. FEATURES (Luxury Promise USP Strip) -> Position 2, Visible
        $featuresBlock = HomeBlock::firstOrCreate(
            ['type' => HomeBlockType::FEATURES],
            [
                'position' => 2,
                'is_visible' => true,
                'heading' => 'Why Shop With Dhansree',
                'layout_width' => 'FULL',
            ]
        );
        $featuresBlock->update(['position' => 2, 'is_visible' => true]);

        if (Schema::hasTable('home_block_items')) {
            $existingFeatureLabels = $featuresBlock->homeBlockItems()->pluck('label')->all();
            if (empty($existingFeatureLabels) || in_array('Curated, not crowded', $existingFeatureLabels, true)) {
                $featuresBlock->homeBlockItems()->delete();
                $uspSeeds = [
                    ['icon' => '🪡', 'label' => 'Pure 60×60 Jaipur Cotton', 'body' => 'Breathable skin-friendly handloom fabrics'],
                    ['icon' => '🚚', 'label' => 'Free Pan-India Shipping', 'body' => 'Express dispatch from Jaipur atelier'],
                    ['icon' => '💵', 'label' => 'COD & Secure Razorpay', 'body' => 'Pay via Cash on Delivery, UPI, or Card'],
                    ['icon' => '✨', 'label' => 'Easy 7-Day Exchanges', 'body' => 'Hassle-free sizing & dedicated WhatsApp help'],
                ];
                foreach ($uspSeeds as $i => $u) {
                    HomeBlockItem::create([
                        'block_id' => $featuresBlock->id,
                        'position' => $i,
                        'icon' => $u['icon'],
                        'label' => $u['label'],
                        'body' => $u['body'],
                    ]);
                }
            }
        }

        // 4. PRODUCT_RAIL (Curated New Arrivals Tabs) -> Position 3, Visible
        $railBlock = HomeBlock::where('type', HomeBlockType::PRODUCT_RAIL)->first();
        if ($railBlock) {
            $railBlock->update([
                'position' => 3,
                'is_visible' => true,
                'eyebrow' => $railBlock->eyebrow ?: 'Fresh From Our Jaipur Atelier',
                'heading' => $railBlock->heading ?: 'Curated New Arrivals',
                'primary_label' => $railBlock->primary_label ?: 'View All Collections',
                'primary_path' => $railBlock->primary_path ?: '/women-fashion',
                'rail_size' => $railBlock->rail_size ?: 15,
            ]);
        } else {
            HomeBlock::create([
                'type' => HomeBlockType::PRODUCT_RAIL,
                'position' => 3,
                'is_visible' => true,
                'eyebrow' => 'Fresh From Our Jaipur Atelier',
                'heading' => 'Curated New Arrivals',
                'primary_label' => 'View All Collections',
                'primary_path' => '/women-fashion',
                'rail_size' => 15,
            ]);
        }

        // 5. CRAFT_GRID (Shop By Iconic Print) -> Position 4, Visible
        $craftBlock = HomeBlock::firstOrCreate(
            ['type' => HomeBlockType::CRAFT_GRID],
            [
                'position' => 4,
                'is_visible' => true,
                'eyebrow' => 'Rajasthani Heritage Craftsmanship',
                'heading' => 'Shop By Iconic Print',
                'primary_label' => 'Explore Heritage Prints',
                'primary_path' => '/jaipuri-bedsheets',
                'layout_width' => 'FULL',
            ]
        );
        $craftBlock->update(['position' => 4, 'is_visible' => true]);

        if (Schema::hasTable('home_block_items') && $craftBlock->homeBlockItems()->count() === 0) {
            $craftSeeds = [
                ['icon' => 'Handblock Heritage', 'label' => 'Sanganeri Indigo', 'body' => 'Explore Print', 'link_path' => '/jaipuri-bedsheets', 'img' => '/images/bedsheets/sanganeri_indigo.webp'],
                ['icon' => 'Earthy Dabu Craft', 'label' => 'Bagru Maroon', 'body' => 'Explore Print', 'link_path' => '/jaipuri-bedsheets', 'img' => '/images/bedsheets/bagru_maroon.webp'],
                ['icon' => 'Pink City Motifs', 'label' => 'Jaipur Floral Pink', 'body' => 'Explore Print', 'link_path' => '/jaipuri-bedsheets', 'img' => '/images/bedsheets/jaipur_pink.webp'],
                ['icon' => 'Royal Architecture', 'label' => 'Mughal Gold Boota', 'body' => 'Explore Print', 'link_path' => '/jaipuri-bedsheets', 'img' => '/images/bedsheets/mughal_gold.webp'],
            ];
            foreach ($craftSeeds as $i => $c) {
                HomeBlockItem::create([
                    'block_id' => $craftBlock->id,
                    'position' => $i,
                    'icon' => $c['icon'],
                    'label' => $c['label'],
                    'body' => $c['body'],
                    'link_path' => $c['link_path'],
                    'image_storage_key' => $c['img'],
                    'image_alt_text' => $c['label'],
                ]);
            }
        }

        // 6. BEDSHEETS_SPOTLIGHT -> Position 5, Visible
        $bedsheetBlock = HomeBlock::firstOrCreate(
            ['type' => HomeBlockType::BEDSHEETS_SPOTLIGHT],
            [
                'position' => 5,
                'is_visible' => true,
                'eyebrow' => 'Home & Living Atelier',
                'heading' => 'Jaipuri Handcrafted Cotton Bedsheets',
                'body' => 'Transform your sanctuary with extra-generous Super Jumbo (120×120 in) and King Size (100×108 in) 100% pure cotton weaves printed in traditional Sanganeri & Phookali motifs.',
                'primary_label' => 'Shop All Bedsheets',
                'primary_path' => '/jaipuri-bedsheets',
                'image_storage_key' => '/images/bedsheets/banner.webp',
                'image_alt_text' => 'Jaipuri Pure Cotton Bedsheets Collection',
                'layout_width' => 'FULL',
            ]
        );
        $bedsheetBlock->update(['position' => 5, 'is_visible' => true]);

        // 7. INSTAGRAM (Watch in Motion Video Reels) -> Position 6, Visible
        $instaBlock = HomeBlock::firstOrCreate(
            ['type' => HomeBlockType::INSTAGRAM],
            [
                'position' => 6,
                'is_visible' => true,
                'eyebrow' => 'See The Drape & Flow Live',
                'heading' => 'Watch in Motion',
                'body' => 'Tap any reel to see real fabric movement, intricate motifs & shop the exact look.',
                'primary_label' => 'View All Reels',
                'primary_path' => '/instragram',
                'layout_width' => 'FULL',
            ]
        );
        $instaBlock->update(['position' => 6, 'is_visible' => true]);

        // 8. OCCASION_GRID (Shop By Occasion) -> Position 7, Visible
        $occasionBlock = HomeBlock::firstOrCreate(
            ['type' => HomeBlockType::OCCASION_GRID],
            [
                'position' => 7,
                'is_visible' => true,
                'eyebrow' => 'Styled For Every Moment',
                'heading' => 'Shop By Occasion',
                'layout_width' => 'FULL',
            ]
        );
        $occasionBlock->update(['position' => 7, 'is_visible' => true]);

        if (Schema::hasTable('home_block_items') && $occasionBlock->homeBlockItems()->count() === 0) {
            $occasionSeeds = [
                [
                    'icon' => 'Celebrations & Puja',
                    'label' => 'Festive & Wedding Glow',
                    'body' => 'Heavy mirror work, flared gheras & gossamer mulmul dupattas.',
                    'link_path' => '/anarkali-kurta-sets',
                    'img' => $resolveCatImg('anarkali-kurta-sets') ?? $resolveCatImg('women-suit-set'),
                ],
                [
                    'icon' => 'Daily & Workwear',
                    'label' => 'Everyday Pure Cotton',
                    'body' => 'Tailored straight kurtas crafted from cool 60×60 pure cotton.',
                    'link_path' => '/women-suit-set',
                    'img' => $resolveCatImg('women-suit-set') ?? $resolveCatImg('kurta-set'),
                ],
                [
                    'icon' => 'Brunches & Travel',
                    'label' => 'Modern Co-ord & Jacket',
                    'body' => 'Appliqué jackets & flattering palazzos made to move effortlessly.',
                    'link_path' => '/women-two-piece-sets-co-ord',
                    'img' => $resolveCatImg('women-two-piece-sets-co-ord') ?? $resolveCatImg('kurta-set'),
                ],
            ];
            foreach ($occasionSeeds as $i => $o) {
                HomeBlockItem::create([
                    'block_id' => $occasionBlock->id,
                    'position' => $i,
                    'icon' => $o['icon'],
                    'label' => $o['label'],
                    'body' => $o['body'],
                    'link_path' => $o['link_path'],
                    'image_storage_key' => $o['img'],
                    'image_alt_text' => $o['label'],
                ]);
            }
        }

        // 9. REVIEWS_GRID (Voices of Dhansree Women) -> Position 8, Visible
        $reviewsBlock = HomeBlock::firstOrCreate(
            ['type' => HomeBlockType::REVIEWS_GRID],
            [
                'position' => 8,
                'is_visible' => true,
                'eyebrow' => '4.8 ★ Loved Across India',
                'heading' => 'Voices of Dhansree Women',
                'layout_width' => 'FULL',
            ]
        );
        $reviewsBlock->update(['position' => 8, 'is_visible' => true]);

        // 10. NEWSLETTER -> Position 9, Visible
        $newsletterBlock = HomeBlock::firstOrCreate(
            ['type' => HomeBlockType::NEWSLETTER],
            [
                'position' => 9,
                'is_visible' => true,
                'eyebrow' => 'Join the Dhansree Family',
                'heading' => 'Unlock Early Access & Festive Previews',
                'body' => 'Subscribe for private launches, restock alerts, and instant ₹50 off your first order.',
                'primary_label' => 'Subscribe & Claim',
                'layout_width' => 'FULL',
            ]
        );
        $newsletterBlock->update(['position' => 9, 'is_visible' => true]);

        // Move legacy HERO / TILE_GRID / PROMO_BANNER below & hide so homepage presents the clean new sequence (Admin can re-enable anytime)
        $legacyPos = 10;
        foreach (HomeBlock::whereIn('type', [HomeBlockType::HERO, HomeBlockType::TILE_GRID, HomeBlockType::PROMO_BANNER])->orderBy('position')->get() as $legacy) {
            $legacy->update([
                'position' => $legacyPos++,
                'is_visible' => false,
            ]);
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('home_blocks')) {
            return;
        }

        HomeBlock::whereIn('type', [
            HomeBlockType::STORY_RAIL,
            HomeBlockType::CRAFT_GRID,
            HomeBlockType::BEDSHEETS_SPOTLIGHT,
            HomeBlockType::OCCASION_GRID,
            HomeBlockType::REVIEWS_GRID,
            HomeBlockType::NEWSLETTER,
        ])->delete();
    }
};
