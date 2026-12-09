<?php

namespace App\Models;

use App\Services\PermitsLicenses\PermitReferenceSequence;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class DealerApplication extends Model
{
    use HasFactory;

    public const LIFECYCLE_SECTIONS = [
        'dealer-information' => 'Dealer Information',
        'documents' => 'Dealer Documents',
        'corporate-documents' => 'Documents from Other Dept.',
        'lease-details' => 'Lease Details',
        'project-plan-billing' => 'Project Plan',
    ];

    protected $fillable = [
        'reference_code',
        'site_id',
        'proposed_location',
        'remarks',
        'status',
        'current_stage',
        'bp_status',
        'bp_distributor',
        'bp_date',
        'bp_file_id',
        'bp_notes',
        'noa_status',
        'noa_date',
        'noa_file_id',
        'sec_cert_status',
        'sec_cert_date',
        'sec_cert_signatory',
        'sec_cert_reused',
        'sec_cert_file_id',
        'other_docs_dispatched',
        'other_docs_dispatched_date',
        'selected_fs_id',
        'selected_vat_id',
        'selected_sec_id',
        'selected_gis_id',
        'da_status',
        'da_date',
        'da_file_id',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'bp_date' => 'date',
            'noa_date' => 'date',
            'sec_cert_date' => 'date',
            'sec_cert_reused' => 'boolean',
            'other_docs_dispatched_date' => 'date',
            'da_date' => 'date',
        ];
    }

    public static function nextReferenceCode(): string
    {
        $year = now(config('compliance.sla.timezone', 'Asia/Manila'))->year;

        return PermitReferenceSequence::reserve("DD-{$year}-", 3, static::query()->toBase(), 'reference_code');
    }

    public static function completionPercent(int $completedSections, int $totalSections, bool $confirmed = false): int
    {
        if ($totalSections === 0) {
            return 0;
        }

        return min((int) round(($completedSections / $totalSections) * 100), $confirmed ? 100 : 99);
    }

    public static function normalizeSecretaryCertificateStatus(?string $status): string
    {
        return in_array($status, ['notarized', 'reused'], true) ? 'notarized' : 'pending_notarization';
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function canRequestCompanyDocuments(): bool
    {
        return $this->hasUploadedBusinessPlan();
    }

    public function hasApprovedBusinessPlan(): bool
    {
        return $this->bp_status === 'approved' && $this->hasUploadedBusinessPlan();
    }

    private function hasUploadedBusinessPlan(): bool
    {
        if (! $this->bp_file_id) {
            return false;
        }

        $plan = $this->bpFile;

        return $plan !== null
            && $plan->site_id === $this->site_id
            && filled($plan->file_path)
            && Storage::disk('local')->fileExists($plan->file_path);
    }

    public function bpFile(): BelongsTo
    {
        return $this->belongsTo(SiteFile::class, 'bp_file_id');
    }

    public function noaFile(): BelongsTo
    {
        return $this->belongsTo(SiteFile::class, 'noa_file_id');
    }

    public function secCertFile(): BelongsTo
    {
        return $this->belongsTo(SiteFile::class, 'sec_cert_file_id');
    }

    public function daFile(): BelongsTo
    {
        return $this->belongsTo(SiteFile::class, 'da_file_id');
    }
}
