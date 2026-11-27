<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Company extends Model
{
    use HasFactory;

    protected $fillable = [
        'legal_name',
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

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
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
}
