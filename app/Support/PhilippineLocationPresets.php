<?php

namespace App\Support;

use App\Models\LocationPreset;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

final class PhilippineLocationPresets
{
    /** @var array<string, list<string>> */
    public const PRESETS_BY_REGION = [
        'NCR District 1' => [
            'Manila',
        ],
        'NCR District 2' => [
            'Mandaluyong City',
            'Marikina City',
            'Pasig City',
            'Quezon City',
            'San Juan City',
        ],
        'NCR District 3' => [
            'Caloocan City',
            'Malabon City',
            'Navotas City',
            'Valenzuela City',
        ],
        'NCR District 4' => [
            'Las Piñas City',
            'Makati City',
            'Muntinlupa City',
            'Parañaque City',
            'Pasay City',
            'Pateros',
            'Taguig City',
        ],
        'North Luzon' => [
            'Angeles City',
            'Baguio City',
            'Balanga City',
            'Baliwag City',
            'Bayombong',
            'Cabanatuan City',
            'Cauayan City',
            'Dagupan City',
            'Ilagan City',
            'La Trinidad',
            'Laoag City',
            'Lingayen',
            'Malolos City',
            'Marilao',
            'Meycauayan City',
            'Olongapo City',
            'Palayan City',
            'San Fernando City (La Union)',
            'San Fernando City (Pampanga)',
            'San Jose del Monte City',
            'Santiago City',
            'Tabuk City',
            'Tarlac City',
            'Tuguegarao City',
            'Urdaneta City',
            'Vigan City',
        ],
        'South Luzon' => [
            'Antipolo City',
            'Bacoor City',
            'Batangas City',
            'Biñan City',
            'Boac',
            'Cabuyao City',
            'Cainta',
            'Calamba City',
            'Calapan City',
            'Carmona City',
            'Daet',
            'Dasmariñas City',
            'General Trias City',
            'Imus City',
            'Legazpi City',
            'Lipa City',
            'Lucena City',
            'Mamburao',
            'Masbate City',
            'Naga City (Camarines Sur)',
            'Pili',
            'Puerto Princesa City',
            'Romblon',
            'San Mateo',
            'San Pablo City',
            'San Pedro City',
            'Santa Cruz',
            'Santa Rosa City',
            'Santo Tomas City',
            'Sorsogon City',
            'Tagaytay City',
            'Tanauan City',
            'Taytay',
            'Trece Martires City',
            'Virac',
        ],
        'Visayas' => [
            'Bacolod City',
            'Bohol',
            'Borongan City',
            'Calbayog City',
            'Catarman',
            'Catbalogan City',
            'Cebu City',
            'Cebu South',
            'Dumaguete City',
            'Gorordo',
            'Iloilo City',
            'Kalibo',
            'Lapu-Lapu City',
            'Maasin City',
            'Mandaue City',
            'Naga City (Cebu)',
            'Naval',
            'NRA',
            'Ormoc City',
            'Roxas City',
            'San Jose de Buenavista',
            'Tacloban City',
            'Tagbilaran City',
            'Talisay City (Cebu)',
            'Talisay City (Negros Occidental)',
            'V.Rama',
        ],
        'North Mindanao' => [
            'Bayugan City',
            'Butuan City',
            'Cabadbaran City',
            'Cagayan de Oro City',
            'Cagayan de Oro-Kauswagan',
            'Dipolog City',
            'Iligan City',
            'Ipil',
            'Isabela City',
            'Malaybalay City',
            'Mambajao',
            'Oroquieta City',
            'Ozamiz City',
            'Pagadian City',
            'Prosperidad',
            'San Francisco',
            'Surigao City',
            'Tandag City',
            'Valencia City',
            'Zamboanga City',
        ],
        'South Mindanao' => [
            'Alabel',
            'Buhangin',
            'Cotabato City',
            'Davao City',
            'Digos City',
            'General Santos City',
            'Isulan',
            'Jolo',
            'Kidapawan City',
            'Koronadal City',
            'Lanang',
            'Marawi City',
            'Mati City',
            'Matina',
            'Nabunturan',
            'Panabo City',
            'Tacurong City',
            'Tagum City',
        ],
    ];

    /** @return list<array{city: string, region: string}> */
    public static function options(): array
    {
        if (self::usesDatabase()) {
            $items = LocationPreset::query()
                ->get(['city', 'region'])
                ->map(static fn (LocationPreset $preset): array => [
                    'city' => $preset->city,
                    'region' => $preset->region,
                ])
                ->all();

            usort($items, static fn (array $a, array $b): int => strnatcasecmp($a['city'], $b['city']));

            return $items;
        }

        $items = [];
        foreach (self::PRESETS_BY_REGION as $region => $cities) {
            foreach ($cities as $city) {
                $items[] = ['city' => $city, 'region' => $region];
            }
        }

        usort($items, static fn (array $a, array $b): int => strnatcasecmp($a['city'], $b['city']));

        return $items;
    }

    /** @return list<array{id: int|null, city: string, region: string, inUse: bool}> */
    public static function directoryOptions(): array
    {
        if (self::usesDatabase()) {
            return LocationPreset::directoryItems();
        }

        return array_map(
            static fn (array $item): array => [
                'id' => null,
                'city' => $item['city'],
                'region' => $item['region'],
                'inUse' => false,
            ],
            self::options(),
        );
    }

    public static function mappedRegionForCity(?string $city): ?string
    {
        $needle = mb_strtolower(Str::squish((string) $city));
        if ($needle === '') {
            return null;
        }

        if (self::usesDatabase()) {
            $region = LocationPreset::query()
                ->where('normalized_city', $needle)
                ->value('region');

            return is_string($region) ? $region : null;
        }

        foreach (self::PRESETS_BY_REGION as $region => $cities) {
            foreach ($cities as $presetCity) {
                if (mb_strtolower($presetCity) === $needle) {
                    return $region;
                }
            }
        }

        return null;
    }

    public static function canonicalCityName(?string $city): ?string
    {
        $needle = mb_strtolower(Str::squish((string) $city));
        if ($needle === '') {
            return null;
        }

        if (self::usesDatabase()) {
            $canonical = LocationPreset::query()
                ->where('normalized_city', $needle)
                ->value('city');

            return is_string($canonical) ? $canonical : null;
        }

        foreach (self::PRESETS_BY_REGION as $cities) {
            foreach ($cities as $presetCity) {
                if (mb_strtolower($presetCity) === $needle) {
                    return $presetCity;
                }
            }
        }

        return null;
    }

    /** @var array<int, bool> */
    private static array $usesDatabaseCache = [];

    private static function usesDatabase(): bool
    {
        $containerId = spl_object_id(app());
        if (array_key_exists($containerId, self::$usesDatabaseCache)) {
            return self::$usesDatabaseCache[$containerId];
        }

        try {
            return self::$usesDatabaseCache[$containerId] = Schema::hasTable('location_presets');
        } catch (\Throwable) {
            return self::$usesDatabaseCache[$containerId] = false;
        }
    }
}
