<?php

namespace Tests\Feature\Cms;

use App\Filament\Resources\CmsMedia\Pages\EditCmsMedia;
use App\Filament\Resources\CmsMedia\Pages\ListCmsMedia;
use App\Models\Cms\CmsAsset;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RunsCmsCommands;
use Tests\TestCase;

/** The media library in the panel. Uploads come with a normal form, never through Livewire. */
class CmsAdminMediaTest extends TestCase
{
    use RefreshDatabase;
    use RunsCmsCommands;

    private const UPLOAD = '/admin/cms-media-upload';

    protected function setUp(): void
    {
        parent::setUp();
        config(['cms.bundled_path' => base_path('tests/Fixtures/cms-bundled')]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create(['name' => 'Seppo'])->forceFill(['is_admin' => true]));
    }

    public function test_an_uploaded_picture_is_found_and_used_by_an_agent(): void
    {
        $this->get('/admin/cms-media/upload')->assertOk()
            ->assertSee('action="'.route('filament.admin.cms-media-upload').'" enctype="multipart/form-data"', false)
            ->assertSee('name="_token"', false);

        $upload = $this->upload(self::picture(1300, 700), ['title' => 'Kettu', 'alt' => 'Kettu lukee mittaria', 'caption' => '']);
        $asset = $this->cms('cms:media-list', ['query' => 'mittaria'])['items'][0];
        $upload->assertRedirect("/admin/cms-media/{$asset['id']}/edit");
        $this->assertSame(['Kettu', null], [$asset['title'], $asset['caption']]);
        $this->assertEquals(['type' => 'admin', 'name' => 'Seppo'], $this->cms('cms:media-show', ['id' => $asset['id']])['created_by']);

        // The same file again leads to the same picture and keeps its texts.
        $this->upload(self::picture(1300, 700), ['title' => 'Toinen', 'alt' => 'Toinen'])->assertRedirect("/admin/cms-media/{$asset['id']}/edit");
        $this->assertSame([1, 'Kettu'], [CmsAsset::query()->count(), CmsAsset::query()->first()->title]);

        $article = $this->create('article', $this->article(['blocks' => [['id' => 'kuva', 'type' => 'image', 'asset_id' => $asset['id']]]]));
        $this->get("/admin/cms-media/{$asset['id']}/edit")->assertOk()
            ->assertSee('Yksityinen')->assertSee("/admin/cms-contents/{$article}/edit", false)->assertSee('960 × 517')
            ->assertSee('artikkeli, uusin versio)');
        // One revision can be both; then it is no draft.
        $this->publish($article);
        $this->get("/admin/cms-media/{$asset['id']}/edit")->assertSee('Julkinen')->assertSee('artikkeli, uusin versio ja julkaistu versio)');
        $titles = fn (string $search) => Livewire::test(ListCmsMedia::class)->searchTable($search)->instance()->getTableRecords()->pluck('title')->all();
        $this->assertSame([['Kettu'], []], [$titles('KETTU'), $titles('ei ole')]);
    }

    /** @param  array<string, mixed>  $fields */
    #[DataProvider('refusedUploads')]
    public function test_a_refused_upload_returns_to_the_form_with_its_texts(array $fields, string $errorField): void
    {
        $this->from('/admin/cms-media/upload')->post(self::UPLOAD, $fields)
            ->assertRedirect('/admin/cms-media/upload')
            ->assertSessionHasErrors([$errorField])
            ->assertSessionHasInput('title', 'Kettu');
        $this->assertSame(0, CmsAsset::query()->count());
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function refusedUploads(): array
    {
        $picture = fn () => UploadedFile::fake()->createWithContent('kettu.png', self::picture(700, 400));

        return [
            'no file' => [['title' => 'Kettu', 'alt' => 'Kettu'], 'file'],
            'no alt text' => [['title' => 'Kettu', 'file' => $picture()], 'alt'],
            'another file type' => [['title' => 'Kettu', 'alt' => 'Kettu', 'file' => UploadedFile::fake()->createWithContent('kettu.png', '<?php echo 1;')], 'file'],
            'larger than PHP accepts' => [['title' => 'Kettu', 'alt' => 'Kettu', 'file' => new UploadedFile(__FILE__, 'kettu.png', null, UPLOAD_ERR_INI_SIZE, true)], 'file'],
        ];
    }

    public function test_only_an_administrator_with_a_token_uploads_or_reads_a_private_file(): void
    {
        $this->upload(self::picture(700, 400));
        $file = '/admin/cms-media-file/'.CmsAsset::query()->first()->id.'/700';
        // The picture can be private, so no browser keeps it for the next person at the same computer.
        $this->get($file)->assertOk()->assertHeader('Content-Type', 'image/webp')->assertHeader('Cache-Control', 'no-store, private');
        $this->get("{$file}?download=1")->assertDownload()->assertHeader('Cache-Control', 'no-store, private');
        $this->get(str_replace('/700', '/960', $file))->assertNotFound();

        // The tests normally skip the token check, so this part runs as another environment.
        $this->app['env'] = 'local';
        $this->upload(self::picture(710, 400))->assertStatus(419);
        $this->withSession(['_token' => 'secret'])->upload(self::picture(710, 400), ['_token' => 'secret', 'title' => 'A', 'alt' => 'A'])->assertRedirect();
        $this->app['env'] = 'testing';

        $this->actingAs(User::factory()->create());
        $this->upload(self::picture(720, 400))->assertForbidden();
        $this->get($file)->assertForbidden();
        $this->get('/admin/cms-media')->assertForbidden();
        auth()->logout();
        $this->upload(self::picture(720, 400))->assertRedirect('/admin/login');
        $this->get($file)->assertRedirect('/admin/login');
        $this->assertSame(2, CmsAsset::query()->count());
    }

    public function test_an_administrator_gets_no_livewire_upload(): void
    {
        $url = URL::temporarySignedRoute('livewire.upload-file', now()->addMinutes(5), [], false);
        $this->withHeader('Accept', 'application/json')
            ->post($url, ['files' => [UploadedFile::fake()->createWithContent('kettu.png', self::picture(700, 400))]])
            ->assertStatus(422);
    }

    public function test_the_texts_are_edited_with_a_version_and_a_bundled_picture_is_read_only(): void
    {
        $this->upload(self::picture(700, 400));
        $id = CmsAsset::query()->first()->id;
        $page = Livewire::test(EditCmsMedia::class, ['record' => $id])->set('data.alt', 'Uusi teksti');
        $this->cms('cms:media-update', $this->asAgent(['id' => $id, 'expected_version' => 1, 'title' => 'Agentin nimi', 'alt' => 'Agentti']));

        $page->call('save')->assertSet('conflictVersion', 2)->assertSet('data.alt', 'Uusi teksti');
        $this->assertSame('Agentti', $this->cms('cms:media-show', ['id' => $id])['alt']);
        $page->call('takeLatest')->assertSet('data.title', 'Agentin nimi')->set('data.alt', '')->call('save')->assertHasErrors(['data.alt']);
        $page->set('data.alt', 'Kettu')->set('data.caption', 'Kuva: Voltikka')->call('save')->assertHasNoErrors();
        $shown = $this->cms('cms:media-show', ['id' => $id]);
        $this->assertSame([3, 'Kettu', 'Kuva: Voltikka', 'Seppo'], [$shown['version'], $shown['alt'], $shown['caption'], $shown['updated_by']['name']]);

        $bundled = collect($this->cms('cms:media-list')['items'])->firstWhere('bundled', true)['id'];
        Livewire::test(EditCmsMedia::class, ['record' => $bundled])->assertSee('Kuva on osa sivuston koodia')->assertDontSee('Tallenna')
            ->call('save')->assertSet('problems', fn (array $problems) => $problems !== []);
    }

    /** @param  array<string, string>  $fields */
    private function upload(string $file, array $fields = ['title' => 'Kettu', 'alt' => 'Kettu']): TestResponse
    {
        return $this->post(self::UPLOAD, $fields + ['file' => UploadedFile::fake()->createWithContent('kettu.png', $file)]);
    }

    private static function picture(int $width, int $height): string
    {
        ob_start();
        imagepng(imagecreatetruecolor($width, $height));

        return (string) ob_get_clean();
    }
}
