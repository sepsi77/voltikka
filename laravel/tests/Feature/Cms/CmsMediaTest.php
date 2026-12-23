<?php

namespace Tests\Feature\Cms;

use App\Console\Commands\Cms\MediaUploadCommand;
use App\Models\Cms\CmsAsset;
use App\Models\Cms\CmsAssetVariant;
use App\Models\Cms\CmsContent;
use App\Services\Cms\Documents\DocumentSchema;
use App\Services\Cms\Documents\Field;
use App\Services\Cms\Media\AssetReferences;
use App\Services\Cms\Media\AssetRepository;
use App\Services\Cms\Media\ImageProcessor;
use GdImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Process\Process;
use Tests\Concerns\RunsCmsCommands;
use Tests\TestCase;

class CmsMediaTest extends TestCase
{
    use RefreshDatabase;
    use RunsCmsCommands;

    protected function setUp(): void
    {
        parent::setUp();
        config(['cms.bundled_path' => base_path('tests/Fixtures/cms-bundled')]);
    }

    public function test_an_agent_uploads_once_finds_the_image_and_reuses_it_with_other_texts(): void
    {
        $file = self::picture(1600, 900);
        $asset = $this->upload($file, ['title' => 'Kettu ja lämpöpumppu', 'caption' => 'Kuva: Voltikka']);

        $this->assertSame([1, false, false, 1600, 900], [$asset['version'], $asset['repeated'], $asset['bundled'], $asset['width'], $asset['height']]);
        $this->assertSame(
            [['1280', 1280, 720, 'image/webp'], ['960', 960, 540, 'image/webp'], ['social', 1200, 630, 'image/jpeg']],
            array_map(fn (array $v) => [$v['name'], $v['width'], $v['height'], $v['mime']], $asset['variants']),
        );
        foreach ($asset['variants'] as $variant) {
            $download = $this->cms('cms:media-download', ['id' => $asset['id'], 'variant' => $variant['name']]);
            $bytes = base64_decode($download['file'], true);
            $this->assertSame([$variant['sha256'], $variant['bytes']], [hash('sha256', $bytes), strlen($bytes)]);
            $facts = getimagesizefromstring($bytes);
            $this->assertSame([$variant['width'], $variant['height'], $variant['mime']], [$facts[0], $facts[1], $facts['mime']]);
        }

        // The same file again, now as the binary stdin.
        $again = $this->cms('cms:media-upload', $file, [
            '--stdin-binary' => true, '--request' => json_encode($this->asAgent(['title' => 'Muu nimi', 'alt' => 'Muu'])),
        ]);
        $this->assertSame([$asset['id'], true, 'Kettu ja lämpöpumppu'], [$again['id'], $again['repeated'], $again['title']]);
        $this->assertSame([1, 3], [CmsAsset::query()->count(), CmsAssetVariant::query()->count()]);

        $found = $this->cms('cms:media-list', ['query' => 'LÄMPÖPUMPPU']);
        $this->assertSame([1, $asset['id']], [$found['total'], $found['items'][0]['id']]);

        $first = $this->saveWithImage($asset['id'], ['alt' => 'Kettu säätää lämpöpumppua', 'caption' => 'Asetus **21** astetta.']);
        $second = $this->saveWithImage($asset['id']);
        $this->assertSame('Kettu säätää lämpöpumppua', $this->cms('cms:show', ['id' => $first])['document']['blocks'][0]['alt']);
        $this->assertSame('Kettu', $this->cms('cms:show', ['id' => $second])['document']['blocks'][0]['alt']);
        $shown = $this->cms('cms:media-show', ['id' => $asset['id']]);
        $this->assertEqualsCanonicalizing([$first, $second], array_column($shown['used_by'], 'id'));
        $this->assertSame([false, 'Claude'], [$shown['public'], $shown['created_by']['name']]);
    }

    public function test_a_small_image_is_not_enlarged_and_has_no_share_image(): void
    {
        $asset = $this->upload(self::picture(700, 400));
        $this->assertSame([['700', 700, 400]], array_map(fn (array $v) => [$v['name'], $v['width'], $v['height']], $asset['variants']));

        $error = $this->cmsError('cms:save', $this->asAgent(['type' => 'article', 'document' => $this->article(
            ['social_image' => ['asset_id' => $asset['id'], 'alt' => 'Kettu']],
        )]));
        $this->assertSame(['social_image.asset_id'], array_keys($error['fields']));
        $this->assertStringContainsString('700 × 400', $error['fields']['social_image.asset_id']);
        $this->assertSame('not_found', $this->cmsError('cms:media-download', ['id' => $asset['id'], 'variant' => 'social'])['code']);
    }

    public function test_metadata_and_foreign_bytes_are_removed_and_the_rotation_is_applied(): void
    {
        // EXIF: orientation 6 (rotate to the right) and a description, then bytes after the image.
        $tiff = 'II'.pack('vV', 42, 8).pack('v', 2)
            .pack('vvVV', 0x010E, 2, 12, 38).pack('vvVvv', 0x0112, 3, 1, 6, 0)
            .pack('V', 0)."GPS-SECRET!\0";
        $exif = "Exif\0\0".$tiff;
        $jpeg = self::picture(800, 400, 'jpeg');
        $file = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2).'<?php echo 1;';

        $asset = $this->upload($file);

        $this->assertSame([400, 800], [$asset['width'], $asset['height']]);
        $stored = app(AssetRepository::class)->bytes(CmsAssetVariant::query()->first());
        $this->assertStringNotContainsString('SECRET', $stored);
        $this->assertStringNotContainsString('<?php', $stored);
        $this->assertStringNotContainsString('EXIF', $stored);
    }

    public function test_transparency_stays_in_the_picture(): void
    {
        $image = imagecreatetruecolor(100, 100);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        $this->upload(self::encode($image, 'png'));

        $stored = imagecreatefromstring(app(AssetRepository::class)->bytes(CmsAssetVariant::query()->first()));
        $this->assertSame(127, imagecolorsforindex($stored, imagecolorat($stored, 50, 50))['alpha']);
    }

    /** @return array<string, array{string, string}> file bytes, and a part of the message */
    public static function refusedFiles(): array
    {
        $png = self::picture(10, 10, 'png');
        // The header of a PNG that decodes to 1.6 gigapixels.
        $header = 'IHDR'.pack('NN', 40_000, 40_000).substr($png, 24, 5);
        $bomb = substr($png, 0, 12).$header.pack('N', crc32($header)).substr($png, 33);

        return [
            'text' => ['not an image', 'JPEG, PNG or WebP'],
            'svg' => ['<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"/>', 'JPEG, PNG or WebP'],
            'gif' => [self::picture(10, 10, 'gif'), 'JPEG, PNG or WebP'],
            'truncated' => [substr($png, 0, 40), 'Cannot be decoded'],
            'huge bitmap' => [$bomb, '40000 × 40000'],
            'too long side' => [self::picture(10_001, 1, 'png'), '10001 × 1'],
            'too many bytes' => [str_repeat('x', ImageProcessor::MAX_BYTES + 1), 'the limit is'],
        ];
    }

    #[DataProvider('refusedFiles')]
    public function test_an_invalid_file_is_refused_and_stores_nothing(string $file, string $message): void
    {
        $error = $this->cmsError('cms:media-upload', $this->uploadRequest($file));

        $this->assertSame(['validation_failed', ['file']], [$error['code'], array_keys($error['fields'])]);
        $this->assertStringContainsString($message, $error['fields']['file']);
        $this->assertSame(0, CmsAsset::query()->count());
    }

    public function test_an_upload_needs_one_file_its_texts_and_the_declarations(): void
    {
        $request = $this->uploadRequest(self::picture(10, 10));

        $this->assertSame(['file'], array_keys($this->cmsError('cms:media-upload', ['file' => null] + $request)['fields']));
        $this->assertSame(['file'], array_keys($this->cmsError('cms:media-upload', ['file' => 'https://example.com/a.png'] + $request)['fields']));
        $this->assertSame(['file'], array_keys($this->cmsError('cms:media-upload', 'x', ['--stdin-binary' => true, '--request' => json_encode($request)])['fields']));
        $this->assertSame(['alt'], array_keys($this->cmsError('cms:media-upload', ['alt' => ' '] + $request)['fields']));
        $this->assertSame(['actor'], array_keys($this->cmsError('cms:media-upload', ['actor' => null] + $request)['fields']));
        $this->assertSame('environment_mismatch', $this->cmsError('cms:media-upload', ['environment' => 'production'] + $request)['code']);
        $this->assertSame('invalid_request', $this->cmsError('cms:media-upload', $request, ['--request' => '{}'])['code']);
        $this->assertSame(0, CmsAsset::query()->count());
    }

    public function test_a_library_edit_needs_the_version_and_does_not_change_a_saved_document(): void
    {
        $asset = $this->upload(self::picture(300, 200), ['caption' => 'Vanha']);
        $id = $this->saveWithImage($asset['id']);
        $edit = $this->asAgent(['id' => $asset['id'], 'expected_version' => 1, 'title' => 'Uusi nimi', 'alt' => 'Uusi alt'], 'Codex');

        $updated = $this->cms('cms:media-update', $edit);
        $this->assertSame([2, 'Uusi nimi', 'Uusi alt', null], [$updated['version'], $updated['title'], $updated['alt'], $updated['caption']]);
        $this->assertSame($asset['variants'], $updated['variants']);
        $shown = $this->cms('cms:media-show', ['id' => $asset['id']]);
        $this->assertSame(['Claude', 'Codex'], [$shown['created_by']['name'], $shown['updated_by']['name']]);
        $this->assertSame('Kettu', $this->cms('cms:show', ['id' => $id])['document']['blocks'][0]['alt']);

        $stale = $this->cmsError('cms:media-update', $edit);
        $this->assertSame(['version_conflict', ['current_version' => 2]], [$stale['code'], $stale['details']]);
        $this->assertSame('not_found', $this->cmsError('cms:media-update', ['id' => 'missing'] + $edit)['code']);
    }

    public function test_a_file_is_public_only_while_a_published_revision_uses_it(): void
    {
        $asset = $this->upload(self::picture(1600, 900));
        [$url, , $socialUrl] = array_column($asset['variants'], 'url');
        $this->assertSame("/media/{$asset['id']}/1280.webp", $url);
        $id = $this->saveWithImage($asset['id']);
        $this->get($url)->assertNotFound();

        $this->publish($id);
        $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame($asset['variants'][0]['sha256'], hash('sha256', $response->getContent()));
        $this->assertEqualsCanonicalizing(['no-cache', 'private'], explode(', ', $response->headers->get('Cache-Control')));
        $this->assertSame([], $response->headers->getCookies());
        $this->get($socialUrl)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $etag = $response->headers->get('ETag');
        $this->assertSame('', $this->get($url, ['If-None-Match' => $etag])->assertStatus(304)->getContent());
        $this->assertTrue($this->cms('cms:media-show', ['id' => $asset['id']])['public']);
        foreach (['640.webp', '1280.jpg', 'social.webp'] as $missing) {
            $this->get("/media/{$asset['id']}/{$missing}")->assertNotFound();
        }

        // A draft without the image leaves the published revision, and its file, alone.
        $this->save($id, ['blocks' => []]);
        $this->get($url)->assertOk();
        $this->publish($id);
        $this->get($url, ['If-None-Match' => $etag])->assertNotFound();
    }

    public function test_a_shared_file_is_public_until_its_last_publication_ends(): void
    {
        $asset = $this->upload(self::picture(1600, 900));
        $url = $asset['variants'][0]['url'];
        $first = $this->saveWithImage($asset['id'], ['alt' => 'Kettu säätää', 'caption' => 'Ensin.']);
        $second = $this->saveWithImage($asset['id'], ['alt' => 'Kettu lepää', 'caption' => 'Sitten.'], ['slug' => 'toinen']);
        $unpublish = fn (string $id) => $this->cms('cms:unpublish', $this->publishRequest($id, 'unpublish'));

        $this->publish($first);
        $this->publish($second);
        $this->get('/artikkeli/lammitys-talvella')->assertOk()->assertSee($url)->assertSee('alt="Kettu säätää"', false)->assertSee('Ensin.')->assertDontSee('Kettu lepää');
        $this->get('/artikkeli/toinen')->assertOk()->assertSee($url)->assertSee('alt="Kettu lepää"', false)->assertSee('Sitten.')->assertDontSee('Kettu säätää');
        $etag = $this->get($url)->assertOk()->headers->get('ETag');

        $unpublish($first);
        $this->get($url)->assertOk();
        $unpublish($second);
        $this->get($url, ['If-None-Match' => $etag])->assertNotFound();
        $this->assertFalse($this->cms('cms:media-show', ['id' => $asset['id']])['public']);

        // A restore refers to the same file again; it stays private until a publication.
        $this->cms('cms:restore', $this->asAgent(['id' => $first, 'revision' => 1, 'expected_version' => $this->version($first)]));
        $this->get($url, ['If-None-Match' => $etag])->assertNotFound();
        $this->publish($first);
        $this->get($url)->assertOk();
    }

    public function test_a_preview_reads_a_private_file_without_the_public_address(): void
    {
        $asset = app(AssetRepository::class)->findOrFail($this->upload(self::picture(300, 200))['id']);
        $this->assertArrayNotHasKey('data', $asset->pictures()->first()->getAttributes());

        $uri = app(AssetRepository::class)->dataUri($asset->pictures()->first());

        $this->assertStringStartsWith('data:image/webp;base64,', $uri);
        $this->assertSame($asset->pictures()->first()->sha256, hash('sha256', base64_decode(explode(',', $uri)[1], true)));
    }

    public function test_the_largest_file_fits_and_a_damaged_one_is_not_served(): void
    {
        $assets = app(AssetRepository::class);
        $id = $this->upload(self::picture(10, 10))['id'];
        $data = random_bytes(ImageProcessor::MAX_VARIANT_BYTES);
        $assets->storeVariant($id, ['name' => '1280', 'width' => 1280, 'height' => 720, 'bytes' => strlen($data), 'sha256' => hash('sha256', $data), 'data' => $data]);
        $this->assertTrue($assets->bytes($assets->findOrFail($id)->variant('1280')) === $data);
        $this->publish($this->saveWithImage($id));
        $url = "/media/{$id}/1280.webp";
        $this->get($url)->assertOk();

        // Cut, not base64, and valid base64 of another file.
        $stored = base64_encode($data);
        foreach ([substr($stored, 0, 4000), '*'.substr($stored, 1), base64_encode('x'), ''] as $damaged) {
            DB::table('cms_asset_variants')->where('name', '1280')->update(['data' => $damaged]);
            $this->get($url)->assertStatus(500)->assertHeaderMissing('ETag');
            $this->assertSame('internal_error', $this->cmsError('cms:media-download', ['id' => $id, 'variant' => '1280'])['code']);
        }
    }

    public function test_a_bundled_asset_is_a_static_file_that_bundled_and_stored_documents_can_use(): void
    {
        $document = $this->article(['social_image' => ['asset_id' => 'asset-guide', 'alt' => 'Kettu'], 'blocks' => []]);
        $id = $this->cms('cms:save', $this->asAgent(['type' => 'article', 'document' => $document]))['id'];

        $shown = $this->cms('cms:media-show', ['id' => 'asset-guide']);
        $this->assertSame([true, true, [$id]], [$shown['bundled'], $shown['public'], array_column($shown['used_by'], 'id')]);
        $this->assertSame('/images/songs/vartti-kerrallaan/video.webp', $shown['variants'][0]['url']);
        $this->assertSame(['asset-guide'], array_column($this->cms('cms:media-list')['items'], 'id'));
        $download = $this->cms('cms:media-download', ['id' => 'asset-guide', 'variant' => 'social']);
        $this->assertSame(file_get_contents(public_path('images/songs/vartti-kerrallaan/og.jpg')), base64_decode($download['file']));
        $this->assertSame(['id'], array_keys($this->cmsError('cms:media-update', $this->asAgent(
            ['id' => 'asset-guide', 'expected_version' => 1, 'title' => 'x', 'alt' => 'x'],
        ))['fields']));
        $this->assertSame(0, CmsAsset::query()->count());
    }

    public function test_the_first_write_to_bundled_content_stores_the_references_of_both_revisions(): void
    {
        $directory = sys_get_temp_dir().'/cms-media-'.uniqid();
        mkdir($directory.'/media', recursive: true);
        try {
            $entry = json_decode(file_get_contents(base_path('tests/Fixtures/cms-bundled/article-guide.json')), true);
            $entry['document']['social_image'] = ['asset_id' => 'asset-guide', 'alt' => 'Kettu'];
            file_put_contents($directory.'/article-guide.json', json_encode($entry));
            copy(base_path('tests/Fixtures/cms-bundled/media/assets.json'), $directory.'/media/assets.json');
            config(['cms.bundled_path' => $directory]);
            $this->assertTrue($this->cms('cms:media-show', ['id' => 'asset-guide'])['used_by'][0]['published']);

            $document = $this->article();
            $this->cms('cms:save', $this->asAgent(['id' => 'article-guide', 'expected_version' => 1, 'document' => $document]));

            $published = CmsContent::query()->findOrFail('article-guide')->published_revision_id;
            $this->assertSame([[$published, 'asset-guide']], DB::table('cms_revision_assets')->get()
                ->map(fn ($row) => [$row->revision_id, $row->asset_id])->all());
        } finally {
            array_map(unlink(...), [$directory.'/article-guide.json', $directory.'/media/assets.json']);
            rmdir($directory.'/media');
            rmdir($directory);
        }
    }

    public function test_the_shipped_assets_match_their_files(): void
    {
        foreach ([resource_path('cms/bundled'), base_path('tests/Fixtures/cms-bundled')] as $path) {
            $assets = json_decode(file_get_contents($path.'/media/assets.json'), true, flags: JSON_THROW_ON_ERROR);
            $this->assertNotEmpty($assets);
            config(['cms.bundled_path' => $path]);
            foreach ($assets as $id => $entry) {
                $this->assertMatchesRegularExpression('/\Aasset-[a-z0-9-]{1,34}\z/', $id);
                $this->assertNotSame('', $entry['alt']);
                foreach (app(AssetRepository::class)->findOrFail($id)->variants as $variant) {
                    $file = public_path($variant->file);
                    $facts = getimagesize($file);
                    $this->assertSame(
                        [$facts[0], $facts[1], $facts['mime'], filesize($file), hash_file('sha256', $file)],
                        [$variant->width, $variant->height, $variant->mime(), $variant->bytes, $variant->sha256],
                        $variant->file,
                    );
                    $this->assertSame($variant->name, $variant->name === 'social' ? 'social' : (string) $variant->width);
                }
            }
        }
    }

    public function test_every_asset_field_of_the_schema_is_found_as_a_reference(): void
    {
        $check = function (array $fields) use (&$check): int {
            $found = 0;
            foreach ($fields as $name => $field) {
                if ($field->type === 'reference' && str_contains($field->rules['to'], 'asset')) {
                    $this->assertStringEndsWith(AssetReferences::KEY_SUFFIX, (string) $name);
                    $found++;
                } elseif ($field->type === 'reference') {
                    $this->assertStringEndsNotWith(AssetReferences::KEY_SUFFIX, (string) $name);
                }
                $nested = $field->rules['fields'] ?? (($field->rules['items'] ?? null) instanceof Field ? [$field->rules['items']] : []);
                $found += $check($nested);
            }

            return $found;
        };

        $total = array_sum(array_map(fn (string $type) => $check(DocumentSchema::fields($type)), CmsContent::TYPES));
        $total += array_sum(array_map($check, DocumentSchema::blocks()));
        $this->assertSame(3, $total, 'social_image, image and video');
        $this->assertSame(['a', 'b'], AssetReferences::in(['asset_id' => 'a', 'blocks' => [['poster_asset_id' => 'b'], ['asset_id' => 'a']]]));
    }

    public function test_files_and_assets_cannot_be_changed_or_deleted(): void
    {
        $this->upload(self::picture(10, 10));

        foreach ([
            fn () => CmsAssetVariant::query()->first()->update(['name' => 'x']),
            fn () => CmsAssetVariant::query()->first()->delete(),
            fn () => CmsAsset::query()->first()->delete(),
        ] as $change) {
            try {
                $change();
                $this->fail('The change was accepted.');
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /** The CLI runs with PHP's default memory limit, and a rotated photo needs more. */
    public function test_the_largest_allowed_photo_is_processed_from_the_default_memory_limit(): void
    {
        $code = 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();'
            .'$i = imagecreatetruecolor(6000, 4000); ob_start(); imagejpeg($i); $f = ob_get_clean(); unset($i);'
            .'echo count(app(App\Services\Cms\Media\ImageProcessor::class)->process($f)["variants"]);';
        $process = new Process([PHP_BINARY, '-d', 'memory_limit=128M', '-r', $code], base_path(), timeout: 60);
        $process->run();

        $this->assertSame('3', $process->getOutput(), $process->getErrorOutput());
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    private function upload(string $file, array $metadata = []): array
    {
        return $this->cms('cms:media-upload', $metadata + $this->uploadRequest($file));
    }

    /** @return array<string, mixed> */
    private function uploadRequest(string $file): array
    {
        return $this->asAgent(['file' => base64_encode($file), 'title' => 'Kuva', 'alt' => 'Kettu']);
    }

    /**
     * @param  array<string, mixed>  $fields  of the image block
     * @param  array<string, mixed>  $article
     */
    private function saveWithImage(string $assetId, array $fields = [], array $article = []): string
    {
        return $this->create('article', $this->article(
            $article + ['blocks' => [['id' => 'kuva', 'type' => 'image', 'asset_id' => $assetId, ...$fields]]],
        ));
    }

    private static function picture(int $width, int $height, string $format = 'png'): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, intdiv($width, 2), $height, imagecolorallocate($image, 200, 90, 40));

        return self::encode($image, $format);
    }

    private static function encode(GdImage $image, string $format): string
    {
        ob_start();
        ('image'.$format)($image);

        return (string) ob_get_clean();
    }

    /**
     * JSON allows "\/", so the base64 of a file can take twice its length. All of it, the request,
     * the decoded text and the file, must fit in the default memory limit of the CLI.
     */
    public function test_the_largest_file_is_accepted_with_every_slash_escaped(): void
    {
        $code = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
            $kernel->bootstrap();
            if (config('database.connections.'.config('database.default').'.database') !== ':memory:') {
                exit('Not the test database.');
            }
            $kernel->call('migrate', ['--force' => true]);
            ob_start();
            imagejpeg(imagecreatetruecolor(1300, 700));
            $file = str_pad(ob_get_clean(), App\Services\Cms\Media\ImageProcessor::MAX_BYTES, "\xFF");
            $stream = fopen('php://temp/maxmemory:0', 'r+');
            fwrite($stream, '{"environment":"testing","actor":{"name":"a","session":"b","assignment":"c"},"title":"Kuva","alt":"Kettu","file":"');
            foreach (str_split($file, 3 * 65536) as $part) {
                fwrite($stream, str_replace('/', '\/', base64_encode($part)));
            }
            fwrite($stream, "\"}\n");
            unset($file, $part);
            rewind($stream);
            $input = new Symfony\Component\Console\Input\ArrayInput(['command' => 'cms:media-upload', '--apply' => true]);
            $input->setStream($stream);
            $output = new Symfony\Component\Console\Output\BufferedOutput;
            $kernel->handle($input, $output);
            $answer = json_decode($output->fetch(), true);
            echo json_encode([fstat($stream)['size'] > 27_000_000, $answer['ok'] ? $answer['data']['width'] : $answer['error']]);
            PHP;
        $memory = ['DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:'];
        $process = new Process([PHP_BINARY, '-d', 'memory_limit=128M', '-r', $code], base_path(), $memory, timeout: 60);
        $process->run();

        $this->assertSame('[true,1300]', $process->getOutput(), $process->getErrorOutput());
    }

    public function test_an_upload_does_not_remember_the_file_of_the_one_before(): void
    {
        $command = app(MediaUploadCommand::class);
        $command->setLaravel($this->app);
        $run = function (string $stdin, array $options) use ($command): array {
            $stream = fopen('php://memory', 'r+');
            fwrite($stream, $stdin);
            rewind($stream);
            $input = new ArrayInput(['--apply' => true, ...$options]);
            $input->setStream($stream);
            $output = new BufferedOutput;
            $command->run($input, $output);

            return json_decode($output->fetch(), true);
        };
        $first = $run(self::picture(30, 20), ['--stdin-binary' => true, '--request' => json_encode($this->asAgent(['title' => 'A', 'alt' => 'A']))]);
        $second = $run(json_encode($this->uploadRequest(self::picture(40, 20))), []);

        $this->assertSame([true, 30], [$first['ok'], $first['data']['width'] ?? null]);
        $this->assertSame([true, 40], [$second['ok'], $second['data']['width'] ?? null], json_encode($second));
    }
}
