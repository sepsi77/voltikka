<?php

namespace App\Services\Cms\Actions;

use App\Models\Cms\CmsReviewBundle;
use App\Services\Cms\Actor;
use App\Services\Cms\CmsException;
use App\Services\Cms\ContentWriter;
use App\Services\Cms\Reviews\BundleValidator;
use Illuminate\Support\Str;

/** Stores the frozen data of one market review. It changes no page: a review refers to it with bundle_id. */
final class ImportReviewBundle
{
    public function __construct(
        private readonly ContentWriter $writer,
        private readonly BundleValidator $validator,
    ) {}

    /**
     * The same files for the same month again return the bundle that exists.
     *
     * @param  string  $month  YYYY-MM
     * @param  array<string, string>  $files  each name of BundleValidator::FILES => the exact file
     * @return array{bundle: CmsReviewBundle, repeated: bool}
     *
     * @throws CmsException validation_failed
     */
    public function handle(string $month, array $files, Actor $actor): array
    {
        $files = array_merge(array_flip(BundleValidator::FILES), $files);
        $this->validator->validate($month, $files);
        $sha256 = hash('sha256', json_encode([BundleValidator::VERSION, $month, $files], JSON_THROW_ON_ERROR));

        return $this->writer->locked(function () use ($month, $files, $sha256, $actor) {
            $existing = CmsReviewBundle::query()->where('sha256', $sha256)->first();

            return ['repeated' => $existing !== null, 'bundle' => $existing ?? CmsReviewBundle::query()->create([
                'id' => strtolower((string) Str::ulid()),
                'month' => $month,
                'version' => BundleValidator::VERSION,
                'sha256' => $sha256,
                'files' => $files,
                'actor' => $actor->toArray(),
            ])];
        });
    }
}
