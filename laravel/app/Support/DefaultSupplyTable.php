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

    /**
     * One text per assumed period of the row (DefaultSupplyAreas assumed_periods), in date order:
     * a trailing hold "hinta tiedossa 31.3.2027 asti; sen jälkeen oletamme saman hinnan", an
     * interior gap "1.2.–31.3.2027 ei julkaistua hintaa; oletamme edellisen hinnan". Empty when
     * every month has a published price. The page, the city card and the CSV all use these texts.
     *
     * @return list<string>
     */
    public static function assumedTexts(array $row): array
    {
        return array_map(fn (array $period) => $period['trailing']
            ? 'hinta tiedossa '.self::date($period['held_until']).' asti; sen jälkeen oletamme saman hinnan'
            : self::dateRange($period['from'], $period['to']).' ei julkaistua hintaa; oletamme edellisen hinnan',
            $row['assumed_periods']);
    }

    /** assumedTexts() as one sentence body without the final full stop; null when there is none. */
    public static function assumedSentence(array $row): ?string
    {
        $texts = self::assumedTexts($row);
        if ($texts === []) {
            return null;
        }

        return implode('. ', [$texts[0], ...array_map(fn (string $t) => mb_strtoupper(mb_substr($t, 0, 1)).mb_substr($t, 1), array_slice($texts, 1))]);
    }

    /**
     * Validity of one displayed tariff, from its own dates: "voimassa 1.1.2027" when it is in
     * force on the reference date; otherwise "voimassa 1.10.–31.12.2026", "voimassa 1.2.2027
     * alkaen", or for an unpublished start "voimassa 31.12.2026 asti" (open-ended: "voimassa
     * {checked_on}", the one day it is known to be in force). Never the check date as a price date:
     * a fallback tariff can have ended before the check, or start after it.
     */
    public static function validity(array $tariff, array $row, string $referenceDate): string
    {
        $from = $tariff['valid_from'];
        $to = $tariff['valid_to'];

        return 'voimassa '.match (true) {
            ($from === null || $from <= $referenceDate) && ($to === null || $referenceDate <= $to) => self::date($referenceDate),
            $from === null && $to !== null => self::date($to).' asti',
            $from === null => self::date($row['checked_on']),
            $to === null => self::date($from).' alkaen',
            default => self::dateRange($from, $to),
        };
    }

    /**
     * Energy line of the tariff in force on the check date (tariff_at_check), frozen with the
     * release: "voimassa 1.10.–31.12.2026: 12,67". Never "nyt": a "now" label turns false on the
     * day the tariff ends.
     */
    public static function atCheckCents(array $row, string $referenceDate): string
    {
        return self::validity($row['tariff_at_check'], $row, $referenceDate).': '.self::cents($row['tariff_at_check']['cents_per_kwh']);
    }

    /** Fee line of tariff_at_check, as atCheckCents(); null when its fee equals the headline fee. */
    public static function atCheckFee(array $row, string $referenceDate): ?string
    {
        $tariff = $row['tariff_at_check'];

        return self::fee($tariff) === self::fee($row['headline_tariff'])
            ? null
            : self::validity($tariff, $row, $referenceDate).': '.self::fee($tariff);
    }

    /**
     * Validity of the headline price, for the lookup result and the city card: "voimassa 1.1.2027",
     * or, when no tariff covers the reference date, the fallback's own validity and the check date
     * labelled as such: "voimassa 1.7.–31.12.2026 (1.1.2027 alkavaa hintaa ei ollut julkaistu
     * tarkistuspäivänä 11.12.2026)".
     */
    public static function priceValidity(array $row, string $referenceDate): string
    {
        $validity = self::validity($row['headline_tariff'], $row, $referenceDate);

        return $row['headline_covers_reference_date']
            ? $validity
            : $validity.' ('.self::date($referenceDate).' alkavaa hintaa ei ollut julkaistu tarkistuspäivänä '.self::date($row['checked_on']).')';
    }

    /**
     * Detail link of a comparator contract with its preset as ?kulutus=, the listing-card
     * convention (ContractCardPresenter::detailUrl(): no parameter at the 5,000 kWh default).
     */
    public static function contractUrl(string $contractId, int $kwh): string
    {
        return $kwh !== 5000
            ? route('contract.detail', ['contractId' => $contractId, 'kulutus' => $kwh])
            : route('contract.detail', $contractId);
    }

    /**
     * A comparator's saved source: a URL is linked with its host as the text ("vattenfall.fi"),
     * any other text is shown as it is.
     *
     * @return array{url: ?string, label: string}
     */
    public static function source(string $source): array
    {
        $source = trim($source);
        if (preg_match('#\Ahttps?://\S+\z#', $source) && ($host = parse_url($source, PHP_URL_HOST))) {
            return ['url' => $source, 'label' => preg_replace('/\Awww\./', '', $host)];
        }

        return ['url' => null, 'label' => $source];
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

    /** "1.2.–31.3.2027" within one year, "1.12.2026–31.1.2027" across a year change. */
    public static function dateRange(string $from, string $to): string
    {
        $start = substr($from, 0, 4) === substr($to, 0, 4)
            ? substr(self::date($from), 0, -4)
            : self::date($from);

        return $start."\u{2013}".self::date($to);
    }
}
