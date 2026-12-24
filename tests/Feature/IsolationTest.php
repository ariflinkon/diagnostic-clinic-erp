<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\Patient;
use App\Models\TenantModel;
use App\Services\PatientDesk;
use App\Support\Search;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Tests\TestCase;

class IsolationTest extends TestCase
{
    use RefreshDatabase;

    /** Tables without an organisation, and why. A new table that is not here needs org_id. */
    private const SHARED = ['migrations', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'sessions', 'users', 'orgs', 'rules', 'platform_settings', 'platform_log', 'platform_files'];

    public function test_every_table_and_model_belongs_to_an_organisation(): void
    {
        $models = [];
        foreach (glob(app_path('Models/*.php')) as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');
            if (class_exists($class) && is_subclass_of($class, TenantModel::class) && ! (new \ReflectionClass($class))->isAbstract()) {
                $models[] = (new $class)->getTable();
            }
        }
        foreach (array_column(Schema::getTables(DB::getDatabaseName()), 'name') as $table) {
            if (! in_array($table, self::SHARED, true)) {
                $this->assertTrue(Schema::hasColumn($table, 'org_id'), "$table has no org_id");
                in_array($table, ['patient_tokens', 'org_locks'], true) || $this->assertContains($table, $models, "$table has no model with the limit");
            }
        }
    }

    public function test_26_one_organisation_never_reads_another(): void
    {
        $this->org(name: 'এক');
        $bill = $this->bill(['cbc']);
        $this->org(name: 'দুই');
        $this->assertSame([0, 0, 0], [Bill::count(), Patient::count(), Search::patients('01712345678')->count()]);
        $this->assertNull(Patient::find($bill->patient_id));
        $this->expectException(LogicException::class);
        $bill->update(['net' => 1]);
    }

    public function test_nothing_is_read_without_an_organisation(): void
    {
        $this->org();
        Tenant::leave();
        $this->expectException(LogicException::class);
        Bill::count();
    }

    public function test_patients_are_unreadable_in_the_database_and_still_found(): void
    {
        $this->org();
        $desk = app(PatientDesk::class);
        $patient = $desk->create(['name' => 'মোসাম্মৎ রহিমা বেগম', 'phone' => '+8801712-345678', 'age' => '৩৪', 'sex' => 'female', 'nid' => '1234567890']);
        $desk->create(['name' => 'Abdul Karim', 'phone' => '01712345678', 'age' => '5m', 'sex' => 'male']);
        $row = json_encode(DB::table('patients')->first());
        foreach (['রহিমা', '1712', '1234567890'] as $secret) {
            $this->assertStringNotContainsString($secret, $row);
        }
        foreach (['01712345678', '০১৭১২৩৪', '5678', 'রহিমা', 'রহীমা বে', 'P-1'] as $typed) {
            $this->assertContains($patient->id, Search::patients($typed)->pluck('id')->all(), $typed);
        }
        $this->assertSame([], Search::patients('রহিমুল')->all());
        $this->assertCount(2, Search::patients('01712345678'));
        $this->refused('ALIKE', fn () => $desk->create(['name' => 'রহিমা বেগম', 'phone' => '01712345678']));
    }

    public function test_two_patients_are_joined_and_separated_again(): void
    {
        $this->org();
        $a = $this->bill(['cbc']);
        $b = $this->bill(['cre'], ['patient' => ['name' => 'রহিমা', 'phone' => '01812345678']]);
        [$one, $two] = [$a->patient_id, $b->patient_id];
        app(PatientDesk::class)->merge(Patient::find($one), Patient::find($two));
        $this->assertSame([2, 0], [Bill::where('patient_id', $one)->count(), Search::patients('01812345678')->count()]);
        app(PatientDesk::class)->separate(Patient::find($two));
        $this->assertSame([$one, $two], Bill::orderBy('id')->pluck('patient_id')->all());
    }
}
