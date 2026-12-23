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
use ReflectionClass;
use Tests\TestCase;

/** No capability belongs to only one side: the panel and the commands do the same through the same services. */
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
    ];

    /** The services that read for an operation. The writers are every class in Actions/. */
    private const READERS = [
        'ContentHistory', 'ContentRepository', 'ContentSearch', 'Documents\DocumentSchema', 'Media\AssetRepository',
        'Publication\ImpactCalculator', 'Rendering\PreviewRenderer', 'RevisionComparison',
    ];

    public function test_each_command_and_its_place_in_the_panel_use_the_same_services(): void
    {
        $commands = array_filter(Artisan::all(), fn ($command) => $command instanceof CmsCommand);
        $this->assertEqualsCanonicalizing(array_keys($commands), array_keys(self::PANEL));

        $byCommands = $byPanel = [];
        foreach (self::PANEL as $name => $panel) {
            $command = $this->services($commands[$name]::class);
            $offered = array_merge(...array_map($this->services(...), $panel));
            $this->assertNotSame([], $command, $name);
            $this->assertSame([], array_values(array_diff($command, $offered)), $name);
            array_push($byCommands, ...$command);
            array_push($byPanel, ...$offered);
        }

        $actions = array_values(array_filter(
            array_map(fn (string $file) => 'Actions\\'.basename($file, '.php'), glob(app_path('Services/Cms/Actions/*.php'))),
            fn (string $class) => method_exists("App\\Services\\Cms\\{$class}", 'handle'),
        ));
        $this->assertEqualsCanonicalizing($actions, $this->onlyActions($byCommands));
        $this->assertEqualsCanonicalizing($actions, $this->onlyActions($byPanel));
    }

    /** @return list<string> the imported services that perform an operation, relative to App\Services\Cms */
    private function services(string $class): array
    {
        preg_match_all('/^use App\\\\Services\\\\Cms\\\\([\w\\\\]+);/m', (string) file_get_contents((new ReflectionClass($class))->getFileName()), $matches);

        return array_values(array_filter(
            $matches[1],
            fn (string $service) => in_array($service, self::READERS, true) || str_starts_with($service, 'Actions\\'),
        ));
    }

    /**
     * @param  list<string>  $services
     * @return list<string>
     */
    private function onlyActions(array $services): array
    {
        return array_values(array_unique(array_filter($services, fn (string $service) => str_starts_with($service, 'Actions\\'))));
    }
}
