<?php

namespace Tests\Feature\Cms;

use App\Models\Cms\CmsContent;
use App\Models\Cms\CmsPath;
use App\Models\Cms\CmsRevision;
use App\Services\Cms\PublicContent;
use App\Services\SitemapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\Concerns\BuildsReviewBundles;
use Tests\Concerns\RunsCmsCommands;
use Tests\TestCase;

class CmsPublicationTest extends TestCase
{
    use BuildsReviewBundles;
    use RefreshDatabase;
    use RunsCmsCommands;

    private string $bundledPath;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-23 10:00:00');
        $this->bundledPath = storage_path('framework/testing/cms-bundled-'.spl_object_id($this));
        File::ensureDirectoryExists($this->bundledPath);
        config(['cms.bundled_path' => $this->bundledPath]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->bundledPath);
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_a_nested_article_is_public_at_one_address_and_listed_in_both_categories(): void
    {
        $housing = $this->publishedCategory('asuminen');
        $heating = $this->publishedCategory('lammitys', ['parent_id' => $housing]);
        $saving = $this->publishedCategory('saasto');
        $article = $this->create('article', $this->article(['primary_category_id' => $heating, 'secondary_category_ids' => [$saving]]));

        $this->get('/artikkeli/asuminen/lammitys/lammitys-talvella')->assertNotFound();
        $impact = $this->cms('cms:impact', ['id' => $article]);
        $this->assertSame([[
            'id' => $article, 'type' => 'article', 'title' => 'Lämmitys talvella', 'version' => 1, 'action' => 'publish',
            'old_path' => null, 'new_path' => '/artikkeli/asuminen/lammitys/lammitys-talvella', 'new_aliases' => [],
        ]], $impact['changes']);
        $this->assertSame([[], []], [$impact['blockers'], $impact['notices']]);
        $result = $this->publish($article);

        $this->assertSame(['published', 2, 1], [$result['state'], $result['version'], $result['revision']]);
        $path = '/artikkeli/asuminen/lammitys/lammitys-talvella';
        $this->assertSame(config('app.url').$path, $result['url']);
        $this->get($path)->assertOk()->assertSee('Lämmitys talvella')->assertCookieMissing(config('session.cookie'));
        $this->assertSame([$path], $this->listed('/artikkeli/asuminen/lammitys', 'articles'));
        $this->assertSame([$path], $this->listed('/artikkeli/saasto', 'articles'));
        $this->assertSame([], $this->listed('/artikkeli/asuminen', 'articles'), 'Only direct articles.');
        $this->assertSame(['/artikkeli/asuminen/lammitys'], $this->listed('/artikkeli/asuminen', 'categories'));
        $this->assertSame(['/artikkeli/asuminen', '/artikkeli/saasto'], $this->listed('/artikkeli', 'categories'));
        $this->get('/artikkeli/saasto/lammitys-talvella')->assertNotFound();
        $this->get('/artikkeli/lammitys-talvella')->assertNotFound();
        $this->assertSame(1, substr_count($this->get('/sitemap.xml')->getContent(), 'lammitys-talvella</loc>'));

        // The secondary category changes the listings, never the address.
        $this->save($article, ['secondary_category_ids' => []]);
        $this->assertSame([$path], $this->listed('/artikkeli/saasto', 'articles'), 'A draft changes nothing in public.');
        $this->publish($article);
        $this->assertSame([], $this->listed('/artikkeli/saasto', 'articles'));
        $this->assertSame([$path], CmsPath::query()->where('content_id', $article)->pluck('path')->all());
        $events = array_column($this->cms('cms:history', ['id' => $article])['entries'], 'version', 'type');
        $this->assertSame(['save' => 3, 'published' => 4], $events);
    }

    public function test_a_category_moves_its_whole_subtree_and_every_former_path_is_one_redirect(): void
    {
        $housing = $this->publishedCategory('asuminen');
        $heating = $this->publishedCategory('lammitys', ['parent_id' => $housing]);
        $article = $this->create('article', $this->article(['primary_category_id' => $heating, 'slug' => 'vinkit']));
        $this->publish($article);
        // A private draft with another slug must not leak into the path that the move derives.
        $this->save($article, ['slug' => 'luonnos']);

        $this->save($heating, ['parent_id' => null]);
        $impact = $this->cms('cms:impact', ['id' => $heating]);
        $this->assertSame([
            [$heating, 'update', '/artikkeli/asuminen/lammitys', '/artikkeli/lammitys', ['/artikkeli/asuminen/lammitys'], 3],
            [$article, 'move', '/artikkeli/asuminen/lammitys/vinkit', '/artikkeli/lammitys/vinkit', ['/artikkeli/asuminen/lammitys/vinkit'], 3],
        ], array_map(fn (array $change) => [
            $change['id'], $change['action'], $change['old_path'], $change['new_path'], $change['new_aliases'], $change['version'],
        ], $impact['changes']));
        $this->publish($heating);
        $this->save($heating, ['slug' => 'lampo', 'parent_id' => null]);
        $this->publish($heating);

        $this->get('/artikkeli/lampo/vinkit')->assertOk();
        foreach (['/artikkeli/asuminen/lammitys/vinkit', '/artikkeli/lammitys/vinkit'] as $former) {
            $this->get($former.'?utm_source=kirje')->assertStatus(301)->assertRedirect('/artikkeli/lampo/vinkit?utm_source=kirje');
        }
        $this->get('/artikkeli/asuminen/lammitys')->assertStatus(301)->assertRedirect('/artikkeli/lampo');
        $this->assertSame(2, CmsRevision::query()->where('content_id', $article)->count(), 'A move writes no revision.');
        $history = $this->cms('cms:history', ['id' => $article])['entries'];
        $this->assertSame(['save', 'published', 'save', 'moved', 'moved'], array_column($history, 'type'));
        $this->assertSame([1, 2, 3, 4, 5], array_column($history, 'version'));

        // Back to the first place, through a restore: the rows are used again and nothing loops.
        $this->cms('cms:restore', $this->asAgent(['id' => $heating, 'revision' => 1, 'expected_version' => $this->version($heating)]));
        $this->publish($heating);
        $this->get('/artikkeli/asuminen/lammitys/vinkit')->assertOk();
        $redirect = $this->get('/artikkeli/lampo/vinkit')->assertStatus(301)->assertRedirect('/artikkeli/asuminen/lammitys/vinkit');
        // A cached redirect of the earlier move would send the reader in a circle.
        $this->assertStringContainsString('no-cache', $redirect->headers->get('Cache-Control'));
        $this->assertSame(3, CmsPath::query()->where('content_id', $article)->count());
        $this->assertSame(1, CmsPath::query()->where('content_id', $article)->where('is_current', true)->count());
        $this->assertStringNotContainsString('/artikkeli/lampo', $this->get('/sitemap.xml')->getContent());
    }

    public function test_moving_an_ancestor_moves_the_nested_article_and_every_link_to_it(): void
    {
        $housing = $this->publishedCategory('asuminen');
        $heating = $this->publishedCategory('lammitys', ['parent_id' => $housing]);
        $article = $this->create('article', $this->article(['primary_category_id' => $heating, 'slug' => 'vinkit', 'blocks' => [
            ['id' => 'talo', 'type' => 'heading', 'level' => 2, 'text' => 'Talo', 'anchor' => 'talo'],
        ]]));
        $this->publish($article);
        $reader = $this->create('article', $this->article(['slug' => 'lukija', 'blocks' => [
            ['id' => 'p', 'type' => 'prose', 'markdown' => "Lue [vinkit](cms:{$article}#talo)."],
        ]]));
        $this->publish($reader);
        $top = $this->publishedCategory('koti');
        $revisions = CmsRevision::query()->whereIn('content_id', [$heating, $article, $reader])->count();
        // Of each moved content, its path below the moved category.
        $below = [$housing => '', $heating => '/lammitys', $article => '/lammitys/vinkit'];

        $former = [];
        $base = '/artikkeli/asuminen';
        foreach ([[['slug' => 'talous'], '/artikkeli/talous'], [['parent_id' => $top], '/artikkeli/koti/talous']] as [$change, $newBase]) {
            $this->save($housing, $change);
            $this->assertEqualsCanonicalizing(
                array_map(fn (string $id, string $rest) => [$id, $base.$rest, $newBase.$rest, $this->version($id)], array_keys($below), $below),
                array_map(fn (array $moved) => [$moved['id'], $moved['old_path'], $moved['new_path'], $moved['version']], $this->cms('cms:impact', ['id' => $housing])['changes']),
            );
            $this->publish($housing);
            $former[] = $base;
            $base = $newBase;

            $sitemap = $this->get('/sitemap.xml')->assertOk()->getContent();
            foreach ($below as $rest) {
                $this->get($base.$rest)->assertOk()->assertSee('<link rel="canonical" href="'.config('app.url').$base.$rest.'">', false);
                $this->assertSame(1, substr_count($sitemap, "{$base}{$rest}</loc>"), $base.$rest);
                foreach ($former as $old) {
                    $this->get($old.$rest)->assertStatus(301)->assertRedirect($base.$rest);
                    $this->assertStringNotContainsString("{$old}{$rest}</loc>", $sitemap);
                }
            }
            $this->get('/artikkeli/lukija')->assertOk()->assertSee('href="'.$base.'/lammitys/vinkit#talo"', false);
        }
        $this->assertSame($revisions, CmsRevision::query()->whereIn('content_id', [$heating, $article, $reader])->count(), 'A move writes no revision.');
    }

    public function test_one_taken_path_blocks_the_whole_move(): void
    {
        $a = $this->publishedCategory('a');
        $b = $this->publishedCategory('b');
        $article = $this->create('article', $this->article(['slug' => 'opas', 'primary_category_id' => $a]));
        $this->publish($article);
        // The article once lived at /artikkeli/b/opas, so another category b/opas cannot take the path.
        $this->save($article, ['primary_category_id' => $b]);
        $this->publish($article);
        $this->save($article, ['primary_category_id' => $a]);
        $this->publish($article);
        $other = $this->create('article', $this->article(['slug' => 'opas', 'primary_category_id' => $b]));

        $impact = $this->cms('cms:impact', ['id' => $other]);
        $this->assertSame([['path_taken', [$other, $article]]], array_map(fn (array $blocker) => [$blocker['code'], $blocker['ids']], $impact['blockers']));
        $error = $this->cmsError('cms:publish', $this->publishRequest($other));
        $this->assertSame('path_conflict', $error['code']);
        $this->assertSame('path_taken', $error['details']['blockers'][0]['code']);

        // A descendant that hits the taken path stops its category too.
        $c = $this->publishedCategory('c');
        $child = $this->create('article', $this->article(['slug' => 'opas', 'primary_category_id' => $c]));
        $this->publish($child);
        CmsPath::query()->create(['path' => '/artikkeli/d/opas', 'content_id' => $article, 'is_current' => false]);
        $this->save($c, ['slug' => 'd']);
        $before = $this->publicState();
        $this->assertSame('path_conflict', $this->cmsError('cms:publish', $this->publishRequest($c))['code']);
        $this->assertSame($before, $this->publicState());
        $this->get('/artikkeli/c/opas')->assertOk();
        $this->get('/artikkeli/d')->assertNotFound();
    }

    public function test_a_path_of_another_route_is_reserved(): void
    {
        $router = $this->app->make('router');
        $routes = new RouteCollection;
        $routes->add(new Route('GET', 'artikkeli/varattu', fn () => 'other page'));
        foreach ($router->getRoutes()->getRoutes() as $route) {
            $routes->add($route);
        }
        $router->setRoutes($routes);
        $id = $this->create('article', $this->article(['slug' => 'varattu']));

        $this->assertSame(['path_reserved'], array_column($this->cms('cms:impact', ['id' => $id])['blockers'], 'code'));
        $this->assertSame('path_conflict', $this->cmsError('cms:publish', $this->publishRequest($id))['code']);
    }

    public function test_a_category_cannot_be_below_itself(): void
    {
        $a = $this->publishedCategory('a');
        $b = $this->publishedCategory('b', ['parent_id' => $a]);

        foreach ([$b, $a] as $parent) {
            $this->save($a, ['parent_id' => $parent]);
            $impact = $this->cms('cms:impact', ['id' => $a]);
            $this->assertSame([['category_cycle', 'parent_id']], array_map(fn (array $blocker) => [$blocker['code'], $blocker['field']], $impact['blockers']));
            $error = $this->cmsError('cms:publish', $this->publishRequest($a));
            $this->assertSame(['validation_failed', ['parent_id']], [$error['code'], array_keys($error['fields'])]);
        }
        $this->get('/artikkeli/a/b')->assertOk();
    }

    public function test_a_private_category_blocks_its_content(): void
    {
        $private = $this->create('category', $this->category('luonnos'));
        $id = $this->create('article', $this->article(['primary_category_id' => $private]));
        $listed = $this->create('article', $this->article(['slug' => 'toinen', 'secondary_category_ids' => [$private]]));

        $this->assertSame(['primary_category_id'], array_keys($this->cmsError('cms:publish', $this->publishRequest($id))['fields']));
        $this->assertSame(['secondary_category_ids[0]'], array_keys($this->cmsError('cms:publish', $this->publishRequest($listed))['fields']));
        $this->assertSame(0, CmsPath::query()->count());
        $this->publish($private);
        $this->publish($id);
        $this->get('/artikkeli/luonnos/lammitys-talvella')->assertOk();
    }

    public function test_a_change_after_the_preview_stops_the_publication(): void
    {
        $category = $this->publishedCategory('a');
        $article = $this->create('article', $this->article(['primary_category_id' => $category]));
        $this->publish($article);
        $this->save($category, ['slug' => 'b']);
        $request = $this->publishRequest($category);

        // The moved article changed in between.
        $this->save($article, ['title' => 'Uusi']);
        $before = $this->publicState();
        $error = $this->cmsError('cms:publish', $request);
        $this->assertSame('impact_changed', $error['code']);
        $this->assertSame(3, $error['details']['impact']['changes'][1]['version']);

        // Another article came below the category in between.
        $request = $this->publishRequest($category);
        $new = $this->create('article', $this->article(['slug' => 'uusi', 'primary_category_id' => $category]));
        $this->publish($new);
        $this->assertSame('impact_changed', $this->cmsError('cms:publish', $request)['code']);

        // The digest of an unpublish does not authorize a publish.
        $unpublish = $this->cms('cms:impact', ['id' => $category, 'operation' => 'unpublish'])['digest'];
        $this->assertSame('impact_changed', $this->cmsError('cms:publish', ['impact_digest' => $unpublish] + $request)['code']);
        $this->assertSame($before, array_intersect_key($this->publicState(), $before));

        $request = $this->publishRequest($category);
        $this->save($category, ['title' => 'Myöhempi']);
        $error = $this->cmsError('cms:publish', $request);
        $this->assertSame(['version_conflict', ['current_version' => 4]], [$error['code'], $error['details']]);
        $this->get('/artikkeli/b')->assertNotFound();
    }

    public function test_publication_needs_the_authority_and_a_digest(): void
    {
        $id = $this->create('article', $this->article());
        $request = $this->publishRequest($id);
        unset($request['authority']);
        $this->assertSame('authority_required', $this->cmsError('cms:publish', $request)['code']);
        $request = $this->publishRequest($id);
        unset($request['impact_digest']);
        $this->assertSame(['impact_digest'], array_keys($this->cmsError('cms:publish', $request)['fields']));
        $this->get('/artikkeli/lammitys-talvella')->assertNotFound();

        $this->publish($id);
        $this->assertSame(['already_published'], array_column($this->cms('cms:impact', ['id' => $id])['blockers'], 'code'));
    }

    public function test_unpublish_hides_the_content_everywhere_and_keeps_its_paths(): void
    {
        $category = $this->publishedCategory('a');
        $sub = $this->publishedCategory('b', ['parent_id' => $category]);
        $article = $this->create('article', $this->article(['primary_category_id' => $sub, 'slug' => 'eka']));
        $this->publish($article);
        $this->save($article, ['slug' => 'toka']);
        $this->publish($article);

        $impact = $this->cms('cms:impact', ['id' => $category, 'operation' => 'unpublish']);
        $this->assertSame([$sub, $article], $impact['blockers'][0]['ids']);
        $error = $this->cmsError('cms:unpublish', $this->publishRequest($category, 'unpublish'));
        $this->assertSame(['validation_failed', 'has_public_descendants'], [$error['code'], $error['details']['blockers'][0]['code']]);

        $result = $this->unpublish($article);
        $this->assertSame(['unpublished', null, 5], [$result['state'], $result['url'], $result['version']]);
        $this->get('/artikkeli/a/b/toka')->assertNotFound();
        $this->get('/artikkeli/a/b/eka')->assertNotFound();
        $this->assertSame([], $this->listed('/artikkeli/a/b', 'articles'));
        $this->assertStringNotContainsString('toka', $this->get('/sitemap.xml')->getContent());
        $this->assertSame(['not_published'], array_column($this->cms('cms:impact', ['id' => $article, 'operation' => 'unpublish'])['blockers'], 'code'));

        // The former paths still belong to it.
        $other = $this->create('article', $this->article(['primary_category_id' => $sub, 'slug' => 'eka']));
        $this->assertSame('path_conflict', $this->cmsError('cms:publish', $this->publishRequest($other))['code']);

        $this->unpublish($sub);
        $this->unpublish($category);
        $this->get('/artikkeli')->assertNotFound();
        $this->publish($category);
        $this->publish($sub);
        $this->publish($article);
        $this->get('/artikkeli/a/b/eka')->assertStatus(301)->assertRedirect('/artikkeli/a/b/toka');
    }

    public function test_a_secondary_category_of_a_public_article_cannot_be_unpublished(): void
    {
        $category = $this->publishedCategory('a');
        $article = $this->create('article', $this->article(['secondary_category_ids' => [$category]]));
        $refused = function (array $ids) use ($category): void {
            $request = $this->publishRequest($category, 'unpublish');
            $blockers = $this->cms('cms:impact', ['id' => $category, 'operation' => 'unpublish'])['blockers'];
            $this->assertSame([['is_public_secondary_category', $ids]], array_map(fn (array $blocker) => [$blocker['code'], $blocker['ids']], $blockers));
            $error = $this->cmsError('cms:unpublish', $request);
            $this->assertSame(['validation_failed', $blockers], [$error['code'], $error['details']['blockers']]);
            $this->assertStringContainsString($ids[0], $error['message']);
            $this->get('/artikkeli/a')->assertOk();
        };

        // A draft does not count.
        $this->assertSame([], $this->cms('cms:impact', ['id' => $category, 'operation' => 'unpublish'])['blockers']);
        $this->publish($article);
        $refused([$article]);

        // A change of the title alone still publishes.
        $this->save($article, ['title' => 'Uusi otsikko']);
        $this->publish($article);
        $this->get('/artikkeli/lammitys-talvella')->assertOk()->assertSee('Uusi otsikko');
        $refused([$article]);

        // Without the category in the draft only: the public revision still has it.
        $this->save($article, ['secondary_category_ids' => []]);
        $refused([$article]);

        $this->publish($article);
        $this->unpublish($category);
        $this->get('/artikkeli/a')->assertNotFound();
        $this->get('/artikkeli/lammitys-talvella')->assertOk();
    }

    public function test_drafts_stay_hidden_in_listings_and_the_impact_names_them(): void
    {
        $article = fn (string $slug, array $more = []) => $this->create('article', $this->article(['slug' => $slug] + $more));
        $category = $this->publishedCategory('a');
        $in = ['primary_category_id' => $category];
        $old = $article('vanha', $in + ['published_on' => '2026-01-05']);
        $middle = $article('keski', $in);
        $first = $article('nosto-1');
        $second = $article('nosto-2', $in);
        $draft = $article('luonnos', $in);
        foreach ([$middle, $old, $first, $second] as $id) {
            $this->publish($id);
        }
        Carbon::setTestNow('2026-12-24 10:00:00');
        $new = $article('uusi', $in);
        $this->publish($new);
        $this->save($category, [
            'featured_article_ids' => [$second, $draft, $first],
            'blocks' => [['id' => 'intro', 'type' => 'prose', 'markdown' => "Katso [tämä](cms:{$draft}) ja [tuo](cms:{$old})."]],
        ]);

        $notices = $this->cms('cms:impact', ['id' => $category])['notices'];
        $this->assertSame([['link_not_public', [$draft]], ['featured_not_public', [$draft]]], array_map(fn (array $notice) => [$notice['code'], $notice['ids']], $notices));
        $this->publish($category);

        $this->assertSame(['/artikkeli/a/nosto-2', '/artikkeli/nosto-1'], $this->listed('/artikkeli/a', 'featured'));
        $this->assertSame(['/artikkeli/a/uusi', '/artikkeli/a/keski', '/artikkeli/a/vanha'], $this->listed('/artikkeli/a', 'articles'));
        $public = app(PublicContent::class);
        $this->assertSame([null, '/artikkeli/a/vanha'], [$public->pathOf($draft), $public->pathOf($old)]);

        // A correction does not make an article new.
        $this->save($middle, ['title' => 'Korjattu']);
        $this->publish($middle);
        $this->assertSame('/artikkeli/a/uusi', $this->listed('/artikkeli/a', 'articles')[0]);

        $notice = $this->cms('cms:impact', ['id' => $second, 'operation' => 'unpublish'])['notices'][0];
        $this->assertSame(['referenced_by', [$category]], [$notice['code'], $notice['ids']]);
        $this->unpublish($second);
        $this->assertSame(['/artikkeli/nosto-1'], $this->listed('/artikkeli/a', 'featured'));
    }

    public function test_a_warm_sitemap_is_fresh_after_each_publication(): void
    {
        Cache::forever('contract-price-marker', 'kept');
        $before = $this->get('/sitemap.xml')->assertOk();
        $this->assertStringNotContainsString('/artikkeli', $before->getContent());
        $this->assertSame($before->getContent(), Cache::get(SitemapService::CACHE_KEY)['xml']);
        $cacheControl = $before->headers->get('Cache-Control');
        $this->assertStringContainsString('max-age=0', $cacheControl);
        $this->assertStringContainsString('must-revalidate', $cacheControl);
        $etag = ['If-None-Match' => $before->headers->get('ETag')];
        $this->get('/sitemap.xml', $etag)->assertStatus(304);

        $id = $this->create('article', $this->article());
        $this->get('/sitemap.xml', $etag)->assertStatus(304);
        // The publication deletes no cache entry, so the stale one is still there for the next read.
        $this->publish($id);
        $this->assertSame($before->getContent(), Cache::get(SitemapService::CACHE_KEY)['xml']);
        $entry = '#<loc>'.preg_quote(config('app.url'), '#').'/artikkeli/lammitys-talvella</loc>\s*<lastmod>2026-12-23</lastmod>#';
        $this->assertMatchesRegularExpression($entry, $this->get('/sitemap.xml', $etag)->assertOk()->getContent());

        // The date follows the publication, not the day of the build.
        Carbon::setTestNow('2027-01-02 10:00:00');
        Cache::forget(SitemapService::CACHE_KEY);
        $this->assertMatchesRegularExpression($entry, $this->get('/sitemap.xml')->getContent());

        $this->unpublish($id);
        $this->assertStringNotContainsString('/artikkeli', $this->get('/sitemap.xml')->getContent());
        $this->assertSame('kept', Cache::get('contract-price-marker'));
    }

    public function test_bundled_content_moves_with_its_category_and_a_fixed_path_stays(): void
    {
        $this->bundle('category-asuminen', 'category', ['current' => '/artikkeli/asuminen'], $this->category('asuminen'));
        $this->bundle('article-laulu', 'article', ['current' => '/artikkeli/asuminen/laulu', 'aliases' => ['/laulu']],
            $this->article(['slug' => 'laulu', 'primary_category_id' => 'category-asuminen']));
        $this->bundle('article-opas', 'article', ['current' => '/sahkosopimus/opas'],
            $this->article(['slug' => 'opas', 'primary_category_id' => 'category-asuminen']), '/sahkosopimus/opas');
        $this->get('/artikkeli/asuminen/laulu')->assertOk();
        $this->assertSame(['/artikkeli/asuminen/laulu', '/sahkosopimus/opas'], collect($this->listed('/artikkeli/asuminen', 'articles'))->sort()->values()->all());

        // Preview and publication agree, although the rows of the draft do not exist at the preview.
        $guide = $this->article(['slug' => 'muu', 'title' => 'Uusi opas', 'primary_category_id' => 'category-asuminen']);
        $this->cms('cms:save', $this->asAgent(['id' => 'article-opas', 'expected_version' => 1, 'document' => $guide]));
        $this->assertSame('/sahkosopimus/opas', $this->publish('article-opas')['path']);

        $this->save('category-asuminen', ['slug' => 'koti']);
        $impact = $this->cms('cms:impact', ['id' => 'category-asuminen']);
        $this->assertSame(['category-asuminen', 'article-laulu'], array_column($impact['changes'], 'id'));
        $this->assertSame(2, CmsContent::query()->count());
        $this->publish('category-asuminen');

        $public = app(PublicContent::class);
        $this->assertSame('/artikkeli/koti/laulu', $public->resolve('/laulu'));
        $this->assertSame('/artikkeli/koti/laulu', $public->resolve('/artikkeli/asuminen/laulu'));
        $this->assertSame('article-opas', $public->resolve('/sahkosopimus/opas')->id);
        $this->assertSame(1, CmsRevision::query()->where('content_id', 'article-laulu')->count());

        $this->unpublish('article-laulu');
        foreach (['/laulu', '/artikkeli/asuminen/laulu', '/artikkeli/koti/laulu'] as $path) {
            $this->assertNull($public->resolve($path));
        }
        $this->assertStringNotContainsString('laulu', $this->get('/sitemap.xml')->getContent());
        $this->assertStringContainsString('/sahkosopimus/opas</loc>', $this->get('/sitemap.xml')->getContent());
    }

    public function test_an_unstored_bundled_content_can_be_unpublished(): void
    {
        $this->bundle('article-laulu', 'article', ['current' => '/artikkeli/laulu'], $this->article(['slug' => 'laulu']));

        $this->unpublish('article-laulu');

        $this->get('/artikkeli/laulu')->assertNotFound();
        $history = $this->cms('cms:history', ['id' => 'article-laulu'])['entries'];
        $this->assertSame([['bundled', 1], ['published', 1], ['unpublished', 2]], array_map(fn (array $entry) => [$entry['type'], $entry['version']], $history));
    }

    public function test_a_review_takes_the_address_of_its_month_once(): void
    {
        config(['market_reviews.editions' => ['2026-11' => ['published_on' => '2026-12-05']]]);
        $review = fn (string $month) => $this->create('review', $this->reviewDocument($month, ['bundle_id' => $this->importBundle($month)]));

        $id = $review('2026-12');
        $this->assertSame('/markkinakatsaus/2026-12', $this->publish($id)['path']);
        $this->assertSame('path_conflict', $this->cmsError('cms:publish', $this->publishRequest($review('2026-12')))['code']);
        $error = $this->cmsError('cms:publish', $this->publishRequest($review('2026-11')));
        $this->assertSame(['path_conflict', ['month']], [$error['code'], array_keys($error['fields'])]);
    }

    public function test_a_candidate_that_is_no_longer_valid_is_blocked_with_its_fields(): void
    {
        $id = $this->create('article', $this->article());
        CmsRevision::query()->create([
            'content_id' => $id, 'number' => 2, 'version' => 1, 'kind' => 'save', 'actor' => [],
            'document' => $this->article(['retired_field' => 'x']),
        ]);

        $request = ['revision' => 2, 'impact_digest' => $this->cms('cms:impact', ['id' => $id, 'revision' => 2])['digest']] + $this->publishRequest($id);
        $error = $this->cmsError('cms:publish', $request);
        $this->assertSame(['validation_failed', ['retired_field']], [$error['code'], array_keys($error['fields'])]);

        // The publication itself takes the same revision argument as the preview.
        $request = ['revision' => 1, 'impact_digest' => $this->cms('cms:impact', ['id' => $id, 'revision' => 1])['digest']] + $request;
        $this->assertSame(1, $this->cms('cms:publish', $request)['revision']);
    }

    /** @param  array<string, mixed>  $overrides */
    private function publishedCategory(string $slug, array $overrides = []): string
    {
        $id = $this->create('category', $this->category($slug, $overrides));
        $this->publish($id);

        return $id;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function category(string $slug, array $overrides = []): array
    {
        return $overrides + ['title' => ucfirst($slug), 'slug' => $slug, 'seo_title' => $slug, 'seo_description' => $slug, 'blocks' => []];
    }

    /** @return array<string, mixed> */
    private function unpublish(string $id): array
    {
        return $this->cms('cms:unpublish', $this->publishRequest($id, 'unpublish'));
    }

    /** @return list<string> the links of one list on a page */
    private function listed(string $path, string $list): array
    {
        $document = new \DOMDocument;
        $document->loadHTML($this->get($path)->assertOk()->getContent(), LIBXML_NOERROR);

        return array_map(
            fn (\DOMNode $href) => $href->nodeValue,
            iterator_to_array((new \DOMXPath($document))->query("//ul[@data-list='{$list}']//a/@href"), false),
        );
    }

    /** @return array<string, string> path => what is public there */
    private function publicState(): array
    {
        return DB::table('cms_paths')->join('cms_contents', 'cms_contents.id', '=', 'content_id')
            ->orderBy('path')->get(['path', 'content_id', 'is_current', 'published_revision_id'])
            ->mapWithKeys(fn (object $row) => [$row->path => json_encode($row)])->all();
    }

    /**
     * @param  array{current: string, aliases?: list<string>}  $paths
     * @param  array<string, mixed>  $document
     */
    private function bundle(string $id, string $type, array $paths, array $document, ?string $fixedPath = null): void
    {
        File::put("{$this->bundledPath}/{$id}.json", json_encode(array_filter([
            'id' => $id, 'type' => $type, 'fixed_path' => $fixedPath, 'paths' => $paths,
            'published_at' => '2026-12-07T10:00:00Z', 'document' => $document,
        ])));
    }
}
