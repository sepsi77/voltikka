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

        return response()->streamDownload(function () use ($rows, $referenceDate, $comparatorDate, $source) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, ['# Voltikka — Sähkön postinumerolotto: toimitusvelvollinen sähkö verkkoalueittain']);
            fputcsv($out, ["# Lähde: {$source}"]);
            fputcsv($out, ["# Hinnat: voimassa {$referenceDate} (reference_date). Jos myyjä ei ole julkaissut sitä, viimeisin julkaistu hinta (tariff_in_force_on_reference_date=0)."]);
            fputcsv($out, ['# Vertailu: '.($comparatorDate ?? 'vertailu odottaa tarkistusta')]);
            fputcsv($out, ['# municipalities: verkkoyhtiön omalta sivulta (municipalities_source_url); tyhjä, kun verkkoyhtiö ei julkaise kuntiaan.']);
            fputcsv($out, ['# Hinnat sisältävät arvonlisäveron 25,5 %. Siirtomaksut eivät ole mukana.']);
            fputcsv($out, ["# annual_cost_eur = summa 12 kuukaudelta {$referenceDate} alkaen: kWh / 12 × kuukauden c/kWh / 100 + kuukauden perusmaksu (eur_per_year / 12). Myyjän ilmoittamat hinnanmuutokset mukana; price_known_until-päivän jälkeen viimeinen hinta oletettu. Kokonaisina euroina."]);
            fputcsv($out, ['# torkkumaksu_eur = annual_cost − halvimman vähintään 12 kk määräaikaisen sopimuksen 12 kk hinta, laskettu ennen pyöristystä. 0 tai negatiivinen: toimitusvelvollinen ei ole kalliimpi. Tyhjä: vertailu odottaa tarkistusta.']);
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
                'price_known_until',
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
                    $row['price_known_until'],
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
