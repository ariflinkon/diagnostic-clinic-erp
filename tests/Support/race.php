<?php

/** One counter that makes bills as fast as it can. CounterRaceTest starts two of them at the same moment. */
use App\Models\Counter;
use App\Models\Member;
use App\Models\Org;
use App\Models\Patient;
use App\Models\Test;
use App\Services\BillDesk;
use App\Support\Tenant;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Str;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
[, $letter, $count, $start] = $argv;
Tenant::enter(Org::firstOrFail());
Tenant::enter(Org::firstOrFail(), Member::firstOrFail());
$counter = Counter::where('letter', $letter)->firstOrFail();
$test = Test::where('code', 'cbc')->firstOrFail()->id;
$patient = Patient::firstOrFail()->id;
while (microtime(true) < (float) $start) {
    usleep(500);
}
for ($i = 0; $i < (int) $count; $i++) {
    app(BillDesk::class)->create($counter, ['uuid' => (string) Str::uuid(), 'patient_id' => $patient, 'items' => [['type' => 'test', 'id' => $test]], 'payments' => [['method' => 'cash', 'amount' => 25000]]]);
}
