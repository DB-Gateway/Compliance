<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class Company extends Model
{
    use HasFactory;

    protected $fillable = [
        'legal_name',
        'document_acronym',
        'legal_address',
        'tin',
        'is_active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function documentFolderName(): string
    {
        return match ($this->document_acronym) {
            'AUTOWELT' => $this->legal_name,
            default => $this->legal_name.' ('.$this->documentAcronym().')',
        };
    }

    protected static function booted(): void
    {
        static::creating(function (Company $company): void {
            if (! filled($company->document_acronym)) {
                $company->document_acronym = static::uniqueDocumentAcronym($company->legal_name);
            }
        });
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public static function uniqueDocumentAcronym(string $legalName, ?int $ignoreId = null): string
    {
        $base = static::initialsFor($legalName);
        $candidate = $base;
        $suffix = 2;

        while (static::query()
            ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
            ->where('document_acronym', $candidate)
            ->exists()) {
            $tail = (string) $suffix;
            $candidate = substr($base, 0, 32 - strlen($tail)).$tail;
            $suffix++;
        }

        return $candidate;
    }

    public function documentAcronym(): string
    {
        if ($this->document_acronym) {
            return $this->document_acronym;
        }

        return static::initialsFor($this->legal_name) ?: 'CO'.$this->id;
    }

    private static function initialsFor(string $legalName): string
    {
        $words = preg_split('/[^A-Za-z0-9]+/', Str::ascii($legalName), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $initials = implode('', array_map(fn ($word) => $word[0], $words));

        return strtoupper(substr($initials, 0, 32)) ?: 'CO';
    }

    public function sites(): HasMany
    {
        return $this->hasMany(Site::class);
    }

    public function corporateDocuments(): HasMany
    {
        return $this->hasMany(CorporateDocument::class)->orderByDesc('version_number');
    }

    public function currentCorporateDocuments(): HasMany
    {
        return $this->hasMany(CorporateDocument::class)->where('is_current', true);
    }

    public function currentCompanyWideCorporateDocuments(): HasMany
    {
        return $this->currentCorporateDocuments()->whereNull('site_id');
    }

    /** @return Collection<string, CorporateDocument> */
    public function currentApplicantDocuments(?Site $site = null): Collection
    {
        $companyDocuments = $this->currentCompanyWideCorporateDocuments->toBase()->keyBy('document_type');

        return $site === null ? $companyDocuments : $companyDocuments->replace(
            $site->currentCorporateDocuments->where('company_id', $this->id)->keyBy('document_type')
        );
    }
}
