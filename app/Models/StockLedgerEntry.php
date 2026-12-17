<?php

namespace App\Models;

use App\Enums\LedgerEntryType;
use App\Enums\StockBucket;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class StockLedgerEntry extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = [
        'house_id',
        'floor',
        'department_id',
        'location_name',
        'stock_bucket',
        'product_id',
        'product_variant_id',
        'colour_id',
        'entry_type',
        'qty_delta',
        'weight_delta',
        'running_balance_weight',
        'unit_cost',
        'reference_type',
        'reference_id',
        'reference_code',
        'reason',
        'actor_id',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'entry_type' => LedgerEntryType::class,
            'stock_bucket' => StockBucket::class,
            'qty_delta' => 'integer',
            'weight_delta' => 'decimal:3',
            'running_balance_weight' => 'decimal:3',
            'unit_cost' => 'decimal:2',
            'occurred_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Stock ledger entries are append-only and cannot be updated.');
        });

        static::deleting(function (): void {
            throw new LogicException('Stock ledger entries are append-only and cannot be deleted.');
        });
    }

    public function house(): BelongsTo
    {
        return $this->belongsTo(House::class)->withTrashed();
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class)->withTrashed();
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function colour(): BelongsTo
    {
        return $this->belongsTo(ProductVariantColour::class, 'colour_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id')->withTrashed();
    }
}
