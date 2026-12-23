<?php

namespace App\Filament\Resources\CmsMedia\Pages;

use App\Filament\Resources\CmsMedia\CmsMediaResource;
use App\Services\Cms\Media\ImageProcessor;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Http\UploadedFile;

/**
 * A normal multipart form that posts to AdminMediaUploadController. It is not a Filament upload field,
 * because config/livewire.php refuses every Livewire upload.
 */
class UploadCmsMedia extends Page
{
    protected static string $resource = CmsMediaResource::class;

    protected static ?string $title = 'Lisää kuva';

    protected static ?string $breadcrumb = 'Lisää';

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                View::make('filament.cms.media-upload')->viewData([
                    'maxMegabytes' => intdiv(min(ImageProcessor::MAX_BYTES, (int) UploadedFile::getMaxFilesize()), 1024 * 1024),
                ]),
            ]),
        ]);
    }
}
