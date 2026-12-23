<?php

namespace App\Services\Cms\Media;

use App\Models\Cms\CmsAsset;
use App\Models\Cms\CmsAssetVariant;
use App\Models\Cms\CmsContent;
use App\Services\Cms\CmsException;
use App\Services\Cms\ContentRepository;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Every reader of the media library goes through here: uploaded assets and bundled ones. It is also the
 * only place that knows the stored form of a file (base64); everyone else sees its bytes.
 */
final class AssetRepository
{
    public function __construct(
        private readonly BundledAssets $bundled,
        private readonly ContentRepository $contents,
    ) {}

    public function find(string $id): ?CmsAsset
    {
        return $this->bundled->find($id) ?? CmsAsset::query()->with('variants')->find($id);
    }

    public function findOrFail(string $id): CmsAsset
    {
        return $this->find($id) ?? throw CmsException::notFound("Asset \"{$id}\"");
    }

    /** @return Collection<int, CmsAsset> the newest first */
    public function search(?string $query = null): Collection
    {
        return CmsAsset::query()->with('variants')->get()->toBase()
            ->concat($this->bundled->all())
            ->filter(fn (CmsAsset $asset) => $query === null
                || mb_stripos(implode("\n", [$asset->id, $asset->title, $asset->alt, $asset->caption]), $query) !== false)
            ->sortBy([['created_at', 'desc'], ['id', 'desc']])
            ->values();
    }

    /** @param  array{name: string, width: int, height: int, bytes: int, sha256: string, data: string}  $variant */
    public function storeVariant(string $assetId, array $variant): void
    {
        // As a stream, so that a failed insert cannot print the file in its message.
        $data = fopen('php://memory', 'r+');
        fwrite($data, base64_encode($variant['data']));
        rewind($data);
        DB::table('cms_asset_variants')->insert(['asset_id' => $assetId, ...$variant, 'data' => $data]);
    }

    /**
     * The file itself, also of a private asset: the caller decides who may see it.
     *
     * @throws RuntimeException for a missing or damaged file
     */
    public function bytes(CmsAssetVariant $variant): string
    {
        $bytes = $variant->exists
            ? base64_decode((string) CmsAssetVariant::query()->whereKey($variant->getKey())->value('data'), true)
            : file_get_contents(public_path($variant->file));
        if ($bytes === false || hash('sha256', $bytes) !== $variant->sha256) {
            throw new RuntimeException("The file of {$variant->asset_id}/{$variant->name} is missing or damaged.");
        }

        return $bytes;
    }

    /** For a private preview, which must not depend on the public address. */
    public function dataUri(CmsAssetVariant $variant): string
    {
        return 'data:'.$variant->mime().';base64,'.base64_encode($this->bytes($variant));
    }

    /** True while the published revision of some content refers to the uploaded asset. */
    public function isPublished(string $id): bool
    {
        return DB::table('cms_revision_assets')
            ->join('cms_contents', 'cms_contents.published_revision_id', '=', 'cms_revision_assets.revision_id')
            ->where('cms_revision_assets.asset_id', $id)
            ->exists();
    }

    /**
     * The contents whose working or published revision refers to the asset. It reads the documents,
     * because bundled content has no rows.
     *
     * @return list<array{id: string, type: string, title: string, working: bool, published: bool}>
     */
    public function usage(string $id): array
    {
        return $this->contents->all()
            ->map(fn (CmsContent $content) => [
                'id' => $content->id,
                'type' => $content->type,
                'title' => $content->workingRevision->document['title'],
                'working' => in_array($id, AssetReferences::in($content->workingRevision->document), true),
                'published' => in_array($id, AssetReferences::in($content->publishedRevision?->document ?? []), true),
            ])
            ->filter(fn (array $use) => $use['working'] || $use['published'])
            ->values()->all();
    }
}
