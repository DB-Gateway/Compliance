<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

final class LtoPreset extends Model
{
    public const CATEGORY_AUTHORIZED_REPRESENTATIVE = 'authorized_representative';

    public const CATEGORY_CORPORATE_SECRETARY = 'corporate_secretary';

    public const SLUG_AUTHORIZED_REPRESENTATIVES = 'authorized-representatives';

    public const SLUG_CORPORATE_SECRETARIES = 'corporate-secretaries';

    public const SLUGS = [
        self::SLUG_AUTHORIZED_REPRESENTATIVES => self::CATEGORY_AUTHORIZED_REPRESENTATIVE,
        self::SLUG_CORPORATE_SECRETARIES => self::CATEGORY_CORPORATE_SECRETARY,
    ];

    public const FOLDERS = [
        self::SLUG_AUTHORIZED_REPRESENTATIVES => [
            'slug' => self::SLUG_AUTHORIZED_REPRESENTATIVES,
            'category' => self::CATEGORY_AUTHORIZED_REPRESENTATIVE,
            'name' => 'Authorized Representatives',
            'singular' => 'Authorized Representative',
            'description' => 'Saved authorized representative profiles and IDs for LTO applications and renewals.',
            'icon' => 'user-round',
        ],
        self::SLUG_CORPORATE_SECRETARIES => [
            'slug' => self::SLUG_CORPORATE_SECRETARIES,
            'category' => self::CATEGORY_CORPORATE_SECRETARY,
            'name' => 'Corporate Secretaries',
            'singular' => 'Corporate Secretary',
            'description' => "Saved Secretary's Certificates and Corporate Secretary IDs for LTO applications and renewals.",
            'icon' => 'users',
        ],
    ];

    public const DEFAULT_FIXTURE_MAP = [
        'sales-support/lto-presets/defaults/Corazon_Ortega_Gateway_ID.pdf' => 'Corazon_Ortega_Gateway_ID.pdf',
        'sales-support/lto-presets/defaults/Cesario_Bruan_Gateway_ID.pdf' => 'Cesario_Bruan_Gateway_ID.pdf',
    ];

    protected $fillable = [
        'category',
        'name',
        'designation',
        'residential_address',
        'secretary_certificate',
        'id_documents',
        'is_default',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'secretary_certificate' => 'array',
            'id_documents' => 'array',
            'is_default' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopeForCategory(Builder $query, string $category): Builder
    {
        return $query->where('category', $category);
    }

    public function slug(): string
    {
        return $this->category === self::CATEGORY_CORPORATE_SECRETARY
            ? self::SLUG_CORPORATE_SECRETARIES
            : self::SLUG_AUTHORIZED_REPRESENTATIVES;
    }

    /** Ensure checked-in default fixture PDFs exist on the private local disk. */
    public static function ensureDefaultFixture(string $path): void
    {
        $fixtureFile = self::DEFAULT_FIXTURE_MAP[$path] ?? null;
        if ($fixtureFile === null) {
            return;
        }

        $disk = Storage::disk('local');
        if ($disk->fileExists($path)) {
            return;
        }

        $source = database_path('seeders/fixtures/lto-presets/'.$fixtureFile);
        if (is_file($source)) {
            $contents = file_get_contents($source);
            if ($contents !== false) {
                $disk->put($path, $contents);
            }
        }
    }

    public function ensureFixturesOnDisk(): void
    {
        if (is_array($this->secretary_certificate) && filled($this->secretary_certificate['path'] ?? null)) {
            self::ensureDefaultFixture((string) $this->secretary_certificate['path']);
        }

        foreach ($this->id_documents ?? [] as $doc) {
            if (is_array($doc) && filled($doc['path'] ?? null)) {
                self::ensureDefaultFixture((string) $doc['path']);
            }
        }
    }

    /** @return list<string> */
    public function storedPaths(): array
    {
        $paths = [];
        if (is_array($this->secretary_certificate) && filled($this->secretary_certificate['path'] ?? null)) {
            $paths[] = (string) $this->secretary_certificate['path'];
        }

        foreach ($this->id_documents ?? [] as $doc) {
            if (is_array($doc) && filled($doc['path'] ?? null)) {
                $paths[] = (string) $doc['path'];
            }
        }

        return array_values(array_unique($paths));
    }

    public static function isProtectedDefaultPath(string $path): bool
    {
        return isset(self::DEFAULT_FIXTURE_MAP[$path]);
    }
}
