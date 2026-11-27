<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CorporateDocument extends Model
{
    use HasFactory;

    public const TYPE_VAT_2303 = 'vat_2303';

    public const TYPE_SEC_REGISTRATION = 'sec_registration';

    public const TYPE_GIS = 'gis';

    public const TYPES = [
        self::TYPE_VAT_2303 => 'VAT Registration (Form 2303)',
        self::TYPE_SEC_REGISTRATION => 'SEC Registration',
        self::TYPE_GIS => 'General Information Sheet (GIS)',
    ];

    protected $fillable = [
        'company_id',
        'document_type',
        'version_number',
        'document_label',
        'document_number',
        'filing_date',
        'effective_date',
        'file_path',
        'original_file_name',
        'mime_type',
        'file_size',
        'file_sha256',
        'is_current',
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

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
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
}
