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

    /** Active funders for form selects. */
    public static function options()
    {
        return self::where('is_active', true)->orderByDesc('is_owner')->orderBy('name')->get(['id', 'name', 'is_owner']);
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
            ['return_capital' => true, 'profit_share_pct' => 0, 'is_active' => true],
        );
    }
}
