<?php

namespace App\Services\Cms\Media;

use App\Models\Cms\CmsAssetVariant;
use App\Services\Cms\CmsException;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\Exceptions\ImageException;
use Intervention\Image\Interfaces\EncoderInterface;
use Intervention\Image\Interfaces\ImageInterface;
use Intervention\Image\Laravel\Facades\Image;

/**
 * Turns an uploaded file into the stored variants. Every variant is encoded again from the pixels,
 * so no metadata and no foreign bytes of the upload reach the site.
 */
final class ImageProcessor
{
    /** Bytes of the uploaded file. */
    public const MAX_BYTES = 10 * 1024 * 1024;

    /** A small file can decode to a huge bitmap, so the header is checked before the decode. */
    public const MAX_PIXELS = 24_000_000;

    public const MAX_SIDE = 10_000;

    /** Page picture widths, as the site uses them; a smaller image keeps its own width. */
    public const WIDTHS = [1280, 960];

    public const SOCIAL_WIDTH = 1200;

    public const SOCIAL_HEIGHT = 630;

    /** Bound of one stored file: 5.6 MB in base64, far below the 16 MiB of its MEDIUMTEXT column. */
    public const MAX_VARIANT_BYTES = 4 * 1024 * 1024;

    private const QUALITY = 82;

    /** A decoded 24-megapixel image takes about 100 MB, and twice that while it is rotated. */
    private const MEMORY = 512 * 1024 * 1024;

    /**
     * @return array{width: int, height: int, variants: list<array{name: string, width: int, height: int, bytes: int, sha256: string, data: string}>}
     *
     * @throws CmsException validation_failed on "file"
     */
    public function process(string $file): array
    {
        $this->assertBounded($file);
        $this->raiseMemoryLimit();

        try {
            $image = Image::decodeBinary($file);
            // After the EXIF rotation, which can swap the sides.
            $size = ['width' => $image->width(), 'height' => $image->height()];
            $variants = [];
            foreach (array_unique(array_map(fn (int $width) => min($width, $size['width']), self::WIDTHS)) as $width) {
                // Each step scales the previous picture, so only one full bitmap is in memory.
                $variants[] = $this->variant((string) $width, $image->scaleDown(width: $width), new WebpEncoder(self::QUALITY));
            }
            unset($image);
            if ($size['width'] >= self::SOCIAL_WIDTH && $size['height'] >= self::SOCIAL_HEIGHT) {
                $variants[] = $this->variant(
                    CmsAssetVariant::SOCIAL,
                    Image::decodeBinary($file)->cover(self::SOCIAL_WIDTH, self::SOCIAL_HEIGHT),
                    new JpegEncoder(self::QUALITY),
                );
            }
        } catch (ImageException) {
            throw $this->refused('Cannot be decoded: the file is damaged, animated or of an unsupported kind.');
        }

        return [...$size, 'variants' => $variants];
    }

    private function assertBounded(string $file): void
    {
        if (($bytes = strlen($file)) > self::MAX_BYTES) {
            throw $this->refused("Is {$bytes} bytes; the limit is ".self::MAX_BYTES.'.');
        }
        $header = $file === '' ? false : @getimagesizefromstring($file);
        if ($header === false || ! in_array($header[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw $this->refused('Must be a JPEG, PNG or WebP image.');
        }
        [$width, $height] = $header;
        if ($width < 1 || $height < 1 || max($width, $height) > self::MAX_SIDE || $width * $height > self::MAX_PIXELS) {
            throw $this->refused("Is {$width} × {$height} pixels; the limits are ".self::MAX_SIDE.' for a side and '.self::MAX_PIXELS.' in total.');
        }
    }

    /** @return array{name: string, width: int, height: int, bytes: int, sha256: string, data: string} */
    private function variant(string $name, ImageInterface $image, EncoderInterface $encoder): array
    {
        $data = $image->encode($encoder)->toString();
        if ($data === '' || strlen($data) > self::MAX_VARIANT_BYTES) {
            throw $this->refused("Gives a {$name} variant of ".strlen($data).' bytes; the limit is '.self::MAX_VARIANT_BYTES.'.');
        }

        return [
            'name' => $name,
            'width' => $image->width(),
            'height' => $image->height(),
            'bytes' => strlen($data),
            'sha256' => hash('sha256', $data),
            'data' => $data,
        ];
    }

    private function raiseMemoryLimit(): void
    {
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));
        if ($limit > 0 && $limit < self::MEMORY) {
            ini_set('memory_limit', (string) self::MEMORY);
        }
    }

    private function refused(string $message): CmsException
    {
        return CmsException::invalid(['file' => $message], 'The image is not valid.');
    }
}
