<?php

namespace App\Providers\Filament;

use App\Filament\Exports\ContractOrderClickCsvExport;
use App\Filament\Exports\PageFeedbackCsvExport;
use App\Filament\Exports\PressJournalistCsvExport;
use App\Http\Controllers\Cms\AdminMediaFileController;
use App\Http\Controllers\Cms\AdminMediaUploadController;
use App\Http\Controllers\Cms\AdminReviewImportController;
use App\Http\Controllers\Cms\PreviewController;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->colors([
                'primary' => Color::Amber,
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
                FilamentInfoWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ])
            ->authenticatedRoutes(function (Panel $panel): void {
                Route::get('/contract-order-clicks/export', ContractOrderClickCsvExport::class)
                    ->name('contract-order-clicks.export');
                Route::get('/page-feedback/export', PageFeedbackCsvExport::class)
                    ->name('page-feedback.export');
                // Not under /press-journalists/: the resource's view route /{record} would match it.
                Route::get('/press-journalists-export', PressJournalistCsvExport::class)
                    ->name('press-journalists.export');
                Route::get('/cms-preview/{content}/{revision?}', PreviewController::class)
                    ->where('revision', '[1-9][0-9]*|working|published')
                    ->name('cms-preview');
                // Livewire uploads stay closed (config/livewire.php), so a file comes with a normal form.
                Route::post('/cms-media-upload', AdminMediaUploadController::class)
                    ->name('cms-media-upload');
                Route::post('/cms-review-import', AdminReviewImportController::class)
                    ->name('cms-review-import');
                Route::get('/cms-media-file/{asset}/{variant}', AdminMediaFileController::class)
                    ->name('cms-media-file');
            });
    }
}
