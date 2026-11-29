<?php

use App\Models\Category;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations to create Jaipuri Bedsheets subcategories.
     */
    public function up(): void
    {
        // 1. Locate or create root "Jaipuri Bedsheets" category
        $parent = Category::where('slug', 'jaipuri-bedsheets')->first();
        if (!$parent) {
            $parent = Category::find(13) ?? Category::find(11);
        }

        if (!$parent) {
            $parent = Category::create([
                'name' => 'Jaipuri Bedsheets',
                'slug' => 'jaipuri-bedsheets',
                'description' => 'Authentic 100% pure combed cotton Jaipuri bedsheets handcrafted in Jaipur, Rajasthan. Featuring vibrant floral prints, traditional Sanganeri handblock designs, and Phoolkali motifs in Super Jumbo (120 × 120 in) and King (100 × 108 in) double bed sizes with 2 matching pillow covers. Breathable 210+ thread count luxury comfort.',
                'position' => 10,
                'is_visible' => true,
                'show_in_browse' => true,
                'card_shape' => 'PORTRAIT',
                'seo_title' => 'Authentic Jaipuri Pure Cotton Bedsheets | Dhansree Trends',
                'seo_description' => 'Shop 100% pure cotton handcrafted Jaipuri bedsheets online. Discover traditional Sanganeri & Bagru handblock prints, 210 TC softness, super jumbo, king & queen sizes with matching pillow covers. Free shipping & COD.',
            ]);
        } else {
            $parent->update([
                'description' => 'Authentic 100% pure combed cotton Jaipuri bedsheets handcrafted in Jaipur, Rajasthan. Featuring vibrant floral prints, traditional Sanganeri handblock designs, and Phoolkali motifs in Super Jumbo (120 × 120 in) and King (100 × 108 in) double bed sizes with 2 matching pillow covers. Breathable 210+ thread count luxury comfort.',
                'is_visible' => true,
                'show_in_browse' => true,
                'card_shape' => 'PORTRAIT',
            ]);
        }

        // 2. Define subcategories for bedsheets
        $subcategories = [
            [
                'name' => 'Sanganeri Handblock Prints',
                'slug' => 'sanganeri-bedsheets',
                'description' => 'Authentic Jaipur Sanganeri handblock floral boota and intricate jaal printed cotton bedsheets with 2 matching pillow covers.',
                'position' => 1,
                'seo_title' => 'Sanganeri Handblock Cotton Bedsheets | Dhansree Trends',
                'seo_description' => 'Shop authentic Jaipuri Sanganeri handblock pure cotton bedsheets with matching pillow covers. High thread count, vibrant fast colors, COD & free delivery.',
            ],
            [
                'name' => 'Bagru Motif Bedsheets',
                'slug' => 'bagru-bedsheets',
                'description' => 'Traditional Bagru artisan vegetable-dye boota and earthy geometric motifs on breathable pure combed cotton.',
                'position' => 2,
                'seo_title' => 'Bagru Motif Cotton Bedsheets | Dhansree Trends',
                'seo_description' => 'Traditional Bagru motif pure cotton bedsheets handcrafted by Jaipur artisans with 2 pillow covers. Fast color, rich earthy elegance.',
            ],
            [
                'name' => 'Mughal Boota Bedsheets',
                'slug' => 'mughal-bedsheets',
                'description' => 'Regal Mughal heritage floral boota and intricate jaal printed cotton bedsheets with matching pillow covers.',
                'position' => 3,
                'seo_title' => 'Mughal Boota Cotton Bedsheets | Dhansree Trends',
                'seo_description' => 'Regal Mughal boota printed pure cotton bedsheets with matching pillow covers. Handcrafted luxury bedding from Jaipur.',
            ],
            [
                'name' => 'Phoolkali Floral Bedsheets',
                'slug' => 'phoolkali-bedsheets',
                'description' => 'Graceful Phoolkali flower motifs and vibrant decorative borders on soft combed cotton with 2 matching pillow covers.',
                'position' => 4,
                'seo_title' => 'Phoolkali Floral Cotton Bedsheets | Dhansree Trends',
                'seo_description' => 'Shop graceful Phoolkali floral printed pure cotton bedsheets with matching pillow covers. 210 TC softness, fast colors.',
            ],
            [
                'name' => 'Super Jumbo (120×120) Bedsheets',
                'slug' => 'super-jumbo-bedsheets',
                'description' => 'Extra-large 120 × 120 inches pure cotton double bedsheets with generous tuck-in and 2 matching pillow covers.',
                'position' => 5,
                'seo_title' => 'Super Jumbo 120x120 Pure Cotton Bedsheets | Dhansree Trends',
                'seo_description' => 'Extra-large 120 × 120 inches super jumbo double bedsheets in 100% pure combed cotton with 2 matching pillow covers.',
            ],
            [
                'name' => 'King Size (100×108) Bedsheets',
                'slug' => 'king-size-bedsheets',
                'description' => 'Generous 100 × 108 inches king size cotton bedsheets with 2 matching pillow covers.',
                'position' => 6,
                'seo_title' => 'King Size 100x108 Pure Cotton Bedsheets | Dhansree Trends',
                'seo_description' => 'Generous 100 × 108 inches king size cotton double bedsheets with 2 matching pillow covers.',
            ],
        ];

        foreach ($subcategories as $sub) {
            Category::updateOrCreate(
                ['slug' => $sub['slug']],
                [
                    'parent_id' => $parent->id,
                    'name' => $sub['name'],
                    'description' => $sub['description'],
                    'position' => $sub['position'],
                    'is_visible' => true,
                    'show_in_browse' => true,
                    'card_shape' => 'PORTRAIT',
                    'seo_title' => $sub['seo_title'],
                    'seo_description' => $sub['seo_description'],
                ]
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $slugs = [
            'sanganeri-bedsheets',
            'bagru-bedsheets',
            'mughal-bedsheets',
            'phoolkali-bedsheets',
            'super-jumbo-bedsheets',
            'king-size-bedsheets',
        ];

        Category::whereIn('slug', $slugs)->delete();
    }
};
