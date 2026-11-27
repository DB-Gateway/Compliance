<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BusinessPermitSubmission extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_permit_application_id',
        'submission_number',
        'submitted_at',
        'submitted_by',
        'lgu_reference_number',
        'submission_notes',
        'lgu_correction_notes',
        'lgu_correction_flagged_at',
        'lgu_correction_flagged_by',
        'checklist_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'submission_number' => 'integer',
            'submitted_at' => 'datetime',
            'lgu_correction_flagged_at' => 'datetime',
            'checklist_snapshot' => 'array',
        ];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(BusinessPermitApplication::class, 'business_permit_application_id');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function correctionFlagger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lgu_correction_flagged_by');
    }
}
