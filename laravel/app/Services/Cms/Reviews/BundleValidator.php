<?php

namespace App\Services\Cms\Reviews;

use App\Models\Cms\CmsReviewBundle;
use App\Services\Cms\CmsException;
use Carbon\CarbonImmutable;

/**
 * Checks the files of one review against the month and against each other. It mirrors
 * market-review/tools/site_payloads.py, which writes the chart files; keep the two in step.
 */
final class BundleValidator
{
    public const VERSION = 1;

    public const FILES = ['kuva-1.json', 'kuva-2.json', 'kuva-3.json', CmsReviewBundle::CSV];

    /** Bytes of one file. The files of a month are below 5 kB. */
    public const MAX_FILE_BYTES = 300_000;

    public const CSV_HEADER = ['tunnus', 'kuvaus', 'arvo', 'yksikko', 'lisatieto'];

    private const SHORT_MONTHS = ['tammi', 'helmi', 'maalis', 'huhti', 'touko', 'kesä', 'heinä', 'elo', 'syys', 'loka', 'marras', 'joulu'];

    private const HOMES = ['BE03', 'BE02'];

    /** The label decides the colour of the line, so it cannot change. */
    private const SERIES = ['Voltikan hintaindeksi', 'Määräaikaiset', 'Toistaiseksi voimassa', 'Kvartaali- ja kuukausihintaiset'];

    private const LINE_CHART = ['unit' => 'cent', 'decimals' => 2, 'showPoints' => true, 'showLatestPoint' => false, 'leadStroke' => '#f97316'];

    /** Data whose terms do not allow a table or an export: exchange futures, JAO flows and NVE reservoirs. */
    private const RESTRICTED = '/\b(?:eex|jao|nve|futures?)\b|futuuri/iu';

    private const RESTRICTED_MESSAGE = 'Futures (EEX), JAO and NVE data cannot be in the export.';

    /** @var array<string, string> field path => message */
    private array $errors = [];

    private CarbonImmutable $first;

    /**
     * @param  string  $month  YYYY-MM
     * @param  array<string, string>  $files  each name of FILES => the file
     *
     * @throws CmsException validation_failed, with a message for each path such as files.kuva-1.json.months
     */
    public function validate(string $month, array $files): void
    {
        $this->errors = [];
        $this->first = CarbonImmutable::createFromFormat('!Y-m', $month, 'Europe/Helsinki');

        foreach ($files as $name => $text) {
            if (($bytes = strlen($text)) > self::MAX_FILE_BYTES) {
                $this->fail($name, "Is {$bytes} bytes; the limit is ".self::MAX_FILE_BYTES.'.');
            } elseif (! mb_check_encoding($text, 'UTF-8')) {
                $this->fail($name, 'Is not UTF-8 text.');
            }
        }
        if ($this->errors === []) {
            $this->billOutlook($files['kuva-1.json']);
            $mean = $this->dailyDrivers($files['kuva-2.json']);
            $index = $this->priceIndex($files['kuva-3.json']);
            $this->keyFigures($files[CmsReviewBundle::CSV], $mean, $index);
        }
        if ($this->errors !== []) {
            throw CmsException::invalid($this->errors, 'The bundle is not valid.');
        }
    }

    /** Figure 1: twelve months from the month after the review, for two homes. */
    private function billOutlook(string $json): void
    {
        $file = 'kuva-1.json';
        $data = $this->object($json, $file, ['months', 'labels', 'homes']);
        if ($data === null) {
            return;
        }
        $months = array_map(fn (int $i) => $this->first->addMonthsNoOverflow($i), range(1, 12));
        $this->same("{$file}.months", $data['months'], array_map(fn (CarbonImmutable $month) => $month->format('Y-m'), $months));
        $this->same("{$file}.labels", $data['labels'], array_map(fn (CarbonImmutable $month) => self::SHORT_MONTHS[$month->month - 1]
            .(in_array($month->month, [1, 11], true) ? $month->format(' y') : ''), $months));

        if (! is_array($data['homes']) || ! array_is_list($data['homes']) || count($data['homes']) !== count(self::HOMES)) {
            $this->fail("{$file}.homes", 'Must be a list of '.implode(' and ', self::HOMES).'.');

            return;
        }
        foreach ($data['homes'] as $i => $home) {
            $path = "{$file}.homes[{$i}]";
            if (! $this->keys($path, $home, ['key', 'title', 'spot', 'spot_low', 'spot_high', 'fixed'])) {
                continue;
            }
            $this->same("{$path}.key", $home['key'], self::HOMES[$i]);
            if (! is_string($home['title']) || trim($home['title']) === '' || mb_strlen($home['title']) > 200) {
                $this->fail("{$path}.title", 'Must be a text of at most 200 characters.');
            } elseif ($this->isRestricted($home['title'])) {
                $this->fail("{$path}.title", self::RESTRICTED_MESSAGE);
            }
            $valid = true;
            foreach (['spot', 'spot_low', 'spot_high', 'fixed'] as $values) {
                $valid = $this->numbers("{$path}.{$values}", $home[$values], 12) && $valid;
            }
            foreach ($valid ? $home['spot'] : [] as $m => $spot) {
                if ($home['spot_low'][$m] > $spot || $spot > $home['spot_high'][$m]) {
                    $this->fail("{$path}.spot[{$m}]", 'Is not between spot_low and spot_high.');
                }
            }
        }
    }

    /** Figure 2: every day of the review month. Returns the mean price of the month. */
    private function dailyDrivers(string $json): ?float
    {
        $file = 'kuva-2.json';
        $data = $this->object($json, $file, ['days', 'labels', 'price', 'price_mean', 'wind', 'temperature_anomaly']);
        if ($data === null) {
            return null;
        }
        $days = array_map(fn (int $i) => $this->first->addDays($i), range(0, $this->first->daysInMonth - 1));
        $this->same("{$file}.days", $data['days'], array_map(fn (CarbonImmutable $day) => $day->toDateString(), $days));
        $this->same("{$file}.labels", $data['labels'], array_map(fn (CarbonImmutable $day) => $day->format('j.n.'), $days));
        $prices = $this->numbers("{$file}.price", $data['price'], count($days));
        // A day without an observation is null.
        $this->numbers("{$file}.wind", $data['wind'], count($days), nullable: true);
        $this->numbers("{$file}.temperature_anomaly", $data['temperature_anomaly'], count($days), nullable: true);
        if (! $this->isNumber($data['price_mean'])) {
            $this->fail("{$file}.price_mean", 'Must be a number.');

            return null;
        }
        $mean = (float) $data['price_mean'];
        if ($prices) {
            // The mean of the hours: a day of a clock change has 23 or 25 of them.
            $hours = array_map(fn (CarbonImmutable $day) => ($day->addDay()->getTimestamp() - $day->getTimestamp()) / 3600, $days);
            $weighted = array_sum(array_map(fn ($price, $count) => $price * $count, $data['price'], $hours)) / array_sum($hours);
            // The prices and the mean are rounded to two decimals.
            if (abs($mean - $weighted) > 0.01 + 1e-9) {
                $this->fail("{$file}.price_mean", "Is {$mean}, but the mean of the prices of the days is ".round($weighted, 3).'.');
            }
        }

        return $mean;
    }

    /**
     * Figure 3: the last day of the previous month and every day of the review month.
     *
     * @return list<int|float|null> the first and the last value of the index
     */
    private function priceIndex(string $json): array
    {
        $file = 'kuva-3.json';
        $data = $this->object($json, $file, ['x', 'series', ...array_keys(self::LINE_CHART)]);
        if ($data === null) {
            return [null, null];
        }
        // Calendar days in Helsinki time: a day of a clock change has 23 or 25 hours.
        $midnights = array_map(fn (int $i) => $this->first->addDays($i)->getTimestamp(), range(-1, $this->first->daysInMonth - 1));
        $this->same("{$file}.x", $data['x'], $midnights);
        foreach (self::LINE_CHART as $key => $value) {
            $this->same("{$file}.{$key}", $data[$key], $value);
        }

        if (! is_array($data['series']) || ! array_is_list($data['series']) || count($data['series']) !== count(self::SERIES)) {
            $this->fail("{$file}.series", 'Must be a list of '.count(self::SERIES).' series.');

            return [null, null];
        }
        $index = [null, null];
        foreach ($data['series'] as $i => $series) {
            $path = "{$file}.series[{$i}]";
            if ($this->keys($path, $series, ['label', 'values'])) {
                $this->same("{$path}.label", $series['label'], self::SERIES[$i]);
                // A day without a stored index is a gap in the line.
                if ($this->indexValues("{$path}.values", $series['values'], count($midnights)) && $i === 0) {
                    $index = [$series['values'][0], $series['values'][count($midnights) - 1]];
                    // The first value belongs to the previous month.
                    if (array_filter(array_slice($series['values'], 1), is_numeric(...)) === []) {
                        $this->fail("{$path}.values", 'The index has no value in the review month.');
                    }
                }
            }
        }

        return $index;
    }

    /** A price index is above zero, as site_payloads.py requires too. A zero is a missing value in disguise. */
    private function indexValues(string $path, mixed $values, int $count): bool
    {
        if (! $this->numbers($path, $values, $count, nullable: true)) {
            return false;
        }
        foreach ($values as $i => $value) {
            if ($value !== null && $value <= 0) {
                $this->fail("{$path}[{$i}]", 'Must be above zero, or null for a day without a value.');

                return false;
            }
        }

        return true;
    }

    /** @param  list<int|float|null>  $index  the first and the last value of the index of figure 3 */
    private function keyFigures(string $csv, ?float $mean, array $index): void
    {
        $file = CmsReviewBundle::CSV;
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, str_starts_with($csv, "\u{FEFF}") ? substr($csv, 3) : $csv);
        rewind($stream);

        $comments = '';
        $header = null;
        $values = [];
        for ($row = 1; ($cells = fgetcsv($stream, escape: '')) !== false; $row++) {
            $path = "{$file}[{$row}]";
            // Every row, because the file goes to readers with its comments.
            if ($this->isRestricted(implode(' ', $cells))) {
                $this->fail($path, self::RESTRICTED_MESSAGE);
            }
            if ($cells === [null]) {
                $this->fail($path, 'Is an empty row.');
            } elseif (str_starts_with($cells[0], '#')) {
                // A spreadsheet fills the row with empty cells.
                $comments .= rtrim(implode(',', $cells), ',')."\n";
            } elseif ($header === null) {
                $header = $cells;
                $this->same($path, $header, self::CSV_HEADER);
            } elseif (count($cells) !== count(self::CSV_HEADER)) {
                $this->fail($path, 'Has '.count($cells).' cells, not '.count(self::CSV_HEADER).'.');
            } else {
                $this->keyFigure($path, $cells, $values);
            }
        }
        fclose($stream);

        $month = $this->first->format('Y-m');
        $source = "https://voltikka.fi/markkinakatsaus/{$month}";
        preg_match_all('~\S*/markkinakatsaus\S*~i', $comments, $sources);
        if (array_unique($sources[0]) !== [$source]) {
            $this->fail("{$file}.#", "The source comment must name {$source} with nothing attached to it, and no other review address.");
        }
        $this->monthKeys($file, $values);
        if (isset($values['spot_mean']) && $mean !== null && abs((float) $values['spot_mean'] - round($mean, 2)) > 1e-9) {
            $this->fail("{$file}.spot_mean", "Is {$values['spot_mean']}, but price_mean of kuva-2.json is {$mean}.");
        }
        // A missing first or last day is a gap in the source, so there is nothing to compare with.
        [$start, $end] = $index;
        $this->matches($file, $values, 'seller_set_price_index', $end);
        $this->matches($file, $values, 'seller_set_price_index_change_'.$this->name($this->first), $start !== null && $end !== null ? ($end / $start - 1) * 100 : null);
    }

    /**
     * A row that states a value of a chart, at the number of decimals of the row.
     *
     * @param  array<string, string>  $values
     */
    private function matches(string $file, array $values, string $key, int|float|null $expected): void
    {
        if ($expected === null || ! is_numeric($values[$key] ?? null)) {
            return;
        }
        $decimals = strlen(substr(strrchr($values[$key], '.') ?: '.', 1));
        // The epsilon is only for the floating-point arithmetic: a value exactly at the edge can round either way.
        if (abs((float) $values[$key] - $expected) > 0.5 * 10 ** -$decimals + 1e-9) {
            $this->fail("{$file}.{$key}", "Is {$values[$key]}, but the index of kuva-3.json gives ".round($expected, $decimals + 1).'.');
        }
    }

    /**
     * @param  list<string>  $cells
     * @param  array<string, string>  $values
     */
    private function keyFigure(string $path, array $cells, array &$values): void
    {
        [$key, $description, $value] = $cells;
        if (preg_match('/\A[a-z0-9_]+\z/', $key) !== 1) {
            $this->fail($path, 'The tunnus must hold only a-z, 0-9 and _.');
        } elseif (isset($values[$key])) {
            $this->fail($path, "Repeats the tunnus {$key}.");
        } elseif (trim($description) === '') {
            $this->fail($path, 'Has no kuvaus.');
        } elseif (preg_match('/\A-?\d+(?:\.\d+)?\z/', $value) !== 1) {
            $this->fail($path, 'The arvo must be a number with a decimal point.');
        }
        $values[$key] = $value;
    }

    /**
     * Keys that name a month: those of the review must exist, and those of another month are left
     * over from the previous file. A change "since" an earlier month is allowed.
     *
     * @param  array<string, string>  $values
     */
    private function monthKeys(string $file, array $values): void
    {
        $required = [
            'spot_change_from_'.$this->name($this->first->subMonth()),
            'spot_change_from_'.$this->name($this->first).'_'.($this->first->year - 1),
            'seller_set_price_index_change_'.$this->name($this->first),
        ];
        foreach (array_diff(['spot_mean', ...$required], array_keys($values)) as $missing) {
            $this->fail("{$file}.{$missing}", 'Has no such row.');
        }
        foreach (array_keys($values) as $key) {
            if (preg_match('/\A(?:spot_change_from_|seller_set_price_index_change_(?!since_))/', $key) === 1 && ! in_array($key, $required, true)) {
                $this->fail("{$file}.{$key}", 'Belongs to another month.');
            }
        }
    }

    /** The English name of a month, as the tunnus column writes it. */
    private function name(CarbonImmutable $month): string
    {
        return strtolower($month->locale('en')->monthName);
    }

    private function isRestricted(string $text): bool
    {
        return preg_match(self::RESTRICTED, str_replace('_', ' ', $text)) === 1;
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, mixed>|null
     */
    private function object(string $json, string $file, array $keys): ?array
    {
        $data = json_decode($json, true, 16);

        return $this->keys($file, $data, $keys) ? $data : null;
    }

    /** @param  list<string>  $keys */
    private function keys(string $path, mixed $data, array $keys): bool
    {
        if (is_array($data) && array_diff($keys, array_keys($data)) === [] && count($data) === count($keys)) {
            return true;
        }
        $this->fail($path, 'Must be a JSON object with exactly these keys: '.implode(', ', $keys).'.');

        return false;
    }

    private function numbers(string $path, mixed $values, int $count, bool $nullable = false): bool
    {
        if (! is_array($values) || ! array_is_list($values) || count($values) !== $count) {
            $this->fail($path, "Must be a list of {$count} values.");

            return false;
        }
        foreach ($values as $i => $value) {
            if (! $this->isNumber($value) && ! ($nullable && $value === null)) {
                $this->fail("{$path}[{$i}]", $nullable ? 'Must be a number or null.' : 'Must be a number.');

                return false;
            }
        }

        return true;
    }

    private function isNumber(mixed $value): bool
    {
        return is_int($value) || (is_float($value) && is_finite($value));
    }

    private function same(string $path, mixed $actual, mixed $expected): void
    {
        if ($actual !== $expected) {
            $this->fail($path, 'Must be '.json_encode($expected, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).'.');
        }
    }

    /** The first error of a path stays: it is the cause of the others. */
    private function fail(string $path, string $message): void
    {
        $this->errors["files.{$path}"] ??= $message;
    }
}
