<?php

namespace App\Http\Controllers;

use App\Models\ElectricityContract;
use App\Models\Postcode;
use App\Support\DefaultSupplyAreas;
use App\Support\DefaultSupplyTable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * /postinumerolotto (VOL-77): default-supply (toimitusvelvollinen) electricity by network area.
 *
 * A plain GET page without Livewire state: the data is a frozen repo file
 * (resources/default-supply/areas.php), and the optional ?postinumero= lookup is a GET form.
 * The page is self-canonical without a query; any postinumero query renders noindex,follow with
 * the same canonical. The view wraps layouts.app with @component so the action strip's pushed
 * scripts reach the layout stack.
 */
class DefaultSupplyController extends Controller
{
    public const PATH = '/postinumerolotto';

    public function __invoke(Request $request, DefaultSupplyTable $table): View
    {
        $areas = $table->areas();
        $hasQuery = $request->query->has('postinumero');
        $rows = $table->rows();
        $lookup = $hasQuery ? $this->lookup($request->query('postinumero'), $areas, $rows) : null;

        return view('default-supply.page', [
            'rows' => $rows,
            'areas' => $areas,
            'lookup' => $lookup,
            'matched' => array_column($lookup['candidates'] ?? [], 'network_company'),
            'comparatorLinks' => $this->comparatorLinks($areas),
            'hasComparator' => $areas->comparatorCheckedOn() !== null,
            'canonical' => config('app.url').self::PATH,
            'robots' => $hasQuery ? 'noindex,follow' : null,
        ]);
    }

    /**
     * Status: invalid (not 5 digits), unknown (no such postcode), unchecked (no verified area),
     * whole (one area covers the municipality) or split (candidates; depends on the address).
     *
     * @param  list<array<string, mixed>>  $rows  DefaultSupplyTable::rows()
     * @return array{status: string, input: string, postcode: ?string, place: ?string, municipality: ?string, candidates: list<array<string, mixed>>}
     */
    private function lookup(mixed $input, DefaultSupplyAreas $areas, array $rows): array
    {
        $code = is_string($input) ? trim($input) : '';
        $result = ['status' => 'invalid', 'input' => $code, 'postcode' => null, 'place' => null, 'municipality' => null, 'candidates' => []];

        if (preg_match('/^\d{5}$/', $code) !== 1) {
            return $result;
        }

        $postcode = Postcode::query()->find($code);
        if ($postcode === null) {
            return ['status' => 'unknown'] + $result;
        }

        $result = [
            'status' => 'unchecked',
            'input' => $code,
            'postcode' => $code,
            'place' => $postcode->postcode_fi_name,
            'municipality' => $postcode->municipal_name_fi,
            'candidates' => [],
        ];

        $municipalCode = trim((string) $postcode->municipal_code);
        if (preg_match('/^\d{1,3}$/', $municipalCode) !== 1) {
            return $result;
        }

        $match = $areas->forMunicipality(str_pad($municipalCode, 3, '0', STR_PAD_LEFT));
        $candidates = [...$match['whole'], ...$match['partial']];
        if ($candidates === []) {
            return $result;
        }

        // Table order and table rows (with municipality names), so the result block matches the table.
        $names = array_column($candidates, 'network_company');
        $ordered = array_values(array_filter($rows, fn (array $row) => in_array($row['network_company'], $names, true)));

        return [
            'status' => count($match['whole']) === 1 && $match['partial'] === [] ? 'whole' : 'split',
            'candidates' => $ordered,
        ] + $result;
    }

    /**
     * Comparator contract ids that are still on sale; an inactive contract keeps its dated
     * figures without a link.
     *
     * @return array<string, true>
     */
    private function comparatorLinks(DefaultSupplyAreas $areas): array
    {
        $ids = array_values(array_unique(array_filter(array_column($areas->comparators(), 'contract_id'))));
        if ($ids === []) {
            return [];
        }

        return array_fill_keys(
            ElectricityContract::query()->active()->whereIn('id', $ids)->pluck('id')->all(),
            true,
        );
    }
}
