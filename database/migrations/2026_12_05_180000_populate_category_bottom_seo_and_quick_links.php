<?php

declare(strict_types=1);

use App\Models\Category;
use App\Models\CategoryContent;
use App\Models\FaqEntry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Populate bottom SEO headings, curated copy, and category FAQ defaults across mega-menu categories.
     */
    public function up(): void
    {
        if (!Schema::hasTable('categories') || !Schema::hasTable('category_content')) {
            return;
        }

        $categorySeoCopy = [
            'women-fashion' => [
                'description' => "Discover Dhansree Trends' signature Women's Ethnic Wear collection crafted in breathable pure cotton, muslin, and festive blends. Shop everyday kurta sets, tailored two-piece co-ords, regal anarkalis, and dupatta suit sets with fast shipping and Cash on Delivery across India.",
                'heading' => "Shop Pure Cotton Women's Ethnic Wear Online — Dhansree Trends",
                'body' => "At Dhansree Trends, every ethnic silhouette blends Jaipur craftsmanship with effortless modern wearability. Explore breathable 100% pure cotton kurta sets for workdays, comfortable printed co-ord sets for travel, flared Anarkali ensembles for family celebrations, and classic 3-piece suit sets paired with mulmul or chiffon dupattas.\n\nAll apparel is stitched in thoughtful Indian sizing (M to 3XL) with colorfast dyes, pre-shrunk fabrics, Cash on Delivery (COD) across 19,000+ pin codes, and free express shipping on orders above ₹999.",
            ],
            'kurta-set' => [
                'heading' => 'Handcrafted Pure Cotton Kurta Sets for Daily Elegance & Office Wear',
                'body' => "Upgrade your everyday ethnic wardrobe with Dhansree Trends' curated range of Women Kurta Sets. Tailored from soft, skin-friendly pure cotton and cambric weaves, our kurta and trouser sets keep you cool and confident through office hours, brunch plans, and festive get-togethers.\n\nPair subtle handblock motifs, paisley prints, and delicate lace detailing with minimalist jhumkas or mojris. Available in versatile sizes with easy 7-day exchanges and Cash on Delivery nationwide.",
            ],
            'women-two-piece-sets-co-ord' => [
                'heading' => 'Effortless Women Two-Piece Co-ord Sets in Pure Cotton',
                'body' => "Designed for modern women who value both comfort and polished structure, Dhansree Trends Co-ord Sets pair relaxed printed tunics or straight kurtis with coordinated straight pants or palazzos.\n\nCrafted from breathable natural cotton with vibrant prints and colorfast finishes, these ready-to-wear sets transition effortlessly from work-from-home days to weekend travel and casual gatherings.",
            ],
            'women-suit-set' => [
                'heading' => '3-Piece Women Suit Sets with Dupatta — Festive & Everyday Grace',
                'body' => "Celebrate timeless Indian craftsmanship with our collection of 3-piece Women Suit Sets featuring intricately patterned kurtas, coordinated bottoms, and lightweight printed or embroidered dupattas.\n\nWhether you are dressing for a festive puja, family dinner, or office celebration, our pure cotton and festive-blend suit sets offer rich drape, breathable comfort, and direct-to-consumer value with COD and fast dispatch.",
            ],
            'anarkali-kurta-sets' => [
                'heading' => 'Flared Anarkali Kurta Sets with Mulmul & Printed Dupattas',
                'body' => "Embrace graceful movement and heritage Jaipur artistry with Dhansree Trends Anarkali Kurta Sets. Featuring flattering flared kalis, authentic Ajrakh and floral handblock prints, matched pants, and airy mulmul dupattas, each Anarkali set is crafted to turn heads at weddings, festivals, and special occasions.\n\nEnjoy breathable all-day comfort without compromising on festive grandeur, backed by verified sizing (M to 3XL), free shipping over ₹999, and 7-day easy returns.",
            ],
            'jaipuri-bedsheets' => [
                'heading' => 'Authentic 100% Pure Cotton Jaipuri Handblock Bedsheets',
                'body' => "Hand-printed by skilled artisans in Rajasthan, our pure cotton Jaipuri bedsheets bring heritage Sanganeri, Bagru, Phoolkali, and Mughal motifs into contemporary bedrooms. Woven in soft 210 TC breathable cotton and generously sized for Queen, King (100×108 inch), and Super Jumbo (120×120 inch) mattresses with matching pillow covers.",
            ],
        ];

        foreach ($categorySeoCopy as $slug => $copy) {
            $category = Category::where('slug', $slug)->first();
            if (!$category) {
                continue;
            }

            if (empty($category->description) && !empty($copy['description'])) {
                $category->update(['description' => $copy['description']]);
            }

            $existing = CategoryContent::where('category_id', $category->id)->first();
            if (!$existing) {
                CategoryContent::create([
                    'category_id' => $category->id,
                    'faq_mode' => 'INHERIT',
                    'bottom_mode' => 'INHERIT',
                    'bottom_heading' => $copy['heading'],
                    'bottom_body' => $copy['body'],
                    'quick_links_mode' => 'INHERIT',
                ]);
            } else {
                $updates = [];
                if (empty($existing->bottom_heading)) {
                    $updates['bottom_heading'] = $copy['heading'];
                }
                if (empty($existing->bottom_body)) {
                    $updates['bottom_body'] = $copy['body'];
                }
                if (empty($existing->bottom_mode)) {
                    $updates['bottom_mode'] = 'INHERIT';
                }
                if (empty($existing->faq_mode)) {
                    $updates['faq_mode'] = 'INHERIT';
                }
                if (!empty($updates)) {
                    $existing->update($updates);
                }
            }
        }

        // Seed 2 targeted category FAQs per Women's Fashion leaf category if none exist yet for that category
        if (Schema::hasTable('faq_entries')) {
            $categoryFaqs = [
                'kurta-set' => [
                    [
                        'question' => 'What fabric are Dhansree Kurta Sets made from?',
                        'answer' => 'Our Kurta Sets are primarily tailored from 100% pure breathable cotton and fine cambric weaves suited for Indian weather, with gentle hand-wash or cold machine wash care.',
                    ],
                    [
                        'question' => 'How do I pick the right size for Kurta Sets?',
                        'answer' => 'Check the interactive Size Guide on any kurta set product page for bust, waist, hip, and kurta length measurements (M to 3XL). Free size exchange is available within 7 days of delivery.',
                    ],
                ],
                'women-two-piece-sets-co-ord' => [
                    [
                        'question' => 'What is included in a 2-piece Women Co-ord Set?',
                        'answer' => 'Each 2-piece Co-ord Set includes 1 coordinated top/tunic and 1 matching trouser or palazzo bottom stitched in matching pure cotton prints.',
                    ],
                    [
                        'question' => 'Do Co-ord Sets shrink or lose color after washing?',
                        'answer' => 'Our cotton co-ords are pre-treated for colorfastness and minimal shrinkage. We recommend washing inside-out in cold water with mild detergent and drying in shade.',
                    ],
                ],
                'women-suit-set' => [
                    [
                        'question' => 'Does a Women Suit Set come with a dupatta and bottom?',
                        'answer' => 'Yes! Every 3-piece Suit Set includes a stitched kurta, matching pant/palazzo bottom, and a coordinated dupatta as pictured on the product page.',
                    ],
                    [
                        'question' => 'Is Cash on Delivery (COD) available on Suit Sets?',
                        'answer' => 'Yes, Cash on Delivery (COD) and all online payment methods (UPI, Cards, NetBanking) are supported across 19,000+ Indian pin codes with free shipping above ₹999.',
                    ],
                ],
                'anarkali-kurta-sets' => [
                    [
                        'question' => 'What makes Dhansree Anarkali Kurta Sets comfortable for long festive wear?',
                        'answer' => 'Unlike heavy synthetic outfits, our Anarkali sets are crafted in airy pure cotton with generous kali flare and soft mulmul dupattas so you stay comfortable all day.',
                    ],
                    [
                        'question' => 'Are size exchanges available if my Anarkali fit needs adjustment?',
                        'answer' => 'Yes, you can easily request a size exchange or return within 7 days of delivery as long as tags are intact and the garment is unworn.',
                    ],
                ],
            ];

            foreach ($categoryFaqs as $slug => $items) {
                $cat = Category::where('slug', $slug)->first();
                if (!$cat) {
                    continue;
                }
                if (FaqEntry::where('category_id', $cat->id)->exists()) {
                    continue;
                }
                foreach ($items as $idx => $item) {
                    FaqEntry::create([
                        'category_id' => $cat->id,
                        'question' => $item['question'],
                        'answer' => $item['answer'],
                        'position' => $idx,
                        'is_visible' => true,
                        'version' => 0,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        // Additive SEO content & FAQ seeding; non-destructive.
    }
};
