<?php

namespace App\Models;

use App\Enums\PartyType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Party extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'type',
        'name',
        'contact_person',
        'phone',
        'city',
        'address',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'type' => PartyType::class,
            'is_active' => 'boolean',
        ];
    }
}
