<?php

return [
    'regions' => [
        'ncr-district-1' => 'NCR District 1',
        'ncr-district-2' => 'NCR District 2',
        'ncr-district-3' => 'NCR District 3',
        'ncr-district-4' => 'NCR District 4',
        'south-luzon' => 'South Luzon',
        'north-luzon' => 'North Luzon',
        'visayas' => 'Visayas',
        'south-mindanao' => 'South Mindanao',
        'north-mindanao' => 'North Mindanao',
    ],

    // Directory groupings for branches still assigned to a broad master area.
    'legacy_city_regions' => [
        'ncr' => [
            'ncr-district-1' => ['Manila'],
            'ncr-district-2' => ['Mandaluyong', 'Marikina', 'Pasig', 'Quezon City', 'San Juan'],
            'ncr-district-3' => ['Caloocan', 'Malabon', 'Navotas', 'Valenzuela'],
            'ncr-district-4' => ['Las Piñas', 'Makati', 'Muntinlupa', 'Parañaque', 'Pasay', 'Pateros', 'Taguig'],
            'south-luzon' => ['Bacoor', 'Cainta', 'San Mateo'],
        ],
        'mindanao' => [
            'south-mindanao' => ['Buhangin', 'Cotabato', 'Digos', 'Lanang', 'Matina', 'Panabo', 'Tagum'],
            'north-mindanao' => ['Cagayan De Oro', 'Cagayan De Oro-Kauswagan', 'Iligan', 'San Francisco', 'Valencia'],
        ],
    ],
];
