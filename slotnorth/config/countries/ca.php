<?php

declare(strict_types=1);

// Everything that differs by country. Rates are percentages from section 3 of the build guide;
// "confirmed" is false where the guide asks for validation or an accountant.

return [
    'code' => 'CA',
    'currency' => 'CAD',
    'phone_prefix' => '+1',
    'postal_pattern' => '/^[ABCEGHJ-NPRSTVXY]\d[ABCEGHJ-NPRSTV-Z] \d[ABCEGHJ-NPRSTV-Z]\d$/',
    'retention_years' => 10,
    'adult_age' => 18,
    'signup_provinces' => ['ON'],
    // West of the 90th meridian Ontario keeps UTC-5 all year since November 1, 2026. Time zone data
    // from 2026e or later has this under America/Winnipeg.
    'timezones' => ['America/Toronto', 'America/Winnipeg', 'America/Atikokan'],
    'formats' => [
        'en-CA' => ['date' => 'EEEE, MMMM d, y', 'time' => 'h:mm a', 'date_time' => 'EEEE, MMMM d, y, h:mm a', 'short_date' => 'EEE, MMM d', 'plain_date' => 'MMMM d, y', 'day' => 'EEEE, MMMM d'],
        'fr-CA' => ['date' => 'EEEE d MMMM y', 'time' => "H 'h' mm", 'date_time' => "EEEE d MMMM y, H 'h' mm", 'short_date' => 'EEE d MMM', 'plain_date' => 'd MMMM y', 'day' => 'EEEE d MMMM'],
    ],
    'provinces' => [
        'AB' => ['name' => ['en-CA' => 'Alberta', 'fr-CA' => 'Alberta'], 'tax' => 'GST', 'rate' => 5.0, 'confirmed' => false],
        'BC' => ['name' => ['en-CA' => 'British Columbia', 'fr-CA' => 'Colombie-Britannique'], 'tax' => 'GST', 'rate' => 5.0, 'provincial_rate' => 7.0, 'confirmed' => false],
        'MB' => ['name' => ['en-CA' => 'Manitoba', 'fr-CA' => 'Manitoba'], 'tax' => 'GST', 'rate' => 5.0, 'provincial_rate' => 7.0, 'confirmed' => false],
        'NB' => ['name' => ['en-CA' => 'New Brunswick', 'fr-CA' => 'Nouveau-Brunswick'], 'tax' => 'HST', 'rate' => 15.0, 'confirmed' => true],
        'NL' => ['name' => ['en-CA' => 'Newfoundland and Labrador', 'fr-CA' => 'Terre-Neuve-et-Labrador'], 'tax' => 'HST', 'rate' => 15.0, 'confirmed' => true],
        'NS' => ['name' => ['en-CA' => 'Nova Scotia', 'fr-CA' => 'Nouvelle-Écosse'], 'tax' => 'HST', 'rate' => 14.0, 'confirmed' => true],
        'NT' => ['name' => ['en-CA' => 'Northwest Territories', 'fr-CA' => 'Territoires du Nord-Ouest'], 'tax' => 'GST', 'rate' => 5.0, 'confirmed' => false],
        'NU' => ['name' => ['en-CA' => 'Nunavut', 'fr-CA' => 'Nunavut'], 'tax' => 'GST', 'rate' => 5.0, 'confirmed' => false],
        'ON' => ['name' => ['en-CA' => 'Ontario', 'fr-CA' => 'Ontario'], 'tax' => 'HST', 'rate' => 13.0, 'confirmed' => true],
        'PE' => ['name' => ['en-CA' => 'Prince Edward Island', 'fr-CA' => 'Île-du-Prince-Édouard'], 'tax' => 'HST', 'rate' => 15.0, 'confirmed' => true],
        'QC' => ['name' => ['en-CA' => 'Quebec', 'fr-CA' => 'Québec'], 'tax' => 'GST', 'rate' => 5.0, 'confirmed' => false],
        'SK' => ['name' => ['en-CA' => 'Saskatchewan', 'fr-CA' => 'Saskatchewan'], 'tax' => 'GST', 'rate' => 5.0, 'confirmed' => false],
        'YT' => ['name' => ['en-CA' => 'Yukon', 'fr-CA' => 'Yukon'], 'tax' => 'GST', 'rate' => 5.0, 'confirmed' => false],
    ],
    'tax_labels' => [
        'en-CA' => ['GST' => 'GST', 'HST' => 'HST'],
        'fr-CA' => ['GST' => 'TPS', 'HST' => 'TVH'],
    ],
];
