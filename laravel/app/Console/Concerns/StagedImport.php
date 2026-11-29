<?php

namespace App\Console\Concerns;

use App\Services\ImportPayload\ImportFetchFailed;
use App\Services\ImportPayload\ImportPayloadInvalid;
use App\Services\ImportPayload\ImportPayloadReader;
use App\Services\ImportPayload\ImportPayloadWriter;
use App\Services\ImportPayload\ImportStoreResult;
use App\Support\DataFetchFailureReporter;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Two-step external import (tasks/staged-api-imports/design.md section 3): the fetch step saves
 * the raw responses in a payload file, the store step parses that file and writes the database.
 *
 * Modes: default (fetch, then store from the written file, in one process), --fetch-only, and
 * --from-payload=<path> [--payload-sha256=<hex>] (store only; no API call). The last stdout line is
 * always one JSON object with a closed status and error key; orchestration reads only that line.
 * See app/Services/ImportPayload/AGENTS.md.
 */
trait StagedImport
{
    /**
     * Lease of the store lock: above the 60-minute start-to-close of a Temporal store activity
     * (orchestration staged.STORE_TIMEOUT_MINUTES); run_command kills the PHP child at that
     * deadline, so the lease cannot expire under a running store.
     */
    private const STAGED_STORE_LOCK_LEASE_SECONDS = 3900;

    private const STAGED_STORE_LOCK_WAIT_SECONDS = 300;

    /**
     * The verified payload of this store step, set as soon as the reader opened it, so a
     * reportStagedFailure() override can name its fetch facts (for example the fetch's checkpoint
     * owner) also for a failure before the store closure ran (store_busy, superseded).
     */
    protected ?ImportPayloadReader $stagedPayload = null;

    /** The payload directory name of this import, a lowercase slug such as `nordpool-predict-fi`. */
    abstract protected function stagedImportSource(): string;

    protected function configure(): void
    {
        parent::configure();
        $this->addOption('fetch-only', null, InputOption::VALUE_NONE, 'Fetch and save the payload file only, then print its reference');
        $this->addOption('from-payload', null, InputOption::VALUE_REQUIRED, 'Store from this saved payload file; no API call');
        $this->addOption('payload-sha256', null, InputOption::VALUE_REQUIRED, 'Expected SHA-256 of --from-payload (default: its .sha256 file)');
        $this->addOption('skip-superseded', null, InputOption::VALUE_NONE, 'With --from-payload: a payload that a newer one supersedes ends as skipped (exit 0, no write) instead of failing (scheduled stores; a replay leaves it off)');
    }

    /**
     * $fetch records every request on the writer, may set facts and return end facts. When nothing
     * usable was fetched it throws ImportFetchFailed after recording its requests (the file is
     * kept) or any other throwable (the file is dropped). $store parses the payload and writes
     * rows. $transactional is false only for a store that owns its transactions (chunked backfill,
     * contracts:fetch).
     *
     * @param  Closure(ImportPayloadWriter): mixed  $fetch
     * @param  Closure(ImportPayloadReader): ImportStoreResult  $store
     */
    protected function runStaged(Closure $fetch, Closure $store, bool $transactional = true): int
    {
        $this->stagedPayload = null; // a command instance can run more than once (tests)
        $payloadPath = $this->option('from-payload');
        if ($payloadPath !== null && $this->option('fetch-only')) {
            return $this->stagedFailure('fetch', 'invalid_options');
        }

        $sha256 = $this->option('payload-sha256');
        if ($payloadPath === null) {
            $writer = null;
            try {
                $writer = ImportPayloadWriter::open($this->stagedImportSource(), $this->getName(), $this->stagedDataOptions());
                $reference = $writer->finish($fetch($writer) ?? []);
            } catch (ImportFetchFailed $e) {
                // Every request is recorded: keep the file with its error bodies, then fail the fetch.
                try {
                    // A failed fetch never supersedes an older good payload (refuseStagedOlderPayload).
                    $writer->setFact('fetch_failed', true);
                    $kept = $writer->finish($e->endFacts);
                } catch (Throwable) {
                    $writer->abandon();

                    return $this->stagedFailure('fetch', 'fetch_failed', $e, ['reason' => $e->reason]);
                }

                return $this->stagedFailure('fetch', 'fetch_failed', $e, [
                    'reason' => $e->reason, 'payload_path' => $kept->path, 'payload_sha256' => $kept->sha256,
                ]);
            } catch (Throwable $e) {
                $writer?->abandon();

                return $this->stagedFailure('fetch', 'fetch_failed', $e);
            }
            if ($this->option('fetch-only')) {
                return $this->stagedResult(['status' => 'fetched', 'step' => 'fetch', 'payload' => $reference->toArray()]);
            }
            [$payloadPath, $sha256] = [$reference->path, $reference->sha256];
        }

        try {
            $reader = ImportPayloadReader::open($payloadPath, $sha256);
        } catch (ImportPayloadInvalid $e) {
            return $this->stagedFailure('store', 'payload_invalid', $e, ['reason' => $e->reason]);
        }
        $this->stagedPayload = $reader;
        // Every store failure line from here on names the verified file, so it can be replayed.
        $opened = ['payload_path' => $reader->path(), 'payload_sha256' => $reader->sha256()];

        try {
            $header = $reader->header();
            if ($header['source'] !== $this->stagedImportSource() || $header['command'] !== $this->getName()) {
                throw ImportPayloadInvalid::because('wrong_source');
            }
            if ($this->option('from-payload') !== null) {
                if (self::normalizedOptions($header['options']) !== self::normalizedOptions($this->stagedDataOptions())) {
                    throw ImportPayloadInvalid::because('options_mismatch');
                }
            }
        } catch (ImportPayloadInvalid $e) {
            return $this->stagedFailure('store', 'payload_invalid', $e, ['reason' => $e->reason, ...$opened]);
        }

        // One store lock per command, in every mode: the newest-payload check and the store (with
        // its commit) run under it, so no newer store of this command can commit between the check
        // and the write. A command's own store lock inside $store is always the inner one.
        try {
            $lock = Cache::lock("staged_import_store_v1:{$this->getName()}", self::STAGED_STORE_LOCK_LEASE_SECONDS);
            $lock->block(self::STAGED_STORE_LOCK_WAIT_SECONDS);
        } catch (LockTimeoutException) {
            // No write; the payload stays for a replay.
            return $this->stagedFailure('store', 'store_busy', null, $opened);
        } catch (Throwable $e) {
            // The lock backend failed (for example Redis down): the store did not run, no write.
            return $this->stagedFailure('store', 'store_failed', $e, $opened);
        }

        $typedStore = fn (): ImportStoreResult => $store($reader);
        try {
            if ($this->option('from-payload') !== null) {
                $this->refuseStagedOlderPayload($reader);
            }
            $result = $transactional ? DB::transaction($typedStore) : $typedStore();
        } catch (ImportPayloadInvalid $e) {
            if ($e->reason === 'superseded' && $this->option('skip-superseded')) {
                // A scheduled store whose newer payload (same command and options) came from another
                // fetcher in the same minute, for example an S forecast gate and its collector: the
                // newer payload's own store writes the data and reports its own failure. No Issue.
                return $this->stagedResult(['status' => 'skipped', 'step' => 'store', 'reason' => 'superseded',
                    'payload' => ['path' => $reader->path(), 'sha256' => $reader->sha256()]]);
            }

            // superseded, or for example wrong_date, which only the store step can judge.
            return $this->stagedFailure('store', 'payload_invalid', $e, ['reason' => $e->reason, ...$opened]);
        } catch (Throwable $e) {
            return $this->stagedFailure('store', 'store_failed', $e, $opened);
        } finally {
            try {
                $lock->release();
            } catch (Throwable $e) {
                // The store outcome above stands (committed or rolled back); the lease frees the lock.
                Log::warning("Import store lock release failed: {$this->getName()}", [
                    'command' => $this->getName(), 'exception_class' => $e::class, ...$opened,
                ]);
            }
        }

        try {
            foreach ($result->afterCommit as $afterCommit) {
                $afterCommit();
            }
        } catch (Throwable $e) {
            return $this->stagedFailure('store', 'after_commit_failed', $e, $opened);
        }

        $line = [
            'status' => $result->error === null ? 'stored' : 'failed',
            'step' => $result->error === null ? 'store' : $result->errorStep,
            ...($result->error === null ? [] : ['error' => $result->error, ...$opened]),
            'payload' => ['path' => $reader->path(), 'sha256' => $reader->sha256()],
            'complete' => $reader->complete(),
            'counts' => (object) $result->counts,
        ];

        // A closed error from the store result: the command reported it itself; the rows stay.
        return $this->stagedResult($line, $result->error === null ? self::SUCCESS : self::FAILURE);
    }

    /**
     * Print the failure JSON line, report it through reportStagedFailure() and return exit 1.
     * Commands also use it for their own closed failures before runStaged() (bad options).
     *
     * @param  array<string, scalar|null>  $fields  closed facts only
     */
    protected function stagedFailure(string $step, string $error, ?Throwable $exception = null, array $fields = []): int
    {
        if ($exception !== null && ($storeError = DataFetchFailureReporter::storeError($exception)) !== null) {
            $fields += $storeError;
        }
        $this->reportStagedFailure($step, $error, $exception, $fields);
        $this->error("Import {$step} step failed: {$error}");

        return $this->stagedResult(['status' => 'failed', 'step' => $step, 'error' => $error, ...$fields], self::FAILURE);
    }

    /**
     * One safe log line: closed keys, the exception class and SQL facts, never a message, URL,
     * body or binding. Commands with a DataFetchFailureReporter override this to send their Issue.
     *
     * @param  array<string, scalar|null>  $fields
     */
    protected function reportStagedFailure(string $step, string $error, ?Throwable $exception, array $fields): void
    {
        Log::error("Import failed: {$this->getName()}", [
            'command' => $this->getName(),
            'step' => $step,
            'error' => $error,
            'exception_class' => $exception !== null ? $exception::class : null,
            ...$fields,
        ]);
    }

    /**
     * The command's data options as given (defaults included). The header records them, and a
     * --from-payload run must give the same. Override to leave out an option that changes no row.
     *
     * @return array<string, mixed>
     */
    protected function stagedDataOptions(): array
    {
        $global = array_keys($this->getApplication()?->getDefinition()->getOptions() ?? []);

        return array_diff_key($this->options(), array_flip([...$global, 'fetch-only', 'from-payload', 'payload-sha256', 'skip-superseded']));
    }

    /** @param  array<string, mixed>  $line */
    private function stagedResult(array $line, int $exitCode = self::SUCCESS): int
    {
        // Raw and at quiet verbosity: the line must be last and printed exactly, even with -q.
        $this->output->writeln(
            json_encode($line, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            OutputInterface::OUTPUT_RAW | OutputInterface::VERBOSITY_QUIET,
        );

        return $exitCode;
    }

    /**
     * A replay stores only the newest payload (design 7a): it exists to recover the newest data
     * after a fix, so a complete payload (with its .sha256 file) of the same command and data
     * options fetched later supersedes this one. Reads each candidate's header line, and hashes
     * only a candidate that matches, so a damaged file never supersedes. A candidate whose every
     * request failed holds nothing usable and never supersedes; a header without the counts (older
     * files) counts as usable. The caller holds the store lock.
     *
     * @throws ImportPayloadInvalid superseded
     */
    private function refuseStagedOlderPayload(ImportPayloadReader $reader): void
    {
        $header = $reader->header();
        $fromDate = $reader->fetchedAt()->setTimezone('Europe/Helsinki')->toDateString();
        $options = self::normalizedOptions($header['options']);
        $own = realpath($reader->path());
        $root = rtrim((string) config('import_payloads.path'), '/').'/'.$this->stagedImportSource();

        foreach (glob("{$root}/*/*.ndjson.gz") ?: [] as $path) {
            $sha256Path = substr($path, 0, -strlen('.ndjson.gz')).'.sha256';
            if (basename(dirname($path)) < $fromDate || realpath($path) === $own || ! is_file($sha256Path)) {
                continue;
            }
            $handle = @gzopen($path, 'rb');
            $line = $handle !== false ? gzgets($handle) : false;
            if ($handle !== false) {
                gzclose($handle);
            }
            $other = $line !== false ? json_decode($line, true) : null;
            $allFailed = (is_int($other['requests'] ?? null) && $other['requests'] > 0
                && ($other['failed_units'] ?? null) === $other['requests'])
                || (($other['facts']['fetch_failed'] ?? false) === true);
            if (is_array($other) && ! $allFailed && ($other['command'] ?? null) === $header['command']
                && is_string($other['fetched_at'] ?? null) && $other['fetched_at'] > $header['fetched_at']
                && is_array($other['options'] ?? null) && self::normalizedOptions($other['options']) === $options
                && hash_file('sha256', $path) === trim((string) @file_get_contents($sha256Path))) {
                throw ImportPayloadInvalid::because('superseded');
            }
        }
    }

    /**
     * Key order never matters, and a list-valued option is a set: its values compare as unique
     * strings in sorted order. No data option of a staged command depends on list order.
     *
     * @param  array<string, mixed>  $options
     */
    private static function normalizedOptions(array $options): string
    {
        ksort($options);
        foreach ($options as $key => $value) {
            if (is_array($value) && array_is_list($value) && array_filter($value, fn (mixed $item): bool => ! is_scalar($item) && $item !== null) === []) {
                $values = array_unique(array_map(fn (mixed $item): string => (string) $item, $value));
                sort($values, SORT_STRING);
                $options[$key] = $values;
            }
        }

        return json_encode($options, JSON_THROW_ON_ERROR);
    }
}
