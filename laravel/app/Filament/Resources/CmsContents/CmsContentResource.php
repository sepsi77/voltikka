<?php

namespace App\Filament\Resources\CmsContents;

use App\Filament\Resources\CmsContents\Pages\CmsContentHistory;
use App\Filament\Resources\CmsContents\Pages\CreateCmsContent;
use App\Filament\Resources\CmsContents\Pages\EditCmsContent;
use App\Filament\Resources\CmsContents\Pages\ImportCmsReview;
use App\Filament\Resources\CmsContents\Pages\ListCmsContents;
use App\Filament\Resources\CmsContents\Pages\PublishCmsContent;
use App\Models\Cms\CmsContent;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Articles, categories and reviews. Its pages read through the CMS services and write only through
 * App\Services\Cms\Actions, never through the model: see app/Filament/AGENTS.md, "CMS".
 */
class CmsContentResource extends Resource
{
    protected static ?string $model = CmsContent::class;

    protected static ?string $slug = 'cms-contents';

    protected static string|UnitEnum|null $navigationGroup = 'Sisällönhallinta';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $navigationLabel = 'Sisällöt';

    protected static ?string $modelLabel = 'sisältö';

    protected static ?string $pluralModelLabel = 'sisällöt';

    public static function getPages(): array
    {
        return [
            'index' => ListCmsContents::route('/'),
            'create' => CreateCmsContent::route('/create/{type}'),
            'review-import' => ImportCmsReview::route('/review-import'),
            'edit' => EditCmsContent::route('/{record}/edit'),
            'history' => CmsContentHistory::route('/{record}/history'),
            'publish' => PublishCmsContent::route('/{record}/{operation}'),
        ];
    }
}
