<?php

namespace App\Http\Controllers;

use App\Exceptions\Refused;
use App\Http\Middleware\Shell;
use App\Models\Counter;
use App\Models\Member;
use App\Models\Org;
use App\Models\Patient;
use App\Models\Test;
use App\Services\BillDesk;
use App\Services\PatientDesk;
use App\Services\Pins;
use App\Services\PriceList;
use App\Services\SampleDesk;
use App\Support\Catalogue;
use App\Support\Desks;
use App\Support\Tenant;
use Database\Seeders\DemoSeeder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class PageController extends Controller
{
    /** Names used on every desk, so a page does not ask for them. */
    private function words(): array
    {
        return ['depts' => Catalogue::DEPTS, 'tubes' => (Tenant::org()->setting('tubes') ?? []) + array_map(fn ($t) => ['name' => $t[0], 'colour' => $t[1]], Catalogue::TUBES), 'specimens' => Catalogue::SPECIMENS, 'reasons' => SampleDesk::REASONS];
    }

    public function desk(string $desk): Response
    {
        $mine = array_column(Desks::of(Tenant::member(), Tenant::org()), 'key');
        if ($desk === 'none' && $mine === []) {
            return Inertia::render('None');
        }
        in_array($desk, $mine, true) || abort(403);

        return Inertia::render('Desk', ['desk' => $desk, 'words' => $this->words()]);
    }

    public function setup(): Response
    {
        return Inertia::render('Setup', ['words' => $this->words()]);
    }

    public function settings(?string $part = null): Response
    {
        return Inertia::render('Settings', ['part' => $part, 'words' => $this->words()]);
    }

    public function learn(?string $desk = null): Response
    {
        return Inertia::render('Learn', ['demo' => (bool) config('clinic.demo_login'), 'desk' => $desk]);
    }

    /** Somebody learning gets a tube that belongs to nobody: no money, no message, not in any figure, and "practice" on every paper. */
    public function practice(Request $request): JsonResponse
    {
        $desk = $request->validate(['desk' => 'required|in:samples,lab'])['desk'];
        $tests = Test::where('active', true)->where('kind', 'lab')->orderByRaw("code = 'cbc' desc")->orderBy('id')->get()->filter(fn ($t) => PriceList::of('test', $t->id) !== null)->take(1);
        $tests->isEmpty() && throw new Refused('আগে কমপক্ষে একটি টেস্টের দাম বসাতে হবে।', 'NO_TEST');
        $patient = Patient::where('code', Tenant::org()->setting('practice_patient') ?? '')->first() ?? app(PatientDesk::class)->create(['name' => 'অনুশীলন রোগী', 'age' => '30', 'new_for_sure' => true]);
        Tenant::org()->put('practice_patient', $patient->code);
        $counter = Shell::counter($request) ?? Counter::where('active', true)->when(Tenant::member()->branch_id, fn ($q, $b) => $q->where('branch_id', $b))->firstOrFail();
        $bill = app(BillDesk::class)->create($counter, ['uuid' => (string) Str::uuid(), 'patient_id' => $patient->id, 'practice' => true, 'items' => $tests->map(fn ($t) => ['type' => 'test', 'id' => $t->id])->values()->all()]);
        if ($desk === 'lab') {
            $samples = app(SampleDesk::class);
            $bill->samples()->get()->each(fn ($s) => $samples->receive($samples->take($s, true)));
        }

        return response()->json(['no' => $bill->no, 'barcode' => $bill->samples()->value('barcode')], 201);
    }

    /** Walks around a demo organisation without an account. Only on a server where it is switched on, and never into a real organisation. */
    public function demo(Request $request, ?string $role = null): RedirectResponse
    {
        abort_unless(config('clinic.demo_login'), 404);
        $org = Org::where('is_demo', true)->when($request->query('kind'), fn ($q, $k) => $q->where('kind', $k))->orderBy('id')->firstOrFail();
        $member = Member::withoutGlobalScope('org')->where('org_id', $org->id)->where('active', true)->whereNotNull('user_id')->when($role, fn ($q) => $q->whereJsonContains('roles', $role))->orderBy('id')->firstOrFail();
        // Somebody who walked here before may have changed it.
        Tenant::run($org, fn () => Pins::set($member, DemoSeeder::PIN));
        Auth::loginUsingId($member->user_id);
        $request->session()->regenerate();
        $request->session()->put('member_id', $member->id);
        $request->session()->forget(['locked', 'pin_org']);

        $key = 'demo-'.hash_hmac('sha256', (string) $org->id, (string) config('app.key'));
        Counter::withoutGlobalScope('org')->where('org_id', $org->id)->orderBy('id')->limit(1)->update(['device_hash' => hash('sha256', $key)]);

        return redirect()->route('home')->withCookie(cookie('counter', $key, 60 * 24, $request->getBasePath() ?: '/', null, $request->isSecure(), true, false, 'lax'));
    }
}
