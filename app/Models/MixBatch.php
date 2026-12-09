<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class MixBatch extends Model
{
    use HasFactory;

    protected $fillable = [
        'batch_number',
        'house_id',
        'destination_type',
        'destination_house_id',
        'target_department_id',
        'total_used_weight',
        'output_weight',
        'wastage_weight',
        'wastage_percent',
        'qr_payload',
        'created_by',
        'mixed_at',
        'notes',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'total_used_weight' => 'decimal:3',
            'output_weight' => 'decimal:3',
            'wastage_weight' => 'decimal:3',
            'wastage_percent' => 'decimal:2',
            'mixed_at' => 'datetime',
        ];
    }

    public function house(): BelongsTo
    {
        return $this->belongsTo(House::class)->withTrashed();
    }

    public function destinationHouse(): BelongsTo
    {
        return $this->belongsTo(House::class, 'destination_house_id')->withTrashed();
    }

    public function targetDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'target_department_id')->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function slips(): BelongsToMany
    {
        return $this->belongsToMany(Slip::class, 'mix_batch_slips')
            ->withPivot(['weight_used', 'qty_used'])
            ->withTimestamps();
    }
}
