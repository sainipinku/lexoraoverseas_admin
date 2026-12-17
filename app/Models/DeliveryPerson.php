<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class DeliveryPerson extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'delivery_persons';

    protected $fillable = [
        'name',
        'phone',
        'vehicle_number',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function houses(): BelongsToMany
    {
        return $this->belongsToMany(House::class, 'delivery_person_house')->withTimestamps();
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(Transfer::class);
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(Receipt::class);
    }
}
