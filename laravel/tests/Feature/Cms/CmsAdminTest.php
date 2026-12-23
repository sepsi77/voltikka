<?php

namespace Tests\Feature\Cms;

use App\Filament\Cms\CmsLabels;
use App\Filament\Cms\DocumentState;
use App\Filament\Resources\CmsContents\Pages\CmsContentHistory;
use App\Filament\Resources\CmsContents\Pages\CreateCmsContent;
use App\Filament\Resources\CmsContents\Pages\EditCmsContent;
use App\Filament\Resources\CmsContents\Pages\ListCmsContents;
use App\Filament\Resources\CmsContents\Pages\PublishCmsContent;
use App\Models\Cms\CmsContent;
use App\Models\User;
use App\Services\Cms\Documents\DocumentSchema;
use App\Services\Cms\Documents\Field;
use App\Services\ContractCard\Enums\PricingBucket;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Concerns\RunsCmsCommands;
use Tests\TestCase;

/** Editing in the panel, next to an agent that uses the commands on the same contents. */
class CmsAdminTest extends TestCase
{
    use RefreshDatabase;
    use RunsCmsCommands;

    protected function setUp(): void
    {
        parent::setUp();
        config(['cms.bundled_path' => base_path('tests/Fixtures/cms-bundled')]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create(['name' => 'Seppo'])->forceFill(['is_admin' => true]));
    }

    public function test_only_an_administrator_opens_the_pages(): void
    {
        $id = $this->create('article', $this->article());
        $pages = ['', '/create/article', "/{$id}/edit", "/{$id}/history", "/{$id}/publish"];
        foreach ($pages as $page) {
            $this->get("/admin/cms-contents{$page}")->assertOk();
        }
        foreach (['/create/page', '/none/edit', '/none/history', '/none/publish', "/{$id}/delete"] as $missing) {
            $this->get("/admin/cms-contents{$missing}")->assertNotFound();
        }

        $this->actingAs(User::factory()->create());
        foreach ($pages as $page) {
            $this->get("/admin/cms-contents{$page}")->assertForbidden();
        }
        auth()->logout();
        foreach ($pages as $page) {
            $this->get("/admin/cms-contents{$page}")->assertRedirect('/admin/login');
        }
    }

    public function test_an_administrator_who_loses_the_role_cannot_save_in_an_open_page(): void
    {
        $id = $this->create('article', $this->article());
        $page = $this->edit($id);
        auth()->user()->forceFill(['is_admin' => false]);

        $page->call('save')->assertForbidden();
        $this->assertSame(1, $this->version($id));
    }

    public function test_the_list_finds_bundled_and_stored_content(): void
    {
        $this->create('article', $this->article(['title' => 'Kettu lämmittää']));
        $this->publish($this->create('category', ['title' => 'Asuminen', 'slug' => 'asuminen', 'seo_title' => 'A', 'seo_description' => 'A']));

        $titles = fn (Testable $list) => $list->instance()->getTableRecords()->map(fn (CmsContent $content) => $content->workingRevision->document['title'])->values()->all();
        $list = Livewire::test(ListCmsContents::class);
        $this->assertEqualsCanonicalizing(['Kettu lämmittää', 'Asuminen', 'Kannattaako pörssisähkö?'], $titles($list));
        $this->assertSame(['Kettu lämmittää'], $titles($list->searchTable('LÄMMITTÄÄ')));
        $this->assertSame(['Asuminen'], $titles($list->searchTable(null)->filterTable('type', 'category')));
        $this->assertSame([], $titles($list->filterTable('state', 'draft')));
    }

    public function test_an_administrator_edits_the_draft_of_an_agent_who_reads_and_publishes_it(): void
    {
        $id = $this->create('article', $this->article());

        $page = $this->edit($id)->set('data.title', 'Seppo muutti otsikon');
        [$intro, $tip] = array_keys($page->get('data.blocks'));
        $page->set("data.blocks.{$intro}.data.markdown", "Uusi **alku**.\n\nToinen kappale.")
            ->callAction(TestAction::make('add')->schemaComponent('blocks')->arguments(['block' => 'heading']));
        $heading = array_key_last($page->get('data.blocks'));
        $page->set("data.blocks.{$heading}.data.level", '2')
            ->set("data.blocks.{$heading}.data.text", 'Väliotsikko')
            ->set("data.blocks.{$heading}.data.anchor", 'valiotsikko')
            ->callAction(TestAction::make('reorder')->schemaComponent('blocks')->arguments(['items' => [$heading, $tip, $intro]]))
            ->callAction(TestAction::make('delete')->schemaComponent('blocks')->arguments(['item' => $tip]))
            ->call('save')->assertHasNoErrors()->assertSet('version', 2);

        $shown = $this->cms('cms:show', ['id' => $id]);
        $this->assertSame([2, 'Seppo muutti otsikon'], [$shown['version'], $shown['document']['title']]);
        $this->assertEquals(['type' => 'admin', 'name' => 'Seppo'], $shown['revision']['actor']);
        $newId = $shown['document']['blocks'][0]['id'];
        $this->assertMatchesRegularExpression('/\Aheading-[a-z0-9]{6}\z/', $newId);
        $this->assertSame([
            ['id' => $newId, 'type' => 'heading', 'level' => 2, 'text' => 'Väliotsikko', 'anchor' => 'valiotsikko'],
            ['id' => 'intro', 'type' => 'prose', 'markdown' => "Uusi **alku**.\n\nToinen kappale."],
        ], $shown['document']['blocks']);

        $this->publish($id);
        $this->get('/artikkeli/lammitys-talvella')->assertOk()->assertSee('Seppo muutti otsikon');
    }

    public function test_an_added_block_is_the_only_open_one(): void
    {
        $page = $this->edit($this->create('article', $this->article()));
        $this->assertSame([true, true], $this->closedBlocks($page));

        $page->callAction(TestAction::make('add')->schemaComponent('blocks')->arguments(['block' => 'heading']));
        $this->assertSame([true, true, false], $this->closedBlocks($page));
    }

    public function test_an_administrator_creates_each_type_and_a_second_click_makes_no_second_draft(): void
    {
        $page = Livewire::test(CreateCmsContent::class, ['type' => 'category']);
        foreach (['title' => 'Asuminen', 'slug' => 'asuminen', 'seo_title' => 'Asuminen', 'seo_description' => 'Asumisen artikkelit'] as $name => $value) {
            $page->set("data.{$name}", $value);
        }
        $page->call('save')->assertHasNoErrors()->assertRedirect();
        $page->call('save')->assertHasNoErrors();

        $found = $this->cms('cms:list', ['type' => 'category']);
        $this->assertSame([1, 'Asuminen', 'draft'], [$found['total'], $found['items'][0]['title'], $found['items'][0]['state']]);
        foreach (['article', 'review'] as $type) {
            Livewire::test(CreateCmsContent::class, ['type' => $type])->call('save')->assertHasErrors(['data.title', 'data.lead']);
        }
    }

    /** With every type, block and field of the schema, also those that somebody adds later. */
    public function test_the_form_holds_every_field_of_the_schema_without_a_change(): void
    {
        foreach (CmsContent::TYPES as $type) {
            $fields = DocumentSchema::fields($type);
            $allowed = $fields['blocks']->rules['allowed'];
            $document = array_map($this->sample(...), $fields);
            $document['blocks'] = array_map(
                fn (string $block) => ['id' => "b-{$block}", 'type' => $block, ...array_map($this->sample(...), DocumentSchema::blocks()[$block])],
                $allowed,
            );

            $page = Livewire::test(CreateCmsContent::class, ['type' => $type]);
            $page->instance()->form->fill(DocumentState::fromValues($fields, $document));
            // Sent back as the browser does, which also renders every block.
            $page->set('data', $page->instance()->data)->assertOk();

            $this->assertSame($allowed, array_column($page->get('data.blocks'), 'type'));
            $this->assertSame($document, DocumentState::toValues($fields, $page->get('data')), $type);
            // An empty form is an empty document: no group and no text appears by itself.
            $empty = DocumentState::toValues($fields, DocumentState::fromValues($fields, []));
            $this->assertSame([], array_filter($empty, fn (mixed $value) => $value !== []), $type);
        }
    }

    public function test_a_real_page_saves_unchanged(): void
    {
        config(['cms.bundled_path' => resource_path('cms/bundled')]);
        $items = $this->cms('cms:list')['items'];
        $this->assertNotSame([], $items);
        foreach ($items as ['id' => $id]) {
            $before = $this->cms('cms:show', ['id' => $id])['document'];
            $this->edit($id)->call('save')->assertHasNoErrors()->assertSet('version', 2);
            $this->assertSame($before, $this->cms('cms:show', ['id' => $id])['document'], $id);
        }
    }

    public function test_an_error_shows_at_its_block_and_the_text_stays(): void
    {
        $id = $this->create('article', $this->article(['blocks' => [
            ['id' => 'intro', 'type' => 'prose', 'markdown' => 'Alku.'],
            ['id' => 'hinnat', 'type' => 'table', 'headers' => ['Tyyppi', 'Hinta'], 'rows' => [['Pörssi', '700'], ['Kiinteä', '']], 'style' => 'plain'],
            ['id' => 'laulu', 'type' => 'lyrics', 'stanzas' => [['label' => 'A', 'lines' => ['Yksi', 'Kaksi']]]],
        ]]));

        $page = $this->edit($id);
        [$prose, $table, $lyrics] = array_keys($page->get('data.blocks'));
        [, $row] = array_keys($page->get("data.blocks.{$table}.data.rows"));
        $stanza = array_key_first($page->get("data.blocks.{$lyrics}.data.stanzas"));
        $this->assertSame("Kiinteä\n", $page->get("data.blocks.{$table}.data.rows.{$row}.value"));

        $page->set('data.slug', 'Väärä osoite')
            ->set("data.blocks.{$prose}.data.markdown", '<b>Ei HTML:ää</b>')
            ->set("data.blocks.{$table}.data.rows.{$row}.value", "Kiinteä\n[x](javascript:1)")
            ->set("data.blocks.{$lyrics}.data.stanzas.{$stanza}.label", '')
            ->call('save');

        $page->assertHasErrors([
            'data.slug',
            "data.blocks.{$prose}.data.markdown",
            "data.blocks.{$table}.data.rows.{$row}.value",
            "data.blocks.{$lyrics}.data.stanzas.{$stanza}.label",
        ])->assertSee('Kohta 2: ')->assertSee('Sisältö › lohko 2 (Taulukko) › Rivit › kohta 2');
        $this->assertSame('<b>Ei HTML:ää</b>', $page->get("data.blocks.{$prose}.data.markdown"));
        $this->assertSame(1, $this->version($id));

        // An error between the parts of a table has the row as its place.
        $page->set('data.slug', 'hinnat')
            ->set("data.blocks.{$prose}.data.markdown", 'Teksti.')
            ->set("data.blocks.{$table}.data.rows.{$row}.value", 'Vain yksi solu')
            ->set("data.blocks.{$lyrics}.data.stanzas.{$stanza}.label", 'B')
            ->call('save')
            ->assertHasErrors(["data.blocks.{$table}.data.rows.{$row}.value"])
            ->assertHasNoErrors(['data.slug', "data.blocks.{$prose}.data.markdown"]);
    }

    public function test_an_error_without_a_field_shows_at_the_list_of_blocks(): void
    {
        $fields = DocumentSchema::fields('article');
        $state = ['blocks' => ['a' => ['type' => 'prose', 'data' => []], 'b' => ['type' => 'widget', 'data' => []]]];

        $this->assertSame(
            ['path' => 'blocks', 'where' => 'Sisältö › lohko 2 (Ajantasainen osio)', 'item' => 'lohko 2 (Ajantasainen osio)'],
            DocumentState::place($fields, $state, 'blocks[1].id'),
        );
        $this->assertSame('blocks.b.data.widget', DocumentState::place($fields, $state, 'blocks[1].widget')['path']);
        $this->assertSame(
            ['path' => 'secondary_category_ids', 'where' => 'Muut kategoriat › kohta 2', 'item' => 'kohta 2'],
            DocumentState::place($fields, ['secondary_category_ids' => ['x', 'x']], 'secondary_category_ids[1]'),
        );
        $this->assertSame('social_image.alt', DocumentState::place($fields, [], 'social_image.alt')['path']);
    }

    public function test_a_stale_form_keeps_the_text_and_overwrites_nothing(): void
    {
        $id = $this->create('article', $this->article());
        $page = $this->edit($id)->set('data.title', 'Sepon otsikko');
        $this->save($id, ['title' => 'Agentin otsikko']);

        $page->call('save')
            ->assertSet('conflictVersion', 2)
            ->assertSet('data.title', 'Sepon otsikko')
            ->assertSee('Sisältö muuttui, kun lomake oli auki')
            ->assertSee("/admin/cms-contents/{$id}/history?from=1&amp;to=working", false);
        $this->assertSame('Agentin otsikko', $this->cms('cms:show', ['id' => $id])['document']['title']);

        // To continue with the own text is a separate, confirmed step. It accepts only the version of the message.
        $page->call('keepMine')->assertSet('conflictVersion', null);
        $this->save($id, ['title' => 'Agentti taas']);
        $page->call('save')->assertSet('conflictVersion', 3);
        $page->call('keepMine')->call('save')->assertHasNoErrors()->assertSet('conflictVersion', null)->assertSet('version', 4);
        $this->assertSame('Sepon otsikko', $this->cms('cms:show', ['id' => $id])['document']['title']);

        $this->save($id, ['title' => 'Agentin viimeinen']);
        $page->set('data.title', 'Hylättävä')->call('save')->assertSet('conflictVersion', 5)
            ->call('takeLatest')->assertSet('data.title', 'Agentin viimeinen')->assertSet('version', 5)->assertSet('conflictVersion', null);
    }

    public function test_a_publication_without_a_save_is_no_other_person_who_saved(): void
    {
        $id = $this->create('article', $this->article());
        $page = $this->edit($id)->set('data.title', 'Oma otsikko');
        $history = Livewire::test(CmsContentHistory::class, ['record' => $id]);
        $this->publish($id);

        $page->call('save')->assertSet('conflictVersion', 2)->assertSet('data.title', 'Oma otsikko')
            ->assertSee('Tallessa oleva sisältö tai sen julkaisutila on muuttunut')
            ->assertNotified('Ei tallennettu: sisältö muuttui sillä välin');
        // The number of the lock is not the number of a revision: revision 1 is still the newest.
        $page->assertSee('versio 1')->assertDontSee('versio 2');

        $this->save($id, ['title' => 'Toinen']);
        $history->callAction(TestAction::make('restore')->table('1-save'))->assertNotified(
            Notification::make()->danger()->persistent()->title('Versiota ei palautettu')
                ->body('Sisältö tai sen julkaisutila muuttui, kun tämä sivu oli auki. Historia on nyt ajan tasalla: tarkista se ja yritä uudelleen.'),
        );
    }

    public function test_the_names_of_the_pricing_types_are_those_of_the_public_filter(): void
    {
        $filter = file_get_contents(resource_path('views/partials/pricing-bucket-pills.blade.php'));
        foreach (PricingBucket::cases() as $bucket) {
            $this->assertStringContainsString("'label' => '".CmsLabels::option($bucket->value)."'", $filter);
        }
    }

    public function test_the_history_compares_and_restores(): void
    {
        $id = $this->create('article', $this->article());
        $this->publish($id);
        $this->save($id, ['title' => 'Toinen otsikko', 'blocks' => [
            ['id' => 'tip', 'type' => 'callout', 'style' => 'advice', 'title' => 'Vertaa heti.'],
            ['id' => 'loppu', 'type' => 'prose', 'markdown' => 'Uusi loppu.'],
        ]]);

        $history = Livewire::test(CmsContentHistory::class, ['record' => $id]);
        $this->assertSame(['3-save', '2-published', '1-save'], $history->instance()->getTableRecords()->keys()->all());
        $history->assertSee('Julkaisu')->assertSee('VOL-62')
            ->assertSet('compare', ['from' => 1, 'to' => 2])
            ->assertSeeInOrder(['Lämmitys talvella', 'Toinen otsikko', 'Nosto · tip › Otsikko', 'Vertaa ensin.', 'Vertaa heti.', 'Lisätty lohko 2: Teksti · loppu', 'Poistettu lohko 1: Teksti · intro']);
        $history->set('compare.from', '2')->assertSee('Versioissa ei ole eroja.');

        // Somebody saves while the page is open: the restore stops, then works from the new state.
        $this->save($id, ['title' => 'Kolmas']);
        $restore = TestAction::make('restore')->table('1-save');
        $history->callAction($restore)->assertNoRedirect();
        $this->assertSame('Kolmas', $this->cms('cms:show', ['id' => $id])['document']['title']);
        $history->callAction($restore)->assertRedirect("/admin/cms-contents/{$id}/edit");

        $shown = $this->cms('cms:show', ['id' => $id]);
        $this->assertSame(['Lämmitys talvella', 'restore', 1, 'Seppo'], [
            $shown['document']['title'], $shown['revision']['kind'], $shown['revision']['restored_from'], $shown['revision']['actor']['name'],
        ]);
        $this->assertSame(1, $shown['published_revision']);
    }

    public function test_publication_shows_its_impact_and_needs_the_confirmation_of_it(): void
    {
        $category = $this->create('category', ['title' => 'Asuminen', 'slug' => 'asuminen', 'seo_title' => 'A', 'seo_description' => 'A']);
        $id = $this->create('article', $this->article(['primary_category_id' => $category]));

        $blocked = $this->publicationPage($id, 'publish')
            ->assertSee('Esteet')->assertSee("/admin/cms-contents/{$category}/edit", false)
            ->assertActionDisabled(TestAction::make('confirm')->schemaComponent(schema: 'content'));
        $blocked->call('confirm')->assertNoRedirect();
        $this->get('/artikkeli/asuminen/lammitys-talvella')->assertNotFound();

        $this->publicationPage($category, 'publish')->call('confirm')->assertRedirect("/admin/cms-contents/{$category}/edit");
        // A move of the category reaches the article, and the page shows it before the confirmation.
        $this->publicationPage($id, 'publish')->assertSee('/artikkeli/asuminen/lammitys-talvella')->call('confirm')->assertRedirect();
        $this->save($category, ['slug' => 'koti']);
        $move = $this->publicationPage($category, 'publish')->assertSeeInOrder([
            '/artikkeli/koti', 'Lämmitys talvella', 'Osoite muuttuu', '/artikkeli/asuminen/lammitys-talvella', '/artikkeli/koti/lammitys-talvella',
        ]);

        // The article changes while the page is open: nothing moves until the person confirms what is true now.
        $this->save($id, ['title' => 'Muu']);
        $move->call('confirm')->assertNoRedirect()->assertSee('Mitään ei muutettu');
        $this->get('/artikkeli/koti')->assertNotFound();
        $move->call('confirm')->assertRedirect();
        $this->get('/artikkeli/asuminen/lammitys-talvella')->assertRedirect('/artikkeli/koti/lammitys-talvella');

        $event = collect($this->cms('cms:history', ['id' => $category])['entries'])->last();
        $this->assertSame('published', $event['type']);
        $this->assertEquals(['type' => 'admin', 'name' => 'Seppo'], $event['actor']);

        $this->publicationPage($category, 'unpublish')->assertSee('Esteet');
        $this->publicationPage($id, 'unpublish')->assertDontSee('Esteet')->call('confirm')->assertRedirect();
        $this->get('/artikkeli/koti/lammitys-talvella')->assertNotFound();
    }

    public function test_an_earlier_revision_is_published_from_the_history(): void
    {
        $id = $this->create('article', $this->article(['title' => 'Ensimmäinen']));
        $this->save($id, ['title' => 'Toinen']);

        $this->get("/admin/cms-contents/{$id}/publish?revision=9")->assertNotFound();
        Livewire::withQueryParams(['revision' => 1])->test(PublishCmsContent::class, ['record' => $id, 'operation' => 'publish'])
            ->tap(fn (Testable $page) => $this->assertSame('Ensimmäinen · versio 1', $page->instance()->getSubheading()))
            ->assertSee('Ensimmäinen · versio 1')->assertDontSee('Toinen')->call('confirm')->assertRedirect();
        $this->get('/artikkeli/lammitys-talvella')->assertSee('Ensimmäinen')->assertDontSee('Toinen');

        // Unpublishing removes revision 1, whatever the newest title is.
        $this->publicationPage($id, 'unpublish')->assertSee('Ensimmäinen · versio 1')->assertDontSee('Toinen');
        // Nothing is left to remove: the page names the content itself.
        $this->publicationPage($id, 'unpublish')->call('confirm')->assertRedirect();
        $this->publicationPage($id, 'unpublish')->assertSee('Esteet')->assertSee('Toinen');
    }

    public function test_the_heading_names_the_same_revision_after_a_conflict(): void
    {
        $id = $this->create('article', $this->article(['title' => 'Ensimmäinen']));
        $publish = $this->publicationPage($id, 'publish')->assertSee('Ensimmäinen · versio 1');
        $this->save($id, ['title' => 'Toinen']);
        $publish->call('confirm')->assertNoRedirect()->assertSee('Mitään ei muutettu')
            ->assertSee('Ensimmäinen · versio 1')->assertDontSee('Toinen')
            ->call('confirm')->assertRedirect();

        // Another revision becomes public while the page is open: that one would now be removed.
        $unpublish = $this->publicationPage($id, 'unpublish')->assertSee('Ensimmäinen · versio 1');
        $this->publish($id);
        $this->save($id, ['title' => 'Kolmas']);
        $unpublish->call('confirm')->assertNoRedirect()->assertSee('Toinen · versio 2')->assertDontSee('Kolmas');
    }

    private function edit(string $id): Testable
    {
        return Livewire::test(EditCmsContent::class, ['record' => $id]);
    }

    /** @return list<bool> */
    private function closedBlocks(Testable $page): array
    {
        $blocks = $page->instance()->getSchema('form')->getFlatComponents(withHidden: true)['blocks'];

        return array_values(array_map($blocks->isCollapsed(...), $blocks->getItems()));
    }

    private function publicationPage(string $id, string $operation): Testable
    {
        return Livewire::test(PublishCmsContent::class, ['record' => $id, 'operation' => $operation]);
    }

    /** A value of the right kind for any field. */
    private function sample(Field $field): mixed
    {
        return match ($field->type) {
            'text' => 'Teksti "lainaus" ja äö',
            'inline_markdown' => '**Teksti** ja [linkki](/spot-price)',
            'markdown' => "Kappale.\n\n- yksi\n- kaksi",
            'date' => '2026-12-01',
            'enum' => $field->rules['values'][0],
            'integer' => $field->rules['min'],
            'boolean' => true,
            'object' => array_map($this->sample(...), $field->rules['fields']),
            'list' => array_fill(0, 2, $this->sample($field->rules['items'])),
            'blocks' => [],
            default => 'arvo-1',
        };
    }
}
