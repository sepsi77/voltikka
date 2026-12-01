<?php

namespace App\Services\ContractStatistics;

use App\Models\ContractPriceAnnualCost;
use App\Models\ContractPriceDailyStatistic;
use App\Models\ContractPriceSnapshot;
use App\Models\ContractSourceSnapshot;
use App\Services\ContractInterpretation\SourcePriceConflicts;
use App\Services\ContractStatistics\Enums\AnnualCostMethodVersion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Withdraws stored statistics rows whose price came from a source with conflicting prices
 * (same-type rows at different non-zero prices, see SourcePriceConflicts). User decision
 * 2026-12-01: conflicting or ambiguous prices are never published, and history follows the
 * current rule.
 *
 * Only the affected rows change. A full-date recalculation is not used: the historical v3
 * rebuild does not reproduce every row the current writer stored at the time, so it would
 * also move unrelated contracts. Per date this removes the affected snapshots and active-method
 * annual rows, then rebuilds the date's unit and legacy aggregates from the remaining snapshots,
 * the active-method aggregates from the remaining stored annual rows, and the seller-set index
 * when the date is canonical and no contract row has drifted from its snapshot. Retained rows of other annual methods are
 * never changed.
 */
class ConflictingSourceStatisticsWithdrawal
{
    private const TIMEZONE = 'Europe/Helsinki';

    /** @var array<int, bool> source snapshot ID => has conflicting prices */
    private array $conflicts = [];

    public function __construct(
        private readonly ContractPriceStatisticsService $statistics,
        private readonly AnnualCostStatisticsWriter $writer,
        private readonly SellerSetEnergyPriceIndexService $index,
    ) {}

    /**
     * Contracts with a stored snapshot on the date whose covering source observation has
     * conflicting prices. Any covering observation with a conflict counts.
     *
     * @return list<string>
     */
    public function plan(CarbonImmutable $date): array
    {
        $date = CarbonImmutable::parse($date->toDateString(), self::TIMEZONE)->startOfDay();
        $stored = ContractPriceSnapshot::query()
            ->whereDate('snapshot_date', $date->toDateString())
            ->pluck('contract_id')
            ->map(fn ($id): string => (string) $id)
            ->all();
        if ($stored === []) {
            return [];
        }

        $covering = DB::table('contract_source_observations')
            ->whereIn('contract_id', $stored)
            ->where('first_observed_at', '<=', $date->endOfDay()->utc()->format('Y-m-d H:i:s'))
            ->where('last_observed_at', '>=', $date->utc()->format('Y-m-d H:i:s'))
            ->get(['contract_id', 'source_snapshot_id']);
        $this->loadConflicts($covering->pluck('source_snapshot_id')->map(fn ($id): int => (int) $id)->unique()->all());

        return $covering
            ->filter(fn (object $row): bool => $this->conflicts[(int) $row->source_snapshot_id] ?? false)
            ->pluck('contract_id')
            ->map(fn ($id): string => (string) $id)
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * @param  list<string>  $contractIds
     * @return array{snapshots: int, annual_rows: int, daily_statistics: int, aggregates: int, index_rows: int|null, index_drift: list<string>, medians: array<string, array{0: float|null, 1: float|null}>}
     */
    public function apply(CarbonImmutable $date, array $contractIds, bool $dryRun): array
    {
        $dateString = $date->toDateString();
        if ($dateString >= CarbonImmutable::now(self::TIMEZONE)->toDateString()) {
            throw new RuntimeException('Withdrawal accepts only dates before today. Use contracts:calculate-price-statistics --overwrite for today.');
        }
        $method = ContractPriceDailyStatistic::activeAnnualMethodVersion();
        if (! $method->isAsOf()) {
            throw new RuntimeException('Withdrawal requires an active AsOf annual method.');
        }
        $bases = ContractPriceSnapshot::query()->whereDate('snapshot_date', $dateString)->distinct()->pluck('pricing_basis');
        if ($bases->count() !== 1) {
            throw new RuntimeException("{$dateString} has no single snapshot pricing basis; one basis owns a date.");
        }
        $basis = ContractPriceBasis::from((string) $bases->first());

        $before = $this->medians($dateString, $method);
        DB::beginTransaction();
        try {
            $snapshots = ContractPriceSnapshot::query()
                ->whereDate('snapshot_date', $dateString)
                ->whereIn('contract_id', $contractIds)
                ->delete();
            $annualRows = ContractPriceAnnualCost::query()
                ->whereDate('snapshot_date', $dateString)
                ->where('method_version', $method->value)
                ->whereIn('contract_id', $contractIds)
                ->delete();
            $daily = $this->statistics->recalculateDailyStatistics($dateString, $basis);
            $aggregates = $this->writer->rebuildAggregatesFromStoredRows($dateString, $method);
            // The index writer reads only canonical snapshots. On an observed-basis date it would
            // replace a separately reconstructed index with nothing, so that index stays as it is.
            $drift = $basis === ContractPriceBasis::CanonicalCalculation ? $this->index->contractFieldDrift($dateString) : [];
            $indexRows = $basis === ContractPriceBasis::CanonicalCalculation && $drift === []
                ? $this->index->writeForDate($dateString)
                : null;
            $after = $this->medians($dateString, $method);
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (\Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }

        $medians = [];
        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $key) {
            $medians[$key] = [$before[$key] ?? null, $after[$key] ?? null];
        }
        ksort($medians);

        return [
            'snapshots' => $snapshots,
            'annual_rows' => $annualRows,
            'daily_statistics' => $daily,
            'aggregates' => $aggregates,
            'index_rows' => $indexRows,
            'index_drift' => $drift,
            'medians' => $medians,
        ];
    }

    /** @param list<int> $snapshotIds */
    private function loadConflicts(array $snapshotIds): void
    {
        $missing = array_values(array_diff($snapshotIds, array_keys($this->conflicts)));
        foreach (array_chunk($missing, 100) as $chunk) {
            foreach (ContractSourceSnapshot::query()->whereIn('id', $chunk)->get(['id', 'source_payload']) as $snapshot) {
                $this->conflicts[(int) $snapshot->id] = SourcePriceConflicts::inSourcePayload((array) $snapshot->source_payload) !== [];
            }
        }
    }

    /** @return array<string, float|null> */
    private function medians(string $dateString, AnnualCostMethodVersion $method): array
    {
        return ContractPriceDailyStatistic::query()
            ->whereDate('stat_date', $dateString)
            ->whereIn('metric_key', ['energy_price', 'annual_cost', SellerSetEnergyPriceIndexService::METRIC_KEY])
            ->whereIn('method_version', [ContractPriceDailyStatistic::UNIT_STATISTICS_METHOD_VERSION, $method->value])
            ->where(fn ($query) => $query->whereNull('consumption_kwh')->orWhere('consumption_kwh', 5000))
            ->get()
            ->mapWithKeys(function (ContractPriceDailyStatistic $row): array {
                // The index stores its value as the average of supplier medians.
                $value = $row->metric_key === SellerSetEnergyPriceIndexService::METRIC_KEY ? $row->avg_value : $row->median_value;

                return [$row->method_version.'|'.$row->metric_key.'|'.$row->segment_key => $value === null ? null : round((float) $value, 4)];
            })
            ->all();
    }
}
