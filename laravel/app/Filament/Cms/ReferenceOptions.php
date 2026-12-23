<?php

namespace App\Filament\Cms;

use App\Models\Cms\CmsAsset;
use App\Models\Cms\CmsContent;
use App\Models\Cms\CmsReviewBundle;
use App\Services\Cms\ContentRepository;
use App\Services\Cms\Media\AssetRepository;

/** What a reference field can point to: id => label. */
final class ReferenceOptions
{
    /** The kinds whose labels are HTML with a small picture. */
    public const PICTURES = ['asset', 'social_asset'];

    /** @return array<string, string>|null null for a kind that has no list; the person then writes the id */
    public static function for(string $kind): ?array
    {
        return match ($kind) {
            'asset' => self::assets(),
            'social_asset' => self::assets(social: true),
            CmsContent::TYPE_ARTICLE, CmsContent::TYPE_CATEGORY => self::contents($kind),
            'review_bundle' => self::bundles(),
            default => null,
        };
    }

    /** @return array<string, string> */
    private static function contents(string $type): array
    {
        // Once for a request: a form can hold many selects of one kind.
        return once(fn () => app(ContentRepository::class)->all($type)
            ->mapWithKeys(fn (CmsContent $content) => [$content->id => $content->workingRevision->document['title']
                .($content->state() === CmsContent::STATE_PUBLISHED ? '' : ' (ei julkinen)')])
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)->all());
    }

    /** @return array<string, string> the newest first; the files stay in the database */
    private static function bundles(): array
    {
        return once(fn () => CmsReviewBundle::query()->latest('month')->latest('id')->get(['id', 'month', 'actor', 'created_at'])
            ->mapWithKeys(fn (CmsReviewBundle $bundle) => [$bundle->id => sprintf(
                '%s, tuotu %s, %s',
                $bundle->month,
                $bundle->created_at->timezone('Europe/Helsinki')->format('j.n.Y H.i'),
                $bundle->actor['name'],
            )])->all());
    }

    /** @return array<string, string> */
    private static function assets(bool $social = false): array
    {
        return once(fn () => app(AssetRepository::class)->search()
            ->filter(fn (CmsAsset $asset) => ! $social || $asset->social() !== null)
            ->mapWithKeys(fn (CmsAsset $asset) => [$asset->id => sprintf(
                '<span style="display:flex;align-items:center;gap:.75rem"><img src="%s" alt="" loading="lazy" style="width:4rem;height:2.5rem;object-fit:cover">%s</span>',
                e(self::thumbnail($asset)),
                e("{$asset->title} ({$asset->width} × {$asset->height})"),
            )])->all());
    }

    /** The smallest picture through the private route: the public address of an unused image is a 404. */
    public static function thumbnail(CmsAsset $asset): string
    {
        return route('filament.admin.cms-media-file', [$asset->id, $asset->pictures()->last()->name]);
    }
}
