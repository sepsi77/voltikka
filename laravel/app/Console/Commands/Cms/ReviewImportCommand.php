<?php

namespace App\Console\Commands\Cms;

use App\Services\Cms\Actions\ImportReviewBundle;
use App\Services\Cms\CmsException;
use App\Services\Cms\Documents\Field;
use App\Services\Cms\Reviews\BundleValidator;

class ReviewImportCommand extends CmsCommand
{
    public const ACCESS = self::WRITE;

    /** Characters of base64 for the largest file. */
    private const MAX_BASE64 = BundleValidator::MAX_FILE_BYTES / 3 * 4;

    /** Four of the largest files with every "/" of the base64 escaped, which JSON allows, and the declarations. */
    protected const MAX_REQUEST_BYTES = 4 * 2 * self::MAX_BASE64 + 64 * 1024;

    protected $signature = 'cms:review-import';

    protected $description = 'Store the frozen chart data and CSV of one market review; it stays private until a published review refers to it';

    protected function fields(): array
    {
        $file = Field::pattern('[A-Za-z0-9+\/]++={0,2}', self::MAX_BASE64, 'base64 without line breaks');

        return [
            'version' => Field::integer(BundleValidator::VERSION, BundleValidator::VERSION),
            'month' => Field::month(),
            'files' => Field::object(array_fill_keys(BundleValidator::FILES, $file))
                ->note('Each file in base64; its exact bytes are kept. kuva-1.json to kuva-3.json as market-review/tools/site_payloads.py writes them, and the CSV with the columns '
                    .implode(',', BundleValidator::CSV_HEADER).'.'),
        ];
    }

    protected function perform(array $request): array
    {
        $files = array_map(fn (string $file) => base64_decode($file, true), $request['files']);
        if (($broken = array_keys($files, false, true)) !== []) {
            throw CmsException::invalid(
                array_fill_keys(array_map(fn (string $name) => "files.{$name}", $broken), 'Is not valid base64.'),
                'The request is not valid.',
            );
        }
        $result = app(ImportReviewBundle::class)->handle($request['month'], $files, $this->actor($request));

        return [
            'id' => $result['bundle']->id,
            'month' => $result['bundle']->month,
            'sha256' => $result['bundle']->sha256,
            'files' => $result['bundle']->fileFacts(),
            'repeated' => $result['repeated'],
        ];
    }
}
