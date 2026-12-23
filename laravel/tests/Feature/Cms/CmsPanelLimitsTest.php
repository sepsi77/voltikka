<?php

namespace Tests\Feature\Cms;

use App\Filament\Resources\CmsContents\Pages\EditCmsContent;
use App\Models\Cms\CmsReviewBundle;
use App\Models\User;
use App\Services\Cms\CmsException;
use App\Services\Cms\Media\ImageProcessor;
use App\Services\Cms\Reviews\BundleValidator;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\Concerns\BuildsReviewBundles;
use Tests\Concerns\RunsCmsCommands;
use Tests\TestCase;

/** What the admin panel takes: the size of a form, of a Livewire request and of an uploaded file. */
class CmsPanelLimitsTest extends TestCase
{
    use BuildsReviewBundles;
    use RefreshDatabase;
    use RunsCmsCommands;

    protected function setUp(): void
    {
        parent::setUp();
        config(['cms.bundled_path' => base_path('tests/Fixtures/cms-bundled')]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create(['name' => 'Seppo'])->forceFill(['is_admin' => true]));
    }

    public function test_a_document_with_more_entries_than_the_form_shows_is_not_opened_in_it(): void
    {
        $table = fn (int $number) => ['id' => "t{$number}", 'type' => 'table', 'style' => 'plain', 'headers' => ['A'], 'rows' => array_fill(0, 90, ['7'])];
        // A table of 90 rows is 188 entries: the block and its data, five fields, and two for each row.
        $id = $this->create('article', $this->article(['blocks' => array_map($table, range(1, 5))]));
        Livewire::test(EditCmsContent::class, ['record' => $id])->assertSet('excessEntries', 0)->assertSee('Tallenna')
            ->tap(fn () => $this->save($id, ['blocks' => array_map($table, range(1, 6))]))
            ->call('takeLatest')->assertSet('excessEntries', fn (int $entries) => $entries > 1000)
            ->assertSee('Sisältö on liian suuri lomakkeelle')
            ->call('save');

        $this->assertSame(2, $this->cms('cms:show', ['id' => $id])['version']);
        $this->get("/admin/cms-contents/{$id}/edit")->assertOk()->assertSee('cms:save')->assertDontSee('Lisää lohko')->assertSee('Esikatsele tallennettu');
    }

    public function test_the_largest_document_of_text_is_saved_and_a_request_above_the_limit_is_refused_with_413(): void
    {
        $paragraph = trim(str_repeat('Pörssisähkö on pitkällä aikavälillä edullisempi kuin kiinteä hinta. ', 100));
        $blocks = array_map(fn (int $number) => ['id' => "p{$number}", 'type' => 'prose', 'markdown' => $paragraph], range(1, 68));
        $id = $this->create('article', $this->article(['blocks' => $blocks]));
        $this->assertGreaterThan(490 * 1024, strlen(json_encode($this->cms('cms:show', ['id' => $id])['document'], JSON_UNESCAPED_UNICODE)));

        $this->sendSave($id, ['data.title' => 'Uusi otsikko'])->assertOk();
        $shown = $this->cms('cms:show', ['id' => $id]);
        $this->assertSame([2, 'Uusi otsikko'], [$shown['version'], $shown['document']['title']]);

        $this->sendSave($id, ['data.lead' => str_repeat('ä', 512 * 1024)])->assertStatus(413)->assertSee('Lähetys on liian suuri');
        $this->assertSame(2, $this->cms('cms:show', ['id' => $id])['version']);
        // Filament prints its error texts only without the debug mode.
        config(['app.debug' => false]);
        $this->get("/admin/cms-contents/{$id}/edit")->assertSee('Ei tallennettu: lomake on liian suuri');
    }

    public function test_a_form_above_the_limit_of_php_gets_the_same_answer(): void
    {
        $tooLong = ['CONTENT_LENGTH' => UploadedFile::getMaxFilesize() * 100];
        $this->call('POST', '/admin/cms-media-upload', server: $tooLong)->assertStatus(413)
            ->assertSee('Lähetys on liian suuri, eikä mitään tallennettu. Palaa edelliselle sivulle');
    }

    /** The files of the image, not the PHP that runs the tests. */
    public function test_php_in_production_takes_the_largest_image_and_the_largest_bundle(): void
    {
        $limits = array_map(ini_parse_quantity(...), parse_ini_file(base_path('../php-uploads.ini')));
        $this->assertSame(ImageProcessor::MAX_BYTES, $limits['upload_max_filesize']);
        $this->assertGreaterThan(max($limits['upload_max_filesize'], count(BundleValidator::FILES) * BundleValidator::MAX_FILE_BYTES), $limits['post_max_size']);
        $this->assertStringContainsString('COPY php-uploads.ini /usr/local/etc/php/conf.d/', file_get_contents(base_path('../Dockerfile')));
        $this->assertStringContainsString("\n!php-uploads.ini\n", file_get_contents(base_path('../.dockerignore')));
    }

    public function test_the_panel_and_the_command_refuse_the_same_bundle_file(): void
    {
        $files = $this->reviewFiles('2026-11');
        // JSON takes spaces after its value, so only the size decides.
        $files['kuva-1.json'] = str_pad($files['kuva-1.json'], BundleValidator::MAX_FILE_BYTES);
        $this->cms('cms:review-import', $this->bundleRequest('2026-11', $files));
        $files['kuva-1.json'] .= ' ';
        $this->assertSame(['files.kuva-1.json'], array_keys($this->cmsError('cms:review-import', $this->bundleRequest('2026-11', $files))['fields']));

        $uploads = array_map(fn (string $name) => UploadedFile::fake()->createWithContent($name, $files[$name]), BundleValidator::FILES);
        $this->post('/admin/cms-review-import', ['month' => '2026-11', 'files' => $uploads])
            ->assertSessionHasErrors(['files.kuva-1.json' => 'Is 300001 bytes; the limit is 300000.']);
        $this->assertSame(1, CmsReviewBundle::query()->count());
    }

    public function test_an_export_takes_no_restricted_data(): void
    {
        foreach (['EEX', 'JAO', 'NVE', 'nve_vesivarannot', 'futuurihinta'] as $word) {
            $files = $this->reviewFiles('2026-11');
            $files['luvut.csv'] .= "arvo,Kuvaus,9.1,%,{$word}\n";
            try {
                app(BundleValidator::class)->validate('2026-11', $files);
                $this->fail("{$word} passed.");
            } catch (CmsException $exception) {
                $this->assertSame(['files.luvut.csv[8]'], array_keys($exception->fields), $word);
            }
        }
    }

    /**
     * The request of the "save" button as livewire.js sends it: the snapshot of the page and the changed fields.
     *
     * @param  array<string, mixed>  $updates
     */
    private function sendSave(string $id, array $updates): TestResponse
    {
        $html = $this->get("/admin/cms-contents/{$id}/edit")->assertOk()->getContent();
        preg_match_all('/wire:snapshot="([^"]+)"/', $html, $matches);
        $snapshots = array_map(fn (string $snapshot) => html_entity_decode($snapshot, ENT_QUOTES), $matches[1]);
        $page = array_values(array_filter($snapshots, fn (string $snapshot) => isset(json_decode($snapshot, true)['data']['contentId'])))[0];
        $body = json_encode(['components' => [['snapshot' => $page, 'updates' => $updates, 'calls' => [['method' => 'save', 'params' => []]]]]], JSON_UNESCAPED_UNICODE);

        return $this->call('POST', app('livewire')->getUpdateUri(), server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_LIVEWIRE' => '1'], content: $body);
    }
}
