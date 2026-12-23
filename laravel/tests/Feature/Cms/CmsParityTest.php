<?php

namespace Tests\Feature\Cms;

use App\Console\Commands\Cms\CmsCommand;
use App\Filament\Resources\CmsContents\Pages\CmsContentHistory;
use App\Filament\Resources\CmsContents\Pages\CreateCmsContent;
use App\Filament\Resources\CmsContents\Pages\EditCmsContent;
use App\Filament\Resources\CmsContents\Pages\ListCmsContents;
use App\Filament\Resources\CmsContents\Pages\PublishCmsContent;
use App\Filament\Resources\CmsMedia\Pages\EditCmsMedia;
use App\Filament\Resources\CmsMedia\Pages\ListCmsMedia;
use App\Http\Controllers\Cms\AdminMediaFileController;
use App\Http\Controllers\Cms\AdminMediaUploadController;
use App\Http\Controllers\Cms\AdminReviewImportController;
use App\Http\Controllers\Cms\PreviewController;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * No capability belongs to only one side. This is only the list of what each side offers; that both
 * sides give the same result is tested with their real requests in the other Cms tests.
 */
class CmsParityTest extends TestCase
{
    /** Where the panel offers what a command does. A new command needs a place here. */
    private const PANEL = [
        'cms:schema' => [EditCmsContent::class],
        'cms:list' => [ListCmsContents::class],
        'cms:show' => [EditCmsContent::class],
        'cms:save' => [CreateCmsContent::class, EditCmsContent::class],
        'cms:history' => [CmsContentHistory::class],
        'cms:compare' => [CmsContentHistory::class],
        'cms:restore' => [CmsContentHistory::class],
        'cms:preview' => [PreviewController::class],
        'cms:impact' => [PublishCmsContent::class],
        'cms:publish' => [PublishCmsContent::class],
        'cms:unpublish' => [PublishCmsContent::class],
        'cms:media-list' => [ListCmsMedia::class],
        'cms:media-show' => [EditCmsMedia::class],
        'cms:media-update' => [EditCmsMedia::class],
        'cms:media-upload' => [AdminMediaUploadController::class],
        'cms:media-download' => [AdminMediaFileController::class],
        'cms:review-import' => [AdminReviewImportController::class],
        'cms:review-list' => [CreateCmsContent::class, EditCmsContent::class],
    ];

    public function test_each_command_has_a_place_in_the_panel(): void
    {
        $commands = array_filter(Artisan::all(), fn ($command) => $command instanceof CmsCommand);
        $this->assertEqualsCanonicalizing(array_keys($commands), array_keys(self::PANEL));
        foreach (array_merge(...array_values(self::PANEL)) as $class) {
            $this->assertTrue(class_exists($class), $class);
        }
    }
}
