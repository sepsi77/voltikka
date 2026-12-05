<?php

namespace App\Filament\Exports;

use App\Filament\Resources\PressJournalists\Tables\PressJournalistsTable;
use App\Models\Press\Journalist;
use App\Models\Press\PressModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams the filtered "Toimittajat" list as a private CSV with the columns of press-db
 * `export.py`. The table's filters arrive as flat query parameters (ListPressJournalists::exportParameters())
 * and go through the same model scopes. Suppressed journalists are never exported.
 */
final class PressJournalistCsvExport
{
    public const COLUMNS = [
        'journalist_id', 'full_name', 'outlet', 'outlet_type', 'status', 'title', 'desk',
        'relevant_articles', 'topic_score_365d', 'angles', 'best_contact', 'contact_type',
        'contact_status', 'contact_source_url', 'contact_collected_at',
        'article_1_title', 'article_1_url', 'article_1_date',
        'article_2_title', 'article_2_url', 'article_2_date',
        'article_3_title', 'article_3_url', 'article_3_date',
    ];

    public function __invoke(Request $request): StreamedResponse
    {
        abort_unless(PressModel::databaseExists(), 404);

        $query = Journalist::query()
            ->listed()
            ->withDirectoryColumns()
            ->with(['primaryOutlet', 'bestContact']);
        self::applyFilters($query, $request->query());
        PressJournalistsTable::sortByRelevantArticles($query);

        $filename = 'voltikka-press-journalists-'.now()->toDateString().'.csv';

        return response()->streamDownload(function () use ($query): void {
            $output = fopen('php://output', 'w');

            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, self::COLUMNS);

            foreach ($query->lazy(500) as $journalist) {
                fputcsv($output, self::row($journalist));
            }

            fclose($output);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @param array<string, mixed> $parameters */
    public static function applyFilters(Builder $query, array $parameters): Builder
    {
        $text = fn (string $key): ?string => is_string($parameters[$key] ?? null) && $parameters[$key] !== ''
            ? $parameters[$key]
            : null;

        if (($outlet = $text('outlet')) !== null) {
            $query->where('journalists.primary_outlet_id', $outlet);
        }
        if (($outletType = $text('outlet_type')) !== null) {
            $query->outletType($outletType);
        }
        if (($status = $text('status')) !== null) {
            $query->where('journalists.status', $status);
        }
        if (($angle = $text('angle')) !== null) {
            $query->withAngle($angle);
        }
        if ($text('has_email') === '1') {
            $query->withEmailContact();
        }
        if (($minimum = PressJournalistsTable::wholeNumber($text('min_articles'))) !== null) {
            $query->relevantArticlesAtLeast($minimum);
        }
        if (($days = PressJournalistsTable::wholeNumber($text('active_within_days'))) !== null) {
            $query->activeWithinDays($days);
        }
        if (($search = $text('search')) !== null) {
            self::applySearch($query, $search);
        }

        return $query;
    }

    /**
     * The table's name search (Filament's split search terms): every whitespace-separated word
     * (a quoted phrase stays one word) must match full_name, with LIKE wildcards escaped.
     */
    private static function applySearch(Builder $query, string $search): void
    {
        $words = array_filter(
            str_getcsv(preg_replace('/(\s|\x{3164}|\x{1160})+/u', ' ', $search), separator: ' ', escape: '\\'),
            fn ($word): bool => filled($word),
        );

        foreach ($words as $word) {
            $pattern = '%'.str_replace(['!', '[', '%', '_'], ['!!', '![', '!%', '!_'], $word).'%';
            $query->whereRaw("journalists.full_name like ? escape '!'", [$pattern]);
        }
    }

    /**
     * A text cell that a spreadsheet would read as a formula gets a leading single quote.
     * Publisher-controlled text (titles, names, angles, contact values) reaches these cells.
     */
    private static function safeText(mixed $value): mixed
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }

        return in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }

    /** @return list<mixed> */
    private static function row(Journalist $journalist): array
    {
        $stories = $journalist->relevantStories();

        $angles = [];
        foreach ($stories as $story) {
            foreach ($story->angles ?? [] as $angle) {
                $angles[$angle] = ($angles[$angle] ?? 0) + 1;
            }
        }
        // Most frequent first; ties keep first-seen order (newest story first), as in export.py.
        $order = array_flip(array_keys($angles));
        uksort($angles, fn (string $a, string $b): int => [$angles[$b], $order[$a]] <=> [$angles[$a], $order[$b]]);

        $contact = $journalist->bestContact;
        // Numeric cells (id, count, score) stay as they are; every text cell goes through safeText().
        $row = [
            $journalist->id,
            $journalist->full_name,
            $journalist->primaryOutlet?->name,
            $journalist->primaryOutlet?->type,
            $journalist->status,
            $journalist->title,
            $journalist->desk,
            $journalist->relevant_articles,
            $journalist->topic_score_365d,
            implode(' ', array_keys($angles)),
            $contact?->value,
            $contact?->type,
            $contact?->status,
            $contact?->source_url,
            $contact?->collected_at,
        ];

        foreach (array_slice($stories, 0, 3) as $story) {
            array_push($row, $story->title, $story->canonical_url, substr((string) $story->published_at, 0, 10));
        }

        $numeric = [0, 7, 8];
        foreach ($row as $index => $value) {
            if (! in_array($index, $numeric, true)) {
                $row[$index] = self::safeText($value);
            }
        }

        return array_pad($row, count(self::COLUMNS), '');
    }
}
