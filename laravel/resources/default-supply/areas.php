<?php

/*
 * Default-supply (toimitusvelvollinen) electricity by network area, for /postinumerolotto (VOL-77).
 * App\Support\DefaultSupplyAreas reads and validates this file when it is first resolved: a malformed
 * row throws an exception naming the row and field (the tests resolve it, so they catch it first).
 *
 * - Prices are published household prices with VAT 25.5 % included: cents_per_kwh in c/kWh and
 *   exactly one of eur_per_month (€/month) or eur_per_year (€/year), as the seller publishes it
 *   (the fee for the smallest main fuse when it depends on fuse size). The other key is null or absent.
 * - Dates are Y-m-d strings. A tariff starts on the first day of a month (valid_from) and ends on
 *   the last day of a month (valid_to); valid_to null means no announced end. A row's tariffs must
 *   not overlap. reference_date is the first day of a month.
 * - valid_from null: the start is not published, and the tariff is in force on checked_on. Only the
 *   earliest tariff of a row may have it (at most one per row); its valid_to is null or not before
 *   checked_on. It counts as in force from the start of the 12-month window. The CSV leaves its
 *   start empty. Every later tariff keeps a first-of-month valid_from.
 * - municipalities_source_url / municipalities_checked_on: the network company's own page listing
 *   its municipalities and its check date. Both required when either municipality list is
 *   non-empty; both null when the network company does not publish its municipalities (the row
 *   then stays in the table but cannot be found by postcode).
 * - network_company is unique: one row per network area.
 * - note: optional short Finnish text shown with the row (e.g. a consumption-profile effect the
 *   figures leave out); null when there is none.
 * - Annual cost = month by month over the 12 months from reference_date, each month at the tariff
 *   in force on its first day; after the last valid_to the last tariff is held (and labelled).
 * - Municipality codes are 3-digit strings with leading zeros ('091', '905'), equal to
 *   postcodes.municipal_code. municipality_codes: the network area covers the whole municipality;
 *   partial_municipality_codes: it covers only part of it.
 * - Only rows whose tariffs were verified on the seller's own page go in, with that page as
 *   source_url and the check date as checked_on.
 * - reference_date: the headline tariff is the one in force on this date.
 * - comparator: dated snapshot of the cheapest nationally sold household fixed-term contract of at
 *   least 12 months per preset (12-month total in euros). A null total_eur means pending.
 */

return [
    'reference_date' => '2027-01-01',

    // Pending: the lead verifies the comparator against the sellers' terms before the release.
    // Until then every total_eur is null and the reader returns no torkkumaksu.
    'comparator' => [
        'checked_on' => null,
        'presets' => [
            2000 => ['contract_id' => null, 'contract_name' => null, 'seller' => null, 'total_eur' => null, 'source' => null],
            5000 => ['contract_id' => null, 'contract_name' => null, 'seller' => null, 'total_eur' => null, 'source' => null],
            18000 => ['contract_id' => null, 'contract_name' => null, 'seller' => null, 'total_eur' => null, 'source' => null],
        ],
    ],

    'areas' => [
        [
            'network_company' => 'Vaasan Sähköverkko Oy',
            'seller' => 'Vaasan Sähkö Myynti Oy',
            'product' => 'Toimitusvelvollinen Perussähkö',
            'contract_id' => 'duxuxz-vaasan-sahko-myynti-oy-toimitusvelvollinen-perussahko',
            'municipality_codes' => [],
            'partial_municipality_codes' => [],
            'municipalities_source_url' => null,
            'municipalities_checked_on' => null,
            'tariffs' => [
                ['cents_per_kwh' => 12.67, 'eur_per_month' => 4.90, 'valid_from' => '2026-10-01', 'valid_to' => '2026-12-31'],
                ['cents_per_kwh' => 18.50, 'eur_per_month' => 4.90, 'valid_from' => '2027-01-01', 'valid_to' => '2027-03-31'],
            ],
            'source_url' => 'https://www.vaasansahko.fi/toimitusvelvollinen-sahkosopimus/',
            'checked_on' => '2026-12-11',
        ],
    ],
];
