<?php

use App\Http\Middleware\Safe;
use App\Http\Middleware\Shell;
use App\Http\Middleware\Work;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', commands: __DIR__.'/../routes/console.php', health: '/up', then: function () {
        Route::middleware('throttle:240,1')->group(__DIR__.'/../routes/machine.php');
        Route::group([], __DIR__.'/../routes/site.php');
    })
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['work' => Work::class, SubstituteBindings::class]);
        $middleware->web(append: [Safe::class, Shell::class]);
        // The organisation of the session is known before the page is made.
        $middleware->priority([EncryptCookies::class, StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class, Safe::class, Shell::class, Work::class, SubstituteBindings::class]);
        // Only when a proxy stands in front; else anybody could write their own address.
        filled(env('TRUSTED_PROXIES')) && $middleware->trustProxies(at: explode(',', env('TRUSTED_PROXIES')));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['pin', 'code', 'last4']);
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*', 'machine/*', 'site/*') || $request->expectsJson());
        // The frame's own English words, and names of classes, never reach a desk.
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            $words = [403 => 'এই কাজের অনুমতি আপনার নেই।', 404 => 'এটি আর নেই, বা কখনো ছিল না। পাতাটি আবার খুলুন।', 405 => 'এই ঠিকানা এভাবে চলে না।', 413 => 'ফাইলটি অনেক বড়।', 419 => 'পাতাটি পুরোনো হয়ে গেছে। আবার খুলুন।', 429 => 'অনেকবার চেষ্টা হয়েছে। এক মিনিট পরে আবার করুন।'];

            return $request->is('api/*') && isset($words[$e->getStatusCode()]) ? response()->json(['message' => $words[$e->getStatusCode()], 'reason' => 'HTTP_'.$e->getStatusCode()], $e->getStatusCode(), $e->getHeaders()) : null;
        });
    })->create();
