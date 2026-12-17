<?php

namespace App\Models;

use App\Enums\CuttingTaskStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CuttingTask extends Model
{
    use HasFactory;

    protected $fillable = [
        'task_number',
        'qr_payload',
        'house_id',
        'department_id',
        'location_name',
        'machine_id',
        'assigned_to',
        'input_product_id',
        'input_variant_id',
        'input_colour_id',
        'source_slip_id',
        'output_product_id',
        'output_variant_id',
        'output_colour_id',
        'issued_qty',
        'issued_weight',
        'consumed_qty',
        'consumed_weight',
        'output_qty',
        'output_weight',
        'balance_qty',
        'balance_weight',
        'wastage_weight',
        'wastage_percent',
        'status',
        'transferred_to_house_work',
        'house_work_transferred_at',
        'started_at',
        'completed_at',
        'created_by',
        'completed_by',
        'notes',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'issued_qty' => 'integer',
            'issued_weight' => 'decimal:3',
            'consumed_qty' => 'integer',
            'consumed_weight' => 'decimal:3',
            'output_qty' => 'integer',
            'output_weight' => 'decimal:3',
            'balance_qty' => 'integer',
            'balance_weight' => 'decimal:3',
            'wastage_weight' => 'decimal:3',
            'wastage_percent' => 'decimal:2',
            'status' => CuttingTaskStatus::class,
            'transferred_to_house_work' => 'boolean',
            'house_work_transferred_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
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

    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class)->withTrashed();
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to')->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by')->withTrashed();
    }

    public function sourceSlip(): BelongsTo
    {
        return $this->belongsTo(Slip::class, 'source_slip_id');
    }

    public function inputProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'input_product_id')->withTrashed();
    }

    public function inputVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'input_variant_id');
    }

    public function inputColour(): BelongsTo
    {
        return $this->belongsTo(ProductVariantColour::class, 'input_colour_id');
    }

    public function outputProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'output_product_id')->withTrashed();
    }

    public function outputVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'output_variant_id');
    }

    public function outputColour(): BelongsTo
    {
        return $this->belongsTo(ProductVariantColour::class, 'output_colour_id');
    }
}
