<?php

namespace App\Services\ContractStatistics;

use App\Models\ContractPriceDailyStatistic;
use App\Services\ContractStatistics\DTO\SellerSetEnergyPriceIndexDateSummary;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Reversible replacement of the seller-set index rows of one historical date.
 *
 * The first statement of each write transaction is the locking range read. A plain read before it
 * would fix the REPEATABLE READ snapshot, and the recomputed preview would then miss what a
 * competing writer committed while this transaction waited for the lock.
 */
class SellerSetIndexOperationService
{
    public const STATE_APPLIED = 'applied';

    public const STATE_UNDONE = 'undone';

    private const OPERATIONS_TABLE = 'seller_set_index_operations';

    private const DATE_INDEX = 'contract_price_daily_statistics_stat_date_index';

    public function __construct(private readonly SellerSetEnergyPriceIndexService $index) {}

    /**
     * A part of public cache keys that changes with each committed apply and undo and never goes back.
     * An undo restores the old IDs and times, so a key built only from the rows would come back and
     * could serve a payload that was built from the applied rows.
     */
    public static function revision(): string
    {
        $counts = DB::table(self::OPERATIONS_TABLE)
            ->selectRaw('COUNT(*) as applied, COUNT(undone_at) as undone')
            ->first();

        return $counts->applied.'.'.$counts->undone;
    }

    /**
     * What an apply of this preview would change, and the digest that approves exactly this change.
     * Both come from one read of the stored rows.
     *
     * @return array{digest: string, stored_rows: int, new_rows: int, changes: list<array{segment: string, action: string, old: string, new: string}>}
     */
    public function describe(SellerSetEnergyPriceIndexDateSummary $summary): array
    {
        $stored = $this->storedRows($summary->date);
        $old = collect($stored)->groupBy('segment_key');
        $new = collect($summary->rows)->groupBy('segment_key');
        $values = fn ($rows): string => $rows?->map(fn (array $row): string => self::value($row['avg_value']) ?? 'null')->implode('/') ?? 'none';

        return [
            'digest' => $this->digest($summary, $stored),
            'stored_rows' => count($stored),
            'new_rows' => count($summary->rows),
            'changes' => $old->keys()->merge($new->keys())->unique()->sort()->values()
                ->map(fn (string $segment): array => [
                    'segment' => $segment,
                    'action' => match (true) {
                        ! $old->has($segment) => 'added',
                        ! $new->has($segment) => 'removed',
                        $this->economicFields($old[$segment]->all()) === $this->economicFields($new[$segment]->all()) => 'unchanged',
                        default => 'replaced',
                    },
                    'old' => $values($old->get($segment)),
                    'new' => $values($new->get($segment)),
                ])
                ->all(),
        ];
    }

    /**
     * Replace one date if its preview still has the given digest, and record how to undo it.
     *
     * @return array{operation: object, changed: bool}
     */
    public function apply(string $operationId, string $date, string $digest): array
    {
        $changed = false;
        $operation = DB::transaction(function () use ($operationId, $date, $digest, &$changed): object {
            $before = $this->storedRows($date, lock: true);

            $recorded = $this->find($operationId);
            if ($recorded !== null) {
                if ($recorded->stat_date !== $date || $recorded->preview_digest !== $digest) {
                    throw new SellerSetIndexOperationRefused('This operation ID is already recorded with another date or digest.');
                }
                if ($recorded->state !== self::STATE_APPLIED) {
                    throw new SellerSetIndexOperationRefused('This operation is already undone. Use a new operation ID.');
                }

                return $recorded;
            }

            $summary = $this->index->previewHistoricalForDate($date);
            if (! hash_equals($this->digest($summary, $before), $digest)) {
                throw new SellerSetIndexOperationRefused('The preview has changed: the digest does not match. Run the preview again.');
            }

            $this->index->replaceRows($date, $summary->rows);
            $result = $this->storedRows($date, lock: true);
            if ($this->economicFields($result) !== $this->economicFields($summary->rows)) {
                throw new SellerSetIndexOperationRefused('The database stored other values than the approved preview.');
            }
            DB::table(self::OPERATIONS_TABLE)->insert([
                'operation_id' => $operationId,
                'state' => self::STATE_APPLIED,
                'stat_date' => $date,
                'metric_key' => SellerSetEnergyPriceIndexService::METRIC_KEY,
                'annual_method_version' => ContractPriceDailyStatistic::activeAnnualMethodVersion()->value,
                'preview_digest' => $digest,
                'before_rows' => $this->encode($before),
                'result_rows' => $this->encode($result),
                'applied_at' => now()->toDateTimeString(),
            ]);
            $changed = true;

            return $this->find($operationId);
        });

        return ['operation' => $operation, 'changed' => $changed];
    }

    /**
     * Restore the exact rows from before one operation. Without $write, only check that this is possible.
     *
     * @return array{operation: object, changed: bool}
     */
    public function undo(string $operationId, bool $write): array
    {
        $operation = $this->find($operationId)
            ?? throw new SellerSetIndexOperationRefused('This operation ID is not recorded.');

        if (! $write) {
            if ($operation->state === self::STATE_APPLIED) {
                $this->assertUnchangedSinceApply($operation, $this->storedRows($operation->stat_date));
            }

            return ['operation' => $operation, 'changed' => false];
        }

        $changed = false;
        $operation = DB::transaction(function () use ($operationId, $operation, &$changed): object {
            $current = $this->storedRows($operation->stat_date, lock: true);
            $operation = $this->find($operationId, lock: true);
            if ($operation->state === self::STATE_UNDONE) {
                return $operation;
            }
            $this->assertUnchangedSinceApply($operation, $current);

            $this->index->replaceRows($operation->stat_date, json_decode($operation->before_rows, true, flags: JSON_THROW_ON_ERROR));
            if ($this->encode($this->storedRows($operation->stat_date, lock: true)) !== $operation->before_rows) {
                throw new SellerSetIndexOperationRefused('The restored rows are not equal to the recorded rows.');
            }
            DB::table(self::OPERATIONS_TABLE)->where('operation_id', $operationId)->update([
                'state' => self::STATE_UNDONE,
                'undone_at' => now()->toDateTimeString(),
            ]);
            $changed = true;

            return $this->find($operationId);
        });

        return ['operation' => $operation, 'changed' => $changed];
    }

    /** @param list<array<string, mixed>> $current */
    private function assertUnchangedSinceApply(object $operation, array $current): void
    {
        if ($this->encode($current) !== $operation->result_rows) {
            throw new SellerSetIndexOperationRefused('The rows of this date have changed since the operation, so it cannot be undone.');
        }
    }

    /**
     * This metric's stored rows of one date, with all columns.
     *
     * With $lock, the forced date index makes MySQL lock every index record and gap of the date,
     * so another session cannot insert into an empty date either.
     *
     * @return list<array<string, mixed>>
     */
    private function storedRows(string $date, bool $lock = false): array
    {
        return SellerSetEnergyPriceIndexService::rowsOfDate($date)
            ->when($lock, fn ($query) => $query->forceIndex(self::DATE_INDEX)->lockForUpdate())
            ->orderBy('id')
            ->get()
            ->map(fn (object $row): array => (array) $row)
            ->all();
    }

    private function find(string $operationId, bool $lock = false): ?object
    {
        return DB::table(self::OPERATIONS_TABLE)
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->where('operation_id', $operationId)
            ->first();
    }

    /** @param list<array<string, mixed>> $storedRows */
    private function digest(SellerSetEnergyPriceIndexDateSummary $summary, array $storedRows): string
    {
        return hash('sha256', $this->encode([
            'date' => $summary->date,
            'metric_key' => SellerSetEnergyPriceIndexService::METRIC_KEY,
            'annual_method_version' => ContractPriceDailyStatistic::activeAnnualMethodVersion()->value,
            'source_evidence' => $summary->sourceEvidence,
            'rows' => array_map(
                fn (array $row): array => array_diff_key($row, ['created_at' => true, 'updated_at' => true]),
                $summary->rows,
            ),
            'totals' => [
                'evidence' => $summary->evidenceCount,
                'annual_proof' => $summary->annualProofCount,
                'eligible' => $summary->eligibleContractCount,
                'direct_rates' => $summary->directRateCount,
                'rows' => $summary->rowCount,
                'families' => $summary->familyOfferCounts,
                'exclusions' => $summary->exclusionCounts,
                'provenance' => $summary->provenanceCounts,
            ],
            'stored_rows' => $storedRows,
        ]));
    }

    /**
     * The rows without ID and times, in one form for the values of PHP, MySQL (decimal text, reordered
     * JSON keys) and SQLite.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function economicFields(array $rows): array
    {
        return collect($rows)
            ->sortBy('segment_key')
            ->map(fn (array $row): array => Arr::sortRecursive([
                ...array_diff_key($row, ['id' => true, 'created_at' => true, 'updated_at' => true]),
                'stat_date' => substr((string) $row['stat_date'], 0, 10),
                'basis_counts' => json_decode($row['basis_counts'] ?? 'null', true, flags: JSON_THROW_ON_ERROR),
                'avg_value' => self::value($row['avg_value']),
            ]))
            ->values()
            ->all();
    }

    /** Four decimals, as in the MySQL column. SQLite can hold more, and those stay visible. */
    private static function value(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = (float) $value;

        return round($value, 4) === $value ? sprintf('%.4f', $value) : json_encode($value, JSON_THROW_ON_ERROR);
    }

    private function encode(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
