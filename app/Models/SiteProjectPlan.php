<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SiteProjectPlan extends Model
{
    use HasFactory;

    protected $fillable = [
        'site_id',
        'project_type',
        'retention_percentage',
        'project_status',
        'start_date',
        'target_completion_date',
        'revised_target_date',
        'target_revision_reason',
        'actual_end_date',
        'turnover_date',
        'punch_list_resolved',
        'ocular_inspection_status',
        'ocular_inspection_report_file_id',
        'architectural_approval_status',
        'final_architectural_plan_file_id',
        'bid_comparison_file_id',
        'building_permit_number',
        'building_permit_date',
        'building_permit_file_id',
        'occupancy_permit_number',
        'occupancy_permit_date',
        'occupancy_permit_file_id',
        'certificate_of_completion_file_id',
        'gateway_acceptance_status',
        'disciplines',
        'soas',
    ];

    public static function retentionCents(int $costCents, string $percentage): int
    {
        $basisPoints = (int) round((float) $percentage * 100);

        return intdiv($costCents * $basisPoints + 5000, 10000);
    }

    protected function casts(): array
    {
        return [
            'retention_percentage' => 'decimal:2',
            'start_date' => 'date',
            'target_completion_date' => 'date',
            'revised_target_date' => 'date',
            'actual_end_date' => 'date',
            'turnover_date' => 'date',
            'punch_list_resolved' => 'boolean',
            'building_permit_date' => 'date',
            'occupancy_permit_date' => 'date',
            'disciplines' => 'array',
            'soas' => 'array',
        ];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function contractors(): HasMany
    {
        return $this->hasMany(SiteProjectContractor::class)->orderBy('sort_order');
    }

    public function ocularInspectionReportFile(): BelongsTo
    {
        return $this->belongsTo(SiteFile::class, 'ocular_inspection_report_file_id');
    }

    public function finalArchitecturalPlanFile(): BelongsTo
    {
        return $this->belongsTo(SiteFile::class, 'final_architectural_plan_file_id');
    }

    public function bidComparisonFile(): BelongsTo
    {
        return $this->belongsTo(SiteFile::class, 'bid_comparison_file_id');
    }

    public function buildingPermitFile(): BelongsTo
    {
        return $this->belongsTo(SiteFile::class, 'building_permit_file_id');
    }

    public function occupancyPermitFile(): BelongsTo
    {
        return $this->belongsTo(SiteFile::class, 'occupancy_permit_file_id');
    }

    public function certificateOfCompletionFile(): BelongsTo
    {
        return $this->belongsTo(SiteFile::class, 'certificate_of_completion_file_id');
    }
}
