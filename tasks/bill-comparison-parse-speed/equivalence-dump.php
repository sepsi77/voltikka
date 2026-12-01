use App\Services\BillComparison\BillComparisonService;
use App\Services\DTO\BillComparisonRequest;
use App\Models\ElectricityContract;
use Illuminate\Support\Carbon;
use Carbon\CarbonImmutable;
Carbon::setTestNow(Carbon::parse('2026-11-07 12:00:00', 'UTC'));
CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-07 12:00:00', 'UTC'));
app(\App\Services\Caching\PublicPriceCalculationPolicy::class)->allowUserAction();
$out = getenv('EQ_OUT');
$weights = function (string $a, string $b): array {
    $w = []; $s = CarbonImmutable::parse($a, 'Europe/Helsinki')->startOfDay()->utc()->getTimestamp();
    $e = CarbonImmutable::parse($b, 'Europe/Helsinki')->startOfDay()->addDay()->utc()->getTimestamp();
    for ($t = $s; $t < $e; $t += 3600) { $w[$t] = 1 + (($t / 3600) % 24) / 10 + (intdiv($t, 86400) % 7) / 5; }
    return $w;
};
$req = fn ($a, $b, $kwh, $tot, $heat = false, $w = null) => new BillComparisonRequest(
    startDate: Carbon::parse($a, 'Europe/Helsinki'), endDate: Carbon::parse($b, 'Europe/Helsinki'),
    kwh: $kwh, userTotalEur: $tot, includesHeating: $heat, annualKwhOverride: null, hourlyConsumptionWeights: $w);
$cases = [
    ['1m', '2026-10-01', '2026-10-31', 450, 55.0, false, false],
    ['straddle', '2025-11-15', '2025-12-14', 900, 110.0, true, false],
    ['10m', '2026-01-01', '2026-10-31', 4200, 520.0, false, false],
    ['12m', '2025-11-01', '2026-10-31', 6000, 780.0, true, false],
    ['partial-spot', '2026-11-01', '2026-11-30', 600, 70.0, false, false],
    ['pre-vat-change', '2024-08-01', '2024-08-31', 300, 40.0, false, false],
    ['1m-profile', '2026-10-01', '2026-10-31', 450, 55.0, false, true],
    ['12m-profile', '2025-11-01', '2026-10-31', 6000, 780.0, true, true],
];
$svc = app(BillComparisonService::class);
$all = ElectricityContract::query()->active()->with('company')->get();
$res = [];
foreach ($cases as [$name, $a, $b, $kwh, $tot, $heat, $prof]) {
    $t = microtime(true);
    $r = $req($a, $b, $kwh, $tot, $heat, $prof ? $weights($a, $b) : null);
    $res[$name]['compare'] = json_decode(json_encode($svc->compare($r), JSON_PRESERVE_ZERO_FRACTION), true);
    // all active contracts, including Company (VAT-excluded) ones
    $res[$name]['periodRows'] = json_decode(json_encode($svc->periodRowsForContracts($all, $r), JSON_PRESERVE_ZERO_FRACTION), true);
    fprintf(STDERR, "%s %.2fs rows=%d unavailable=%d\n", $name, microtime(true) - $t, count($res[$name]['periodRows']['rows'] ?? []), count($res[$name]['periodRows']['unavailable'] ?? []));
}
// Annual pricing shares the phase timeline builder with listings and statistics.
$pricing = app(\App\Services\CanonicalPricing\CanonicalContractPricingService::class);
foreach ([null, Carbon::parse('2026-09-01', 'Europe/Helsinki')] as $start) {
    $key = $start === null ? 'now' : $start->toDateString();
    foreach ([2000, 5000, 10000, 18000] as $kwh) {
        $t = microtime(true);
        $pricing->resetMemoization();
        $metrics = $pricing->metricsForContracts($all, new \App\Services\DTO\EnergyUsage(total: $kwh, basicLiving: $kwh), $start);
        ksort($metrics);
        $res['annual-metrics'][$key][$kwh] = array_map(fn ($m) => base64_encode(serialize($m)), $metrics);
        fprintf(STDERR, "annual metrics %s %d %.2fs n=%d\n", $key, $kwh, microtime(true) - $t, count($metrics));
    }
    $pricing->resetMemoization();
    $outcomes = $pricing->outcomesForContractsAtConsumptions($all, [2000, 5000, 10000, 18000], $pricing->spotAssumptions(), $start);
    ksort($outcomes);
    $res['annual-outcomes'][$key] = array_map(fn ($o) => base64_encode(serialize($o)), $outcomes);
}
file_put_contents($out, json_encode($res, JSON_PRESERVE_ZERO_FRACTION | JSON_PRETTY_PRINT));
fprintf(STDERR, "wrote %s (%d bytes)\n", $out, filesize($out));
