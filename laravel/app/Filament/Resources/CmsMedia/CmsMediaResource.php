<?php

namespace App\Filament\Resources\CmsMedia;

use App\Filament\Resources\CmsMedia\Pages\EditCmsMedia;
use App\Filament\Resources\CmsMedia\Pages\ListCmsMedia;
use App\Filament\Resources\CmsMedia\Pages\UploadCmsMedia;
use App\Models\Cms\CmsAsset;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** The CMS media library. It writes only through App\Services\Cms\Actions: see app/Filament/AGENTS.md, "CMS". */
class CmsMediaResource extends Resource
{
    protected static ?string $model = CmsAsset::class;

    protected static ?string $slug = 'cms-media';

    protected static string|UnitEnum|null $navigationGroup = 'Sisällönhallinta';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static ?string $navigationLabel = 'Kuvakirjasto';

    protected static ?string $modelLabel = 'kuva';

    protected static ?string $pluralModelLabel = 'kuvakirjasto';

    public static function getPages(): array
    {
        return [
            'index' => ListCmsMedia::route('/'),
            'upload' => UploadCmsMedia::route('/upload'),
            'edit' => EditCmsMedia::route('/{record}/edit'),
        ];
    }
}
