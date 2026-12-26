<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

final class ArchivedDocument extends Model
{
    protected $fillable = [
        'department',
        'company_id',
        'site_id',
        'dealer_application_id',
        'document_year',
        'section_key',
        'document_type',
        'title',
        'reference_number',
        'validity_date',
        'file_path',
        'original_file_name',
        'mime_type',
        'file_size',
        'file_sha256',
        'uploaded_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'document_year' => 'integer',
            'validity_date' => 'date',
            'file_size' => 'integer',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function dealerApplication(): BelongsTo
    {
        return $this->belongsTo(DealerApplication::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopeForDepartment(Builder $query, string $department): Builder
    {
        return $query->where('department', $department);
    }

    public function scopeForSite(Builder $query, int $siteId): Builder
    {
        return $query->where('site_id', $siteId);
    }

    public function revision(): string
    {
        return hash('sha256', $this->file_path);
    }

    public function isExpired(?CarbonInterface $today = null): bool
    {
        if ($this->validity_date === null) {
            return false;
        }

        $tz = config('compliance.sla.timezone', 'Asia/Manila');

        return $this->validity_date->toDateString() < ($today ?? CarbonImmutable::today($tz))->toDateString();
    }

    public function properties(?string $replaceUrl = null, ?string $deleteUrl = null): array
    {
        $disk = Storage::disk('local');
        $size = $this->file_size ?? ($this->file_path && $disk->fileExists($this->file_path) ? $disk->size($this->file_path) : null);
        $zone = config('compliance.sla.timezone', 'Asia/Manila');

        return [
            'id' => $this->id,
            'title' => $this->title,
            'filename' => $this->original_file_name,
            'type' => $this->mime_type ?: 'File',
            'size' => $size === null ? null : number_format($size).' bytes',
            'created' => $this->created_at?->timezone($zone)->format('M j, Y, g:i A'),
            'modified' => $this->updated_at?->timezone($zone)->format('M j, Y, g:i A'),
            'url' => null,
            'replaceUrl' => $replaceUrl,
            'deleteUrl' => $deleteUrl,
            'revision' => $this->revision(),
        ];
    }

    public function directoryFile(
        string $previewUrl,
        string $downloadUrl,
        ?string $replaceUrl = null,
        ?string $deleteUrl = null,
    ): array {
        $properties = $this->properties($replaceUrl, $deleteUrl);

        return [
            'storage' => $properties,
            'id' => 'archive-'.$this->id,
            'title' => $this->title,
            'file_name' => $this->original_file_name,
            'mime_type' => $this->mime_type,
            'available' => $properties['size'] !== null,
            'preview_url' => $previewUrl,
            'download_url' => $downloadUrl,
            'archived' => true,
            'document_year' => $this->document_year,
            'reference_number' => $this->reference_number,
            'expiry_date' => $this->validity_date?->toDateString(),
            'is_expired' => $this->isExpired(),
            'revision' => $this->revision(),
            'replace_url' => $replaceUrl,
            'delete_url' => $deleteUrl,
        ];
    }
}
