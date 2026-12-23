<?php

use App\Services\Caching\ContractPriceCacheConflict;
use App\Services\Caching\ContractPriceCacheUnavailable;
use App\Support\DatabaseConnectionLost;
use App\Support\SelfReportedScheduledImportFailure;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Livewire\Exceptions\PayloadTooLargeException;
use Sentry\Laravel\Integration;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Trust all proxies (Railway, load balancers, etc.)
        $middleware->trustProxies(at: '*');

        // Livewire updates for public cached pages don't need CSRF/session-backed initial GET requests.
        $middleware->preventRequestForgery(except: [
            'livewire*/update',
        ]);

    })
    ->withExceptions(function (Exceptions $exceptions) {
        Integration::handles($exceptions);
        $exceptions->dontReport([ContractPriceCacheConflict::class, ContractPriceCacheUnavailable::class]);
        // The import already sent its own aggregate Issue; the scheduler log listeners still run.
        $exceptions->dontReportWhen(SelfReportedScheduledImportFailure::matches(...));
        $exceptions->render(function (ContractPriceCacheConflict|ContractPriceCacheUnavailable $exception) {
            return response('Hintatiedot ovat tilapäisesti poissa käytöstä. Yritä hetken kuluttua uudelleen.', 503, [
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Retry-After' => '30',
                'Cache-Control' => 'no-store, private',
            ]);
        });
        // A Livewire request or a form with a file above the limit. The admin panel shows its own text for 413.
        $exceptions->render(fn (PayloadTooLargeException|PostTooLargeException $exception) => response(
            'Lähetys on liian suuri, eikä mitään tallennettu. Palaa edelliselle sivulle ja yritä uudelleen pienemmällä tiedostolla tai lyhyemmällä tekstillä.', 413, [
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Cache-Control' => 'no-store, private',
            ],
        ));
        // A database restart is temporary: answer with a retryable 503, not a 500 error page.
        $exceptions->render(function (Throwable $exception) {
            if (! DatabaseConnectionLost::matches($exception)) {
                return null;
            }

            return response('Voltikka on tilapäisesti poissa käytöstä. Yritä hetken kuluttua uudelleen.', 503, [
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Retry-After' => '30',
                'Cache-Control' => 'no-store, private',
            ]);
        });
    })->create();
