<?php

namespace App\Models\Press;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A journalist in the press-db database. The directory scopes mirror press-db `export.py`:
 * relevant articles in the last 365 days (a syndicated copy counts once), the best contact in
 * the export's order, and no journalist whose email or name is suppressed. Everything is SQL, so
 * sorting and pagination stay in the database.
 */
class Journalist extends PressModel
{
    protected $table = 'journalists';

    public const RELEVANT_WINDOW_DAYS = 365;

    /** @var array<string, string> */
    public const STATUS_LABELS = [
        'active' => 'Aktiivinen',
        'inactive_at_outlet' => 'Ei enää välineessä',
        'possible_move' => 'Mahdollisesti vaihtanut välinettä',
        'invalid_name' => 'Virheellinen nimi',
        'orphan' => 'Ei juttuja',
        'erasing' => 'Poistetaan',
    ];

    /**
     * Distinct stories: a syndicated copy (`syndication_of`) counts as its original. Bindings:
     * window start, now. Every "relevant within N days" predicate stops at the current UTC instant,
     * so a misdated future article never counts as recent.
     */
    private const RELEVANT_STORIES_SQL = 'SELECT COUNT(DISTINCT COALESCE(a.syndication_of, a.id))
        FROM article_authors aa JOIN articles a ON a.id = aa.article_id
        WHERE aa.journalist_id = journalists.id AND a.is_relevant = 1
          AND a.published_at >= ? AND a.published_at <= ?';

    /** Newest relevant article of any age, but not in the future. Binding: now. */
    private const LAST_RELEVANT_SQL = 'SELECT MAX(a.published_at)
        FROM article_authors aa JOIN articles a ON a.id = aa.article_id
        WHERE aa.journalist_id = journalists.id AND a.is_relevant = 1 AND a.published_at <= ?';

    /**
     * A relevant window article of the journalist that represents its story: no newer copy of the
     * same COALESCE(syndication_of, id) exists (ties: lower id), as export.py keeps the newest copy.
     * Bindings: window start, now, window start, now.
     */
    private const STORY_REPRESENTATIVE_SQL = 'SELECT 1
        FROM article_authors aa JOIN articles a ON a.id = aa.article_id
        WHERE aa.journalist_id = journalists.id AND a.is_relevant = 1
          AND a.published_at >= ? AND a.published_at <= ?
          AND NOT EXISTS (
              SELECT 1 FROM article_authors aa2 JOIN articles b ON b.id = aa2.article_id
              WHERE aa2.journalist_id = journalists.id AND b.is_relevant = 1
                AND b.published_at >= ? AND b.published_at <= ?
                AND COALESCE(b.syndication_of, b.id) = COALESCE(a.syndication_of, a.id)
                AND (b.published_at > a.published_at OR (b.published_at = a.published_at AND b.id < a.id))
          )';

    private const SUPPRESSED_EMAIL_SQL = "c.type = 'email' AND lower(c.value) IN (SELECT lower(email) FROM suppression_list)";

    /** export.py best_contact(): verified > found_on_page > pattern_generated email, then author page, social, phone. */
    private const BEST_CONTACT_SQL = "SELECT c.id FROM contacts c
        WHERE c.journalist_id = journalists.id
          AND c.type IN ('email', 'author_page', 'social', 'phone')
          AND NOT (".self::SUPPRESSED_EMAIL_SQL.")
        ORDER BY CASE
            WHEN c.type = 'email' AND c.status = 'verified' THEN 0
            WHEN c.type = 'email' AND c.status = 'found_on_page' THEN 1
            WHEN c.type = 'email' AND c.status = 'pattern_generated' THEN 2
            WHEN c.type = 'email' THEN 3
            WHEN c.type = 'author_page' THEN 4
            WHEN c.type = 'social' THEN 5
            ELSE 6
        END, c.id
        LIMIT 1";

    public function primaryOutlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class, 'primary_outlet_id');
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    /** Needs `withDirectoryColumns()`, which selects `best_contact_id`. */
    public function bestContact(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'best_contact_id');
    }

    public function articles(): BelongsToMany
    {
        return $this->belongsToMany(Article::class, 'article_authors')->withPivot('byline_raw', 'author_url');
    }

    public function relevantArticles(): BelongsToMany
    {
        return $this->articles()
            ->where('articles.is_relevant', 1)
            ->orderByDesc('articles.published_at')
            ->orderBy('articles.id');
    }

    /** The export window start, in press-db's own UTC text format. */
    public static function relevantSince(): string
    {
        return now()->utc()->subDays(self::RELEVANT_WINDOW_DAYS)->format('Y-m-d\TH:i:s\Z');
    }

    /** The current UTC instant in the same format: the upper bound of every recency window. */
    public static function relevantUntil(): string
    {
        return now()->utc()->format('Y-m-d\TH:i:s\Z');
    }

    /** Leave out everyone the export leaves out: a suppressed email address or an erased name. */
    public function scopeListed(Builder $query): Builder
    {
        $query->whereNotExists(fn ($sub) => $sub->selectRaw('1')
            ->from('contacts as c')
            ->whereColumn('c.journalist_id', 'journalists.id')
            ->whereRaw(self::SUPPRESSED_EMAIL_SQL));

        $suppressedIds = self::suppressedNameJournalistIds();

        return $suppressedIds === [] ? $query : $query->whereNotIn('journalists.id', $suppressedIds);
    }

    public function scopeWithDirectoryColumns(Builder $query): Builder
    {
        return $query
            ->select('journalists.*')
            ->selectRaw('('.self::RELEVANT_STORIES_SQL.') AS relevant_articles', [self::relevantSince(), self::relevantUntil()])
            ->selectRaw('('.self::LAST_RELEVANT_SQL.') AS last_relevant_at', [self::relevantUntil()])
            ->selectRaw('('.self::BEST_CONTACT_SQL.') AS best_contact_id');
    }

    public function scopeRelevantArticlesAtLeast(Builder $query, int $minimum): Builder
    {
        return $query->whereRaw('('.self::RELEVANT_STORIES_SQL.') >= ?', [self::relevantSince(), self::relevantUntil(), $minimum]);
    }

    public function scopeActiveWithinDays(Builder $query, int $days): Builder
    {
        $cutoff = now()->utc()->subDays($days)->format('Y-m-d\TH:i:s\Z');

        return $query->whereRaw('('.self::LAST_RELEVANT_SQL.') >= ?', [self::relevantUntil(), $cutoff]);
    }

    /**
     * One of the journalist's stories in the export window carries this angle, read from the story's
     * representative (newest copy), as export.py does (articles.angles is a JSON list).
     */
    public function scopeWithAngle(Builder $query, string $angle): Builder
    {
        $since = self::relevantSince();
        $until = self::relevantUntil();

        return $query->whereRaw(
            'EXISTS ('.self::STORY_REPRESENTATIVE_SQL.' AND EXISTS (SELECT 1 FROM json_each(a.angles) WHERE json_each.value = ?))',
            [$since, $until, $since, $until, $angle],
        );
    }

    public function scopeWithEmailContact(Builder $query): Builder
    {
        return $query->whereHas('contacts', fn (Builder $contacts) => $contacts->where('type', 'email'));
    }

    public function scopeOutletType(Builder $query, string $type): Builder
    {
        return $query->whereHas('primaryOutlet', fn (Builder $outlet) => $outlet->where('type', $type));
    }

    /** Every angle used by a relevant article, for the filter options. */
    public static function angleOptions(): array
    {
        $angles = static::query()->getConnection()
            ->select('SELECT DISTINCT json_each.value AS angle FROM articles, json_each(articles.angles)
                WHERE articles.is_relevant = 1 ORDER BY angle');

        return collect($angles)->pluck('angle', 'angle')->all();
    }

    /**
     * The export's relevant stories for this journalist: the 365-day window up to now, newest first,
     * one row per story (the newest copy of a syndicated story; ties: lower id).
     *
     * @return list<Article>
     */
    public function relevantStories(): array
    {
        $stories = [];

        $articles = $this->relevantArticles()
            ->where('articles.published_at', '>=', self::relevantSince())
            ->where('articles.published_at', '<=', self::relevantUntil())
            ->get();

        foreach ($articles as $article) {
            $stories[$article->syndication_of ?? $article->id] ??= $article;
        }

        return array_values($stories);
    }

    /**
     * press-db stores sha256(name_key) of an erased person in suppressed_names. SQLite has no
     * sha256(), so the (short) suppression list is matched here and the ids go back into SQL.
     *
     * @return list<int>
     */
    private static function suppressedNameJournalistIds(): array
    {
        $hashes = SuppressedName::query()->pluck('name_hash')->flip();

        if ($hashes->isEmpty()) {
            return [];
        }

        return static::query()->toBase()->get(['id', 'name_key'])
            ->filter(fn ($row): bool => $hashes->has(hash('sha256', $row->name_key)))
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();
    }
}
