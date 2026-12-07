<?php

namespace App\Models;

use App\Enums\UserRole;
use App\Services\Cache\StockDeskCacheService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RolePermission extends Model
{
    protected $fillable = [
        'role',
        'permission_id',
        'allowed',
    ];

    protected function casts(): array
    {
        return [
            'role' => UserRole::class,
            'allowed' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        $flush = fn () => app(StockDeskCacheService::class)->invalidate('rbac');
        static::saved($flush);
        static::deleted($flush);
    }

    public function permission(): BelongsTo
    {
        return $this->belongsTo(Permission::class);
    }
}
