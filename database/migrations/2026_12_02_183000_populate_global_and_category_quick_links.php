<?php

use App\Models\Category;
use App\Models\CategoryContent;
use App\Models\Collection;
use App\Models\QuickLink;
use App\Models\QuickLinkGroup;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('quick_link_groups') || !Schema::hasTable('quick_links')) {
            return;
        }

        // 1. Ensure primary global Quick Link Group exists & is enabled everywhere
        $globalGroup = QuickLinkGroup::orderBy('position')->orderBy('id')->first();
        if (!$globalGroup) {
            $globalGroup = QuickLinkGroup::create([
                'title' => 'Shop by category',
                'position' => 0,
                'is_visible' => true,
                'show_on_home' => true,
                'show_on_listing' => true,
                'show_on_product' => true,
                'version' => 0,
            ]);
        } else {
            $globalGroup->update([
                'is_visible' => true,
                'show_on_home' => true,
                'show_on_listing' => true,
                'show_on_product' => true,
            ]);
        }

        $globalLinks = [
            ['label' => 'Women Fashion', 'path' => '/women-fashion'],
            ['label' => 'Kurta Sets', 'path' => '/kurta-set'],
            ['label' => 'Anarkali Sets', 'path' => '/anarkali-kurta-sets'],
            ['label' => 'Co-ord Sets', 'path' => '/women-two-piece-sets-co-ord'],
            ['label' => 'Suit Sets', 'path' => '/women-suit-set'],
            ['label' => 'Jaipuri Bedsheets', 'path' => '/jaipuri-bedsheets'],
            ['label' => 'Super Jumbo Bedsheets', 'path' => '/super-jumbo-bedsheets'],
            ['label' => 'King Size Bedsheets', 'path' => '/king-size-bedsheets'],
            ['label' => 'Digital Catalogue', 'path' => '/catalogue'],
            ['label' => 'Instagram Shop', 'path' => '/instagram'],
            ['label' => 'Track Order', 'path' => '/track-order'],
            ['label' => 'FAQs', 'path' => '/faq'],
        ];

        $existingPaths = QuickLink::where('group_id', $globalGroup->id)
            ->pluck('path')
            ->map(fn ($p) => '/' . ltrim(strtolower((string) $p), '/'))
            ->all();

        $nextPos = (int) (QuickLink::where('group_id', $globalGroup->id)->max('position') ?? -1) + 1;

        foreach ($globalLinks as $item) {
            $normalizedPath = '/' . ltrim(strtolower($item['path']), '/');
            if (in_array($normalizedPath, $existingPaths, true)) {
                continue;
            }
            QuickLink::create([
                'group_id' => $globalGroup->id,
                'position' => $nextPos++,
                'label' => $item['label'],
                'path' => $item['path'],
            ]);
            $existingPaths[] = $normalizedPath;
        }

        // 2. Create dedicated Jaipuri Bedsheets Quick Link Group and attach to bedsheet categories
        $bedsheetGroup = QuickLinkGroup::firstOrCreate(
            ['title' => 'Jaipuri Bedsheets'],
            [
                'position' => 1,
                'is_visible' => true,
                'show_on_home' => false,
                'show_on_listing' => false,
                'show_on_product' => false,
                'version' => 0,
            ]
        );

        $bedsheetLinks = [
            ['label' => 'All Jaipuri Bedsheets', 'path' => '/jaipuri-bedsheets'],
            ['label' => 'Super Jumbo (120×120)', 'path' => '/super-jumbo-bedsheets'],
            ['label' => 'King Size (100×108)', 'path' => '/king-size-bedsheets'],
            ['label' => 'Sanganeri Prints', 'path' => '/sanganeri-bedsheets'],
            ['label' => 'Bagru Motifs', 'path' => '/bagru-bedsheets'],
            ['label' => 'Mughal Boota', 'path' => '/mughal-bedsheets'],
            ['label' => 'Phoolkali Floral', 'path' => '/phoolkali-bedsheets'],
            ['label' => "Women's Ethnic Wear", 'path' => '/women-fashion'],
        ];

        $existingBedsheetPaths = QuickLink::where('group_id', $bedsheetGroup->id)
            ->pluck('path')
            ->map(fn ($p) => '/' . ltrim(strtolower((string) $p), '/'))
            ->all();

        $bPos = (int) (QuickLink::where('group_id', $bedsheetGroup->id)->max('position') ?? -1) + 1;
        foreach ($bedsheetLinks as $item) {
            $normalizedPath = '/' . ltrim(strtolower($item['path']), '/');
            if (in_array($normalizedPath, $existingBedsheetPaths, true)) {
                continue;
            }
            QuickLink::create([
                'group_id' => $bedsheetGroup->id,
                'position' => $bPos++,
                'label' => $item['label'],
                'path' => $item['path'],
            ]);
            $existingBedsheetPaths[] = $normalizedPath;
        }

        if (Schema::hasTable('category_content')) {
            $bedsheetCategoryIds = Category::whereIn('slug', [
                'jaipuri-bedsheets',
                'bedsheets',
                'sanganeri-bedsheets',
                'bagru-bedsheets',
                'mughal-bedsheets',
                'phoolkali-bedsheets',
                'super-jumbo-bedsheets',
                'king-size-bedsheets',
            ])->pluck('id')->all();

            foreach ($bedsheetCategoryIds as $catId) {
                $existingContent = CategoryContent::where('category_id', $catId)->first();
                if ($existingContent) {
                    if ($existingContent->quick_links_mode === 'INHERIT' && !$existingContent->quick_link_group_id) {
                        $existingContent->update([
                            'quick_links_mode' => 'CUSTOM',
                            'quick_link_group_id' => $bedsheetGroup->id,
                        ]);
                    }
                } else {
                    CategoryContent::create([
                        'category_id' => $catId,
                        'faq_mode' => 'INHERIT',
                        'bottom_mode' => 'INHERIT',
                        'quick_links_mode' => 'CUSTOM',
                        'quick_link_group_id' => $bedsheetGroup->id,
                        'version' => 0,
                    ]);
                }
            }
        }

        if (Schema::hasTable('collections') && Schema::hasColumn('collections', 'quick_link_group_id')) {
            Collection::whereNull('quick_link_group_id')->update([
                'quick_link_group_id' => $globalGroup->id,
            ]);
        }
    }

    public function down(): void
    {
        // Additive data migration; keep quick links intact on rollback unless manually removed.
    }
};
