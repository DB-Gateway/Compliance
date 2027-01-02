<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class FacilityOption extends Model
{
    public const CACHE_KEY = 'dnd.facility_options.all_by_field';

    public const CLASSIFICATION = 'facility_classification';

    public const TYPE = 'facility_type';

    public const HUB = 'facility_hub';

    public const FIELDS = [self::CLASSIFICATION, self::TYPE, self::HUB];

    protected $fillable = ['field', 'name', 'normalized_name'];

    protected static function booted(): void
    {
        static::saved(static fn (): bool => self::clearCache());
        static::deleted(static fn (): bool => self::clearCache());
    }

    public static function clearCache(): bool
    {
        return Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return array<string, string>
     */
    public static function choices(string $field): array
    {
        return self::query()->where('field', $field)->orderBy('name')->pluck('name', 'name')->all();
    }

    /**
     * @return array<string, array<string, string>>
     */
    public static function allChoicesByField(): array
    {
        return Cache::remember(self::CACHE_KEY, now()->addHour(), static function (): array {
            $grouped = array_fill_keys(self::FIELDS, []);
            foreach (self::query()->orderBy('name')->get(['field', 'name']) as $option) {
                if (array_key_exists($option->field, $grouped)) {
                    $grouped[$option->field][$option->name] = $option->name;
                }
            }

            return $grouped;
        });
    }

    /** Check that a custom option still exists and hold it until the site assignment commits. */
    public static function lockSelection(string $field, ?string $value, array $defaults = []): void
    {
        if (filled($value) && ! in_array($value, $defaults, true)
            && ! self::query()->where('field', $field)->where('name', $value)->lockForUpdate()->first(['id'])) {
            throw ValidationException::withMessages([$field => 'This option was removed. Choose another option.']);
        }
    }
}
