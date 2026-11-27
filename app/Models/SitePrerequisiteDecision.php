<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SitePrerequisiteDecision extends Model
{
    use HasFactory;

    public const UNDECIDED = 'undecided';

    public const APPLICABLE = 'applicable';

    public const NOT_APPLICABLE = 'not_applicable';

    public const STATUSES = [
        self::UNDECIDED => 'Undecided',
        self::APPLICABLE => 'Applicable',
        self::NOT_APPLICABLE => 'Not Applicable',
    ];

    protected $fillable = [
        'site_id',
        'prerequisite_key',
        'applicability',
        'not_applicable_reason',
        'decided_by',
        'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'decided_at' => 'datetime',
        ];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
