<?php

use App\Models\Org;
use App\Services\Backup;
use App\Services\CriticalDesk;
use App\Services\Fit;
use App\Services\Messenger;
use App\Services\WardDesk;
use App\Support\Tenant;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

Artisan::command('clinic:key {--backup}', function () {
    if ($this->option('backup')) {
        $this->line('BACKUP_KEY=base64:'.base64_encode(random_bytes(32)));

        return 0;
    }
    if (filled(config('clinic.patient_key'))) {
        $this->error('PATIENT_KEY is set already. A new one would make everything unreadable. To change it, move the old one to PATIENT_KEY_OLD first.');

        return 1;
    }
    $this->line('PATIENT_KEY=base64:'.base64_encode(random_bytes(32)));
    $this->info('Put this line in .env, and a copy in a safe that is not on this server. Without it no backup can be read.');

    return 0;
})->purpose('Makes the key that patients are encrypted with');

Artisan::command('clinic:minute', function () {
    foreach (Org::lazyById() as $org) {
        Tenant::run($org, function () use ($org) {
            $org->hasLab() && app(CriticalDesk::class)->escalate();
            Messenger::dues();
            Messenger::flush(20);
        });
    }
    Cache::forever('clinic.minute', now()->toDateTimeString());
})->purpose('Tells the owner about dangerous results that nobody was told of');

Artisan::command('clinic:night', function () {
    foreach (Org::lazyById() as $org) {
        Tenant::run($org, fn () => $org->hasClinic() && app(WardDesk::class)->midnight());
    }
})->purpose('Puts the night in a bed on the running bills');

Artisan::command('clinic:backup', function () {
    $this->info(Backup::run());
})->purpose('Makes an encrypted backup now');

Artisan::command('clinic:check', function () {
    $bad = 0;
    foreach (Fit::look() as [$ok, $what, $do]) {
        $ok === false && $bad++;
        $this->line(($ok === null ? 'not set  ' : ($ok ? 'ok       ' : 'WRONG    ')).$what.($ok === true || $do === '' ? '' : " -> $do"));
    }

    return $bad === 0 ? 0 : 1;
})->purpose('Says what this server lacks. Changes nothing');

Artisan::command('clinic:restore {name} {--force} {--disk=}', function (string $name) {
    $this->info(Backup::restore($name, (bool) $this->option('force'), $this->option('disk')).' rows are back.');
    $wrong = Backup::prove();
    $wrong === [] ? $this->info('Every entry of the books and every report matches its hash.') : $this->error("DO NOT WORK WITH THIS DATABASE:\n".implode("\n", $wrong));

    return $wrong === [] ? 0 : 1;
})->purpose('Puts a backup into an empty database and proves the books');

Artisan::command('clinic:demo {--days=30}', function () {
    // It empties the whole database, so every sign of a real centre stops it.
    if (! config('clinic.demo_login') || filled(config('clinic.hub.secret')) || (Schema::hasTable('orgs') && Org::where('is_demo', false)->exists())) {
        $this->error('This is not a server for the demonstration only. Nothing was done.');

        return 1;
    }
    $this->call('down', ['--retry' => 60]);
    try {
        $this->call('migrate:fresh', ['--force' => true]);
        Storage::disk(config('clinic.disk'))->deleteDirectory('orgs');
        $_ENV['DEMO_DAYS'] = (string) max(3, (int) $this->option('days'));
        $this->call('db:seed', ['--class' => DemoSeeder::class, '--force' => true]);
    } finally {
        $this->call('up');
    }

    return 0;
})->purpose('Wipes a server that shows only the demonstration and fills it again');

// Three times in the working day, because the invented day goes only as far as the hour it was made.
Schedule::command('clinic:demo')->cron('10 9,13,18 * * *')->when(fn () => config('clinic.demo_login') && app()->isProduction());
Schedule::command('clinic:backup')->dailyAt('02:30')->when(fn () => filled(config('clinic.backup.key')) && ! config('clinic.demo_login'));
Schedule::command('clinic:night')->dailyAt('00:05');
Schedule::command('clinic:minute')->everyMinute()->withoutOverlapping();
