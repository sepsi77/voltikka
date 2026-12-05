<?php

namespace Tests\Feature;

use App\Filament\Exports\PressJournalistCsvExport;
use App\Filament\Resources\PressJournalists\Pages\ListPressJournalists;
use App\Filament\Resources\PressJournalists\Pages\ViewPressJournalist;
use App\Filament\Resources\PressJournalists\PressJournalistResource;
use App\Models\Press\Contact;
use App\Models\Press\Journalist;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use LogicException;
use PDO;
use Tests\TestCase;

class PressJournalistAdminTest extends TestCase
{
    use RefreshDatabase;

    private int $articleSequence = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->freezeTime();

        foreach (self::migrationFiles() as $file) {
            DB::connection('press')->unprepared(file_get_contents($file));
        }
    }

    public function test_admin_sees_journalists_with_relevant_story_count_and_best_contact(): void
    {
        $outlet = $this->outlet('hs', 'Helsingin Sanomat', 'national');
        $regional = $this->outlet('ess', 'Etelä-Suomen Sanomat', 'regional');
        $anna = $this->journalist('Anna Toimittaja', $outlet, ['title' => 'Toimittaja', 'desk' => 'Talous']);
        $ville = $this->journalist('Ville Viikko', $outlet);
        $silent = $this->journalist('Hiljainen Henkilö', $outlet);

        $original = $this->article($outlet, $anna, ['published_at' => $this->daysAgo(10)]);
        $this->article($regional, $anna, ['published_at' => $this->daysAgo(9), 'syndication_of' => $original]);
        $this->article($outlet, $anna, ['published_at' => $this->daysAgo(20)]);
        $this->article($outlet, $anna, ['published_at' => $this->daysAgo(400)]);
        $this->article($outlet, $anna, ['published_at' => $this->daysAgo(5), 'is_relevant' => 0]);
        $this->article($outlet, $ville, ['published_at' => $this->daysAgo(30)]);
        $this->article($outlet, $silent, ['published_at' => $this->daysAgo(30), 'is_relevant' => 0]);
        $this->contact($anna, 'email', 'anna@hs.fi', 'pattern_generated');

        $this->actingAs($this->admin());

        $this->get(PressJournalistResource::getUrl('index'))
            ->assertOk()
            ->assertSee('Toimittajat')
            ->assertSee('Anna Toimittaja')
            ->assertSee('anna@hs.fi')
            ->assertSee('Arvattu kaavasta, ei vahvistettu')
            ->assertDontSee('Hiljainen Henkilö');

        $records = PressJournalistResource::getEloquentQuery()->get()->keyBy('id');
        $this->assertSame(2, (int) $records[$anna]->relevant_articles);
        $this->assertSame(1, (int) $records[$ville]->relevant_articles);
        $this->assertSame(0, (int) $records[$silent]->relevant_articles);
        $this->assertSame($this->daysAgo(9), $records[$anna]->last_relevant_at);

        Livewire::test(ListPressJournalists::class)
            ->assertCountTableRecords(2)
            ->assertCanSeeTableRecords([$records[$anna], $records[$ville]], inOrder: true)
            ->assertCanNotSeeTableRecords([$records[$silent]])
            ->assertTableColumnStateSet('relevant_articles', 2, $records[$anna])
            ->assertTableColumnStateSet('bestContact.value', 'anna@hs.fi', $records[$anna])
            ->filterTable('min_articles', ['min' => 0])
            ->assertCountTableRecords(3);
    }

    public function test_best_contact_follows_the_export_order(): void
    {
        $outlet = $this->outlet('hs', 'Helsingin Sanomat');
        $order = [
            ['email', 'verified'],
            ['email', 'found_on_page'],
            ['email', 'pattern_generated'],
            ['author_page', 'linked_from_outlet'],
            ['social', 'linked_from_outlet'],
            ['phone', 'found_on_page'],
        ];

        foreach (array_keys($order) as $best) {
            $journalist = $this->journalist('Henkilö '.$best, $outlet);
            // Insert the weaker contacts first, so the id order alone cannot pick the winner.
            foreach (array_reverse(array_slice($order, $best), true) as $index => [$type, $status]) {
                $this->contact($journalist, $type, "{$type}-{$status}-{$journalist}", $status);
            }

            $record = Journalist::query()->withDirectoryColumns()->with('bestContact')->findOrFail($journalist);
            $this->assertSame($order[$best], [$record->bestContact->type, $record->bestContact->status], 'case '.$best);
        }

        $none = $this->journalist('Ei yhteystietoja', $outlet);
        $this->assertNull(Journalist::query()->withDirectoryColumns()->findOrFail($none)->best_contact_id);
    }

    public function test_a_suppressed_email_is_never_the_best_contact_and_its_journalist_is_not_listed(): void
    {
        $outlet = $this->outlet('hs', 'Helsingin Sanomat');
        $suppressed = $this->journalist('Estetty Henkilö', $outlet);
        $listed = $this->journalist('Näkyvä Henkilö', $outlet);
        $this->article($outlet, $suppressed);
        $this->article($outlet, $listed);
        $this->contact($suppressed, 'email', 'Estetty@HS.fi', 'verified');
        $this->contact($suppressed, 'email', 'toimitus@hs.fi', 'found_on_page');
        $this->contact($listed, 'email', 'nakyva@hs.fi', 'verified');
        DB::connection('press')->table('suppression_list')->insert([
            'email' => 'estetty@hs.fi', 'reason' => 'asked not to be contacted', 'added_at' => $this->daysAgo(1),
        ]);

        $unfiltered = Journalist::query()->withDirectoryColumns()->with('bestContact')->findOrFail($suppressed);
        $this->assertSame('toimitus@hs.fi', $unfiltered->bestContact->value);

        $this->assertSame([$listed], PressJournalistResource::getEloquentQuery()->pluck('id')->map(fn ($id) => (int) $id)->all());

        $this->actingAs($this->admin());
        $this->get(PressJournalistResource::getUrl('index'))
            ->assertOk()
            ->assertSee('Näkyvä Henkilö')
            ->assertDontSee('Estetty Henkilö');
        $this->get(PressJournalistResource::getUrl('view', ['record' => $suppressed]))->assertNotFound();

        $csv = $this->csvRows($this->get(route('filament.admin.press-journalists.export'))->assertOk());
        $this->assertSame(['Näkyvä Henkilö'], array_column(array_slice($csv, 1), 1));
    }

    public function test_a_journalist_with_a_suppressed_name_hash_is_not_listed(): void
    {
        $outlet = $this->outlet('hs', 'Helsingin Sanomat');
        $erased = $this->journalist('Poistettu  Henkilö', $outlet, ['name_key' => 'poistettu henkilö']);
        $kept = $this->journalist('Jäävä Henkilö', $outlet);
        $this->article($outlet, $erased);
        $this->article($outlet, $kept);
        DB::connection('press')->table('suppressed_names')->insert([
            'name_hash' => hash('sha256', 'poistettu henkilö'), 'reason' => 'erasure request', 'added_at' => $this->daysAgo(1),
        ]);

        $this->assertSame([$kept], PressJournalistResource::getEloquentQuery()->pluck('id')->map(fn ($id) => (int) $id)->all());

        $this->actingAs($this->admin());
        $this->get(PressJournalistResource::getUrl('view', ['record' => $erased]))->assertNotFound();
        $this->get(PressJournalistResource::getUrl('view', ['record' => $kept]))->assertOk();
    }

    public function test_view_page_shows_all_contacts_relevant_articles_and_the_gdpr_route(): void
    {
        $outlet = $this->outlet('hs', 'Helsingin Sanomat');
        $journalist = $this->journalist('Anna Toimittaja', $outlet, ['title' => 'Uutispäällikkö']);
        $this->article($outlet, $journalist, [
            'title' => 'Sähkön hinta nousee',
            'canonical_url' => 'https://www.hs.fi/talous/art-1.html',
            'published_at' => $this->daysAgo(3),
            'angles' => json_encode(['spot_market', 'winter']),
            'summary_fi' => 'Pörssisähkön talvi tulee kalliiksi.',
        ]);
        $this->article($outlet, $journalist, ['title' => 'Jalkapallo', 'is_relevant' => 0]);
        $this->contact($journalist, 'email', 'anna@hs.fi', 'pattern_generated', 'https://www.hs.fi/toimitus/');
        $this->contact($journalist, 'phone', '+358 40 123 4567', 'found_on_page');

        $this->actingAs($this->admin());

        $this->get(PressJournalistResource::getUrl('view', ['record' => $journalist]))
            ->assertOk()
            ->assertSee('Uutispäällikkö')
            ->assertSee('anna@hs.fi')
            ->assertSee('+358 40 123 4567')
            ->assertSee('Arvattu kaavasta, ei vahvistettu')
            ->assertSee('https://www.hs.fi/toimitus/', false)
            ->assertSee('Sähkön hinta nousee')
            ->assertSee('https://www.hs.fi/talous/art-1.html', false)
            ->assertSee('spot_market')
            ->assertSee('Pörssisähkön talvi tulee kalliiksi.')
            ->assertDontSee('Jalkapallo')
            ->assertSee('press-db delete-journalist '.$journalist, false);
    }

    public function test_guests_and_non_admin_users_cannot_open_the_resource_or_the_export(): void
    {
        $outlet = $this->outlet('hs', 'Helsingin Sanomat');
        $journalist = $this->journalist('Anna Toimittaja', $outlet);
        $urls = [
            PressJournalistResource::getUrl('index'),
            PressJournalistResource::getUrl('view', ['record' => $journalist]),
            route('filament.admin.press-journalists.export'),
        ];

        foreach ($urls as $url) {
            $this->get($url)->assertRedirect('/admin/login');
        }

        $this->actingAs(User::factory()->create(['is_admin' => false]));
        foreach ($urls as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    public function test_resource_is_read_only(): void
    {
        $outlet = $this->outlet('hs', 'Helsingin Sanomat');
        $journalistId = $this->journalist('Anna Toimittaja', $outlet);
        $this->article($outlet, $journalistId);
        $this->contact($journalistId, 'email', 'anna@hs.fi', 'verified');
        $journalist = Journalist::query()->findOrFail($journalistId);
        $this->actingAs($this->admin());

        $this->assertSame(['index', 'view'], array_keys(PressJournalistResource::getPages()));
        $this->assertFalse(PressJournalistResource::canCreate());
        $this->assertFalse(PressJournalistResource::canEdit($journalist));
        $this->assertFalse(PressJournalistResource::canDelete($journalist));
        $this->assertFalse(PressJournalistResource::canDeleteAny());
        $this->assertFalse(PressJournalistResource::canForceDelete($journalist));
        $this->assertFalse(PressJournalistResource::canForceDeleteAny());
        $this->assertFalse(PressJournalistResource::canRestore($journalist));
        $this->assertFalse(PressJournalistResource::canRestoreAny());
        $this->assertFalse(PressJournalistResource::canReplicate($journalist));
        $this->assertFalse(PressJournalistResource::canReorder());

        $component = Livewire::test(ListPressJournalists::class)
            ->assertActionDoesNotExist('create')
            ->assertActionExists('exportCsv');
        $this->assertSame([], $component->instance()->getTable()->getRecordActions());
        $this->assertSame([], $component->instance()->getTable()->getToolbarActions());

        Livewire::test(ViewPressJournalist::class, ['record' => $journalistId])
            ->assertActionDoesNotExist('edit')
            ->assertActionDoesNotExist('delete');

        $this->get('/admin/press-journalists/create')->assertNotFound();
        $this->get('/admin/press-journalists/'.$journalistId.'/edit')->assertNotFound();

        $journalist->full_name = 'Muutettu';
        foreach ([fn () => $journalist->save(), fn () => $journalist->delete(), fn () => Contact::query()->first()->delete()] as $mutation) {
            try {
                $mutation();
                $this->fail('A press model mutation was not refused.');
            } catch (LogicException) {
                // Expected: press-db owns the data.
            }
        }
        $this->assertSame('Anna Toimittaja', DB::connection('press')->table('journalists')->value('full_name'));
        $this->assertSame(1, DB::connection('press')->table('contacts')->count());
    }

    public function test_table_filters_limit_the_result_set(): void
    {
        $hs = $this->outlet('hs', 'Helsingin Sanomat', 'national');
        $ess = $this->outlet('ess', 'Etelä-Suomen Sanomat', 'regional');
        $wanted = $this->journalist('Anna Alue', $ess, ['status' => 'possible_move']);
        $other = $this->journalist('Ville Valtakunta', $hs);
        $this->article($ess, $wanted, ['angles' => json_encode(['spot_market']), 'published_at' => $this->daysAgo(5)]);
        $this->article($ess, $wanted, ['published_at' => $this->daysAgo(6)]);
        $this->article($hs, $other, ['angles' => json_encode(['fixed_price']), 'published_at' => $this->daysAgo(100)]);
        $this->contact($wanted, 'email', 'anna@ess.fi', 'found_on_page');
        $this->contact($other, 'phone', '+358 9 1234', 'found_on_page');
        $this->actingAs($this->admin());

        $records = PressJournalistResource::getEloquentQuery()->get()->keyBy('id');
        $filters = [
            ['primary_outlet_id', (string) $ess, ['outlet' => (string) $ess]],
            ['outlet_type', 'regional', ['outlet_type' => 'regional']],
            ['status', 'possible_move', ['status' => 'possible_move']],
            ['angle', 'spot_market', ['angle' => 'spot_market']],
            ['has_email', true, ['has_email' => '1']],
            ['min_articles', ['min' => 2], ['min_articles' => '2']],
            ['active_within_days', ['days' => 30], ['active_within_days' => '30']],
        ];

        foreach ($filters as [$filter, $state, $exportParameters]) {
            $component = Livewire::test(ListPressJournalists::class)
                ->filterTable($filter, $state)
                ->assertCountTableRecords(1)
                ->assertCanSeeTableRecords([$records[$wanted]])
                ->assertCanNotSeeTableRecords([$records[$other]]);

            $parameters = $component->instance()->exportParameters();
            $expected = $exportParameters + ['min_articles' => '1'];
            $sorted = $parameters;
            ksort($expected);
            ksort($sorted);
            $this->assertSame($expected, $sorted, $filter);
            $component->assertActionHasUrl('exportCsv', route('filament.admin.press-journalists.export', $parameters));

            $csv = $this->csvRows($this->get(route('filament.admin.press-journalists.export', $parameters))->assertOk());
            $this->assertSame(['Anna Alue'], array_column(array_slice($csv, 1), 1), $filter);
        }

        Livewire::test(ListPressJournalists::class)
            ->searchTable('Ville')
            ->assertCanSeeTableRecords([$records[$other]])
            ->assertCanNotSeeTableRecords([$records[$wanted]]);
    }

    public function test_csv_export_has_the_press_db_columns_and_values(): void
    {
        $hs = $this->outlet('hs', 'Helsingin Sanomat', 'national');
        $ess = $this->outlet('ess', 'Etelä-Suomen Sanomat', 'regional');
        $anna = $this->journalist('Anna Toimittaja', $hs, ['title' => 'Toimittaja', 'desk' => 'Talous', 'topic_score_365d' => 4.5]);
        $original = $this->article($hs, $anna, [
            'title' => 'Uusin', 'canonical_url' => 'https://hs.fi/1', 'published_at' => '2026-12-01T08:00:00Z',
            'angles' => json_encode(['winter', 'spot_market']),
        ]);
        $this->article($ess, $anna, [
            'title' => 'Kopio', 'canonical_url' => 'https://ess.fi/1', 'published_at' => '2026-12-02T08:00:00Z',
            'syndication_of' => $original, 'angles' => json_encode(['winter']),
        ]);
        $this->article($hs, $anna, [
            'title' => 'Toinen', 'canonical_url' => 'https://hs.fi/2', 'published_at' => '2026-11-20T08:00:00Z',
            'angles' => json_encode(['spot_market']),
        ]);
        $this->article($hs, $anna, [
            'title' => 'Kolmas', 'canonical_url' => 'https://hs.fi/3', 'published_at' => '2026-11-10T08:00:00Z',
            'angles' => json_encode(['fixed_price']),
        ]);
        $this->contact($anna, 'author_page', 'https://hs.fi/anna', 'linked_from_outlet');
        $this->contact($anna, 'email', 'anna@hs.fi', 'found_on_page', 'https://hs.fi/yhteystiedot', '2026-11-30T10:00:00Z');
        $this->travelTo('2026-12-06 12:00:00');

        $response = $this->actingAs($this->admin())
            ->get(route('filament.admin.press-journalists.export'))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
        // Livewire's back-button-cache flag can add no-cache/must-revalidate after a page render in the
        // same process; the private, non-storable parts are what matter.
        $cacheControl = (string) $response->headers->get('cache-control');
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringNotContainsString('public', $cacheControl);
        $this->assertStringContainsString(
            'attachment; filename=voltikka-press-journalists-2026-12-06.csv',
            (string) $response->headers->get('content-disposition'),
        );

        $rows = $this->csvRows($response);
        $this->assertSame(PressJournalistCsvExport::COLUMNS, $rows[0]);
        $this->assertCount(2, $rows);
        $this->assertSame([
            (string) $anna, 'Anna Toimittaja', 'Helsingin Sanomat', 'national', 'active', 'Toimittaja', 'Talous',
            '3', '4.5', 'winter spot_market fixed_price', 'anna@hs.fi', 'email',
            'found_on_page', 'https://hs.fi/yhteystiedot', '2026-11-30T10:00:00Z',
            'Kopio', 'https://ess.fi/1', '2026-12-02',
            'Toinen', 'https://hs.fi/2', '2026-11-20',
            'Kolmas', 'https://hs.fi/3', '2026-11-10',
        ], $rows[1]);
    }

    public function test_missing_press_database_file_hides_the_resource(): void
    {
        config(['database.connections.press.database' => storage_path('framework/testing/missing-press.db')]);
        DB::purge('press');

        $this->assertFalse(PressJournalistResource::canAccess());

        $this->actingAs($this->admin());
        $this->get('/admin')->assertOk()->assertDontSee('Toimittajat');
        $this->get(PressJournalistResource::getUrl('index'))->assertForbidden();
        $this->get(PressJournalistResource::getUrl('view', ['record' => 1]))->assertForbidden();
        $this->get(route('filament.admin.press-journalists.export'))->assertNotFound();
    }

    public function test_csv_cells_that_start_like_a_formula_are_quoted(): void
    {
        $outlet = $this->outlet('hs', 'Helsingin Sanomat');
        $journalist = $this->journalist('@Anna', $outlet, ['title' => '-Toimittaja', 'topic_score_365d' => 2.5]);
        $this->article($outlet, $journalist, ['title' => '=HYPERLINK("https://example.com","x")', 'angles' => json_encode(['+spot'])]);
        $this->contact($journalist, 'phone', '+358 40 123 4567', 'found_on_page');

        $rows = $this->csvRows($this->actingAs($this->admin())->get(route('filament.admin.press-journalists.export'))->assertOk());
        $row = array_combine(PressJournalistCsvExport::COLUMNS, $rows[1]);

        $this->assertSame((string) $journalist, $row['journalist_id']);
        $this->assertSame("'@Anna", $row['full_name']);
        $this->assertSame("'-Toimittaja", $row['title']);
        $this->assertSame('1', $row['relevant_articles']);
        $this->assertSame('2.5', $row['topic_score_365d']);
        $this->assertSame("'+spot", $row['angles']);
        $this->assertSame("'+358 40 123 4567", $row['best_contact']);
        $this->assertSame('\'=HYPERLINK("https://example.com","x")', $row['article_1_title']);
        $this->assertSame('Helsingin Sanomat', $row['outlet']);
    }

    public function test_csv_search_matches_every_word_like_the_table_search(): void
    {
        $outlet = $this->outlet('hs', 'Helsingin Sanomat');
        $wanted = $this->journalist('Anna Maria Virtanen', $outlet);
        $other = $this->journalist('Anna Korhonen', $outlet);
        $this->article($outlet, $wanted);
        $this->article($outlet, $other);
        $this->actingAs($this->admin());
        $records = PressJournalistResource::getEloquentQuery()->get()->keyBy('id');

        $component = Livewire::test(ListPressJournalists::class)
            ->searchTable('anna virtanen')
            ->assertCanSeeTableRecords([$records[$wanted]])
            ->assertCanNotSeeTableRecords([$records[$other]]);

        $parameters = $component->instance()->exportParameters();
        $this->assertSame('anna virtanen', $parameters['search']);
        $csv = $this->csvRows($this->get(route('filament.admin.press-journalists.export', $parameters))->assertOk());
        $this->assertSame(['Anna Maria Virtanen'], array_column(array_slice($csv, 1), 1));
    }

    public function test_a_future_dated_article_does_not_count_as_recent(): void
    {
        $outlet = $this->outlet('hs', 'Helsingin Sanomat');
        $journalist = $this->journalist('Anna Toimittaja', $outlet);
        $this->article($outlet, $journalist, ['title' => 'Oikea', 'published_at' => $this->daysAgo(10)]);
        $this->article($outlet, $journalist, ['title' => 'Tulevaisuudesta', 'published_at' => $this->daysAgo(-5)]);

        $record = PressJournalistResource::getEloquentQuery()->findOrFail($journalist);
        $this->assertSame(1, (int) $record->relevant_articles);
        $this->assertSame($this->daysAgo(10), $record->last_relevant_at);
        $this->assertSame(['Oikea'], array_map(fn ($story) => $story->title, $record->relevantStories()));
        $this->assertSame(0, Journalist::query()->activeWithinDays(3)->count());
        $this->assertSame(1, Journalist::query()->activeWithinDays(30)->count());
        $this->assertSame(0, Journalist::query()->relevantArticlesAtLeast(2)->count());

        $rows = $this->csvRows($this->actingAs($this->admin())->get(route('filament.admin.press-journalists.export'))->assertOk());
        $row = array_combine(PressJournalistCsvExport::COLUMNS, $rows[1]);
        $this->assertSame('Oikea', $row['article_1_title']);
        $this->assertSame('', $row['article_2_title']);
    }

    public function test_angle_filter_reads_the_newest_copy_of_a_syndicated_story(): void
    {
        $hs = $this->outlet('hs', 'Helsingin Sanomat', 'national');
        $ess = $this->outlet('ess', 'Etelä-Suomen Sanomat', 'regional');
        $syndicated = $this->journalist('Anna Syndikoitu', $hs);
        $plain = $this->journalist('Ville Tavallinen', $hs);
        $original = $this->article($hs, $syndicated, ['angles' => json_encode(['spot_market']), 'published_at' => $this->daysAgo(10)]);
        $this->article($ess, $syndicated, [
            'angles' => json_encode(['winter']), 'published_at' => $this->daysAgo(5), 'syndication_of' => $original,
        ]);
        $this->article($hs, $plain, ['angles' => json_encode(['spot_market']), 'published_at' => $this->daysAgo(20)]);

        $ids = fn (string $angle): array => Journalist::query()->withAngle($angle)->orderBy('id')->pluck('id')
            ->map(fn ($id) => (int) $id)->all();

        $this->assertSame([$plain], $ids('spot_market'));
        $this->assertSame([$syndicated], $ids('winter'));

        $this->actingAs($this->admin());
        $csv = $this->csvRows($this->get(route('filament.admin.press-journalists.export', ['angle' => 'spot_market']))->assertOk());
        $this->assertSame(['Ville Tavallinen'], array_column(array_slice($csv, 1), 1));
    }

    public function test_a_file_database_is_opened_read_only_and_backed_up_only_when_present(): void
    {
        $path = storage_path('framework/testing/press-'.uniqid().'.db');
        @mkdir(dirname($path), 0777, true);
        $pdo = new PDO('sqlite:'.$path);
        $pdo->exec('PRAGMA journal_mode = WAL');
        foreach (self::migrationFiles() as $file) {
            $pdo->exec(file_get_contents($file));
        }
        $pdo->exec("INSERT INTO outlets (id, key, name) VALUES (1, 'hs', 'Helsingin Sanomat')");
        $pdo = null;

        $originalServer = $_SERVER['PRESS_DB_DATABASE'] ?? null;
        $originalEnv = $_ENV['PRESS_DB_DATABASE'] ?? null;

        try {
            $_SERVER['PRESS_DB_DATABASE'] = $_ENV['PRESS_DB_DATABASE'] = $path;
            config(['database.connections.press' => (require config_path('database.php'))['connections']['press']]);
            DB::purge('press');

            $this->assertTrue(PressJournalistResource::canAccess());
            $this->assertSame('Helsingin Sanomat', DB::connection('press')->table('outlets')->value('name'));
            try {
                DB::connection('press')->table('outlets')->insert(['key' => 'x', 'name' => 'X']);
                $this->fail('The press connection accepted a write.');
            } catch (QueryException $exception) {
                $this->assertStringContainsString('readonly', $exception->getMessage());
            }

            $this->assertSame(['sqlite', 'press'], (require config_path('backup.php'))['backup']['source']['databases']);

            DB::purge('press');
            @unlink($path);
            @unlink($path.'-wal');
            @unlink($path.'-shm');
            $this->assertSame(['sqlite'], (require config_path('backup.php'))['backup']['source']['databases']);
        } finally {
            DB::purge('press');
            $_SERVER['PRESS_DB_DATABASE'] = $originalServer;
            $_ENV['PRESS_DB_DATABASE'] = $originalEnv;
            @unlink($path);
            @unlink($path.'-wal');
            @unlink($path.'-shm');
        }
    }

    /** @return list<string> */
    private static function migrationFiles(): array
    {
        $files = glob(base_path('../press-db/src/press_db/migrations').'/*.sql');
        sort($files);

        return $files;
    }

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    private function daysAgo(int $days): string
    {
        return now()->utc()->subDays($days)->format('Y-m-d\TH:i:s\Z');
    }

    private function outlet(string $key, string $name, string $type = 'national'): int
    {
        return (int) DB::connection('press')->table('outlets')->insertGetId([
            'key' => $key, 'name' => $name, 'type' => $type,
        ]);
    }

    /** @param array<string, mixed> $overrides */
    private function journalist(string $name, int $outletId, array $overrides = []): int
    {
        return (int) DB::connection('press')->table('journalists')->insertGetId(array_replace([
            'full_name' => $name,
            'name_key' => mb_strtolower($name),
            'primary_outlet_id' => $outletId,
            'status' => 'active',
            'topic_score_365d' => 1.0,
        ], $overrides));
    }

    /** @param array<string, mixed> $overrides */
    private function article(int $outletId, int $journalistId, array $overrides = []): int
    {
        $this->articleSequence++;
        $articleId = (int) DB::connection('press')->table('articles')->insertGetId(array_replace([
            'topic' => 'electricity',
            'canonical_url' => 'https://example.fi/article-'.$this->articleSequence,
            'outlet_id' => $outletId,
            'title' => 'Juttu '.$this->articleSequence,
            'published_at' => $this->daysAgo(15),
            'discovered_at' => $this->daysAgo(1),
            'discovered_via' => 'query',
            'status' => 'enriched',
            'is_relevant' => 1,
            'angles' => '[]',
        ], $overrides));

        DB::connection('press')->table('article_authors')->insert([
            'article_id' => $articleId, 'journalist_id' => $journalistId,
        ]);

        return $articleId;
    }

    private function contact(int $journalistId, string $type, string $value, string $status, string $sourceUrl = 'https://example.fi/', ?string $collectedAt = null): void
    {
        DB::connection('press')->table('contacts')->insert([
            'journalist_id' => $journalistId,
            'type' => $type,
            'value' => $value,
            'status' => $status,
            'source_url' => $sourceUrl,
            'collected_at' => $collectedAt ?? $this->daysAgo(2),
        ]);
    }

    /** @return list<list<string>> */
    private function csvRows($response): array
    {
        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);

        $stream = fopen('php://temp', 'w+');
        fwrite($stream, substr($csv, 3));
        rewind($stream);
        $rows = [];
        while (($row = fgetcsv($stream, escape: '\\')) !== false) {
            $rows[] = $row;
        }
        fclose($stream);

        return $rows;
    }
}
