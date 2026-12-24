<?php

namespace App\Http\Controllers;

use App\Models\Counter;
use App\Models\Member;
use App\Models\Org;
use App\Services\SampleDesk;
use App\Support\Catalogue;
use App\Support\Desks;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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
        return Inertia::render('Learn', ['desk' => $desk]);
    }

    /** Walks around a demo organisation without an account. Only on a server where it is switched on, and never into a real organisation. */
    public function demo(Request $request, ?string $role = null): RedirectResponse
    {
        abort_unless(config('clinic.demo_login'), 404);
        $org = Org::where('is_demo', true)->when($request->query('kind'), fn ($q, $k) => $q->where('kind', $k))->orderBy('id')->firstOrFail();
        $member = Member::withoutGlobalScope('org')->where('org_id', $org->id)->where('active', true)->whereNotNull('user_id')->when($role, fn ($q) => $q->whereJsonContains('roles', $role))->orderBy('id')->firstOrFail();
        Auth::loginUsingId($member->user_id);
        $request->session()->regenerate();
        $request->session()->put('member_id', $member->id);
        $request->session()->forget(['locked', 'pin_org']);

        $key = 'demo-'.hash_hmac('sha256', (string) $org->id, (string) config('app.key'));
        Counter::withoutGlobalScope('org')->where('org_id', $org->id)->orderBy('id')->limit(1)->update(['device_hash' => hash('sha256', $key)]);

        return redirect()->route('home')->withCookie(cookie('counter', $key, 60 * 24, $request->getBasePath() ?: '/', null, $request->isSecure(), true, false, 'lax'));
    }
}
