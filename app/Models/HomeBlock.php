<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class HomeBlock extends Model
{
    protected $table = 'home_blocks';
    protected $primaryKey = 'id';
    public $timestamps = true;

    protected $guarded = [];

    protected $casts = [
        'type' => \App\Enums\HomeBlockType::class,
        'position' => 'integer',
        'is_visible' => 'boolean',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'version' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected $appends = [
        'image_url',
        'mobile_image_url',
    ];

    public function railCategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'rail_category_id', 'id');
    }

    public function homeBlockItems(): HasMany
    {
        return $this->hasMany(HomeBlockItem::class, 'block_id', 'id');
    }

    public static function resolveStorageUrl(?string $key): ?string
    {
        if (!$key) {
            return null;
        }

        $raw = trim($key);
        if ($raw === '') {
            return null;
        }

        if (str_starts_with($raw, 'http://') || str_starts_with($raw, 'https://')) {
            return $raw;
        }

        if (str_starts_with($raw, '/images/') || str_starts_with($raw, 'images/') || str_starts_with($raw, '/brand/') || str_starts_with($raw, 'brand/')) {
            return asset(ltrim($raw, '/'));
        }

        if (str_starts_with($raw, '/media/')) {
            return url($raw);
        }

        $cleanKey = ltrim($raw, '/');

        if (file_exists(public_path($cleanKey))) {
            return asset($cleanKey);
        }

        $localFile = storage_path('app/public/media/' . $cleanKey);
        if (file_exists($localFile)) {
            return url('/media/' . $cleanKey);
        }

        try {
            if (request()->hasHeader('host')) {
                $host = request()->getHost();
                if (filter_var($host, FILTER_VALIDATE_IP) || in_array($host, ['localhost', '127.0.0.1'], true)) {
                    return url('/media/' . $cleanKey);
                }
            }
        } catch (\Throwable $e) {
            // CLI or testing without HTTP request
        }

        $base = config('store.media_base_url');
        if ($base) {
            if (str_ends_with($base, '/ds-web') && str_starts_with($cleanKey, 'ds-web/')) {
                $cleanKey = substr($cleanKey, 7);
            }
            return rtrim($base, '/') . '/' . ltrim($cleanKey, '/');
        }

        return url('/media/' . $cleanKey);
    }

    public function getImageUrlAttribute(): ?string
    {
        return static::resolveStorageUrl($this->image_storage_key);
    }

    public function getMobileImageUrlAttribute(): ?string
    {
        return static::resolveStorageUrl($this->mobile_image_storage_key);
    }
}
