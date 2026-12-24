<?php

use App\Http\Middleware\Safe;
use App\Http\Middleware\Shell;
use App\Http\Middleware\Work;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', commands: __DIR__.'/../routes/console.php', health: '/up', then: fn () => \Illuminate\Support\Facades\Route::middleware('throttle:240,1')->group(__DIR__.'/../routes/machine.php'))
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['work' => Work::class]);
        $middleware->web(append: [Safe::class, Shell::class]);
        // The organisation of the session is known before the page is made.
        $middleware->priority([\Illuminate\Cookie\Middleware\EncryptCookies::class, \Illuminate\Session\Middleware\StartSession::class, \Illuminate\View\Middleware\ShareErrorsFromSession::class, \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class, Safe::class, Shell::class, Work::class]);
        // Only when a proxy stands in front; else anybody could write their own address.
        filled(env('TRUSTED_PROXIES')) && $middleware->trustProxies(at: explode(',', env('TRUSTED_PROXIES')));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['pin', 'code', 'last4']);
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*', 'machine/*', 'site/*') || $request->expectsJson());
    })->create();
