<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\Branch;
use App\Models\Entry;
use App\Services\Ledger;
use App\Services\OrgSetup;
use App\Services\PatientDesk;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Real processes on a real MariaDB. Rows are written for good, so this class empties the tables itself. */
class CounterRaceTest extends TestCase
{
    use DatabaseTruncation;

    protected $exceptTables = ['migrations'];

    protected function tearDown(): void
    {
        $this->truncateTablesForAllConnections();
        parent::tearDown();
    }

    public function test_30_two_counters_at_once(): void
    {
        $this->org();
        OrgSetup::counter(Branch::first(), 'কাউন্টার ২');
        app(PatientDesk::class)->create(['name' => 'Race Demo']);
        $start = microtime(true) + 1.2;
        $env = collect(['APP_KEY', 'PATIENT_KEY', 'DB_CONNECTION', 'DB_HOST', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD', 'CACHE_STORE', 'APP_ENV'])->mapWithKeys(fn ($k) => [$k => env($k)])->all();
        // Two at counter A, so the same series is asked for at once as well.
        $all = array_map(function ($job) use ($start, $env) {
            $p = new Process([PHP_BINARY, base_path('tests/Support/race.php'), $job[0], (string) $job[1], (string) $start], base_path(), $env, timeout: 120);
            $p->start();

            return $p;
        }, [['A', 50], ['A', 50], ['B', 100]]);
        foreach ($all as $p) {
            $p->wait();
            $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput().$p->getOutput());
        }
        $this->assertSame(200, Bill::count());
        foreach (['A', 'B'] as $letter) {
            $this->assertSame(range(1, 100), Bill::where('no', 'like', "$letter-%")->orderBy('seq')->pluck('seq')->all());
        }
        $this->assertSame(200 * 25000, Ledger::balance('1000'));
        $this->assertSame(200 * 15000, Ledger::balance('1100'));
        $this->assertSame(200 * 40000, -Ledger::balance('4000'));
        $this->assertSame([range(1, 400), null], [Entry::orderBy('no')->pluck('no')->all(), Ledger::broken()]);
        $this->assertSame(0, (int) DB::table('bills')->whereColumn('paid', '>', 'net')->count());
    }
}
