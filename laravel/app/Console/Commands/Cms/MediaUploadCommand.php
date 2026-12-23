<?php

namespace App\Console\Commands\Cms;

use App\Services\Cms\Actions\UploadAsset;
use App\Services\Cms\CmsError;
use App\Services\Cms\CmsException;
use App\Services\Cms\Documents\Field;
use App\Services\Cms\Media\AssetMetadata;
use App\Services\Cms\Media\AssetView;
use App\Services\Cms\Media\ImageProcessor;

class MediaUploadCommand extends CmsCommand
{
    public const ACCESS = self::WRITE;

    /** Base64 takes 4 characters for 3 bytes. */
    private const MAX_BASE64 = (ImageProcessor::MAX_BYTES - ImageProcessor::MAX_BYTES % 3) / 3 * 4 + 4;

    /** The largest file with every "/" of the base64 escaped, which JSON allows, and the texts. */
    protected const MAX_REQUEST_BYTES = 2 * self::MAX_BASE64 + 64 * 1024;

    protected $signature = 'cms:media-upload
        {--stdin-binary : stdin is the image file itself; give the request without "file" in --request}
        {--request= : The JSON request, only with --stdin-binary}';

    protected $description = 'Add an image to the CMS media library; it stays private until published content uses it. '
        .'With --stdin-binary, stdin is the file and --request holds the JSON';

    private ?string $file = null;

    protected function fields(): array
    {
        return [
            'file' => Field::pattern('[A-Za-z0-9+\/]++={0,2}', self::MAX_BASE64, 'base64 without line breaks')->optional()
                ->note('The image in base64; required without --stdin-binary. JPEG, PNG or WebP, at most '
                    .ImageProcessor::MAX_BYTES.' bytes, '.ImageProcessor::MAX_SIDE.' pixels for a side and '.ImageProcessor::MAX_PIXELS
                    .' in total. At least '.ImageProcessor::SOCIAL_WIDTH.' × '.ImageProcessor::SOCIAL_HEIGHT.' to use it as social_image.'),
            ...AssetMetadata::fields(),
        ];
    }

    protected function readRequest(): array
    {
        // Artisan can run the same command object again.
        $this->file = null;
        if (! $this->option('stdin-binary')) {
            if ($this->option('request') !== null) {
                throw new CmsException(CmsError::InvalidRequest, '--request is allowed only with --stdin-binary.');
            }

            return parent::readRequest();
        }
        $this->file = $this->stdin(ImageProcessor::MAX_BYTES);

        return $this->decodeRequest((string) $this->option('request'));
    }

    protected function perform(array $request): array
    {
        if (isset($request['file']) === ($this->file !== null)) {
            throw CmsException::invalid(
                ['file' => $this->file === null ? 'Is required without --stdin-binary.' : 'Is on stdin; leave it out of --request.'],
                'The request is not valid.',
            );
        }
        $file = $this->file ?? base64_decode($request['file'], true);
        if ($file === false) {
            throw CmsException::invalid(['file' => 'Is not valid base64.'], 'The request is not valid.');
        }

        $result = app(UploadAsset::class)->handle(
            $file, array_intersect_key($request, AssetMetadata::fields()), $this->actor($request),
        );

        return AssetView::asset($result['asset']) + ['repeated' => $result['repeated']];
    }
}
