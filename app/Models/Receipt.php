<?php

namespace App\Models;

use App\Enums\ReceiptPurpose;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Receipt extends Model
{
    use HasFactory;

    protected $fillable = [
        'receipt_number',
        'house_id',
        'department_id',
        'location_name',
        'receipt_purpose',
        'purchase_reference',
        'purchase_date',
        'is_sample',
        'sample_reference',
        'supplier_id',
        'client_id',
        'delivery_person_id',
        'vehicle_number',
        'received_at',
        'created_by',
        'notes',
        'voice_note_path',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'receipt_purpose' => ReceiptPurpose::class,
            'purchase_date' => 'date',
            'is_sample' => 'boolean',
            'received_at' => 'datetime',
        ];
    }

    public function house(): BelongsTo
    {
        return $this->belongsTo(House::class)->withTrashed();
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class)->withTrashed();
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'supplier_id')->withTrashed();
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'client_id')->withTrashed();
    }

    public function deliveryPerson(): BelongsTo
    {
        return $this->belongsTo(DeliveryPerson::class)->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function slips(): HasMany
    {
        return $this->hasMany(Slip::class);
    }
}
