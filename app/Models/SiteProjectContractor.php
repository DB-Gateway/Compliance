<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SiteProjectContractor extends Model
{
    use HasFactory;

    protected $fillable = [
        'site_project_plan_id',
        'sort_order',
        'name',
        'bid_comparison',
        'bid_comparison_file_id',
        'awarded',
        'award_reason',
        'total_contract_cost',
        'proposal_file_id',
        'inspection_report_file_id',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'awarded' => 'boolean',
            'bid_comparison' => 'decimal:2',
            'total_contract_cost' => 'decimal:2',
        ];
    }

    public function projectPlan(): BelongsTo
    {
        return $this->belongsTo(SiteProjectPlan::class, 'site_project_plan_id');
    }

    public function proposalFile(): BelongsTo
    {
        return $this->belongsTo(SiteFile::class, 'proposal_file_id');
    }

    public function inspectionReportFile(): BelongsTo
    {
        return $this->belongsTo(SiteFile::class, 'inspection_report_file_id');
    }
}
