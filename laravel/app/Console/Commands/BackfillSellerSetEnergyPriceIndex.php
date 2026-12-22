<?php

namespace App\Console\Commands;

use App\Models\ContractPriceSnapshot;
use App\Services\ContractStatistics\SellerSetEnergyPriceIndexService;
use App\Services\ContractStatistics\SellerSetIndexOperationRefused;
use App\Services\ContractStatistics\SellerSetIndexOperationService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use PDOException;
use Throwable;

class BackfillSellerSetEnergyPriceIndex extends Command
{
    protected $signature = 'contracts:backfill-seller-set-energy-price-index
                            {--date= : One historical evidence date}
                            {--from= : First historical evidence date, inclusive}
                            {--to= : Last historical evidence date, inclusive}
                            {--apply : Replace seller-set index rows; default is dry run}
                            {--stop-on-error : Stop after the first failed date}
                            {--operation= : UUID of a reversible apply; needs --apply, --date and --digest}
                            {--digest= : Preview digest that the reversible apply must still match}
                            {--undo= : UUID of the reversible apply to undo; default is dry run}';

    protected $description = 'Preview or backfill the seller-set energy-price index from validated historical evidence';

    public function handle(SellerSetEnergyPriceIndexService $service, SellerSetIndexOperationService $operations): int
    {
        if ($this->given('undo')) {
            return $this->undoOperation($operations);
        }
        if ($this->given('operation') || $this->given('digest')) {
            return $this->applyOperation($operations);
        }

        $selection = $this->dateSelection();
        if ($selection === null) {
            return self::FAILURE;
        }

        [$from, $to] = $selection;
        $dates = $this->evidenceDates($from, $to);
        if ($dates->isEmpty()) {
            $this->warn('No contract-price snapshot evidence was found for the selected range.');

            return self::SUCCESS;
        }

        $apply = (bool) $this->option('apply');
        $this->info(sprintf(
            '%s seller-set energy-price index for %d evidence date(s).',
            $apply ? 'Applying' : 'Dry run:',
            $dates->count(),
        ));

        $failed = 0;
        $completed = 0;
        $rows = 0;
        foreach ($dates as $date) {
            try {
                $summary = $apply
                    ? $service->writeHistoricalForDate($date)
                    : $service->previewHistoricalForDate($date);
                $completed++;
                $rows += $summary->rowCount;
                $this->line(sprintf(
                    '%s evidence=%d annual_proof=%d eligible=%d direct_rates=%d rows=%d',
                    $date,
                    $summary->evidenceCount,
                    $summary->annualProofCount,
                    $summary->eligibleContractCount,
                    $summary->directRateCount,
                    $summary->rowCount,
                ));
                $this->line('  families: '.$this->boundedCounts($summary->familyOfferCounts));
                $this->line('  provenance: '.$this->boundedCounts($summary->provenanceCounts));
                $this->line('  exclusions: '.$this->boundedCounts($summary->exclusionCounts));
                if (! $apply && $this->option('date') !== null) {
                    $preview = $operations->describe($summary);
                    $this->line(sprintf('  stored rows: %d, new rows: %d', $preview['stored_rows'], $preview['new_rows']));
                    foreach ($preview['changes'] as $change) {
                        $this->line(sprintf('  %s %s: %s -> %s', $change['action'], $change['segment'], $change['old'], $change['new']));
                    }
                    $this->line('  digest: '.$preview['digest']);
                }
            } catch (Throwable $exception) {
                $failed++;
                $message = preg_replace('/\s+/', ' ', $exception->getMessage()) ?: $exception::class;
                $this->error(sprintf('%s failed: %s: %s', $date, $exception::class, mb_substr($message, 0, 240)));
                if ((bool) $this->option('stop-on-error')) {
                    break;
                }
            }
        }

        $this->info(sprintf('Totals: dates=%d failed=%d rows=%d', $completed, $failed, $rows));

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function applyOperation(SellerSetIndexOperationService $operations): int
    {
        $operationId = Str::lower((string) $this->option('operation'));
        $digest = (string) $this->option('digest');
        if (! $this->option('apply') || $this->option('date') === null || $this->option('stop-on-error')
            || ! Str::isUuid($operationId) || preg_match('/\A[0-9a-f]{64}\z/', $digest) !== 1) {
            $this->error('A reversible apply needs --apply, one --date, --operation=<UUID> and --digest=<digest of the preview>.');

            return self::FAILURE;
        }
        $selection = $this->dateSelection();
        if ($selection === null) {
            return self::FAILURE;
        }

        return $this->runOperation($operationId, function () use ($operations, $operationId, $selection, $digest): void {
            ['operation' => $operation, 'changed' => $changed] = $operations->apply($operationId, $selection[0]->toDateString(), $digest);
            $this->info($changed ? 'Applied.' : 'Already applied: nothing was written. Recorded result:');
            $this->describeOperation($operation);
        });
    }

    private function undoOperation(SellerSetIndexOperationService $operations): int
    {
        $operationId = Str::lower((string) $this->option('undo'));
        foreach (['date', 'from', 'to', 'operation', 'digest', 'stop-on-error'] as $option) {
            if ($this->given($option)) {
                $this->error('--undo can be combined only with --apply.');

                return self::FAILURE;
            }
        }
        if (! Str::isUuid($operationId)) {
            $this->error('--undo needs the UUID of a reversible apply.');

            return self::FAILURE;
        }

        return $this->runOperation($operationId, function () use ($operations, $operationId): void {
            ['operation' => $operation, 'changed' => $changed] = $operations->undo($operationId, (bool) $this->option('apply'));
            $this->info(match (true) {
                $changed => 'Undone.',
                $operation->state === SellerSetIndexOperationService::STATE_UNDONE => 'Already undone: nothing was written.',
                default => 'Dry run: the undo is possible. Add --apply to restore the earlier rows.',
            });
            $this->describeOperation($operation);
        });
    }

    /** Print no exception text except a refusal: a database message can contain row values. */
    private function runOperation(string $operationId, callable $run): int
    {
        try {
            $run();

            return self::SUCCESS;
        } catch (SellerSetIndexOperationRefused $refusal) {
            $this->error(sprintf('Operation %s refused, nothing was changed: %s', $operationId, $refusal->getMessage()));
        } catch (Throwable $exception) {
            $this->error(sprintf(
                'Operation %s failed: %s%s. Run the same command again: it reports the recorded result if the change was committed.',
                $operationId,
                $exception::class,
                $exception instanceof PDOException
                    ? sprintf(' (SQLSTATE %s, driver code %s)', $exception->errorInfo[0] ?? 'unknown', $exception->errorInfo[1] ?? 'unknown')
                    : '',
            ));
        }

        return self::FAILURE;
    }

    private function describeOperation(object $operation): void
    {
        $this->line(sprintf(
            'operation=%s state=%s date=%s digest=%s',
            $operation->operation_id,
            $operation->state,
            $operation->stat_date,
            $operation->preview_digest,
        ));
        foreach (['before' => $operation->before_rows, 'result' => $operation->result_rows] as $label => $rows) {
            $ids = array_column(json_decode($rows, true, flags: JSON_THROW_ON_ERROR), 'id');
            $this->line(sprintf('  %s: rows=%d ids=%s sha256=%s', $label, count($ids), implode(',', $ids) ?: 'none', hash('sha256', $rows)));
        }
    }

    /** True also for an option without a value, which option() returns as null like an absent one. */
    private function given(string $option): bool
    {
        return (bool) $this->option($option) || $this->input->hasParameterOption('--'.$option);
    }

    /** @return array{CarbonImmutable, CarbonImmutable}|null */
    private function dateSelection(): ?array
    {
        $dateOption = $this->option('date');
        $fromOption = $this->option('from');
        $toOption = $this->option('to');
        if ($dateOption !== null && ($fromOption !== null || $toOption !== null)) {
            $this->error('--date cannot be combined with --from or --to.');

            return null;
        }
        if ($dateOption === null && ($fromOption === null || $toOption === null)) {
            $this->error('Use --date or both --from and --to.');

            return null;
        }

        $date = $dateOption !== null ? $this->parseDate((string) $dateOption) : null;
        $from = $fromOption !== null ? $this->parseDate((string) $fromOption) : null;
        $to = $toOption !== null ? $this->parseDate((string) $toOption) : null;
        if (($dateOption !== null && $date === null)
            || ($fromOption !== null && $from === null)
            || ($toOption !== null && $to === null)) {
            $this->error('Date options must use valid YYYY-MM-DD dates.');

            return null;
        }
        if ($date !== null) {
            $from = $date;
            $to = $date;
        }
        if ($from === null || $to === null || $from->isAfter($to)) {
            $this->error('--from must not be after --to.');

            return null;
        }
        if ($from->toDateString() < SellerSetEnergyPriceIndexService::SERIES_START_DATE
            || $to->toDateString() > SellerSetEnergyPriceIndexService::BASKET_DATE) {
            $this->error(sprintf(
                'Dates must be from %s through %s.',
                SellerSetEnergyPriceIndexService::SERIES_START_DATE,
                SellerSetEnergyPriceIndexService::BASKET_DATE,
            ));

            return null;
        }

        return [$from, $to];
    }

    private function parseDate(string $value): ?CarbonImmutable
    {
        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, 'Europe/Helsinki');
        } catch (Throwable) {
            return null;
        }

        return $date !== false && $date->format('Y-m-d') === $value ? $date : null;
    }

    /** @return Collection<int, string> */
    private function evidenceDates(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return ContractPriceSnapshot::query()
            ->selectRaw('DATE(snapshot_date) as evidence_date')
            ->whereDate('snapshot_date', '>=', $from->toDateString())
            ->whereDate('snapshot_date', '<=', $to->toDateString())
            ->distinct()
            ->orderBy('evidence_date')
            ->pluck('evidence_date')
            ->map(fn ($date): string => (string) $date)
            ->values();
    }

    /** @param array<string, int> $counts */
    private function boundedCounts(array $counts): string
    {
        if ($counts === []) {
            return 'none';
        }

        ksort($counts);
        $shown = array_slice($counts, 0, 8, true);
        $text = collect($shown)->map(fn (int $count, string $key): string => $key.'='.$count)->implode(', ');

        return count($counts) > 8 ? $text.', …' : $text;
    }
}
