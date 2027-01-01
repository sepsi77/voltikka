<?php

namespace Tests\Feature;

use App\Filament\Resources\PressArticles\Pages\ListPressArticles;
use App\Filament\Resources\PressArticles\PressArticleResource;
use App\Models\Press\Article;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Livewire\Livewire;
use Tests\TestCase;

class PressArticleAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        foreach (glob(base_path('../press-db/src/press_db/migrations/*.sql')) as $file) {
            DB::connection('press')->unprepared(file_get_contents($file));
        }
        foreach (['yle', 'hs'] as $key) {
            DB::connection('press')->table('outlets')->insert(['key' => $key, 'name' => strtoupper($key), 'type' => 'national']);
        }
    }

    private function story(string $title, array $fields = []): Article
    {
        $id = DB::connection('press')->table('articles')->insertGetId($fields + [
            'discovered_via' => 'query', 'topic' => 'electricity_prices', 'canonical_url' => 'https://example.org/'.$title,
            'title' => $title, 'discovered_at' => '2026-12-02T12:00:00Z', 'outlet_id' => 1,
            'status' => 'enriched', 'in_archive' => 1, 'is_relevant' => 0, 'byline_raw' => 'PrivateName',
        ]);

        return Article::findOrFail($id);
    }

    public function test_archive_visibility_order_and_article_links(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        // Inserted newest, undated, older: the expected order below is neither ascending nor descending id order.
        $newer = $this->story('Olkiluodon huoltotauko', [
            'canonical_url' => 'https://example.org/reactor-story', 'published_at' => '2026-12-01T22:00:00Z',
            'summary_fi' => 'Huoltotauko', 'angles' => '["nuclear_power"]', 'byline_raw' => null,
        ]);
        $unknown = $this->story('Undated', ['canonical_url' => 'javascript:alert(1)']);
        $older = $this->story('Price', ['published_at' => '2026-12-01T21:59:59Z', 'in_archive' => 0, 'is_relevant' => 1]);
        $this->story('Removed', ['anonymised' => 1, 'is_relevant' => 1]);
        $this->story('Unrelated', ['in_archive' => 0]);
        $this->story('Unfinished', ['status' => 'new', 'is_relevant' => 1]);
        $journalist = DB::connection('press')->table('journalists')->insertGetId([
            'full_name' => 'Pia Privaatti', 'name_key' => 'pia privaatti', 'primary_outlet_id' => 1,
        ]);
        DB::connection('press')->table('article_authors')->insert(['article_id' => $older->id, 'journalist_id' => $journalist, 'byline_raw' => 'Pia Privaatti']);
        DB::connection('press')->table('contacts')->insert([
            'journalist_id' => $journalist, 'type' => 'email', 'value' => 'pia.privaatti@example.org',
            'status' => 'verified', 'source_url' => 'https://example.org/staff', 'collected_at' => '2026-12-02T12:00:00Z',
        ]);

        $response = $this->get('/admin/uutiset')->assertOk()->assertSee('Uutiset')->assertSee('02.12.2026')
            ->assertDontSee('PrivateName')->assertDontSee('Pia Privaatti')->assertDontSee('pia.privaatti@example.org')
            ->assertDontSee('javascript:alert(1)');
        $this->assertMatchesRegularExpression('/<a\b[^>]*href="https:\/\/example\.org\/reactor-story"[^>]*target="_blank"|<a\b[^>]*target="_blank"[^>]*href="https:\/\/example\.org\/reactor-story"/', $response->getContent());
        $list = Livewire::test(ListPressArticles::class)->assertCountTableRecords(3)
            ->assertCanSeeTableRecords([$newer, $older, $unknown], inOrder: true)
            ->assertTableColumnStateSet('title', 'Olkiluodon huoltotauko', $newer)
            ->assertTableColumnHasDescription('title', 'Huoltotauko', $newer)
            ->assertTableColumnStateSet('outlet.name', 'YLE', $newer)
            ->assertTableColumnStateSet('angles', ['nuclear_power'], $newer);
        // The topic badge is formatted per list item; Filament's formatted-state helper passes the whole list.
        $topics = $list->instance()->getTable()->getColumn('angles')->record($list->instance()->getTableRecord((string) $newer->id));
        $this->assertSame('Ydinvoima', $topics->formatState('nuclear_power'));
        $list->sortTable('published_at')->assertCanSeeTableRecords([$older, $newer, $unknown], inOrder: true)
            ->sortTable('published_at', 'desc')->assertCanSeeTableRecords([$newer, $older, $unknown], inOrder: true);
        $this->assertFalse(PressArticleResource::canCreate());
        $this->assertFalse(PressArticleResource::canEdit($newer));
        $this->assertFalse(PressArticleResource::canDelete($newer));
    }

    public function test_search_and_combinable_filters(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $story = $this->story('Wind', ['published_at' => '2026-12-01T22:00:00Z', 'angles' => '["renewables","other"]', 'summary_fi' => 'Myrsky SÄHKÖ']);
        $price = $this->story('Spot', ['outlet_id' => 2, 'is_relevant' => 1, 'published_at' => '2026-12-02T22:00:00Z']);
        $this->story('Early', ['published_at' => '2026-12-01T21:59:59Z']);
        $this->story('Undated');
        Livewire::test(ListPressArticles::class)->searchTable('myrsky sähkö')->assertCountTableRecords(1)->assertCanSeeTableRecords([$story])
            ->searchTable('spot')->assertCountTableRecords(1)->assertCanSeeTableRecords([$price]);
        Livewire::test(ListPressArticles::class)->filterTable('published_at', ['from' => '2026-12-02', 'until' => '2026-12-02'])
            ->assertCountTableRecords(1)->assertCanSeeTableRecords([$story])
            ->assertSee('Alkaen 02.12.2026')->assertSee('Päättyen 02.12.2026')
            ->removeTableFilter('published_at', 'until')->assertDontSee('Päättyen 02.12.2026')->assertSee('Alkaen 02.12.2026')
            ->assertCountTableRecords(2)->assertCanSeeTableRecords([$story, $price]);
        Livewire::test(ListPressArticles::class)->filterTable('angle', 'renewables')->assertCountTableRecords(1)->assertCanSeeTableRecords([$story])
            ->filterTable('outlet_id', 2)->assertCountTableRecords(0);
        Livewire::test(ListPressArticles::class)->filterTable('outlet_id', 2)->assertCountTableRecords(1)->assertCanSeeTableRecords([$price]);
        Livewire::test(ListPressArticles::class)->filterTable('price')->assertCountTableRecords(1)->assertCanSeeTableRecords([$price]);
    }

    public function test_pre_archive_database_keeps_admin_available(): void
    {
        DB::connection('press')->statement('ALTER TABLE articles DROP COLUMN in_archive');
        $this->actingAs(User::factory()->create(['is_admin' => true]))->get('/admin')->assertOk()->assertDontSee('Uutiset');
        $this->get('/admin/uutiset')->assertForbidden();
    }

    public function test_unreadable_article_data_with_readable_schema_hides_the_archive(): void
    {
        $this->story('Example');
        $path = storage_path('framework/testing/damaged-press-'.bin2hex(random_bytes(8)).'.db');
        try {
            $db = DB::connection('press');
            $db->statement('VACUUM INTO ?', [$path]);
            $copy = new \PDO('sqlite:'.$path);
            $root = $copy->query("SELECT rootpage FROM sqlite_master WHERE name = 'articles'")->fetchColumn();
            $pageSize = $copy->query('PRAGMA page_size')->fetchColumn();
            unset($copy);

            // Break just the articles B-tree in the disposable copy, leaving SQLite metadata intact.
            $file = fopen($path, 'r+b');
            fseek($file, ($root - 1) * $pageSize);
            fwrite($file, "\x00");
            fclose($file);
            config(['database.connections.press.database' => $path]);
            DB::purge('press');
            $this->assertTrue(DB::connection('press')->getSchemaBuilder()->hasColumn('articles', 'in_archive'));
            Exceptions::fake();
            $this->actingAs(User::factory()->create(['is_admin' => true]))->get('/admin')->assertOk()->assertDontSee('Uutiset');
            $this->get('/admin/uutiset')->assertForbidden();
            Exceptions::assertReported(QueryException::class);
        } finally {
            DB::purge('press');
            @unlink($path);
        }
    }

    public function test_unreadable_database_keeps_admin_available(): void
    {
        Exceptions::fake();
        $path = storage_path('framework/testing/invalid-press-'.bin2hex(random_bytes(8)).'.db');
        try {
            file_put_contents($path, str_repeat('not a database ', 100));
            config(['database.connections.press.database' => $path]);
            DB::purge('press');
            $this->actingAs(User::factory()->create(['is_admin' => true]))->get('/admin')->assertOk()->assertDontSee('Uutiset');
            $this->get('/admin/uutiset')->assertForbidden();
            Exceptions::assertReported(QueryException::class);
        } finally {
            DB::purge('press');
            @unlink($path);
        }
    }

    public function test_access_requires_admin_and_database(): void
    {
        $this->get('/admin/uutiset')->assertRedirect('/admin/login');
        $this->actingAs(User::factory()->create(['is_admin' => false]))->get('/admin/uutiset')->assertForbidden();
        config(['database.connections.press.database' => storage_path('framework/testing/missing-press.db')]);
        DB::purge('press');
        $this->actingAs(User::factory()->create(['is_admin' => true]))->get('/admin')->assertOk()->assertDontSee('Uutiset');
        $this->get('/admin/uutiset')->assertForbidden();
    }
}
