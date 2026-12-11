<?php

namespace App\Support;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Default-supply (toimitusvelvollinen) electricity by network area, from
 * resources/default-supply/areas.php (VOL-77, /postinumerolotto).
 *
 * The data is validated on construction: a missing or malformed field throws with the row and
 * field named. rows() is the one projection that the HTML table, the CSV and the location card
 * use, so they cannot show different figures.
 *
 * - Headline tariff: the tariff in force on reference_date. When no tariff covers that date, the
 *   latest tariff starting on or before it, flagged with headline_covers_reference_date = false
 *   (the page labels it with the row's check date). A row whose tariffs all start after the
 *   reference date is a data error.
 * - Annual cost per preset = c/kWh × kWh / 100 + 12 × €/month (published prices, VAT included).
 * - Torkkumaksu per preset = annual cost − comparator total, before rounding; null while that
 *   preset's comparator is pending (total_eur null). has_torkkumaksu is true only when the
 *   rounded torkkumaksu is at least 1 €, so the page never shows a "0 €" torkkumaksu; otherwise the
 *   default is cheaper than (or level with) the cheapest fixed-term contract.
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
            $this->rows[] = $this->buildRow($area, $index);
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
     * Rows that apply to one municipality (3-digit code, postcodes.municipal_code).
     *
     * - whole: the one row whose municipality_codes contains the code.
     * - partial: rows whose partial_municipality_codes contains the code, plus every row whose
     *   municipality_codes contains it when two or more rows claim the municipality whole (a split
     *   municipality, so the answer depends on the address).
     *
     * Both lists keep the rows() order. Neither list has a row → no verified area applies.
     *
     * @return array{whole: list<array<string, mixed>>, partial: list<array<string, mixed>>}
     */
    public function forMunicipality(string $code): array
    {
        $whole = array_values(array_filter($this->rows, fn (array $row) => in_array($code, $row['municipality_codes'], true)));
        $split = count($whole) >= 2;

        $partial = array_values(array_filter($this->rows, fn (array $row) => in_array($code, $row['partial_municipality_codes'], true)
            || ($split && in_array($code, $row['municipality_codes'], true))));

        return ['whole' => $split ? [] : $whole, 'partial' => $partial];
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
        if (! preg_match('#^https?://\S+$#', $area['source_url'])) {
            throw new InvalidArgumentException("Default-supply data: {$label} field source_url is not a URL.");
        }
        $checkedOn = self::requireDate($area['checked_on'] ?? null, "{$label} field checked_on");
        $contractId = $area['contract_id'] ?? null;
        if ($contractId !== null && (! is_string($contractId) || $contractId === '')) {
            throw new InvalidArgumentException("Default-supply data: {$label} field contract_id must be a non-empty string or null.");
        }

        $whole = self::municipalityCodes($area['municipality_codes'] ?? null, "{$label} field municipality_codes");
        $partial = self::municipalityCodes($area['partial_municipality_codes'] ?? null, "{$label} field partial_municipality_codes");
        if (array_intersect($whole, $partial) !== []) {
            throw new InvalidArgumentException("Default-supply data: {$label} lists a municipality both whole and partial.");
        }

        $tariffs = $area['tariffs'] ?? null;
        if (! is_array($tariffs) || ! array_is_list($tariffs) || $tariffs === []) {
            throw new InvalidArgumentException("Default-supply data: {$label} field tariffs needs at least one tariff.");
        }
        $tariffs = array_map(fn ($tariff, $i) => self::tariff($tariff, "{$label} tariffs[{$i}]"), $tariffs, array_keys($tariffs));
        usort($tariffs, fn (array $a, array $b) => $a['valid_from'] <=> $b['valid_from']);

        $headline = self::inForceOn($tariffs, $this->referenceDate);
        $covers = $headline !== null;
        if ($headline === null) {
            $earlier = array_values(array_filter($tariffs, fn (array $t) => $t['valid_from'] <= $this->referenceDate));
            if ($earlier === []) {
                throw new InvalidArgumentException("Default-supply data: {$label} has no tariff starting on or before the reference date {$this->referenceDate}.");
            }
            $headline = end($earlier);
        }
        $current = self::inForceOn($tariffs, $checkedOn);

        $presets = [];
        foreach (self::PRESETS as $preset) {
            $annual = $headline['cents_per_kwh'] * $preset / 100 + 12 * $headline['eur_per_month'];
            $comparatorTotal = $this->comparators[$preset]['total_eur'];
            $torkkumaksu = $comparatorTotal === null ? null : $annual - $comparatorTotal;
            $presets[$preset] = [
                'annual_cost_eur' => $annual,
                'annual_cost_display' => self::euros($annual),
                'torkkumaksu_eur' => $torkkumaksu,
                'torkkumaksu_display' => $torkkumaksu === null ? null : self::euros($torkkumaksu),
                'has_torkkumaksu' => $torkkumaksu === null ? null : self::euros($torkkumaksu) >= 1,
            ];
        }

        return [
            'network_company' => $area['network_company'],
            'seller' => $area['seller'],
            'product' => $area['product'],
            'contract_id' => $contractId,
            'municipality_codes' => $whole,
            'partial_municipality_codes' => $partial,
            'source_url' => $area['source_url'],
            'checked_on' => $checkedOn,
            'tariffs' => $tariffs,
            'headline_tariff' => $headline,
            'headline_covers_reference_date' => $covers,
            'current_tariff' => $current !== null && $current !== $headline ? $current : null,
            'presets' => $presets,
        ];
    }

    /**
     * @param  list<array{cents_per_kwh: float, eur_per_month: float, valid_from: string, valid_to: ?string}>  $tariffs
     * @return array{cents_per_kwh: float, eur_per_month: float, valid_from: string, valid_to: ?string}|null
     */
    private static function inForceOn(array $tariffs, string $date): ?array
    {
        $match = null;
        foreach ($tariffs as $tariff) {
            if ($tariff['valid_from'] <= $date && ($tariff['valid_to'] === null || $date <= $tariff['valid_to'])) {
                $match = $tariff;
            }
        }

        return $match;
    }

    /** @return array{cents_per_kwh: float, eur_per_month: float, valid_from: string, valid_to: ?string} */
    private static function tariff(mixed $tariff, string $label): array
    {
        if (! is_array($tariff)) {
            throw new InvalidArgumentException("Default-supply data: {$label} is not an array.");
        }
        foreach (['cents_per_kwh', 'eur_per_month'] as $field) {
            if (! is_int($tariff[$field] ?? null) && ! is_float($tariff[$field] ?? null)) {
                throw new InvalidArgumentException("Default-supply data: {$label} field {$field} must be a number.");
            }
            if ($tariff[$field] < 0) {
                throw new InvalidArgumentException("Default-supply data: {$label} field {$field} must not be negative.");
            }
        }
        $from = self::requireDate($tariff['valid_from'] ?? null, "{$label} field valid_from");
        $to = ($tariff['valid_to'] ?? null) === null ? null : self::requireDate($tariff['valid_to'], "{$label} field valid_to");
        if ($to !== null && $to < $from) {
            throw new InvalidArgumentException("Default-supply data: {$label} field valid_to is before valid_from.");
        }

        return [
            'cents_per_kwh' => (float) $tariff['cents_per_kwh'],
            'eur_per_month' => (float) $tariff['eur_per_month'],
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
            if (! is_string($code) || ! preg_match('/^\d{3}$/', $code)) {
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
