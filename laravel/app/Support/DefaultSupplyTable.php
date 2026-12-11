<?php

namespace App\Support;

use App\Models\Municipality;
use Collator;

/**
 * The one projection of /postinumerolotto and /postinumerolotto.csv (VOL-77).
 *
 * rows() are DefaultSupplyAreas::rows() plus the municipality names of each row, so the HTML
 * table and the CSV list the same rows in the same order with the same figures. Euro figures come
 * only from the reader's *_display values (DefaultSupplyAreas::euros()); this class formats them,
 * it never rounds again.
 */
final class DefaultSupplyTable
{
    /** @var list<array<string, mixed>>|null */
    private ?array $rows = null;

    public function __construct(private readonly DefaultSupplyAreas $areas) {}

    public function areas(): DefaultSupplyAreas
    {
        return $this->areas;
    }

    /**
     * Reader rows with `municipalities`: list of {code, name, partial}, whole areas first, each
     * group in Finnish alphabetical order. A code without a municipalities row shows the code.
     *
     * @return list<array<string, mixed>>
     */
    public function rows(): array
    {
        if ($this->rows !== null) {
            return $this->rows;
        }

        $rows = $this->areas->rows();
        $codes = array_values(array_unique(array_merge(
            ...array_map(fn (array $row) => [...$row['municipality_codes'], ...$row['partial_municipality_codes']], $rows),
        )));
        $names = $codes === []
            ? []
            : Municipality::query()->whereIn('code', $codes)->pluck('name', 'code')->all();
        $collator = new Collator('fi_FI');

        $named = function (array $codes, bool $partial) use ($names, $collator): array {
            $list = array_map(fn (string $code) => [
                'code' => $code,
                'name' => (string) ($names[$code] ?? $code),
                'partial' => $partial,
            ], $codes);
            usort($list, fn (array $a, array $b) => $collator->compare($a['name'], $b['name']));

            return $list;
        };

        return $this->rows = array_map(fn (array $row) => $row + [
            'municipalities' => [
                ...$named($row['municipality_codes'], false),
                ...$named($row['partial_municipality_codes'], true),
            ],
        ], $rows);
    }

    /** "Vaasa, Mustasaari (osa)"; empty string when the row lists no municipality yet. */
    public static function municipalitiesText(array $row): string
    {
        return implode(', ', array_map(
            fn (array $m) => $m['name'].($m['partial'] ? ' (osa)' : ''),
            $row['municipalities'],
        ));
    }

    /**
     * Torkkumaksu cell of one preset: "129 €", or the words when the default is not dearer.
     * Null while that preset's comparator is pending. A torkkumaksu that rounds to 0 € is
     * "yhtä halpa": calling a default that costs a few cents more "halvempi" would be wrong.
     *
     * @param  array{torkkumaksu_display: ?int, has_torkkumaksu: ?bool}  $preset
     */
    public static function torkkumaksuText(array $preset): ?string
    {
        return match (true) {
            $preset['has_torkkumaksu'] === null => null,
            $preset['has_torkkumaksu'] => self::euros($preset['torkkumaksu_display'])."\u{00A0}€",
            $preset['torkkumaksu_display'] === 0 => 'yhtä halpa kuin halvin määräaikainen',
            default => 'halvempi kuin halvin määräaikainen',
        };
    }

    /** The fee as published: "4,90 €/kk" or "36,44 €/v". */
    public static function fee(array $tariff): string
    {
        return $tariff['eur_per_year'] !== null
            ? self::cents($tariff['eur_per_year'])."\u{00A0}€/v"
            : self::cents($tariff['eur_per_month'])."\u{00A0}€/kk";
    }

    /** "hinta tiedossa 31.3.2027 asti; sen jälkeen sama hinta oletettu", null when the price is known for the whole window. */
    public static function heldText(array $row): ?string
    {
        return $row['price_known_until'] === null
            ? null
            : 'hinta tiedossa '.self::date($row['price_known_until']).' asti; sen jälkeen sama hinta oletettu';
    }

    /** c/kWh with a decimal comma and two decimals: 18,50. */
    public static function cents(float $value): string
    {
        return number_format($value, 2, ',', "\u{00A0}");
    }

    /** Whole euros with a non-breaking space between thousands: 3 389. */
    public static function euros(int $value): string
    {
        return number_format($value, 0, ',', "\u{00A0}");
    }

    /** kWh preset with a non-breaking thousands space: 18 000. */
    public static function kwh(int $value): string
    {
        return number_format($value, 0, ',', "\u{00A0}");
    }

    /** Finnish date without leading zeros: 2027-01-01 → 1.1.2027. */
    public static function date(string $ymd): string
    {
        [$year, $month, $day] = explode('-', $ymd);

        return (int) $day.'.'.(int) $month.'.'.$year;
    }
}
