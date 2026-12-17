<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\HomeBlockType;
use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\Category;
use App\Models\HomeBlock;
use App\Models\StoreSettings;
use App\Support\Rbac\Permissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AdminHomepageWebController extends Controller
{
    /**
     * Homepage sections & blocks dashboard.
     */
    public function index(): View
    {
        /** @var AdminUser $admin */
        $admin = Auth::guard('admin')->user();
        if (!$admin->hasPermission(Permissions::BANNER_VIEW)) {
            abort(403, 'You do not have permission to view homepage sections.');
        }

        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('home_blocks')) {
                $this->ensureMissingStandardBlocks();
            }
        } catch (\Throwable $e) {
            // Graceful fallback
        }

        $blocks = HomeBlock::with([
            'railCategory',
            'homeBlockItems' => fn($q) => $q->orderBy('position')->orderBy('id'),
        ])
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        $categories = Category::whereNull('archived_at')
            ->orderBy('name')
            ->get(['id', 'name', 'slug']);

        $settings = StoreSettings::firstOrNew(['id' => 1]);

        return view('admin.homepage.index', [
            'blocks' => $blocks,
            'categories' => $categories,
            'settings' => $settings,
            'canEdit' => $admin->hasPermission(Permissions::BANNER_UPDATE),
        ]);
    }

    /**
     * Toggle block visibility.
     */
    public function toggle(int $id): RedirectResponse
    {
        $this->authorizeUpdate();

        $block = HomeBlock::findOrFail($id);
        $block->is_visible = !$block->is_visible;
        $block->version = ($block->version ?? 0) + 1;
        $block->save();

        $this->clearViewCache();

        $statusText = $block->is_visible ? 'visible on storefront' : 'hidden from storefront';
        return back()->with('success', "Section '{$block->type->value}' is now {$statusText}.");
    }

    /**
     * Update block details.
     */
    public function update(Request $request, int $id): RedirectResponse
    {
        $this->authorizeUpdate();

        $block = HomeBlock::findOrFail($id);

        $validated = $request->validate([
            'heading' => 'nullable|string|max:200',
            'eyebrow' => 'nullable|string|max:120',
            'body' => 'nullable|string|max:1000',
            'primary_label' => 'nullable|string|max:60',
            'primary_path' => 'nullable|string|max:200',
            'secondary_label' => 'nullable|string|max:60',
            'secondary_path' => 'nullable|string|max:200',
            'rail_source' => 'nullable|string|max:40',
            'rail_size' => 'nullable|integer|min:1|max:100',
            'rail_category_id' => 'nullable|integer|exists:categories,id',
            'layout_width' => 'nullable|string|max:20',
            'text_mode' => 'nullable|string|max:20',
            'theme' => 'nullable|string|max:30',
            'image' => 'nullable|image|max:10240',
            'mobile_image' => 'nullable|image|max:10240',
            'image_url_direct' => 'nullable|string|max:500',
            'mobile_image_url_direct' => 'nullable|string|max:500',
            'clear_image' => 'nullable|boolean',
        ]);

        if ($request->boolean('clear_image')) {
            $block->image_storage_key = null;
        } elseif ($request->hasFile('image')) {
            $block->image_storage_key = $this->storeUploadedMedia($request->file('image'), "homepage/{$block->id}");
            $block->image_alt_text = $validated['heading'] ?? $block->heading ?? 'Homepage visual';
        } elseif ($request->filled('image_url_direct')) {
            $block->image_storage_key = trim((string) $request->input('image_url_direct'));
            $block->image_alt_text = $validated['heading'] ?? $block->heading ?? 'Homepage visual';
        }

        if ($request->hasFile('mobile_image')) {
            $block->mobile_image_storage_key = $this->storeUploadedMedia($request->file('mobile_image'), "homepage/{$block->id}/mobile");
            $block->mobile_alt_text = $validated['heading'] ?? $block->heading ?? 'Homepage mobile visual';
        } elseif ($request->filled('mobile_image_url_direct')) {
            $block->mobile_image_storage_key = trim((string) $request->input('mobile_image_url_direct'));
            $block->mobile_alt_text = $validated['heading'] ?? $block->heading ?? 'Homepage mobile visual';
        }

        $block->heading = $validated['heading'] ?? $block->heading;
        $block->eyebrow = $validated['eyebrow'] ?? null;
        $block->body = $validated['body'] ?? null;
        $block->primary_label = $validated['primary_label'] ?? null;
        $block->primary_path = $validated['primary_path'] ?? null;
        $block->secondary_label = $validated['secondary_label'] ?? null;
        $block->secondary_path = $validated['secondary_path'] ?? null;
        $block->rail_source = $validated['rail_source'] ?? $block->rail_source;
        $block->rail_size = isset($validated['rail_size']) ? (int) $validated['rail_size'] : $block->rail_size;
        $block->rail_category_id = isset($validated['rail_category_id']) ? (int) $validated['rail_category_id'] : null;
        $block->layout_width = $validated['layout_width'] ?? $block->layout_width;
        $block->text_mode = $validated['text_mode'] ?? $block->text_mode;
        $block->theme = $validated['theme'] ?? $block->theme;
        $block->version = ($block->version ?? 0) + 1;
        $block->save();

        // Sync HERO block with StoreSettings if columns exist
        if ($block->type === HomeBlockType::HERO) {
            try {
                if (\Illuminate\Support\Facades\Schema::hasColumn('store_settings', 'home_hero_image_url')) {
                    $settings = StoreSettings::current();
                    if ($block->image_url) {
                        $settings->home_hero_image_url = $block->image_url;
                    }
                    if (!empty($block->heading)) {
                        $settings->home_hero_title = $block->heading;
                    }
                    if (!empty($block->eyebrow)) {
                        $settings->home_hero_subtitle = $block->eyebrow;
                    }
                    $settings->save();
                }
            } catch (\Throwable $e) {
            }
        }

        $this->clearViewCache();

        return back()->with('success', "Section #{$block->id} ({$block->type->value}) updated successfully.");
    }

    /**
     * Move block up or down.
     */
    public function move(int $id, string $direction): RedirectResponse
    {
        $this->authorizeUpdate();

        $block = HomeBlock::findOrFail($id);
        $blocksList = HomeBlock::orderBy('position')->orderBy('id')->get()->all();

        $index = null;
        foreach ($blocksList as $i => $b) {
            if ($b->id === $block->id) {
                $index = $i;
                break;
            }
        }

        if ($index === null) {
            return back();
        }

        $targetIndex = $direction === 'up' ? $index - 1 : $index + 1;
        if ($targetIndex < 0 || $targetIndex >= count($blocksList)) {
            return back();
        }

        $temp = $blocksList[$index];
        $blocksList[$index] = $blocksList[$targetIndex];
        $blocksList[$targetIndex] = $temp;

        DB::transaction(function () use ($blocksList) {
            foreach ($blocksList as $pos => $b) {
                if ($b->position !== $pos) {
                    $b->position = $pos;
                    $b->save();
                }
            }
        });

        $this->clearViewCache();

        return back()->with('success', 'Homepage sections reordered successfully.');
    }

    /**
     * Add a card / item inside a homepage section (Story Rail, Craft Grid, Occasion Grid, Features, Tiles).
     */
    public function storeItem(Request $request, int $id): RedirectResponse
    {
        $this->authorizeUpdate();

        $block = HomeBlock::findOrFail($id);
        $validated = $request->validate([
            'label' => 'required|string|max:160',
            'icon' => 'nullable|string|max:120',
            'body' => 'nullable|string|max:500',
            'link_path' => 'nullable|string|max:255',
            'position' => 'nullable|integer|min:0|max:500',
            'image' => 'nullable|image|max:10240',
            'image_url_direct' => 'nullable|string|max:500',
        ]);

        $imageKey = null;
        if ($request->hasFile('image')) {
            $imageKey = $this->storeUploadedMedia($request->file('image'), "homepage/items/{$block->id}");
        } elseif ($request->filled('image_url_direct')) {
            $imageKey = trim((string) $request->input('image_url_direct'));
        }

        $nextPos = isset($validated['position'])
            ? (int) $validated['position']
            : ((int) ($block->homeBlockItems()->max('position') ?? -1) + 1);

        \App\Models\HomeBlockItem::create([
            'block_id' => $block->id,
            'position' => $nextPos,
            'label' => $validated['label'],
            'icon' => $validated['icon'] ?? null,
            'body' => $validated['body'] ?? null,
            'link_path' => $validated['link_path'] ?? null,
            'image_storage_key' => $imageKey,
            'image_alt_text' => $validated['label'],
        ]);

        $this->clearViewCache();

        return back()->with('success', "Added card '{$validated['label']}' to {$block->type->value}.");
    }

    /**
     * Update a card / item inside a homepage section.
     */
    public function updateItem(Request $request, int $itemId): RedirectResponse
    {
        $this->authorizeUpdate();

        $item = \App\Models\HomeBlockItem::findOrFail($itemId);
        $validated = $request->validate([
            'label' => 'required|string|max:160',
            'icon' => 'nullable|string|max:120',
            'body' => 'nullable|string|max:500',
            'link_path' => 'nullable|string|max:255',
            'position' => 'nullable|integer|min:0|max:500',
            'image' => 'nullable|image|max:10240',
            'image_url_direct' => 'nullable|string|max:500',
        ]);

        if ($request->hasFile('image')) {
            $item->image_storage_key = $this->storeUploadedMedia($request->file('image'), "homepage/items/{$item->block_id}");
            $item->image_alt_text = $validated['label'];
        } elseif ($request->filled('image_url_direct')) {
            $item->image_storage_key = trim((string) $request->input('image_url_direct'));
            $item->image_alt_text = $validated['label'];
        }

        $item->label = $validated['label'];
        $item->icon = $validated['icon'] ?? null;
        $item->body = $validated['body'] ?? null;
        $item->link_path = $validated['link_path'] ?? null;
        if (isset($validated['position'])) {
            $item->position = (int) $validated['position'];
        }
        $item->save();

        $this->clearViewCache();

        return back()->with('success', "Updated card '{$item->label}'.");
    }

    /**
     * Delete a card / item inside a homepage section.
     */
    public function destroyItem(int $itemId): RedirectResponse
    {
        $this->authorizeUpdate();

        $item = \App\Models\HomeBlockItem::findOrFail($itemId);
        $label = $item->label;
        $item->delete();

        $this->clearViewCache();

        return back()->with('success', "Removed card '{$label}'.");
    }

    private function authorizeUpdate(): void
    {
        /** @var AdminUser $admin */
        $admin = Auth::guard('admin')->user();
        if (!$admin->hasPermission(Permissions::BANNER_UPDATE)) {
            abort(403, 'You do not have permission to update homepage sections.');
        }
    }

    private function storeUploadedMedia(\Illuminate\Http\UploadedFile $file, string $subDir): string
    {
        try {
            $processed = app(\App\Services\Catalog\ImageProcessor::class)->process($file, 86, 2400);
            $content = $processed['data'];
            $ext = 'webp';
        } catch (\Throwable $e) {
            $content = file_get_contents($file->getRealPath());
            $ext = $file->getClientOriginalExtension() ?: 'webp';
        }

        $filename = (string) Str::uuid() . '.' . $ext;
        $storageKey = trim($subDir, '/') . '/' . $filename;

        Storage::disk('public')->put('media/' . $storageKey, $content);

        $extraDir = config('store.media_local_directory') ?: (is_dir('/home/dhansree/files/ds-assets/ds-web') ? '/home/dhansree/files/ds-assets/ds-web' : null);
        if ($extraDir) {
            $targetFile = rtrim($extraDir, '/') . '/' . ltrim($storageKey, '/');
            $targetDir = dirname($targetFile);
            if (!is_dir($targetDir)) {
                @mkdir($targetDir, 0775, true);
            }
            @file_put_contents($targetFile, $content);
        }

        return $storageKey;
    }

    private function clearViewCache(): void
    {
        try {
            \Illuminate\Support\Facades\Artisan::call('view:clear');
        } catch (\Throwable $e) {
        }
    }

    private function ensureMissingStandardBlocks(): void
    {
        $defaults = [
            HomeBlockType::PROMO_CAROUSEL->value => ['eyebrow' => 'Hero Slides', 'heading' => 'Hero Banner Carousel', 'is_visible' => true],
            HomeBlockType::STORY_RAIL->value => ['eyebrow' => 'Browse By Collection', 'heading' => 'Trending Silhouettes', 'is_visible' => true],
            HomeBlockType::FEATURES->value => ['heading' => 'Why Shop With Dhansree', 'is_visible' => true],
            HomeBlockType::PRODUCT_RAIL->value => ['eyebrow' => 'Fresh From Our Jaipur Atelier', 'heading' => 'Curated New Arrivals', 'primary_label' => 'View All Collections', 'primary_path' => '/women-fashion', 'rail_size' => 15, 'is_visible' => true],
            HomeBlockType::CRAFT_GRID->value => ['eyebrow' => 'Rajasthani Heritage Craftsmanship', 'heading' => 'Shop By Iconic Print', 'primary_label' => 'Explore Heritage Prints', 'primary_path' => '/jaipuri-bedsheets', 'is_visible' => true],
            HomeBlockType::BEDSHEETS_SPOTLIGHT->value => ['eyebrow' => 'Home & Living Atelier', 'heading' => 'Jaipuri Handcrafted Cotton Bedsheets', 'primary_label' => 'Shop All Bedsheets', 'primary_path' => '/jaipuri-bedsheets', 'image_storage_key' => '/images/bedsheets/banner.webp', 'is_visible' => true],
            HomeBlockType::JEWELLERY_SPOTLIGHT->value => ['eyebrow' => 'Dhansree Zaveri Atelier', 'heading' => 'Kundan, AD & Bridal Imitation Jewellery', 'primary_label' => 'Explore Jewellery Atelier', 'primary_path' => '/jewellery', 'is_visible' => true],
            HomeBlockType::INSTAGRAM->value => ['eyebrow' => 'See The Drape & Flow Live', 'heading' => 'Watch in Motion', 'primary_label' => 'View All Reels', 'primary_path' => '/instragram', 'is_visible' => true],
            HomeBlockType::OCCASION_GRID->value => ['eyebrow' => 'Styled For Every Moment', 'heading' => 'Shop By Occasion', 'is_visible' => true],
            HomeBlockType::REVIEWS_GRID->value => ['eyebrow' => '4.8 ★ Loved Across India', 'heading' => 'Voices of Dhansree Women', 'is_visible' => true],
            HomeBlockType::NEWSLETTER->value => ['eyebrow' => 'Join the Dhansree Family', 'heading' => 'Unlock Early Access & Festive Previews', 'primary_label' => 'Subscribe & Claim', 'is_visible' => true],
        ];

        $maxPos = (int) (HomeBlock::max('position') ?? 0);
        foreach ($defaults as $type => $attrs) {
            if (!HomeBlock::where('type', $type)->exists()) {
                HomeBlock::create(array_merge([
                    'type' => $type,
                    'position' => ++$maxPos,
                    'layout_width' => 'FULL',
                ], $attrs));
            }
        }
    }
}
