<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class LocationPreset extends Model
{
    public const DIRECTORY_CACHE_KEY = 'dnd.location_presets.directory_items';

    protected $fillable = ['city', 'normalized_city', 'region'];

    protected static function booted(): void
    {
        static::saved(static fn (): bool => self::clearDirectoryCache());
        static::deleted(static fn (): bool => self::clearDirectoryCache());
    }

    public static function clearDirectoryCache(): bool
    {
        return Cache::forget(self::DIRECTORY_CACHE_KEY);
    }

    public static function normalizeCity(string $city): string
    {
        return mb_strtolower(Str::squish($city));
    }

    /**
     * Normalized (lowercase, squished) city names currently referenced by any site or lease.
     *
     * @return list<string>
     */
    public static function inUseNormalizedCities(): array
    {
        $siteCities = Site::withoutGlobalScopes()
            ->whereNotNull('city')
            ->where('city', '!=', '')
            ->distinct()
            ->pluck('city')
            ->map(static fn (mixed $value): string => self::normalizeCity((string) $value));

        $leaseCities = SiteLease::query()
            ->whereNotNull('city')
            ->where('city', '!=', '')
            ->distinct()
            ->pluck('city')
            ->map(static fn (mixed $value): string => self::normalizeCity((string) $value));

        return $siteCities->merge($leaseCities)
            ->filter(static fn (string $value): bool => $value !== '')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return list<array{id: int, city: string, region: string, inUse: bool}>
     */
    public static function directoryItems(): array
    {
        return Cache::remember(self::DIRECTORY_CACHE_KEY, now()->addHour(), static function (): array {
            $inUseLookup = array_flip(self::inUseNormalizedCities());

            $items = self::query()
                ->get(['id', 'city', 'normalized_city', 'region'])
                ->map(static fn (self $preset): array => [
                    'id' => (int) $preset->id,
                    'city' => $preset->city,
                    'region' => $preset->region,
                    'inUse' => isset($inUseLookup[$preset->normalized_city]),
                ])
                ->all();

            usort($items, static fn (array $a, array $b): int => strnatcasecmp($a['city'], $b['city']));

            return $items;
        });
    }
}
