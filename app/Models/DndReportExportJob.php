<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DndReportExportJob extends Model
{
    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    public const FORMAT_PDF = 'pdf';

    public const FORMAT_XLSX = 'xlsx';

    public const RETENTION_DAYS = 14;

    protected $fillable = [
        'requested_by',
        'title',
        'format',
        'status',
        'section_count',
        'row_count',
        'file_name',
        'file_path',
        'file_size',
        'options_json',
        'error_message',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'section_count' => 'integer',
            'row_count' => 'integer',
            'file_size' => 'integer',
            'options_json' => 'array',
            'expires_at' => 'datetime',
        ];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
