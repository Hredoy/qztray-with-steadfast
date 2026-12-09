<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Funder extends Model
{
    use HasFactory;

    public const OLD_INVESTOR_NAME = 'Investor 1';

    protected $fillable = ['name', 'is_owner', 'return_capital', 'profit_share_pct', 'is_active', 'notes'];

    protected $casts = [
        'is_owner' => 'boolean',
        'return_capital' => 'boolean',
        'is_active' => 'boolean',
        'profit_share_pct' => 'decimal:2',
    ];

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(FunderLedgerEntry::class);
    }

    /** Active funders for form selects, plus the record's current funder (labelled inactive) so it stays editable. */
    public static function options(?int $currentId = null)
    {
        return self::where('is_active', true)->orWhere('id', $currentId)
            ->orderByDesc('is_active')->orderByDesc('is_owner')->orderBy('name')
            ->get(['id', 'name', 'is_owner', 'is_active'])
            ->map(fn ($f) => [
                'id' => $f->id, 'name' => $f->is_active ? $f->name : $f->name.' (inactive)', 'is_owner' => $f->is_owner,
            ])->values();
    }

    /** Validation rule: an active funder, or the record's unchanged current funder even if since deactivated. */
    public static function rule(?int $currentId = null): \Illuminate\Validation\Rules\Exists
    {
        return \Illuminate\Validation\Rule::exists('funders', 'id')
            ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $currentId));
    }

    public static function owner(): self
    {
        return self::firstOrCreate(
            ['is_owner' => true],
            ['name' => 'Owner', 'return_capital' => false, 'profit_share_pct' => 100, 'is_active' => true],
        );
    }

    public static function oldInvestor(): self
    {
        return self::firstOrCreate(
            ['name' => self::OLD_INVESTOR_NAME, 'is_owner' => false],
            // same safe defaults as FundingBackfill: owes nothing until the owner sets the real terms
            ['return_capital' => false, 'profit_share_pct' => 0, 'is_active' => true],
        );
    }
}
