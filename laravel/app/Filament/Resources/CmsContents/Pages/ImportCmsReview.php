<?php

namespace App\Filament\Resources\CmsContents\Pages;

use App\Filament\Resources\CmsContents\CmsContentResource;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

/** A normal multipart form that posts to AdminReviewImportController, as UploadCmsMedia does for a picture. */
class ImportCmsReview extends Page
{
    protected static string $resource = CmsContentResource::class;

    protected static ?string $title = 'Tuo katsauksen aineisto';

    protected static ?string $breadcrumb = 'Tuo aineisto';

    public function content(Schema $schema): Schema
    {
        return $schema->components([Section::make()->schema([View::make('filament.cms.review-import')])]);
    }
}
