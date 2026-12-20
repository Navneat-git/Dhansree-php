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
        bool $isActualProductImage = false,
        bool $isAmazonMainImage = false
    ): ProductImage {
        if ($isAmazonMainImage) {
            $raw = file_get_contents($file->getRealPath());
            if ($raw === false || $raw === '') {
                throw new InvalidArgumentException('Could not read uploaded Amazon image file.');
            }
            $aspect = $product->card_shape === 'SQUARE' ? 'square' : 'portrait';

            return $this->addAmazonMainImageFromBytes(
                $product,
                $raw,
                $altText,
                $variantIds,
                $optionValueIds,
                $adminUserId,
                $request,
                $aspect
            );
        }

        return DB::transaction(function () use ($product, $file, $altText, $variantIds, $optionValueIds, $adminUserId, $request, $isActualProductImage) {
            $processed = $this->processor->process($file);
            $storageKey = sprintf('products/%d/%s.webp', $product->id, (string) Str::uuid());

            $this->persistPhysicalMediaFile($storageKey, $processed['data']);

            $maxPos = ProductImage::where('product_id', $product->id)
                ->where('is_amazon_main_image', false)
                ->max('position');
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
                'is_amazon_main_image' => false,
            ]);

            foreach ($variantIds as $vId) {
                ProductImageVariant::create([
                    'image_id' => $image->id,
                    'variant_id' => (int) $vId,
                ]);
            }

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
     * Save an Amazon-compliant pure #FFFFFF white-background JPEG main image (>= 1200px, uncropped padding).
     *
     * @param int[] $variantIds
     * @param int[] $optionValueIds
     */
    public function addAmazonMainImageFromBytes(
        Product $product,
        string $rawBytes,
        string $altText,
        array $variantIds = [],
        array $optionValueIds = [],
        ?int $adminUserId = null,
        ?Request $request = null,
        string $aspect = 'portrait'
    ): ProductImage {
        $canvas = $this->prepareAmazonWhiteCanvasJpeg($rawBytes, $aspect);

        return DB::transaction(function () use ($product, $canvas, $altText, $variantIds, $optionValueIds, $adminUserId, $request) {
            $storageKey = sprintf('products/%d/amz_%s.jpg', $product->id, (string) Str::uuid());
            $this->persistPhysicalMediaFile($storageKey, $canvas['data']);

            // Shift existing Amazon images down so the newly generated one sits first (#0)
            ProductImage::where('product_id', $product->id)
                ->where('is_amazon_main_image', true)
                ->increment('position');

            $image = ProductImage::create([
                'product_id' => $product->id,
                'storage_key' => $storageKey,
                'alt_text' => Str::limit(trim($altText ?: ($product->name . ' - Amazon Main')), 157, '...'),
                'position' => 0,
                'width' => $canvas['width'],
                'height' => $canvas['height'],
                'byte_size' => $canvas['byteSize'],
                'is_actual_product_image' => false,
                'is_amazon_main_image' => true,
            ]);

            foreach ($variantIds as $vId) {
                ProductImageVariant::create([
                    'image_id' => $image->id,
                    'variant_id' => (int) $vId,
                ]);
            }

            foreach ($optionValueIds as $ovId) {
                ProductImageOptionValue::create([
                    'image_id' => $image->id,
                    'option_value_id' => (int) $ovId,
                ]);
            }

            $this->resequenceImages($product->id, true);

            if ($adminUserId) {
                AuditLogger::log(
                    'catalog.image.amazon_generated',
                    AuditActorType::ADMIN,
                    actorAdminUserId: $adminUserId,
                    entityType: 'product_image',
                    entityId: $image->id,
                    metadata: [
                        'product_id' => $product->id,
                        'width' => $canvas['width'],
                        'height' => $canvas['height'],
                        'byte_size' => $canvas['byteSize'],
                        'option_values' => $optionValueIds,
                    ],
                    request: $request
                );
            }

            return $image;
        });
    }

    /**
     * Fit decoded image bytes centered on a pure #FFFFFF white JPEG canvas (>= 1200x1600 or 1600x1600)
     * with 4% breathing room so no product edge is cropped and outer edges are guaranteed RGB(255,255,255).
     *
     * @return array{data: string, width: int, height: int, byteSize: int}
     */
    public function prepareAmazonWhiteCanvasJpeg(string $rawBytes, string $aspect = 'portrait'): array
    {
        if ($rawBytes === '') {
            throw new InvalidArgumentException('Generated image payload is empty.');
        }

        $source = @imagecreatefromstring($rawBytes);
        if ($source === false) {
            throw new InvalidArgumentException('Unable to decode generated image bytes.');
        }

        $srcW = imagesx($source);
        $srcH = imagesy($source);
        if ($srcW < 100 || $srcH < 100) {
            imagedestroy($source);
            throw new InvalidArgumentException('Generated image dimensions are too small.');
        }

        $canvasW = $aspect === 'square' ? 1600 : 1200;
        $canvasH = $aspect === 'square' ? 1600 : 1600;

        $canvas = imagecreatetruecolor($canvasW, $canvasH);
        if ($canvas === false) {
            imagedestroy($source);
            throw new \RuntimeException('Failed to allocate GD canvas for Amazon white-background image.');
        }

        $pureWhite = imagecolorallocate($canvas, 255, 255, 255);
        imagefill($canvas, 0, 0, $pureWhite);
        imagealphablending($canvas, true);

        // Leave clean ~4% white margin on all 4 sides to satisfy Amazon's uncropped full-garment check
        $maxInnerW = (int) round($canvasW * 0.92);
        $maxInnerH = (int) round($canvasH * 0.94);
        $scale = min($maxInnerW / $srcW, $maxInnerH / $srcH);
        $drawW = max(1, (int) round($srcW * $scale));
        $drawH = max(1, (int) round($srcH * $scale));
        $dstX = (int) round(($canvasW - $drawW) / 2);
        $dstY = (int) round(($canvasH - $drawH) / 2);

        imagecopyresampled($canvas, $source, $dstX, $dstY, 0, 0, $drawW, $drawH, $srcW, $srcH);
        imagedestroy($source);

        $this->whitenEdgeConnectedStudioBackground($canvas);

        ob_start();
        imagejpeg($canvas, null, 94);
        $jpegBytes = (string) ob_get_clean();
        imagedestroy($canvas);

        if ($jpegBytes === '') {
            throw new \RuntimeException('Failed to encode Amazon white-background JPEG.');
        }

        return [
            'data' => $jpegBytes,
            'width' => $canvasW,
            'height' => $canvasH,
            'byteSize' => strlen($jpegBytes),
        ];
    }

    /**
     * Flood-whiten near-white AI studio backdrops (e.g. RGB 240..254) connected to the outer edges
     * into pure RGB(255,255,255) so there is zero rectangular box seam and Amazon's white-BG check passes,
     * while leaving interior white embroidery/fabric untouched.
     */
    private function whitenEdgeConnectedStudioBackground(\GdImage $canvas): void
    {
        $w = imagesx($canvas);
        $h = imagesy($canvas);
        if ($w < 10 || $h < 10) {
            return;
        }

        $total = $w * $h;
        $visited = str_repeat("\0", $total);
        $queue = new \SplQueue();

        // Start from outer-edge pixel (0,0) which is pure #FFFFFF margin and walks into connected backdrop
        $visited[0] = "\1";
        $queue->enqueue(0);

        $pureWhite = imagecolorallocate($canvas, 255, 255, 255);

        while (!$queue->isEmpty()) {
            $idx = $queue->dequeue();
            $x = $idx % $w;
            $y = intdiv($idx, $w);

            $rgb = imagecolorat($canvas, $x, $y);
            $r = ($rgb >> 16) & 0xFF;
            $g = ($rgb >> 8) & 0xFF;
            $b = $rgb & 0xFF;

            $minC = min($r, $g, $b);
            $maxC = max($r, $g, $b);
            $chroma = $maxC - $minC;

            // Pure or near-white neutral studio backdrop (<= 254 -> normalize to exact #FFFFFF)
            if ($minC >= 238 && $chroma <= 10) {
                if ($r !== 255 || $g !== 255 || $b !== 255) {
                    imagesetpixel($canvas, $x, $y, $pureWhite);
                }

                // Expand 4-neighbors
                if ($x > 0) {
                    $n = $idx - 1;
                    if ($visited[$n] === "\0") {
                        $visited[$n] = "\1";
                        $queue->enqueue($n);
                    }
                }
                if ($x + 1 < $w) {
                    $n = $idx + 1;
                    if ($visited[$n] === "\0") {
                        $visited[$n] = "\1";
                        $queue->enqueue($n);
                    }
                }
                if ($y > 0) {
                    $n = $idx - $w;
                    if ($visited[$n] === "\0") {
                        $visited[$n] = "\1";
                        $queue->enqueue($n);
                    }
                }
                if ($y + 1 < $h) {
                    $n = $idx + $w;
                    if ($visited[$n] === "\0") {
                        $visited[$n] = "\1";
                        $queue->enqueue($n);
                    }
                }
            } elseif ($minC >= 226 && $chroma <= 12) {
                // Softly feather 1px light-grey anti-aliased boundary pixels toward white
                $nr = (int) min(255, round(($r + 255) / 2));
                $ng = (int) min(255, round(($g + 255) / 2));
                $nb = (int) min(255, round(($b + 255) / 2));
                imagesetpixel($canvas, $x, $y, ($nr << 16) | ($ng << 8) | $nb);
            }
        }
    }

    private function persistPhysicalMediaFile(string $storageKey, string $bytes): void
    {
        Storage::disk('public')->put('media/' . $storageKey, $bytes);
        @chmod(storage_path('app/public/media/' . $storageKey), 0664);

        $publicFile = public_path('media/' . $storageKey);
        $publicDir = dirname($publicFile);
        if (!is_dir($publicDir)) {
            @mkdir($publicDir, 0775, true);
        }
        if (!file_exists($publicFile)) {
            @file_put_contents($publicFile, $bytes);
            @chmod($publicFile, 0664);
        }

        $extraDir = config('store.media_local_directory') ?: (is_dir('/home/dhansree/files/ds-assets/ds-web') ? '/home/dhansree/files/ds-assets/ds-web' : null);
        if ($extraDir) {
            $targetFile = rtrim($extraDir, '/') . '/' . ltrim($storageKey, '/');
            $targetDir = dirname($targetFile);
            if (!is_dir($targetDir)) {
                @mkdir($targetDir, 0775, true);
            }
            @file_put_contents($targetFile, $bytes);
            @chmod($targetFile, 0664);
        }
    }

    /**
     * Delete product image.
     */
    public function deleteImage(ProductImage $image, ?int $adminUserId = null, ?Request $request = null): void
    {
        DB::transaction(function () use ($image, $adminUserId, $request) {
            $product = Product::findOrFail($image->product_id);
            $isAmazon = (bool) $image->is_amazon_main_image;

            // If product is ACTIVE and deleting a storefront image, verify it has at least one other storefront image
            if ($product->status === ProductStatus::ACTIVE && !$isAmazon) {
                $count = ProductImage::where('product_id', $product->id)
                    ->where('is_amazon_main_image', false)
                    ->count();
                if ($count <= 1) {
                    throw new InvalidArgumentException('Cannot delete the last storefront image of an active product. Upload a replacement image or unpublish the product first.');
                }
            }

            $storageKey = $image->storage_key;
            $productId = $image->product_id;
            $imageId = $image->id;

            ProductImageVariant::where('image_id', $imageId)->delete();
            ProductImageOptionValue::where('image_id', $imageId)->delete();

            $image->delete();

            $this->resequenceImages($productId, $isAmazon);
            $this->deletePhysicalImageFile($storageKey);

            if ($adminUserId) {
                AuditLogger::log(
                    'catalog.image.deleted',
                    AuditActorType::ADMIN,
                    actorAdminUserId: $adminUserId,
                    entityType: 'product_image',
                    entityId: $imageId,
                    metadata: ['product_id' => $productId, 'is_amazon_main_image' => $isAmazon],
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
            $deletingStorefrontCount = $images->where('is_amazon_main_image', false)->count();
            $totalStorefrontCount = ProductImage::where('product_id', $product->id)
                ->where('is_amazon_main_image', false)
                ->count();
            $remainingStorefrontCount = $totalStorefrontCount - $deletingStorefrontCount;

            if ($product->status === ProductStatus::ACTIVE && $deletingStorefrontCount > 0 && $remainingStorefrontCount < 1) {
                throw new InvalidArgumentException('Cannot delete all storefront images of an active product. Leave at least 1 storefront image or unpublish the product first.');
            }

            $storageKeys = $images->pluck('storage_key')->filter()->all();

            ProductImageVariant::whereIn('image_id', $targetIds)->delete();
            ProductImageOptionValue::whereIn('image_id', $targetIds)->delete();
            ProductImage::whereIn('id', $targetIds)->delete();

            $this->resequenceImages($product->id, false);
            $this->resequenceImages($product->id, true);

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
     * Re-sequence positions (0, 1, 2, ...) independently for storefront vs Amazon images.
     */
    private function resequenceImages(int $productId, ?bool $isAmazon = null): void
    {
        $buckets = $isAmazon === null ? [false, true] : [$isAmazon];
        foreach ($buckets as $amazonFlag) {
            $remaining = ProductImage::where('product_id', $productId)
                ->where('is_amazon_main_image', $amazonFlag)
                ->orderBy('position')
                ->orderBy('id')
                ->get();

            foreach ($remaining as $idx => $remImg) {
                if ($remImg->position !== $idx) {
                    $remImg->update(['position' => $idx]);
                }
            }
        }
    }

    /**
     * Remove physical image file from public disk, public/media mirror, and optional local media mirror.
     */
    private function deletePhysicalImageFile(?string $storageKey): void
    {
        if (!$storageKey) {
            return;
        }

        Storage::disk('public')->delete('media/' . $storageKey);

        $publicFile = public_path('media/' . ltrim($storageKey, '/'));
        if (file_exists($publicFile)) {
            @unlink($publicFile);
        }

        $extraDir = config('store.media_local_directory');
        if ($extraDir) {
            $targetFile = rtrim($extraDir, '/') . '/' . ltrim($storageKey, '/');
            if (file_exists($targetFile)) {
                @unlink($targetFile);
            }
        }
    }

    /**
     * Set an image as primary (moves it to position 0 within its bucket).
     */
    public function setPrimary(ProductImage $image, ?int $adminUserId = null, ?Request $request = null): void
    {
        DB::transaction(function () use ($image, $adminUserId, $request) {
            $all = ProductImage::where('product_id', $image->product_id)
                ->where('is_amazon_main_image', (bool) $image->is_amazon_main_image)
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
     * Move an image up (earlier) or down (later) within its bucket.
     */
    public function movePosition(ProductImage $image, string $direction, ?int $adminUserId = null, ?Request $request = null): void
    {
        DB::transaction(function () use ($image, $direction, $adminUserId, $request) {
            $images = ProductImage::where('product_id', $image->product_id)
                ->where('is_amazon_main_image', (bool) $image->is_amazon_main_image)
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
