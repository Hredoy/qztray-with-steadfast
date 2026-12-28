<?php

namespace App\Models;

use App\Models\Concerns\HasImage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    use HasImage;

    protected $fillable = ['name', 'parent_id'];

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function children(): HasMany
    {
        return $this->hasMany(Category::class, 'parent_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    /** True if $id is this category or one of its descendants. */
    public function hasInTree(int $id): bool
    {
        for ($n = Category::find($id); $n; $n = $n->parent_id ? Category::find($n->parent_id) : null) {
            if ($n->id === $this->id) {
                return true;
            }
        }

        return false;
    }
}
