<?php

namespace App\Support;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Default-supply (toimitusvelvollinen) electricity by network area, from
 * resources/default-supply/areas.php (VOL-77, /postinumerolotto).
 *
 * The data is validated on construction (the singleton in AppServiceProvider is lazy, so on the
 * first resolve): a missing or malformed field throws with the row and field named. rows() is the one projection that the HTML table, the CSV and the location card
 * use, so they cannot show different figures.
 *
 * - Dates: reference_date is the first day of a month; a tariff starts on the first day of a month
 *   and ends (valid_to) on the last day of a month; a row's tariffs do not overlap; network_company
 *   is unique. So a mid-month change can never be priced silently as a whole month.
 * - The earliest tariff of a row may have valid_from null: its start is not published, and it is in
 *   force on the row's checked_on (decision of 2026-12-11, plan revision 6). At most one per row; it
 *   sorts first (null is the earliest start in every comparison); its valid_to is null or not before
 *   checked_on. In the month sum it counts as in force from the start of the window. The CSV leaves
 *   its valid_from empty; the HTML shows no start dates.
 * - municipalities_source_url and municipalities_checked_on (the network company's own page that
 *   lists its municipalities): both required when either municipality list is non-empty, both
 *   null when both are empty. A row with empty lists stays in rows() but never matches
 *   forMunicipality() (its network company does not publish its municipalities).
 * - A tariff has exactly one of eur_per_month or eur_per_year; both keys stay in the tariff array
 *   (one null) and monthly_fee_eur (eur_per_month, or eur_per_year / 12) is used in the sums.
 * - Headline tariff (shown in the table): the tariff in force on reference_date. When no tariff
 *   covers that date, the latest tariff starting on or before it, flagged with
 *   headline_covers_reference_date = false (the page labels it with the row's check date). A row
 *   whose tariffs all start after the reference date is a data error.
 * - tariff_at_check: the tariff in force on the row's checked_on, when it differs from the headline
 *   tariff. It is frozen with the release, so the page labels it with its validity ("31.12.2026
 *   asti"), never "nyt".
 * - Annual cost per preset, month by month over the 12 calendar months from reference_date:
 *   Σ (kWh / 12 × c/kWh of the month's tariff / 100 + monthly fee of that tariff), a flat monthly
 *   profile. The month's tariff is the one in force on its first day; when none is (after the last
 *   valid_to, a gap between tariffs, or the reference date itself), the latest tariff that started
 *   before that day is held. Every held month is disclosed: assumed_periods lists the runs of
 *   consecutive held months as {from, to, held_until (valid_to of the held tariff), trailing (the
 *   run ends with the window)}. This is the one source of every "assumed price" text on the page,
 *   card and CSV. One open-ended tariff gives c/kWh × kWh / 100 + 12 × €/month and no period.
 *   The sum is rounded to 6 decimals to drop float noise before euros() (a .5 € value stays .5).
 * - Torkkumaksu per preset = annual cost − comparator total, rounded to the same 6 decimals so that
 *   an exact .5 € difference is not lost to float noise; null while that preset's comparator is
 *   pending (total_eur null). has_torkkumaksu is true only when the rounded torkkumaksu is at least
 *   1 €, so the page never shows a "0 €" torkkumaksu; otherwise the default is cheaper than (or
 *   within 0.50 € of) the cheapest fixed-term contract.
 */
final class DefaultSupplyAreas
{
    /** Annual consumption presets in kWh. */
    public const PRESETS = [2000, 5000, 18000];

    /** Preset that orders the table. */
    public const SORT_PRESET = 5000;

    private string $referenceDate;

    private ?string $comparatorCheckedOn;

    /** @var array<int, array{contract_id: ?string, contract_name: ?string, seller: ?string, total_eur: ?float, source: ?string}> */
    private array $comparators = [];

    /** @var list<array<string, mixed>> */
    private array $rows = [];

    /** @param array<string, mixed> $data the array of resources/default-supply/areas.php */
    public function __construct(array $data)
    {
        $this->referenceDate = self::requireDate($data['reference_date'] ?? null, 'reference_date');
        if (! str_ends_with($this->referenceDate, '-01')) {
            throw new InvalidArgumentException('Default-supply data: reference_date must be the first day of a month.');
        }

        $comparator = $data['comparator'] ?? null;
        if (! is_array($comparator)) {
            throw new InvalidArgumentException('Default-supply data: field comparator is missing.');
        }
        $this->comparatorCheckedOn = ($comparator['checked_on'] ?? null) === null
            ? null
            : self::requireDate($comparator['checked_on'], 'comparator.checked_on');
        foreach (self::PRESETS as $preset) {
            $this->comparators[$preset] = self::comparatorPreset($comparator['presets'][$preset] ?? null, $preset);
        }
        $anyTotal = array_filter($this->comparators, fn (array $c) => $c['total_eur'] !== null) !== [];
        if ($anyTotal && $this->comparatorCheckedOn === null) {
            throw new InvalidArgumentException('Default-supply data: comparator.checked_on is required when a preset has total_eur.');
        }

        $areas = $data['areas'] ?? null;
        if (! is_array($areas) || ! array_is_list($areas)) {
            throw new InvalidArgumentException('Default-supply data: field areas must be a list.');
        }
        foreach ($areas as $index => $area) {
            $row = $this->buildRow($area, $index);
            if (in_array($row['network_company'], array_column($this->rows, 'network_company'), true)) {
                throw new InvalidArgumentException("Default-supply data: areas[{$index}] ({$row['network_company']}) repeats a network_company; each network area has one row.");
            }
            $this->rows[] = $row;
        }

        usort($this->rows, fn (array $a, array $b) => [
            $b['presets'][self::SORT_PRESET]['annual_cost_eur'], $a['network_company'],
        ] <=> [
            $a['presets'][self::SORT_PRESET]['annual_cost_eur'], $b['network_company'],
        ]);
    }

    /**
     * Table rows, most expensive first at 5,000 kWh, ties by network company.
     *
     * @return list<array<string, mixed>>
     */
    public function rows(): array
    {
        return $this->rows;
    }

    /**
     * The one municipality matcher of the postcode lookup and the city card.
     *
     * $code is postcodes.municipal_code / municipalities.code; it is padded to 3 digits here
     * ('91' → '091'), and anything else than 1–3 digits matches nothing.
     *
     * - whole: exactly one row lists the municipality, in municipality_codes.
     * - split: any other match: two or more rows claim it whole, or a row covers only part of it
     *   (alone or beside a whole claimant). The answer depends on the address.
     * - none: no verified row lists it (rows without published municipalities never match).
     *
     * rows keeps the rows() order.
     *
     * @return array{status: 'whole'|'split'|'none', rows: list<array<string, mixed>>}
     */
    public function forMunicipality(string $code): array
    {
        $code = trim($code);
        if (preg_match('/\A\d{1,3}\z/', $code) !== 1) {
            return ['status' => 'none', 'rows' => []];
        }
        $code = str_pad($code, 3, '0', STR_PAD_LEFT);

        $whole = 0;
        $partial = 0;
        $rows = [];
        foreach ($this->rows as $row) {
            if (in_array($code, $row['municipality_codes'], true)) {
                $whole++;
                $rows[] = $row;
            } elseif (in_array($code, $row['partial_municipality_codes'], true)) {
                $partial++;
                $rows[] = $row;
            }
        }

        $status = match (true) {
            $rows === [] => 'none',
            $whole === 1 && $partial === 0 => 'whole',
            default => 'split',
        };

        return ['status' => $status, 'rows' => $rows];
    }

    /** Y-m-d date on which the headline tariffs are in force. */
    public function referenceDate(): string
    {
        return $this->referenceDate;
    }

    /** Y-m-d date of the comparator snapshot, null while pending. */
    public function comparatorCheckedOn(): ?string
    {
        return $this->comparatorCheckedOn;
    }

    /**
     * Y-m-d of the latest check in the data (row checked_on, municipalities_checked_on, comparator
     * checked_on): the page's real update date, used as the sitemap lastmod. Null for a file with no
     * rows and a pending comparator.
     */
    public function lastCheckedOn(): ?string
    {
        $dates = [$this->comparatorCheckedOn];
        foreach ($this->rows as $row) {
            $dates[] = $row['checked_on'];
            $dates[] = $row['municipalities_checked_on'];
        }
        $dates = array_filter($dates);

        // Y-m-d strings sort as dates.
        return $dates === [] ? null : max($dates);
    }

    /** @return array{contract_id: ?string, contract_name: ?string, seller: ?string, total_eur: ?float, source: ?string} */
    public function comparator(int $preset): array
    {
        if (! isset($this->comparators[$preset])) {
            throw new InvalidArgumentException("Unknown default-supply preset {$preset}.");
        }

        return $this->comparators[$preset];
    }

    /** @return array<int, array{contract_id: ?string, contract_name: ?string, seller: ?string, total_eur: ?float, source: ?string}> */
    public function comparators(): array
    {
        return $this->comparators;
    }

    /** Whole euros for display; the page and the CSV both round with this. */
    public static function euros(float $amount): int
    {
        return (int) round($amount);
    }

    /** @return array<string, mixed> */
    private function buildRow(mixed $area, int $index): array
    {
        if (! is_array($area)) {
            throw new InvalidArgumentException("Default-supply data: areas[{$index}] is not an array.");
        }
        $name = is_string($area['network_company'] ?? null) ? trim($area['network_company']) : '';
        $label = "areas[{$index}]".($name !== '' ? " ({$name})" : '');

        foreach (['network_company', 'seller', 'product', 'source_url'] as $field) {
            if (! is_string($area[$field] ?? null) || trim($area[$field]) === '') {
                throw new InvalidArgumentException("Default-supply data: {$label} field {$field} is missing or empty.");
            }
        }
        if (! preg_match('#\Ahttps?://\S+\z#', $area['source_url'])) {
            throw new InvalidArgumentException("Default-supply data: {$label} field source_url is not a URL.");
        }
        $checkedOn = self::requireDate($area['checked_on'] ?? null, "{$label} field checked_on");
        $note = $area['note'] ?? null;
        if ($note !== null && (! is_string($note) || trim($note) === '')) {
            throw new InvalidArgumentException("Default-supply data: {$label} field note must be a non-empty string or null.");
        }
        $contractId = $area['contract_id'] ?? null;
        if ($contractId !== null && (! is_string($contractId) || $contractId === '')) {
            throw new InvalidArgumentException("Default-supply data: {$label} field contract_id must be a non-empty string or null.");
        }

        $whole = self::municipalityCodes($area['municipality_codes'] ?? null, "{$label} field municipality_codes");
        $partial = self::municipalityCodes($area['partial_municipality_codes'] ?? null, "{$label} field partial_municipality_codes");
        if (array_intersect($whole, $partial) !== []) {
            throw new InvalidArgumentException("Default-supply data: {$label} lists a municipality both whole and partial.");
        }
        $listed = $whole !== [] || $partial !== [];
        $municipalitiesSource = $area['municipalities_source_url'] ?? null;
        $municipalitiesCheckedOn = $area['municipalities_checked_on'] ?? null;
        if ($listed) {
            if (! is_string($municipalitiesSource) || ! preg_match('#\Ahttps?://\S+\z#', $municipalitiesSource)) {
                throw new InvalidArgumentException("Default-supply data: {$label} field municipalities_source_url must be a URL when municipalities are listed.");
            }
            $municipalitiesCheckedOn = self::requireDate($municipalitiesCheckedOn, "{$label} field municipalities_checked_on");
        } else {
            foreach (['municipalities_source_url' => $municipalitiesSource, 'municipalities_checked_on' => $municipalitiesCheckedOn] as $field => $value) {
                if ($value !== null) {
                    throw new InvalidArgumentException("Default-supply data: {$label} field {$field} must be null when no municipality is listed.");
                }
            }
        }

        $tariffs = $area['tariffs'] ?? null;
        if (! is_array($tariffs) || ! array_is_list($tariffs) || $tariffs === []) {
            throw new InvalidArgumentException("Default-supply data: {$label} field tariffs needs at least one tariff.");
        }
        $tariffs = array_map(fn ($tariff, $i) => self::tariff($tariff, "{$label} tariffs[{$i}]"), $tariffs, array_keys($tariffs));
        $unstarted = array_keys(array_filter($tariffs, fn (array $t) => $t['valid_from'] === null));
        if (count($unstarted) > 1) {
            throw new InvalidArgumentException("Default-supply data: {$label} field valid_from: at most one tariff may have a null (unpublished) start.");
        }
        foreach ($unstarted as $i) {
            if ($tariffs[$i]['valid_to'] !== null && $tariffs[$i]['valid_to'] < $checkedOn) {
                throw new InvalidArgumentException("Default-supply data: {$label} tariffs[{$i}] field valid_to: a tariff with a null valid_from must be in force on checked_on {$checkedOn}.");
            }
        }
        // Null (start not published) sorts first: it is the earliest start in every comparison.
        usort($tariffs, fn (array $a, array $b) => ($a['valid_from'] ?? '') <=> ($b['valid_from'] ?? ''));
        for ($i = 1; $i < count($tariffs); $i++) {
            $previousEnd = $tariffs[$i - 1]['valid_to'];
            if ($previousEnd === null || $previousEnd >= $tariffs[$i]['valid_from']) {
                if ($tariffs[$i - 1]['valid_from'] === null) {
                    throw new InvalidArgumentException("Default-supply data: {$label} field valid_from: the tariff with a null valid_from must be the earliest; it overlaps the tariff starting {$tariffs[$i]['valid_from']}.");
                }
                throw new InvalidArgumentException("Default-supply data: {$label} has overlapping tariffs (starting {$tariffs[$i - 1]['valid_from']} and {$tariffs[$i]['valid_from']}).");
            }
        }

        $headline = self::inForceOn($tariffs, $this->referenceDate);
        $covers = $headline !== null;
        if ($headline === null) {
            $earlier = array_values(array_filter($tariffs, fn (array $t) => ($t['valid_from'] ?? '') <= $this->referenceDate));
            if ($earlier === []) {
                throw new InvalidArgumentException("Default-supply data: {$label} has no tariff starting on or before the reference date {$this->referenceDate}.");
            }
            $headline = end($earlier);
        }
        $atCheck = self::inForceOn($tariffs, $checkedOn);

        // The 12 calendar months from reference_date: each month's tariff, held when none is in
        // force. Held months are collected into runs of consecutive months (assumed_periods); a run
        // always holds one tariff, because a tariff that starts inside it would be in force.
        $monthStart = new DateTimeImmutable($this->referenceDate);
        $windowEnd = $monthStart->modify('+12 months -1 day')->format('Y-m-d');
        $centsSum = 0.0;
        $feeSum = 0.0;
        $assumed = [];
        for ($month = 0; $month < 12; $month++) {
            $first = $monthStart->modify("+{$month} months");
            $day = $first->format('Y-m-d');
            $tariff = self::inForceOn($tariffs, $day);
            if ($tariff === null) {
                $started = array_values(array_filter($tariffs, fn (array $t) => ($t['valid_from'] ?? '') < $day));
                $tariff = end($started);
                $last = count($assumed) - 1;
                if ($last >= 0 && $assumed[$last]['to'] === $first->modify('-1 day')->format('Y-m-d')) {
                    $assumed[$last]['to'] = $first->format('Y-m-t');
                } else {
                    $assumed[] = ['from' => $day, 'to' => $first->format('Y-m-t'), 'held_until' => $tariff['valid_to']];
                }
            }
            $centsSum += $tariff['cents_per_kwh'];
            $feeSum += $tariff['monthly_fee_eur'];
        }
        $assumed = array_map(fn (array $period) => $period + ['trailing' => $period['to'] === $windowEnd], $assumed);

        $presets = [];
        foreach (self::PRESETS as $preset) {
            $annual = round($preset * $centsSum / 1200 + $feeSum, 6);
            $comparatorTotal = $this->comparators[$preset]['total_eur'];
            $torkkumaksu = $comparatorTotal === null ? null : round($annual - $comparatorTotal, 6);
            $torkkumaksuDisplay = $torkkumaksu === null ? null : self::euros($torkkumaksu);
            $presets[$preset] = [
                'annual_cost_eur' => $annual,
                'annual_cost_display' => self::euros($annual),
                'torkkumaksu_eur' => $torkkumaksu,
                'torkkumaksu_display' => $torkkumaksuDisplay,
                'has_torkkumaksu' => $torkkumaksuDisplay === null ? null : $torkkumaksuDisplay >= 1,
            ];
        }

        return [
            'network_company' => $area['network_company'],
            'seller' => $area['seller'],
            'product' => $area['product'],
            'note' => $note === null ? null : trim($note),
            'contract_id' => $contractId,
            'municipality_codes' => $whole,
            'partial_municipality_codes' => $partial,
            'municipalities_source_url' => $municipalitiesSource,
            'municipalities_checked_on' => $municipalitiesCheckedOn,
            'source_url' => $area['source_url'],
            'checked_on' => $checkedOn,
            'tariffs' => $tariffs,
            'headline_tariff' => $headline,
            'headline_covers_reference_date' => $covers,
            'tariff_at_check' => $atCheck !== null && $atCheck !== $headline ? $atCheck : null,
            'assumed_periods' => $assumed,
            'presets' => $presets,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $tariffs
     * @return array<string, mixed>|null
     */
    private static function inForceOn(array $tariffs, string $date): ?array
    {
        $match = null;
        foreach ($tariffs as $tariff) {
            if (($tariff['valid_from'] ?? '') <= $date && ($tariff['valid_to'] === null || $date <= $tariff['valid_to'])) {
                $match = $tariff;
            }
        }

        return $match;
    }

    /**
     * valid_from null = start not published (checked against checked_on and the other tariffs in buildRow()).
     *
     * @return array{cents_per_kwh: float, eur_per_month: ?float, eur_per_year: ?float, monthly_fee_eur: float, valid_from: ?string, valid_to: ?string}
     */
    private static function tariff(mixed $tariff, string $label): array
    {
        if (! is_array($tariff)) {
            throw new InvalidArgumentException("Default-supply data: {$label} is not an array.");
        }
        $fees = array_filter(['eur_per_month', 'eur_per_year'], fn (string $f) => ($tariff[$f] ?? null) !== null);
        if (count($fees) !== 1) {
            throw new InvalidArgumentException("Default-supply data: {$label} field eur_per_month or eur_per_year: exactly one must be set.");
        }
        $feeField = reset($fees);
        foreach (['cents_per_kwh', $feeField] as $field) {
            if (! is_int($tariff[$field] ?? null) && ! is_float($tariff[$field] ?? null)) {
                throw new InvalidArgumentException("Default-supply data: {$label} field {$field} must be a number.");
            }
            if ($tariff[$field] < 0) {
                throw new InvalidArgumentException("Default-supply data: {$label} field {$field} must not be negative.");
            }
        }
        // The key is required; an explicit null means the start is not published.
        if (! array_key_exists('valid_from', $tariff)) {
            throw new InvalidArgumentException("Default-supply data: {$label} field valid_from is missing (use null when the start is not published).");
        }
        $from = $tariff['valid_from'] === null ? null : self::requireDate($tariff['valid_from'], "{$label} field valid_from");
        if ($from !== null && ! str_ends_with($from, '-01')) {
            throw new InvalidArgumentException("Default-supply data: {$label} field valid_from must be the first day of a month.");
        }
        $to = ($tariff['valid_to'] ?? null) === null ? null : self::requireDate($tariff['valid_to'], "{$label} field valid_to");
        if ($to !== null && $to !== (new DateTimeImmutable($to))->format('Y-m-t')) {
            throw new InvalidArgumentException("Default-supply data: {$label} field valid_to must be the last day of a month.");
        }
        if ($to !== null && $from !== null && $to < $from) {
            throw new InvalidArgumentException("Default-supply data: {$label} field valid_to is before valid_from.");
        }
        $perMonth = $feeField === 'eur_per_month' ? (float) $tariff['eur_per_month'] : null;
        $perYear = $feeField === 'eur_per_year' ? (float) $tariff['eur_per_year'] : null;

        return [
            'cents_per_kwh' => (float) $tariff['cents_per_kwh'],
            'eur_per_month' => $perMonth,
            'eur_per_year' => $perYear,
            'monthly_fee_eur' => $perMonth ?? $perYear / 12,
            'valid_from' => $from,
            'valid_to' => $to,
        ];
    }

    /** @return array{contract_id: ?string, contract_name: ?string, seller: ?string, total_eur: ?float, source: ?string} */
    private static function comparatorPreset(mixed $preset, int $kwh): array
    {
        if (! is_array($preset)) {
            throw new InvalidArgumentException("Default-supply data: comparator.presets.{$kwh} is missing.");
        }
        $total = $preset['total_eur'] ?? null;
        if ($total !== null && ! is_int($total) && ! is_float($total)) {
            throw new InvalidArgumentException("Default-supply data: comparator.presets.{$kwh} field total_eur must be a number or null.");
        }
        $result = [];
        foreach (['contract_id', 'contract_name', 'seller', 'source'] as $field) {
            $value = $preset[$field] ?? null;
            if ($value !== null && ! is_string($value)) {
                throw new InvalidArgumentException("Default-supply data: comparator.presets.{$kwh} field {$field} must be a string or null.");
            }
            if ($total !== null && in_array($field, ['contract_name', 'seller', 'source'], true) && ($value === null || trim($value) === '')) {
                throw new InvalidArgumentException("Default-supply data: comparator.presets.{$kwh} field {$field} is required when total_eur is set.");
            }
            $result[$field] = $value;
        }
        $result['total_eur'] = $total === null ? null : (float) $total;

        return $result;
    }

    /** @return list<string> */
    private static function municipalityCodes(mixed $codes, string $label): array
    {
        if (! is_array($codes) || ! array_is_list($codes)) {
            throw new InvalidArgumentException("Default-supply data: {$label} must be a list.");
        }
        foreach ($codes as $code) {
            if (! is_string($code) || ! preg_match('/\A\d{3}\z/', $code)) {
                throw new InvalidArgumentException("Default-supply data: {$label} has a code that is not a 3-digit string.");
            }
        }

        return array_values(array_unique($codes));
    }

    private static function requireDate(mixed $value, string $label): string
    {
        $date = is_string($value) ? DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException("Default-supply data: {$label} must be a Y-m-d date.");
        }

        return $value;
    }
}
