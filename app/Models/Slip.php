<?php

namespace App\Models;

use App\Enums\SlipStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Slip extends Model
{
    use HasFactory;

    protected $fillable = [
        'slip_number',
        'receipt_id',
        'house_id',
        'department_id',
        'location_name',
        'product_id',
        'product_variant_id',
        'colour_id',
        'qty',
        'gross_weight',
        'tare_weight',
        'net_weight',
        'approved_weight',
        'held_weight',
        'rejected_weight',
        'consumed_weight',
        'status',
        'qr_payload',
        'created_by',
        'decided_by',
        'decided_at',
        'decision_reason',
        'notes',
        'voice_note_path',
        'photo_path',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'gross_weight' => 'decimal:3',
            'tare_weight' => 'decimal:3',
            'net_weight' => 'decimal:3',
            'approved_weight' => 'decimal:3',
            'held_weight' => 'decimal:3',
            'rejected_weight' => 'decimal:3',
            'consumed_weight' => 'decimal:3',
            'status' => SlipStatus::class,
            'decided_at' => 'datetime',
        ];
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Receipt::class);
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

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    public function mixBatches(): BelongsToMany
    {
        return $this->belongsToMany(MixBatch::class, 'mix_batch_slips')
            ->withPivot(['weight_used', 'qty_used'])
            ->withTimestamps();
    }

    public function remainingUndecidedWeight(): float
    {
        return round(
            max(
                0.0,
                (float) $this->net_weight
                - (float) $this->approved_weight
                - (float) $this->held_weight
                - (float) $this->rejected_weight
            ),
            3
        );
    }

    public function availableApprovedWeight(): float
    {
        return round(
            max(0.0, (float) $this->approved_weight - (float) $this->consumed_weight),
            3
        );
    }
}
