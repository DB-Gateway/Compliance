<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class FacilityOption extends Model
{
    public const CLASSIFICATION = 'facility_classification';

    public const TYPE = 'facility_type';

    public const HUB = 'facility_hub';

    public const FIELDS = [self::CLASSIFICATION, self::TYPE, self::HUB];

    protected $fillable = ['field', 'name', 'normalized_name'];

    /**
     * @return array<string, string>
     */
    public static function choices(string $field): array
    {
        return self::query()->where('field', $field)->orderBy('name')->pluck('name', 'name')->all();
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
