<?php

namespace App\Services;

use App\Support\Platform;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/** Whether this server can carry the software. For the day it is put here or moved. */
final class Fit
{
    /** @return list<array{?bool, string, string}> true is well, false must be put right, null is a choice that is still open */
    public static function look(): array
    {
        $key = fn (string $name) => strlen((string) base64_decode(Str::after((string) config($name), 'base64:'), true)) === 32;
        $extensions = array_values(array_filter(['curl', 'dom', 'fileinfo', 'gd', 'mbstring', 'openssl', 'pdo_mysql', 'zip'], fn ($e) => ! extension_loaded($e)));
        $version = self::quiet(fn () => (string) DB::scalar('select version()'));
        $minute = Cache::get('clinic.minute');
        $backup = self::quiet(fn () => Backup::last());
        $disk = function (string $name): bool {
            $file = 'check-'.Str::random(12);

            return (bool) self::quiet(fn () => Storage::disk($name)->put($file, 'x') && Storage::disk($name)->get($file) === 'x' && Storage::disk($name)->delete($file));
        };

        return [
            [PHP_VERSION_ID >= 80300, 'PHP '.PHP_VERSION, '8.3 or newer'],
            [$extensions === [], 'PHP extensions', 'switch on: '.implode(', ', $extensions)],
            [! config('app.debug') && app()->isProduction(), 'APP_ENV=production and APP_DEBUG=false', 'else errors are shown to visitors'],
            [str_starts_with((string) config('app.url'), 'https://'), 'APP_URL begins with https', 'patients must not be sent over an open line'],
            [! config('clinic.demo_login'), 'nobody can sign in without the website', 'CLINIC_DEMO_LOGIN=false, unless this server shows the demo and no real centre'],
            [$key('app.key'), 'APP_KEY', 'php artisan key:generate'],
            [$key('clinic.patient_key'), 'PATIENT_KEY', 'php artisan clinic:key'],
            [$key('clinic.backup.key'), 'BACKUP_KEY', 'php artisan clinic:key --backup'],
            [$version !== null, 'database '.($version ?? ''), 'DB_HOST, DB_DATABASE, DB_USERNAME, DB_PASSWORD'],
            [$disk((string) config('clinic.disk')), 'files can be written: '.config('clinic.disk'), 'look at CLINIC_DISK and the rights of storage/'],
            [$disk((string) config('clinic.backup.disk')), 'backups can be written: '.config('clinic.backup.disk'), 'look at BACKUP_DISK'],
            [filled(config('clinic.copy.disk')) ? $disk((string) config('clinic.copy.disk')) : null, 'a second place for backups', 'CLINIC_COPY_DISK, best inside the country'],
            [filled(config('clinic.hub.secret')) ?: null, 'HUB_SECRET', 'the same value as DIAGNOSTIC_TOOL_SECRET of the website; without it nobody can sign in'],
            [$minute !== null && now()->subMinutes(5)->lt($minute), 'cron runs every minute', '* * * * * php '.base_path('artisan').' schedule:run'],
            [$backup === null ? null : ! $backup['old'], 'a backup of the last day', 'php artisan clinic:backup'],
            [config('clinic.location') === 'unknown' ? null : true, 'CLINIC_LOCATION', 'owners are shown in which country this server stands'],
            [self::quiet(fn () => Platform::get('settings')) === null ? null : true, 'settings came from the website', 'open Diagnostic & Clinic in its admin once'],
        ];
    }

    private static function quiet(callable $do): mixed
    {
        try {
            return $do();
        } catch (Throwable) {
            return null;
        }
    }
}
