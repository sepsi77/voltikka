<?php

namespace Tests\Feature\Cms;

use App\Filament\Resources\CmsContents\Pages\CreateCmsContent;
use App\Filament\Resources\CmsContents\Pages\EditCmsContent;
use App\Models\Cms\CmsContent;
use App\Models\Cms\CmsReviewBundle;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\Concerns\BuildsReviewBundles;
use Tests\Concerns\RunsCmsCommands;
use Tests\TestCase;

/** The data of a market review in the panel: a normal form that stores it with the action of cms:review-import. */
class CmsAdminReviewTest extends TestCase
{
    use BuildsReviewBundles;
    use RefreshDatabase;
    use RunsCmsCommands;

    private const FORM = '/admin/cms-contents/review-import';

    private const IMPORT = '/admin/cms-review-import';

    protected function setUp(): void
    {
        parent::setUp();
        config(['cms.bundled_path' => base_path('tests/Fixtures/cms-bundled')]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create(['name' => 'Seppo'])->forceFill(['is_admin' => true]));
    }

    public function test_an_imported_bundle_equals_the_one_of_the_command_and_is_chosen_in_a_review(): void
    {
        $this->get(self::FORM)->assertOk()
            ->assertSee('action="'.route('filament.admin.cms-review-import').'" enctype="multipart/form-data"', false)
            ->assertSee('name="_token"', false);
        $this->import('2026-11', $this->reviewFiles('2026-11'))->assertRedirect('/admin/cms-contents')->assertSessionHasNoErrors();

        $bundle = CmsReviewBundle::query()->sole();
        $this->assertEquals(['type' => 'admin', 'name' => 'Seppo'], $bundle->actor);
        // The agent finds it without the panel.
        $listed = $this->cms('cms:review-list', ['month' => '2026-11'])['items'];
        $this->assertSame([[$bundle->id, 'admin', 'Seppo']], array_map(fn (array $item) => [$item['id'], $item['actor']['type'], $item['actor']['name']], $listed));
        // The agent gets the same bundle for the same files, so both sides keep the exact bytes.
        $this->assertSame($bundle->id, $this->importBundle('2026-11'));

        $document = $this->reviewDocument('2026-11');
        unset($document['bundle_id']);
        $id = $this->create('review', $document);
        Livewire::test(EditCmsContent::class, ['record' => $id])
            ->assertSee('2026-11, tuotu')
            ->set('data.bundle_id', $bundle->id)->call('save')->assertHasNoErrors();
        // Equal, not the same: the schema decides the stored order of the fields.
        $this->assertEquals(['bundle_id' => $bundle->id] + $document, CmsContent::query()->findOrFail($id)->workingRevision->document);
        Livewire::test(CreateCmsContent::class, ['type' => 'review'])->assertSee('2026-11, tuotu');
    }

    public function test_a_refused_bundle_returns_to_the_form_with_an_error_at_its_file(): void
    {
        $files = $this->reviewFiles('2026-11');
        $this->from(self::FORM)->import('2026-12', $files)->assertRedirect(self::FORM)->assertSessionHasInput('month', '2026-12');
        $errors = session('errors')->getBag('default')->keys();
        $this->assertNotSame([], $errors);
        $this->assertStringStartsWith('files.kuva-1.json', $errors[0]);
        $this->get(self::FORM)->assertSee('role="alert"', false)->assertSee('value="2026-12"', false);

        unset($files['luvut.csv']);
        $this->from(self::FORM)->import('marraskuu', $files)->assertSessionHasErrors(['month', 'files.luvut.csv']);
        $this->assertSame(0, CmsReviewBundle::query()->count());
    }

    public function test_only_an_administrator_with_a_token_imports(): void
    {
        $files = $this->reviewFiles('2026-11');
        // The tests normally skip the token check, so this part runs as another environment.
        $this->app['env'] = 'local';
        $this->import('2026-11', $files)->assertStatus(419);
        $this->app['env'] = 'testing';

        $this->actingAs(User::factory()->create());
        $this->import('2026-11', $files)->assertForbidden();
        $this->get(self::FORM)->assertForbidden();
        auth()->logout();
        $this->import('2026-11', $files)->assertRedirect('/admin/login');
        $this->assertSame(0, CmsReviewBundle::query()->count());
    }

    /** @param  array<string, string>  $files */
    private function import(string $month, array $files): TestResponse
    {
        $names = ['kuva-1.json', 'kuva-2.json', 'kuva-3.json', 'luvut.csv'];
        $uploads = [];
        foreach ($files as $name => $text) {
            $uploads[array_search($name, $names, true)] = UploadedFile::fake()->createWithContent($name, $text);
        }

        return $this->post(self::IMPORT, ['month' => $month, 'files' => $uploads]);
    }
}
