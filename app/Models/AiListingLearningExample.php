<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiListingLearningExample extends Model
{
    protected $table = 'ai_listing_learning_examples';

    protected $fillable = [
        'category',
        'admin_user_id',
        'product_id',
        'product_title',
        'supplier_description',
        'optional_context_json',
        'initial_ai_json',
        'approved_output_json',
        'edited_fields_summary',
        'is_pinned',
    ];

    protected $casts = [
        'optional_context_json' => 'array',
        'initial_ai_json' => 'array',
        'approved_output_json' => 'array',
        'edited_fields_summary' => 'array',
        'is_pinned' => 'boolean',
    ];

    public function adminUser(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'admin_user_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function scopeForCategory(Builder $query, string $category): Builder
    {
        return $query->where('category', $category)
            ->orderByDesc('is_pinned')
            ->orderByDesc('updated_at')
            ->orderByDesc('id');
    }
}
