<?php

declare(strict_types=1);

namespace App\Services\Catalog;

use App\Enums\AuditActorType;
use App\Enums\ProductStatus;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductImageOptionValue;
use App\Models\ProductImageVariant;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

class ProductImageService
{
    public function __construct(
        private readonly ImageProcessor $processor
    ) {}

    /**
     * Upload and attach an image to a product.
     *
     * @param int[] $variantIds
     * @param int[] $optionValueIds
     */
    public function addImage(
        Product $product,
        UploadedFile $file,
        string $altText,
        array $variantIds = [],
        array $optionValueIds = [],
        ?int $adminUserId = null,
        ?Request $request = null,
        bool $isActualProductImage = false
    ): ProductImage {
        return DB::transaction(function () use ($product, $file, $altText, $variantIds, $optionValueIds, $adminUserId, $request, $isActualProductImage) {
            $processed = $this->processor->process($file);
            $storageKey = sprintf('products/%d/%s.webp', $product->id, (string) Str::uuid());

            // Save to storage
            Storage::disk('public')->put('media/' . $storageKey, $processed['data']);
            @chmod(storage_path('app/public/media/' . $storageKey), 0664);

            // Also mirror directly into public/media for direct static serving
            $publicFile = public_path('media/' . $storageKey);
            $publicDir = dirname($publicFile);
            if (!is_dir($publicDir)) {
                @mkdir($publicDir, 0775, true);
            }
            if (!file_exists($publicFile)) {
                @file_put_contents($publicFile, $processed['data']);
                @chmod($publicFile, 0664);
            }

            $extraDir = config('store.media_local_directory') ?: (is_dir('/home/dhansree/files/ds-assets/ds-web') ? '/home/dhansree/files/ds-assets/ds-web' : null);
            if ($extraDir) {
                $targetFile = rtrim($extraDir, '/') . '/' . ltrim($storageKey, '/');
                $targetDir = dirname($targetFile);
                if (!is_dir($targetDir)) {
                    @mkdir($targetDir, 0775, true);
                }
                @file_put_contents($targetFile, $processed['data']);
                @chmod($targetFile, 0664);
            }

            $maxPos = ProductImage::where('product_id', $product->id)->max('position');
            $position = $maxPos !== null ? $maxPos + 1 : 0;

            $image = ProductImage::create([
                'product_id' => $product->id,
                'storage_key' => $storageKey,
                'alt_text' => Str::limit(trim($altText ?: $product->name), 157, '...'),
                'position' => $position,
                'width' => $processed['width'],
                'height' => $processed['height'],
                'byte_size' => $processed['byteSize'],
                'is_actual_product_image' => $isActualProductImage,
            ]);

            // Link to variants
            foreach ($variantIds as $vId) {
                ProductImageVariant::create([
                    'image_id' => $image->id,
                    'variant_id' => (int) $vId,
                ]);
            }

            // Link to option values
            foreach ($optionValueIds as $ovId) {
                ProductImageOptionValue::create([
                    'image_id' => $image->id,
                    'option_value_id' => (int) $ovId,
                ]);
            }

            if ($adminUserId) {
                AuditLogger::log(
                    'catalog.image.uploaded',
                    AuditActorType::ADMIN,
                    actorAdminUserId: $adminUserId,
                    entityType: 'product_image',
                    entityId: $image->id,
                    metadata: [
                        'product_id' => $product->id,
                        'width' => $processed['width'],
                        'height' => $processed['height'],
                        'byte_size' => $processed['byteSize'],
                        'is_actual_product_image' => $isActualProductImage,
                    ],
                    request: $request
                );
            }

            return $image;
        });
    }

    /**
     * Delete product image.
     */
    public function deleteImage(ProductImage $image, ?int $adminUserId = null, ?Request $request = null): void
    {
        DB::transaction(function () use ($image, $adminUserId, $request) {
            $product = Product::findOrFail($image->product_id);

            // If product is ACTIVE, verify it has at least one other image
            if ($product->status === ProductStatus::ACTIVE) {
                $count = ProductImage::where('product_id', $product->id)->count();
                if ($count <= 1) {
                    throw new InvalidArgumentException('Cannot delete the last image of an active product. Upload a replacement image or unpublish the product first.');
                }
            }

            $storageKey = $image->storage_key;
            $productId = $image->product_id;
            $imageId = $image->id;

            // Delete links
            ProductImageVariant::where('image_id', $imageId)->delete();
            ProductImageOptionValue::where('image_id', $imageId)->delete();

            $image->delete();

            $this->resequenceImages($productId);
            $this->deletePhysicalImageFile($storageKey);

            if ($adminUserId) {
                AuditLogger::log(
                    'catalog.image.deleted',
                    AuditActorType::ADMIN,
                    actorAdminUserId: $adminUserId,
                    entityType: 'product_image',
                    entityId: $imageId,
                    metadata: ['product_id' => $productId],
                    request: $request
                );
            }
        });
    }

    /**
     * Bulk delete multiple images of a product inside a single transaction.
     *
     * @param array<int|string> $imageIds
     * @return int[] Deleted image IDs
     */
    public function bulkDeleteImages(Product $product, array $imageIds, ?int $adminUserId = null, ?Request $request = null): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $imageIds),
            fn(int $id) => $id > 0
        )));

        if (empty($ids)) {
            throw new InvalidArgumentException('Please select at least one image to delete.');
        }

        return DB::transaction(function () use ($product, $ids, $adminUserId, $request) {
            $images = ProductImage::where('product_id', $product->id)
                ->whereIn('id', $ids)
                ->get();

            if ($images->isEmpty()) {
                throw new InvalidArgumentException('No matching images found for this product.');
            }

            $targetIds = $images->pluck('id')->all();
            $totalCount = ProductImage::where('product_id', $product->id)->count();
            $remainingCount = $totalCount - count($targetIds);

            if ($product->status === ProductStatus::ACTIVE && $remainingCount < 1) {
                throw new InvalidArgumentException('Cannot delete all images of an active product. Leave at least 1 image or unpublish the product first.');
            }

            $storageKeys = $images->pluck('storage_key')->filter()->all();

            ProductImageVariant::whereIn('image_id', $targetIds)->delete();
            ProductImageOptionValue::whereIn('image_id', $targetIds)->delete();
            ProductImage::whereIn('id', $targetIds)->delete();

            $this->resequenceImages($product->id);

            foreach ($storageKeys as $storageKey) {
                $this->deletePhysicalImageFile($storageKey);
            }

            if ($adminUserId) {
                AuditLogger::log(
                    'catalog.image.bulk_deleted',
                    AuditActorType::ADMIN,
                    actorAdminUserId: $adminUserId,
                    entityType: 'product',
                    entityId: $product->id,
                    metadata: ['deleted_image_ids' => $targetIds, 'count' => count($targetIds)],
                    request: $request
                );
            }

            return $targetIds;
        });
    }

    /**
     * Re-sequence positions (0, 1, 2, ...) for remaining images of a product.
     */
    private function resequenceImages(int $productId): void
    {
        $remaining = ProductImage::where('product_id', $productId)
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        foreach ($remaining as $idx => $remImg) {
            if ($remImg->position !== $idx) {
                $remImg->update(['position' => $idx]);
            }
        }
    }

    /**
     * Remove physical image file from public disk and optional local media mirror.
     */
    private function deletePhysicalImageFile(?string $storageKey): void
    {
        if (!$storageKey) {
            return;
        }

        Storage::disk('public')->delete('media/' . $storageKey);

        $extraDir = config('store.media_local_directory');
        if ($extraDir) {
            $targetFile = rtrim($extraDir, '/') . '/' . ltrim($storageKey, '/');
            if (file_exists($targetFile)) {
                @unlink($targetFile);
            }
        }
    }

    /**
     * Set an image as primary (moves it to position 0).
     */
    public function setPrimary(ProductImage $image, ?int $adminUserId = null, ?Request $request = null): void
    {
        DB::transaction(function () use ($image, $adminUserId, $request) {
            $all = ProductImage::where('product_id', $image->product_id)
                ->orderBy('position')
                ->get();

            $reordered = [$image->id];
            foreach ($all as $item) {
                if ($item->id !== $image->id) {
                    $reordered[] = $item->id;
                }
            }

            foreach ($reordered as $index => $id) {
                ProductImage::where('id', $id)->update(['position' => $index]);
            }

            if ($adminUserId) {
                AuditLogger::log(
                    'catalog.image.reordered',
                    AuditActorType::ADMIN,
                    actorAdminUserId: $adminUserId,
                    entityType: 'product_image',
                    entityId: $image->id,
                    metadata: ['is_primary' => true],
                    request: $request
                );
            }
        });
    }

    /**
     * Move an image up (earlier) or down (later) in the product gallery sequence.
     */
    public function movePosition(ProductImage $image, string $direction, ?int $adminUserId = null, ?Request $request = null): void
    {
        DB::transaction(function () use ($image, $direction, $adminUserId, $request) {
            $images = ProductImage::where('product_id', $image->product_id)
                ->orderBy('position')
                ->orderBy('id')
                ->get();

            $index = $images->search(fn ($img) => (int) $img->id === (int) $image->id);
            if ($index === false) {
                return;
            }

            $targetIndex = $direction === 'up' ? $index - 1 : $index + 1;
            if ($targetIndex < 0 || $targetIndex >= $images->count()) {
                return;
            }

            $imagesArray = $images->all();
            $temp = $imagesArray[$index];
            $imagesArray[$index] = $imagesArray[$targetIndex];
            $imagesArray[$targetIndex] = $temp;

            foreach ($imagesArray as $newPos => $item) {
                ProductImage::where('id', $item->id)->update(['position' => $newPos]);
            }

            if ($adminUserId) {
                AuditLogger::log(
                    'catalog.image.reordered',
                    AuditActorType::ADMIN,
                    actorAdminUserId: $adminUserId,
                    entityType: 'product_image',
                    entityId: $image->id,
                    metadata: [
                        'direction' => $direction,
                        'from_position' => $index,
                        'to_position' => $targetIndex,
                    ],
                    request: $request
                );
            }
        });
    }

    /**
     * Reorder list of images for a product.
     *
     * @param int[] $orderedIds
     */
    public function reorder(Product $product, array $orderedIds, ?int $adminUserId = null, ?Request $request = null): void
    {
        DB::transaction(function () use ($product, $orderedIds, $adminUserId, $request) {
            foreach ($orderedIds as $index => $id) {
                ProductImage::where('id', $id)
                    ->where('product_id', $product->id)
                    ->update(['position' => $index]);
            }

            if ($adminUserId) {
                AuditLogger::log(
                    'catalog.image.reordered',
                    AuditActorType::ADMIN,
                    actorAdminUserId: $adminUserId,
                    entityType: 'product',
                    entityId: $product->id,
                    metadata: ['order' => $orderedIds],
                    request: $request
                );
            }
        });
    }

    /**
     * Update image alt text and variant links.
     *
     * @param int[] $variantIds
     * @param int[] $optionValueIds
     */
    public function updateImage(
        ProductImage $image,
        string $altText,
        array $variantIds = [],
        array $optionValueIds = [],
        ?int $adminUserId = null,
        ?Request $request = null,
        bool $isActualProductImage = false
    ): ProductImage {
        return DB::transaction(function () use ($image, $altText, $variantIds, $optionValueIds, $adminUserId, $request, $isActualProductImage) {
            $image->update([
                'alt_text' => Str::limit(trim($altText), 157, '...'),
                'is_actual_product_image' => $isActualProductImage,
            ]);

            ProductImageVariant::where('image_id', $image->id)->delete();
            foreach ($variantIds as $vId) {
                ProductImageVariant::create([
                    'image_id' => $image->id,
                    'variant_id' => (int) $vId,
                ]);
            }

            ProductImageOptionValue::where('image_id', $image->id)->delete();
            foreach ($optionValueIds as $ovId) {
                ProductImageOptionValue::create([
                    'image_id' => $image->id,
                    'option_value_id' => (int) $ovId,
                ]);
            }

            if ($adminUserId) {
                AuditLogger::log(
                    'catalog.image.assigned',
                    AuditActorType::ADMIN,
                    actorAdminUserId: $adminUserId,
                    entityType: 'product_image',
                    entityId: $image->id,
                    metadata: [
                        'variants' => $variantIds,
                        'option_values' => $optionValueIds,
                        'is_actual_product_image' => $isActualProductImage,
                    ],
                    request: $request
                );
            }

            return $image;
        });
    }
}
