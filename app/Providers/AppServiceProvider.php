<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // What a function was called with, a name perhaps, never gets into a log.
        ini_set('zend.exception_ignore_args', '1');
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());
        RateLimiter::for('open', fn (Request $request) => Limit::perMinute(40)->by($request->ip()));
        // The tool lives in a folder of the website, so addresses in messages and QR codes are always made from APP_URL.
        if (! $this->app->runningUnitTests() && filled(config('app.url')) && ! $this->app->isLocal()) {
            URL::forceRootUrl(config('app.url'));
            str_starts_with(config('app.url'), 'https') && URL::forceScheme('https');
        }
    }
}
