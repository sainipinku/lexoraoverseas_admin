<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Permission extends Model
{
    use HasFactory;

    protected $fillable = [
        'key',
        'label',
        'description',
        'is_locked_for_non_super_admin',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_locked_for_non_super_admin' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function rolePermissions(): HasMany
    {
        return $this->hasMany(RolePermission::class);
    }
}
