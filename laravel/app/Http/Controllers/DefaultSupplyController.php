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
 * The page is always self-canonical; any query string (a lookup, tracking parameters) renders
 * noindex,follow, and only a postinumero query runs the lookup. The routes run without session
 * and CSRF middleware, like the public listings, so the page sets no cookie. The view wraps
 * layouts.app with @component so the action strip's pushed scripts reach the layout stack.
 */
class DefaultSupplyController extends Controller
{
    public const PATH = '/postinumerolotto';

    public function __invoke(Request $request, DefaultSupplyTable $table): View
    {
        $areas = $table->areas();
        $lookup = $request->query->has('postinumero') ? $this->lookup($request->query('postinumero'), $areas) : null;

        return view('default-supply.page', [
            'rows' => $table->rows(),
            'areas' => $areas,
            'lookup' => $lookup,
            'matched' => array_column($lookup['candidates'] ?? [], 'network_company'),
            'comparatorLinks' => $this->comparatorLinks($areas),
            'hasComparator' => $areas->comparatorCheckedOn() !== null,
            'canonical' => config('app.url').self::PATH,
            // The raw query string: getQueryString() normalizes "?&&" to null, which would stay indexable.
            'robots' => (string) $request->server('QUERY_STRING', '') !== '' ? 'noindex,follow' : null,
        ]);
    }

    /**
     * Status: invalid (not 5 digits), unknown (no such postcode), unchecked (no verified row lists
     * the municipality; its area may still be a table row whose network company publishes no
     * municipalities), whole (one area covers the municipality) or split (candidates; depends on
     * the address). Candidates are DefaultSupplyAreas::forMunicipality() rows, in table order.
     *
     * @return array{status: string, input: string, postcode: ?string, place: ?string, municipality: ?string, candidates: list<array<string, mixed>>}
     */
    private function lookup(mixed $input, DefaultSupplyAreas $areas): array
    {
        $code = is_string($input) ? trim($input) : '';
        $result = ['status' => 'invalid', 'input' => $code, 'postcode' => null, 'place' => null, 'municipality' => null, 'candidates' => []];

        if (preg_match('/\A\d{5}\z/', $code) !== 1) {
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

        $match = $areas->forMunicipality((string) $postcode->municipal_code);
        if ($match['status'] === 'none') {
            return $result;
        }

        return ['status' => $match['status'], 'candidates' => $match['rows']] + $result;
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
