<?php

namespace App\Http\Controllers;

use App\Support\DefaultSupplyAreas;
use App\Support\DefaultSupplyTable;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * /postinumerolotto.csv (VOL-77): the table of /postinumerolotto as CSV.
 *
 * Same rows, order, rounding (DefaultSupplyAreas::euros()) and dates as the HTML table, because
 * both read DefaultSupplyTable::rows(). Format as ContractPriceStatisticsCsvController: UTF-8 BOM,
 * `#` header rows, comma separator, dot decimals. The data is a frozen repo file, so the
 * response can be cached for an hour.
 */
class DefaultSupplyCsvController extends Controller
{
    public function __invoke(DefaultSupplyTable $table): StreamedResponse
    {
        $areas = $table->areas();
        $rows = $table->rows();
        $referenceDate = $areas->referenceDate();
        $comparatorDate = $areas->comparatorCheckedOn();
        $source = config('app.url').DefaultSupplyController::PATH;

        $comparators = $areas->comparators();

        return response()->streamDownload(function () use ($rows, $referenceDate, $comparatorDate, $comparators, $source) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, ['# Voltikka — Sähkön postinumerolotto: toimitusvelvollinen sähkö verkkoalueittain']);
            fputcsv($out, ["# Lähde: {$source}"]);
            fputcsv($out, ["# Hinnat: voimassa {$referenceDate} (reference_date). Jos myyjä ei ole julkaissut sitä päivää koskevaa hintaa: viimeisin ennen {$referenceDate} voimassa oleva julkaistu hinta (tariff_in_force_on_reference_date=0), voimassa tariff_valid_from–tariff_valid_to."]);
            fputcsv($out, ['# tariff_at_check_*: hinta, joka oli voimassa tarkistuspäivänä (checked_on); voimassaolo tariff_at_check_valid_from–tariff_at_check_valid_to. Tyhjä, kun se on sama hinta kuin yllä tai kun mikään julkaistu hinta ei ollut voimassa tarkistuspäivänä.']);
            fputcsv($out, ['# tariff_valid_from ja tariff_at_check_valid_from: tyhjä = myyjä ei ole julkaissut hinnan alkamispäivää; hinta oli voimassa tarkistuspäivänä (checked_on).']);
            fputcsv($out, ['# Vertailu: '.($comparatorDate ?? 'odottaa tarkistusta')]);
            if ($comparatorDate !== null) {
                foreach ($comparators as $kwh => $comparator) {
                    fputcsv($out, ["# Vertailu {$kwh} kWh: ".($comparator['total_eur'] === null
                        ? 'tarkistamatta'
                        : "{$comparator['contract_name']}, {$comparator['seller']}, 12 kuukauden hinta {$comparator['total_eur']} €, tarkistettu {$comparatorDate}, lähde: {$comparator['source']}")]);
                }
            }
            fputcsv($out, ['# municipalities: verkkoyhtiön omalta sivulta (municipalities_source_url); tyhjä, kun verkkoyhtiö ei julkaise kuntiaan.']);
            fputcsv($out, ['# Hinnat sisältävät arvonlisäveron 25,5 %. Siirtomaksut eivät ole mukana.']);
            fputcsv($out, ["# annual_cost_eur_<kWh> = summa 12 kuukaudelta {$referenceDate} alkaen: kWh / 12 × kuukauden c/kWh / 100 + kuukauden perusmaksu (eur_per_year / 12). Myyjän ilmoittamat hinnanmuutokset mukana. Kokonaisina euroina."]);
            fputcsv($out, ['# assumed_periods: kuukaudet, joille myyjä ei ole julkaissut hintaa (alku/loppu, ;-eroteltu); niille oletamme edellisen hinnan. assumed_prices_note: sama tekstinä kuin sivulla. Tyhjä, kun jokaisella kuukaudella on julkaistu hinta.']);
            fputcsv($out, ['# torkkumaksu_eur_<kWh> = annual_cost_eur_<kWh> − vertailusopimuksen 12 kuukauden hinta samalla kulutuksella, laskettu ennen pyöristystä, kokonaisina euroina. Vertailusopimus: halvin koko Suomessa myytävä kotitalouksien määräaikainen sopimus, jonka kesto on vähintään 12 kuukautta.']);
            fputcsv($out, ['# torkkumaksu: positiivinen = toimitusvelvollinen on kalliimpi; 0 = ero pyöristyy nollaan (alle 0,50 € suuntaan tai toiseen); negatiivinen = toimitusvelvollinen on halvempi; tyhjä = vertailu odottaa tarkistusta.']);
            fputcsv($out, []);

            $header = [
                'network_company',
                'seller',
                'product',
                'municipalities',
                'municipalities_source_url',
                'municipalities_checked_on',
                'cents_per_kwh',
                'eur_per_month',
                'eur_per_year',
                'tariff_valid_from',
                'tariff_valid_to',
                'tariff_in_force_on_reference_date',
                'tariff_at_check_cents_per_kwh',
                'tariff_at_check_eur_per_month',
                'tariff_at_check_eur_per_year',
                'tariff_at_check_valid_from',
                'tariff_at_check_valid_to',
                'assumed_periods',
                'assumed_prices_note',
            ];
            foreach (DefaultSupplyAreas::PRESETS as $kwh) {
                $header[] = "annual_cost_eur_{$kwh}";
            }
            foreach (DefaultSupplyAreas::PRESETS as $kwh) {
                $header[] = "torkkumaksu_eur_{$kwh}";
            }
            fputcsv($out, [...$header, 'note', 'source_url', 'checked_on', 'comparator_checked_on']);

            foreach ($rows as $row) {
                $tariff = $row['headline_tariff'];
                $atCheck = $row['tariff_at_check'];
                $line = [
                    $row['network_company'],
                    $row['seller'],
                    $row['product'],
                    DefaultSupplyTable::municipalitiesText($row),
                    $row['municipalities_source_url'],
                    $row['municipalities_checked_on'],
                    $tariff['cents_per_kwh'],
                    $tariff['eur_per_month'],
                    $tariff['eur_per_year'],
                    $tariff['valid_from'],
                    $tariff['valid_to'],
                    $row['headline_covers_reference_date'] ? 1 : 0,
                    $atCheck['cents_per_kwh'] ?? null,
                    $atCheck['eur_per_month'] ?? null,
                    $atCheck['eur_per_year'] ?? null,
                    $atCheck['valid_from'] ?? null,
                    $atCheck['valid_to'] ?? null,
                    implode(';', array_map(fn (array $p) => "{$p['from']}/{$p['to']}", $row['assumed_periods'])),
                    DefaultSupplyTable::assumedSentence($row),
                ];
                foreach (DefaultSupplyAreas::PRESETS as $kwh) {
                    $line[] = $row['presets'][$kwh]['annual_cost_display'];
                }
                foreach (DefaultSupplyAreas::PRESETS as $kwh) {
                    $line[] = $row['presets'][$kwh]['torkkumaksu_display'];
                }
                fputcsv($out, [...$line, $row['note'], $row['source_url'], $row['checked_on'], $comparatorDate]);
            }

            fclose($out);
        }, "voltikka-postinumerolotto-{$referenceDate}.csv", [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
