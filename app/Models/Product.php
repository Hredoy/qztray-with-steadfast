<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    public const STATUS_PREORDER_ONLY = 'preorder_only';

    protected $fillable = ['name', 'sku', 'description', 'category_id', 'image_path', 'type', 'status', 'brand_id', 'unit_id', 'tax_id', 'funder_id', 'show_online', 'online_preorder', 'arrival_note', 'video_path'];

    protected $casts = ['show_online' => 'boolean', 'online_preorder' => 'boolean'];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function options(): HasMany
    {
        return $this->hasMany(ProductOption::class)->orderBy('position');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    /**
     * Fuzzy-match candidates for duplicate detection: same-ish name via Levenshtein distance,
     * or an exact SKU collision. Used to warn on save rather than block it.
     */
    public static function findLikelyDuplicates(string $name, ?string $sku, ?int $excludeId = null): \Illuminate\Support\Collection
    {
        $name = trim($name);

        $candidates = self::query()
            ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))
            ->when($sku, fn ($q) => $q->orWhere('sku', $sku))
            ->orWhere('name', 'like', '%'.$name.'%')
            ->get();

        return $candidates->filter(function (self $product) use ($name, $sku) {
            if ($sku && $product->sku === $sku) {
                return true;
            }

            $distance = levenshtein(mb_strtolower($product->name), mb_strtolower($name));
            $threshold = max(2, (int) floor(mb_strlen($name) * 0.2));

            return $distance <= $threshold;
        })->values();
    }

    public function defaultVariant(): ?ProductVariant
    {
        return $this->variants()->first();
    }

    public function totalStock(): int
    {
        return $this->variants()->sum('stock');
    }

    public function funder(): BelongsTo
    {
        return $this->belongsTo(Funder::class);
    }
}
