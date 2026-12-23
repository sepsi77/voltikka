<?php

namespace Tests\Feature\Cms;

use App\Console\Commands\Cms\CmsCommand;
use App\Models\Cms\CmsContent;
use App\Models\Cms\CmsEvent;
use App\Models\Cms\CmsRevision;
use App\Services\Cms\Actions\CreateContent;
use App\Services\Cms\Actions\SaveContent;
use App\Services\Cms\Actor;
use App\Services\Cms\ContentRepository;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use LogicException;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\Concerns\RunsCmsCommands;
use Tests\TestCase;

class CmsRevisionCommandsTest extends TestCase
{
    use RefreshDatabase;
    use RunsCmsCommands;

    protected function setUp(): void
    {
        parent::setUp();
        // One second for every step: the order of the history must not depend on the clock.
        Carbon::setTestNow('2026-12-23 10:00:00');
        config(['cms.bundled_path' => base_path('tests/Fixtures/cms-bundled')]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_an_agent_saves_twice_compares_and_restores_with_attribution(): void
    {
        $created = $this->cms('cms:save', $this->asAgent(['type' => 'article', 'document' => $this->article()]));
        $this->assertSame([1, 1, false], [$created['version'], $created['revision'], $created['repeated']]);

        $second = $this->article(['title' => 'Uusi otsikko']);
        array_unshift($second['blocks'], ['id' => 'new', 'type' => 'prose', 'markdown' => 'Uusi alku.']);
        $second['blocks'][1]['markdown'] = 'Muokattu kappale.';
        $saved = $this->cms('cms:save', $this->asAgent(
            ['id' => $created['id'], 'expected_version' => 1, 'document' => $second], 'Codex',
        ));
        $this->assertSame([2, 2], [$saved['version'], $saved['revision']]);

        $diff = $this->cms('cms:compare', ['id' => $created['id'], 'from' => 1, 'to' => 'working']);
        $this->assertSame([['field' => 'title', 'before' => 'Lämmitys talvella', 'after' => 'Uusi otsikko']], $diff['fields']);
        $this->assertSame([['id' => 'new', 'index' => 0, 'block' => $second['blocks'][0]]], $diff['blocks']['added']);
        $this->assertSame([], $diff['blocks']['removed']);
        $this->assertSame([], $diff['blocks']['moved']);
        $this->assertSame([['id' => 'intro', 'type' => 'prose', 'fields' => [
            ['field' => 'markdown', 'before' => 'Ensimmäinen kappale.', 'after' => 'Muokattu kappale.'],
        ]]], $diff['blocks']['changed']);

        $restored = $this->cms('cms:restore', $this->asAgent(['id' => $created['id'], 'revision' => 1, 'expected_version' => 2]));
        $this->assertSame([3, 3], [$restored['version'], $restored['revision']]);
        $shown = $this->cms('cms:show', ['id' => $created['id']]);
        $this->assertSame(['draft', 3, null], [$shown['state'], $shown['working_revision'], $shown['path']]);
        $this->assertSame($this->cms('cms:show', ['id' => $created['id'], 'revision' => 1])['document'], $shown['document']);
        $this->assertSame('Uusi otsikko', $this->cms('cms:show', ['id' => $created['id'], 'revision' => 2])['document']['title']);

        $history = $this->cms('cms:history', ['id' => $created['id']])['entries'];
        $this->assertSame(['save', 'save', 'restore'], array_column($history, 'type'));
        $this->assertSame([null, null, 1], array_column($history, 'restored_from'));
        // Not assertSame: MySQL reorders the keys of a JSON column.
        $this->assertEquals(
            ['type' => 'agent', 'name' => 'Codex', 'session' => 'session-1', 'assignment' => 'VOL-62'],
            $history[1]['actor'],
        );
        $this->assertSame('2026-12-23T10:00:00Z', $history[1]['at']);
    }

    public function test_compare_reports_only_the_block_that_moved(): void
    {
        $blocks = array_map(fn (string $id) => ['id' => $id, 'type' => 'prose', 'markdown' => $id], ['a', 'b', 'c', 'd']);
        $id = $this->cms('cms:save', $this->asAgent(['type' => 'article', 'document' => $this->article(['blocks' => $blocks])]))['id'];
        $this->cms('cms:save', $this->asAgent(['id' => $id, 'expected_version' => 1, 'document' => $this->article(
            ['blocks' => [$blocks[3], $blocks[0], $blocks[2]]],
        )]));

        $diff = $this->cms('cms:compare', ['id' => $id, 'from' => 1, 'to' => 2])['blocks'];

        $this->assertSame([['id' => 'd', 'from' => 3, 'to' => 0]], $diff['moved']);
        $this->assertSame(['b'], array_column($diff['removed'], 'id'));
        $this->assertSame([], $diff['changed']);
    }

    public function test_a_stale_writer_gets_the_current_version_and_changes_nothing(): void
    {
        $id = $this->cms('cms:save', $this->asAgent(['type' => 'article', 'document' => $this->article()]))['id'];
        $save = fn (string $title) => $this->asAgent(
            ['id' => $id, 'expected_version' => 1, 'document' => $this->article(['title' => $title])],
        );
        $this->cms('cms:save', $save('Ensimmäinen'));

        foreach ([['cms:save', $save('Toinen')], ['cms:restore', $this->asAgent(['id' => $id, 'revision' => 1, 'expected_version' => 1])]] as [$command, $request]) {
            $error = $this->cmsError($command, $request);
            $this->assertSame('version_conflict', $error['code']);
            $this->assertSame(['current_version' => 2], $error['details']);
        }

        $this->assertSame('Ensimmäinen', $this->cms('cms:show', ['id' => $id])['title']);
        $this->assertSame(2, CmsRevision::query()->count());
    }

    public function test_a_repeated_create_returns_the_first_result(): void
    {
        $request = $this->asAgent(['type' => 'article', 'request_id' => 'job-7', 'document' => $this->article()]);
        $first = $this->cms('cms:save', $request);
        $this->cms('cms:save', $this->asAgent(
            ['id' => $first['id'], 'expected_version' => 1, 'document' => $this->article(['title' => 'Toisen muutos'])],
        ));

        // Version 1 again, not 2: the caller has not seen the later change.
        $this->assertSame([...$first, 'repeated' => true], $this->cms('cms:save', $request));
        $this->assertSame(1, CmsContent::query()->count());

        foreach ([['document' => $this->article(['title' => 'Muu'])], ['type' => 'category']] as $other) {
            $error = $this->cmsError('cms:save', $other + $request);
            $this->assertSame(['request_id'], array_keys($error['fields']));
        }
    }

    public function test_a_retry_is_the_same_request_whatever_the_library_and_the_key_order_say(): void
    {
        ob_start();
        imagepng(imagecreatetruecolor(20, 10));
        $asset = $this->cms('cms:media-upload', $this->asAgent(['file' => base64_encode((string) ob_get_clean()), 'title' => 'Kuva', 'alt' => 'Vanha']))['id'];
        $document = $this->article(['blocks' => [['id' => 'kuva', 'type' => 'image', 'asset_id' => $asset], ['id' => 'loppu', 'type' => 'prose', 'markdown' => 'Loppu.']]]);
        $request = $this->asAgent(['type' => 'article', 'request_id' => 'job-8', 'document' => $document]);
        $first = $this->cms('cms:save', $request);
        // The first save copied the default alt text, which is another one now.
        $this->cms('cms:media-update', $this->asAgent(['id' => $asset, 'expected_version' => 1, 'title' => 'Kuva', 'alt' => 'Uusi']));

        $this->assertSame([...$first, 'repeated' => true], $this->cms('cms:save', $request));
        $reordered = array_reverse(['blocks' => array_map(fn (array $block) => array_reverse($block, true), $document['blocks'])] + $document, true);
        $this->assertSame([...$first, 'repeated' => true], $this->cms('cms:save', ['document' => $reordered] + $request));
        $this->assertSame('Vanha', $this->cms('cms:show', ['id' => $first['id']])['document']['blocks'][0]['alt']);

        // The order of a list is content.
        $moved = ['blocks' => array_reverse($document['blocks'])] + $document;
        $this->assertSame(['request_id'], array_keys($this->cmsError('cms:save', ['document' => $moved] + $request)['fields']));
        $this->assertSame(1, CmsContent::query()->count());
    }

    public function test_the_case_of_a_request_id_does_not_make_a_second_draft(): void
    {
        $request = $this->asAgent(['type' => 'article', 'request_id' => 'Job-9', 'document' => $this->article()]);
        $this->assertSame(['request_id'], array_keys($this->cmsError('cms:save', $request)['fields']));

        // The panel sends an id with a ULID, which has capitals.
        $create = fn (string $id) => app(CreateContent::class)->handle('article', $this->article(), Actor::admin('Ylläpito'), $id);
        $first = $create('admin-01ABC');
        $this->assertSame([false, true, $first->content->id], [$first->repeated, ($again = $create('admin-01abc'))->repeated, $again->content->id]);
    }

    public function test_bundled_content_is_readable_without_rows(): void
    {
        $shown = $this->cms('cms:show', ['id' => 'article-guide', 'revision' => 'published']);

        $this->assertSame(['published', 1, false], [$shown['state'], $shown['version'], $shown['has_unpublished_changes']]);
        $this->assertSame(['/sahkosopimus/opas', ['/vanha-opas']], [$shown['path'], $shown['aliases']]);
        $this->assertSame(['article-guide'], array_column($this->cms('cms:list', ['state' => 'published'])['items'], 'id'));
        $this->assertSame(['bundled', 'published'], array_column($this->cms('cms:history', ['id' => 'article-guide'])['entries'], 'type'));
        $this->assertSame('article-guide', app(ContentRepository::class)->pathOwner('/vanha-opas'));
        $this->assertSame(0, CmsContent::query()->count());
    }

    public function test_the_first_write_stores_the_bundled_content_and_leaves_the_live_version_alone(): void
    {
        $before = $this->cms('cms:show', ['id' => 'article-guide']);
        $document = $before['document'];
        $document['blocks'][0]['markdown'] = 'Uusi teksti.';
        $this->cms('cms:save', $this->asAgent(['id' => 'article-guide', 'expected_version' => 1, 'document' => $document]));

        $after = $this->cms('cms:show', ['id' => 'article-guide', 'revision' => 'published']);
        $this->assertSame($before['document'], $after['document']);
        $this->assertSame(['published', true, 2, 2, 1], [
            $after['state'], $after['has_unpublished_changes'], $after['version'], $after['working_revision'], $after['published_revision'],
        ]);
        foreach (['path', 'aliases', 'fixed_path', 'first_published_at', 'published_at'] as $unchanged) {
            $this->assertSame($before[$unchanged], $after[$unchanged]);
        }
        $history = $this->cms('cms:history', ['id' => 'article-guide'])['entries'];
        $this->assertSame(['bundled', 'published', 'save'], array_column($history, 'type'));
        $this->assertSame('2026-01-31T10:00:00Z', $history[1]['at']);
        $this->assertSame('article-guide', app(ContentRepository::class)->pathOwner('/vanha-opas'));

        // Restore changes the working revision only.
        $this->cms('cms:restore', $this->asAgent(['id' => 'article-guide', 'revision' => 1, 'expected_version' => 2]));
        $restored = $this->cms('cms:show', ['id' => 'article-guide']);
        $this->assertSame([3, 1, '/sahkosopimus/opas'], [$restored['working_revision'], $restored['published_revision'], $restored['path']]);
        $this->assertSame(1, CmsEvent::query()->count());
    }

    public function test_a_stored_content_never_falls_back_to_its_bundled_file(): void
    {
        $document = $this->cms('cms:show', ['id' => 'article-guide'])['document'];
        $this->cms('cms:save', $this->asAgent(['id' => 'article-guide', 'expected_version' => 1, 'document' => $document]));
        CmsContent::query()->whereKey('article-guide')->update(['published_revision_id' => null, 'published_at' => null]);

        $this->assertSame('unpublished', $this->cms('cms:show', ['id' => 'article-guide'])['state']);
        $this->assertSame('not_found', $this->cmsError('cms:show', ['id' => 'article-guide', 'revision' => 'published'])['code']);
        $this->assertSame([], $this->cms('cms:list', ['state' => 'published'])['items']);
        $this->assertSame(1, $this->cms('cms:list')['total']);
    }

    public function test_a_refused_write_to_bundled_content_stores_nothing(): void
    {
        $document = $this->cms('cms:show', ['id' => 'article-guide'])['document'];
        $stale = $this->asAgent(['id' => 'article-guide', 'expected_version' => 2, 'document' => $document]);
        $invalid = $this->asAgent(['id' => 'article-guide', 'expected_version' => 1, 'document' => ['title' => ''] + $document]);

        $this->assertSame('version_conflict', $this->cmsError('cms:save', $stale)['code']);
        $this->assertSame(['title'], array_keys($this->cmsError('cms:save', $invalid)['fields']));
        $this->assertSame(0, CmsContent::query()->count() + CmsRevision::query()->count());
    }

    public function test_a_restore_of_a_document_that_is_no_longer_valid_changes_nothing(): void
    {
        $id = $this->cms('cms:save', $this->asAgent(['type' => 'article', 'document' => $this->article()]))['id'];
        CmsRevision::query()->create([
            'content_id' => $id, 'number' => 2, 'version' => 1, 'kind' => 'save', 'actor' => [],
            'document' => $this->article(['retired_field' => 'x']),
        ]);

        $error = $this->cmsError('cms:restore', $this->asAgent(['id' => $id, 'revision' => 2, 'expected_version' => 1]));

        $this->assertSame(['retired_field' => 'Unknown field.'], $error['fields']);
        $this->assertSame([1, 1], [$this->cms('cms:show', ['id' => $id])['version'], $this->cms('cms:show', ['id' => $id])['working_revision']]);
    }

    public function test_list_filters_by_type_state_and_text(): void
    {
        $this->cms('cms:save', $this->asAgent(['type' => 'article', 'document' => $this->article()]));
        $this->cms('cms:save', $this->asAgent(['type' => 'category', 'document' => [
            'title' => 'Asuminen', 'slug' => 'asuminen', 'seo_title' => 'Asuminen', 'seo_description' => 'Asumisen sähkö.',
        ]]));
        $slugs = fn (array $request) => array_column($this->cms('cms:list', $request)['items'], 'slug');

        $this->assertSame(['asuminen'], $slugs(['type' => 'category']));
        $this->assertSame(['opas'], $slugs(['state' => 'published']));
        $this->assertSame(['lammitys-talvella'], $slugs(['query' => 'ENSIMMÄINEN kappale']));
        $this->assertSame(['opas'], $slugs(['query' => 'Alkuperäinen']));
        $this->assertSame([], $slugs(['query' => 'callout']), 'A block type is not text.');
        $limited = $this->cms('cms:list', ['limit' => 1]);
        $this->assertSame([3, 1], [$limited['total'], count($limited['items'])]);
    }

    public function test_a_write_names_its_actor_and_environment(): void
    {
        $request = ['type' => 'article', 'document' => $this->article()];

        $this->assertSame(['actor', 'environment'], array_keys($this->cmsError('cms:save', $request)['fields']));
        $blankSession = ['actor' => ['name' => 'Claude', 'session' => ' ', 'assignment' => 'VOL-62']] + $this->asAgent($request);
        $this->assertSame(['actor.session'], array_keys($this->cmsError('cms:save', $blankSession)['fields']));
        $error = $this->cmsError('cms:save', ['environment' => 'production'] + $this->asAgent($request));
        $this->assertSame('environment_mismatch', $error['code']);
        $this->assertSame(0, CmsContent::query()->count());
    }

    public function test_a_public_change_needs_the_publish_authority(): void
    {
        $this->app->make(Kernel::class)->registerCommand(new class extends CmsCommand
        {
            public const ACCESS = self::PUBLISH;

            protected $signature = 'cms:test-publish';

            protected function fields(): array
            {
                return [];
            }

            protected function perform(array $request): array
            {
                return ['actor' => $this->actor($request)->name];
            }
        });

        $this->assertSame('authority_required', $this->cmsError('cms:test-publish', $this->asAgent([]))['code']);
        $this->assertSame('authority_required', $this->cmsError('cms:test-publish', $this->asAgent(['authority' => 'draft']))['code']);
        $this->assertSame(['actor' => 'Claude'], $this->cms('cms:test-publish', $this->asAgent(['authority' => 'publish'])));
        // A private write does not take the declaration, so an agent cannot send it by habit.
        $error = $this->cmsError('cms:save', $this->asAgent(['authority' => 'publish', 'type' => 'article', 'document' => $this->article()]));
        $this->assertSame(['authority' => 'Unknown field.'], $error['fields']);
    }

    public function test_every_failure_is_one_json_object(): void
    {
        $this->assertSame('invalid_request', $this->cmsError('cms:show', '{"id": ')['code']);
        $this->assertSame('invalid_request', $this->cmsError('cms:show', '["article-guide"]')['code']);
        $this->assertSame(['id' => 'Is required.'], $this->cmsError('cms:show', '')['fields']);
        $this->assertSame('not_found', $this->cmsError('cms:show', ['id' => 'missing'])['code']);
        $this->assertSame('not_found', $this->cmsError('cms:show', ['id' => 'article-guide', 'revision' => 9])['code']);

        $this->app->bind(ContentRepository::class, fn () => throw new RuntimeException('password=secret'));
        $error = $this->cmsError('cms:show', ['id' => 'article-guide']);
        $this->assertSame('internal_error', $error['code']);
        $this->assertStringNotContainsString('secret', json_encode($error));
    }

    public function test_the_command_reads_the_real_stdin_and_exits_with_the_result(): void
    {
        $run = function (string $stdin): Process {
            $process = new Process([PHP_BINARY, 'artisan', 'cms:schema'], base_path(), input: $stdin, timeout: 60);
            $process->run();

            return $process;
        };

        $schema = $run('{}');
        $this->assertSame(0, $schema->getExitCode());
        $this->assertSame('write', json_decode($schema->getOutput(), true)['data']['commands']['cms:save']['access']);
        $refused = $run('{"verbose": true}');
        $this->assertSame(1, $refused->getExitCode());
        $this->assertSame(['verbose' => 'Unknown field.'], json_decode($refused->getOutput(), true)['error']['fields']);
    }

    public function test_every_mutation_locks_the_state_row_before_any_other_read(): void
    {
        $id = $this->cms('cms:save', $this->asAgent(['type' => 'article', 'document' => $this->article()]))['id'];
        $statements = [];
        Event::listen(TransactionBeginning::class, function () use (&$statements) {
            $statements = [];
        });
        DB::listen(function (QueryExecuted $query) use (&$statements) {
            $statements[] = $query->sql;
        });

        app(SaveContent::class)->handle($id, $this->article(['title' => 'Uusi']), 1, Actor::admin('Ylläpito'));

        $this->assertMatchesRegularExpression('/from ["`]cms_state["`]/', $statements[0]);
        $this->assertSame(1, DB::table('cms_state')->count());
    }

    public function test_revisions_and_events_cannot_change(): void
    {
        $document = $this->cms('cms:show', ['id' => 'article-guide'])['document'];
        $this->cms('cms:save', $this->asAgent(['id' => 'article-guide', 'expected_version' => 1, 'document' => $document]));

        foreach ([CmsRevision::query()->first(), CmsEvent::query()->first()] as $row) {
            foreach ([fn () => $row->forceFill(['actor' => []])->saveQuietly(), fn () => $row->deleteQuietly()] as $change) {
                try {
                    $change();
                    $this->fail($row::class.' changed.');
                } catch (LogicException) {
                    $this->addToAssertionCount(1);
                }
            }
        }
        $this->expectException(LogicException::class);
        CmsContent::query()->first()->delete();
    }
}
