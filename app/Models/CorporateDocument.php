<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class CorporateDocument extends Model
{
    use HasFactory;

    public const TYPE_VAT_2303 = 'vat_2303';

    public const TYPE_SEC_REGISTRATION = 'sec_registration';

    public const TYPE_GIS = 'gis';

    public const TYPE_FINANCIAL_STATEMENT = 'financial_statement';

    public const TYPE_SECRETARY_CERTIFICATE = 'secretary_certificate';

    /** Corporate documents included in the dealer application package (Permits & Licenses). */
    public const SHARED_TYPES = [
        self::TYPE_VAT_2303 => 'VAT Registration (Form 2303)',
        self::TYPE_SEC_REGISTRATION => 'SEC Registration',
        self::TYPE_GIS => 'General Information Sheet (GIS)',
    ];

    /** Corporate documents owned by the BIR team. */
    public const BIR_TYPES = [
        self::TYPE_FINANCIAL_STATEMENT => 'Financial Statement',
    ];

    public const TYPES = [
        self::TYPE_VAT_2303 => 'VAT Registration (Form 2303)',
        self::TYPE_SEC_REGISTRATION => 'SEC Registration',
        self::TYPE_GIS => 'General Information Sheet (GIS)',
        self::TYPE_FINANCIAL_STATEMENT => 'Financial Statement',
        self::TYPE_SECRETARY_CERTIFICATE => 'Secretary’s Certificate',
        SitePermit::TYPE_LEASE_CONTRACT => SitePermit::TYPES[SitePermit::TYPE_LEASE_CONTRACT],
        SitePermit::TYPE_TAX_DECLARATION => SitePermit::TYPES[SitePermit::TYPE_TAX_DECLARATION],
        SitePermit::TYPE_RPT_DOCUMENT => SitePermit::TYPES[SitePermit::TYPE_RPT_DOCUMENT],
        SitePermit::TYPE_BUILDING_PERMIT => SitePermit::TYPES[SitePermit::TYPE_BUILDING_PERMIT],
        SitePermit::TYPE_OCCUPANCY_PERMIT => SitePermit::TYPES[SitePermit::TYPE_OCCUPANCY_PERMIT],
    ];

    protected $fillable = [
        'company_id',
        'site_id',
        'document_type',
        'version_number',
        'document_label',
        'document_number',
        'filing_date',
        'effective_date',
        'file_path',
        'original_file_name',
        'stored_file_name',
        'mime_type',
        'file_size',
        'file_sha256',
        'is_current',
        'current_key',
        'superseded_by_id',
        'notes',
        'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'filing_date' => 'date',
            'effective_date' => 'date',
            'is_current' => 'boolean',
            'version_number' => 'integer',
            'file_size' => 'integer',
        ];
    }

    public static function uploadTypesFor(User $user): array
    {
        return match ($user->system_role) {
            User::ROLE_SYSTEM_ADMIN => self::TYPES,
            User::ROLE_PERMITS_LICENSES => array_diff_key(self::TYPES, self::BIR_TYPES),
            User::ROLE_BIR => self::BIR_TYPES,
            default => [],
        };
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function supersededBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'superseded_by_id');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->document_type] ?? $this->document_type;
    }

    public function downloadName(): string
    {
        return $this->stored_file_name ?? $this->original_file_name;
    }

    public function hasStoredFile(): bool
    {
        return filled($this->file_path) && Storage::disk('local')->fileExists($this->file_path);
    }
}
