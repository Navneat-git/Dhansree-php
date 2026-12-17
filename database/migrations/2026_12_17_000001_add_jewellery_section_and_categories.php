<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('store_settings') && !Schema::hasColumn('store_settings', 'jewellery_section_enabled')) {
            Schema::table('store_settings', function (Blueprint $table) {
                $table->boolean('jewellery_section_enabled')->default(false);
            });
        }

        if (Schema::hasTable('categories')) {
            $now = now();
            $root = DB::table('categories')->where('slug', 'jewellery')->first();

            if (!$root) {
                $maxPos = (int) (DB::table('categories')->whereNull('parent_id')->max('position') ?? 10);
                $rootId = DB::table('categories')->insertGetId([
                    'parent_id' => null,
                    'name' => 'Artificial Jewellery',
                    'slug' => 'jewellery',
                    'description' => 'Handcrafted Indian imitation jewellery including Kundan sets, American Diamond necklaces, bridal chokers, mangalsutras, earrings, bangles & rings. Skin-friendly alloy with 24K & rose-gold finish (zero real gold).',
                    'position' => $maxPos + 1,
                    'is_visible' => true,
                    'show_in_browse' => true,
                    'seo_title' => 'Artificial & Imitation Jewellery Online | Kundan & AD Sets | Dhansree',
                    'seo_description' => 'Shop handcrafted imitation jewellery online at Dhansree — Kundan sets, American Diamond necklaces, ladies earrings, mangalsutras, bridal chokers, bangles & rings with Pan-India COD.',
                    'card_shape' => 'PORTRAIT',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                $rootId = $root->id;
            }

            $subcategories = [
                [
                    'name' => 'Kundan Jewellery',
                    'slug' => 'kundan-jewellery',
                    'description' => 'Regal Rajasthani imitation Kundan necklaces, maang tikka sets, earrings & bridal ensembles crafted with meenakari accents and faux pearl drops.',
                    'seo_title' => 'Imitation Kundan Jewellery Sets Online | Bridal & Festive | Dhansree',
                ],
                [
                    'name' => 'American Diamond Necklace Set',
                    'slug' => 'american-diamond-necklace-set',
                    'description' => 'Sparkling cubic zirconia & American Diamond imitation necklace sets with matching earrings in rhodium, silver & rose-gold finish.',
                    'seo_title' => 'American Diamond Necklace Sets Online | Artificial AD Jewellery | Dhansree',
                ],
                [
                    'name' => 'Ladies Necklace Set',
                    'slug' => 'ladies-necklace-set',
                    'description' => 'Coordinated artificial necklace and earring sets tailored for weddings, sangeet, festive gatherings & gifting.',
                    'seo_title' => 'Ladies Artificial Necklace Sets Online | Festive & Party Wear | Dhansree',
                ],
                [
                    'name' => 'Ladies Earrings',
                    'slug' => 'ladies-earrings',
                    'description' => 'Lightweight imitation jhumkas, chandbalis, AD drops & statement studs crafted for all-day festive and casual comfort.',
                    'seo_title' => 'Ladies Fashion & Imitation Earrings | Jhumkas & Chandbalis | Dhansree',
                ],
                [
                    'name' => 'Ladies Mangalsutra',
                    'slug' => 'ladies-mangalsutra',
                    'description' => 'Modern minimalist and traditional gold-plated artificial mangalsutras with classic black-bead chains and AD pendants.',
                    'seo_title' => 'Artificial Ladies Mangalsutra Designs | Daily & Festive Wear | Dhansree',
                ],
                [
                    'name' => 'Ladies Necklace',
                    'slug' => 'ladies-necklace',
                    'description' => 'Statement single-piece imitation necklaces in gold-matte, oxidised, pearl & contemporary ethnic finishes.',
                    'seo_title' => 'Ladies Imitation Necklaces Online | Ethnic & Western | Dhansree',
                ],
                [
                    'name' => 'Ladies Choker Set',
                    'slug' => 'ladies-choker-set',
                    'description' => 'Bridal and festive artificial choker sets in Kundan, Polki, Meenakari & AD finishes paired with matching earrings.',
                    'seo_title' => 'Ladies Choker Sets Online | Kundan & AD Bridal Chokers | Dhansree',
                ],
                [
                    'name' => 'Ladies Bangles',
                    'slug' => 'ladies-bangles',
                    'description' => 'Artisanal imitation kadas, AD bangles, Kundan chooda bangles & antique gold-plated bangle sets.',
                    'seo_title' => 'Ladies Artificial Bangles & Kadas Online | Dhansree',
                ],
                [
                    'name' => 'Ladies Finger Ring',
                    'slug' => 'ladies-finger-ring',
                    'description' => 'Adjustable imitation cocktail rings, Kundan statement rings & American Diamond solitaires.',
                    'seo_title' => 'Ladies Artificial Finger Rings | Adjustable Statement Rings | Dhansree',
                ],
                [
                    'name' => 'Ladies Pendant Set',
                    'slug' => 'ladies-pendant-set',
                    'description' => 'Delicate artificial pendant and earring sets crafted for daily elegance, office styling & gifting.',
                    'seo_title' => 'Ladies Artificial Pendant Sets Online | AD & Pearl | Dhansree',
                ],
                [
                    'name' => 'Ladies Neck Chain',
                    'slug' => 'ladies-neck-chain',
                    'description' => 'Sleek gold-plated and rose-gold imitation neck chains crafted from skin-friendly anti-tarnish brass alloy.',
                    'seo_title' => 'Ladies Artificial Neck Chains | Daily Wear Imitation Chains | Dhansree',
                ],
            ];

            foreach ($subcategories as $idx => $sub) {
                $exists = DB::table('categories')->where('slug', $sub['slug'])->exists();
                if (!$exists) {
                    DB::table('categories')->insert([
                        'parent_id' => $rootId,
                        'name' => $sub['name'],
                        'slug' => $sub['slug'],
                        'description' => $sub['description'],
                        'position' => $idx + 1,
                        'is_visible' => true,
                        'show_in_browse' => true,
                        'seo_title' => $sub['seo_title'],
                        'seo_description' => $sub['description'],
                        'card_shape' => 'PORTRAIT',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }

        if (Schema::hasTable('home_blocks')) {
            $existsBlock = DB::table('home_blocks')->where('type', 'JEWELLERY_SPOTLIGHT')->exists();
            if (!$existsBlock) {
                $bedBlock = DB::table('home_blocks')->where('type', 'BEDSHEETS_SPOTLIGHT')->first();
                $pos = $bedBlock ? ((int) $bedBlock->position + 1) : 7;
                DB::table('home_blocks')->insert([
                    'type' => 'JEWELLERY_SPOTLIGHT',
                    'position' => $pos,
                    'is_visible' => true,
                    'eyebrow' => 'Dhansree Zaveri Atelier',
                    'heading' => 'Kundan, AD & Bridal Imitation Jewellery',
                    'body' => 'Discover handcrafted skin-friendly imitation necklace sets, bridal chokers, jhumkas, mangalsutras & bangles plated in warm 24K matte & rose-gold.',
                    'primary_label' => 'Explore Jewellery Atelier',
                    'primary_path' => '/jewellery',
                    'theme' => 'ROYAL',
                    'card_shape' => 'PORTRAIT',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('home_blocks')) {
            DB::table('home_blocks')->where('type', 'JEWELLERY_SPOTLIGHT')->delete();
        }
        if (Schema::hasTable('store_settings') && Schema::hasColumn('store_settings', 'jewellery_section_enabled')) {
            Schema::table('store_settings', function (Blueprint $table) {
                $table->dropColumn('jewellery_section_enabled');
            });
        }
    }
};
