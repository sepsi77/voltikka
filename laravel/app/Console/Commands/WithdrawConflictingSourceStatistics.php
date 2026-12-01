<?php

namespace App\Console\Commands;

use App\Services\ContractStatistics\ConflictingSourceStatisticsWithdrawal;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class WithdrawConflictingSourceStatistics extends Command
{
    protected $signature = 'contracts:withdraw-conflicting-statistics
        {--from= : First past Helsinki date, YYYY-MM-DD}
        {--to= : Last past Helsinki date, YYYY-MM-DD (defaults to --from)}
        {--apply : Write the changes; default is a dry run that rolls back each date}';

    protected $description = 'Remove stored statistics rows whose price came from a source with conflicting prices, and rebuild the affected aggregates';

    public function handle(ConflictingSourceStatisticsWithdrawal $withdrawal): int
    {
        $from = $this->date((string) $this->option('from'));
        $to = $this->option('to') === null ? $from : $this->date((string) $this->option('to'));
        if ($from === null || $to === null || $from->greaterThan($to)) {
            $this->error('--from and --to must be valid YYYY-MM-DD dates, with --from not after --to.');

            return self::FAILURE;
        }
        // Refuse before any date is written, so a range ending today never partly applies.
        if ($to->greaterThanOrEqualTo(CarbonImmutable::now('Europe/Helsinki')->startOfDay())) {
            $this->error('--to must be before today. Use contracts:calculate-price-statistics --overwrite for today.');

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $totals = ['dates' => 0, 'snapshots' => 0, 'annual_rows' => 0, 'index_skipped' => 0];
        for ($date = $from; $date->lessThanOrEqualTo($to); $date = $date->addDay()) {
            $contractIds = $withdrawal->plan($date);
            if ($contractIds === []) {
                continue;
            }

            $result = $withdrawal->apply($date, $contractIds, dryRun: ! $apply);
            $totals['dates']++;
            $totals['snapshots'] += $result['snapshots'];
            $totals['annual_rows'] += $result['annual_rows'];
            $this->info(sprintf(
                '%s: %d contracts, %d snapshots, %d annual rows withdrawn; %d daily statistics rows, %d annual aggregates rebuilt.',
                $date->toDateString(),
                count($contractIds),
                $result['snapshots'],
                $result['annual_rows'],
                $result['daily_statistics'],
                $result['aggregates'],
            ));
            $this->line('  '.implode(', ', $contractIds));
            if ($result['index_rows'] === null) {
                $totals['index_skipped']++;
                $this->line($result['index_drift'] === []
                    ? '  Seller-set index not rebuilt: observed-basis date.'
                    : sprintf('  Seller-set index not rebuilt: %d contract rows differ from their snapshot.', count($result['index_drift'])));
            }
            foreach ($result['medians'] as $key => [$before, $after]) {
                if ($before !== $after) {
                    $this->line(sprintf('  %s: %s -> %s', $key, json_encode($before), json_encode($after)));
                }
            }
        }

        $this->info(sprintf(
            '%s: %d dates, %d snapshots, %d annual rows; seller-set index skipped on %d dates.',
            $apply ? 'Applied' : 'Dry run (rolled back)',
            $totals['dates'],
            $totals['snapshots'],
            $totals['annual_rows'],
            $totals['index_skipped'],
        ));

        return self::SUCCESS;
    }

    private function date(string $value): ?CarbonImmutable
    {
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, 'Europe/Helsinki');

        return $date !== false && $date->format('Y-m-d') === $value ? $date : null;
    }
}
