<?php

namespace App\Models;

use App\Enums\TransferStatus;
use App\Enums\TransferType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Transfer extends Model
{
    use HasFactory;

    protected $fillable = [
        'memo_number',
        'transfer_type',
        'from_house_id',
        'to_house_id',
        'client_id',
        'delivery_person_id',
        'product_id',
        'product_variant_id',
        'colour_id',
        'qty',
        'weight',
        'status',
        'dispatched_at',
        'confirmed_at',
        'created_by',
        'confirmed_by',
        'notes',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'transfer_type' => TransferType::class,
            'status' => TransferStatus::class,
            'qty' => 'integer',
            'weight' => 'decimal:3',
            'dispatched_at' => 'datetime',
            'confirmed_at' => 'datetime',
        ];
    }

    public function fromHouse(): BelongsTo
    {
        return $this->belongsTo(House::class, 'from_house_id')->withTrashed();
    }

    public function toHouse(): BelongsTo
    {
        return $this->belongsTo(House::class, 'to_house_id')->withTrashed();
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'client_id');
    }

    public function deliveryPerson(): BelongsTo
    {
        return $this->belongsTo(DeliveryPerson::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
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

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by')->withTrashed();
    }
}
