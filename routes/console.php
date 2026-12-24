<?php

use App\Models\Org;
use App\Services\CriticalDesk;
use App\Support\Tenant;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('clinic:key', function () {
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
        Tenant::run($org, fn () => $org->hasLab() && app(CriticalDesk::class)->escalate());
    }
})->purpose('Tells the owner about dangerous results that nobody was told of');

Schedule::command('clinic:minute')->everyMinute()->withoutOverlapping();
