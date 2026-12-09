<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImportBatch extends Model
{
    protected $fillable = [
        'uploaded_by',
        'filename',
        'headers',
        'column_mapping',
        'total_rows',
        'new_count',
        'update_count',
        'problem_count',
        'status',
        'raw_rows_payload',
        'preview_payload',
        'error_rows_payload',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'headers' => 'array',
            'column_mapping' => 'array',
            'raw_rows_payload' => 'array',
            'preview_payload' => 'array',
            'error_rows_payload' => 'array',
            'completed_at' => 'datetime',
        ];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by')->withTrashed();
    }
}
