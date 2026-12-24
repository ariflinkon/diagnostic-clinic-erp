<?php

namespace App\Http\Controllers;

use App\Exceptions\Refused;
use App\Http\Middleware\Shell;
use App\Models\Counter;
use App\Models\Invitation;
use App\Models\Member;
use App\Models\Org;
use App\Models\User;
use App\Services\Hub;
use App\Services\Pins;
use App\Support\Desks;
use App\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/** Signing in is done by the website. Here is only which organisation, which counter and who stands at it. */
class SessionController extends Controller
{
    public function login(Request $request): RedirectResponse
    {
        $as = (int) $request->query('as');
        if (Auth::check() && $as > 0 && Auth::user()->hub_id !== $as) {
            Auth::logout();
            $request->session()->invalidate();
        }
        if (Auth::check()) {
            return $this->home($request);
        }
        // A server that shows only the demonstration has no accounts to sign in with.
        if (config('clinic.demo_login') && blank(config('clinic.hub.secret'))) {
            return redirect()->route('demo');
        }
        $state = Str::random(40);
        $request->session()->put('sso_state', $state);

        return redirect()->away(Hub::openUrl($state));
    }

    public function sso(Request $request): RedirectResponse
    {
        $state = $request->session()->pull('sso_state');
        abort_unless(is_string($state) && hash_equals($state, (string) $request->query('state')), 403);
        try {
            $answer = Hub::call('session', ['code' => (string) $request->query('code')]);
        } catch (Throwable) {
            return redirect()->route('login');
        }
        $person = $answer['user'];
        $user = User::updateOrCreate(['hub_id' => $person['id']], ['name' => $person['name'], 'email' => $person['email'] ?? null, 'locale' => ($person['locale'] ?? 'bn') === 'en' ? 'en' : 'bn', 'two_factor' => (bool) ($person['two_factor'] ?? false)]);
        $after = $request->session()->pull('after_login');
        $invited = $request->session()->pull('invitation');
        Auth::login($user);
        $request->session()->regenerate();
        $after && $request->session()->put('after_login', $after);
        ($org = Org::where('owner_id', $user->id)->where('is_demo', false)->first()) && Hub::store($org, $answer['access'] ?? null);
        $invited && $this->join($invited, $user);

        return $this->home($request);
    }

    private function home(Request $request): RedirectResponse
    {
        if ($request->user()->memberships()->isEmpty()) {
            return redirect()->away(Hub::startUrl());
        }
        $after = $request->session()->pull('after_login');

        return is_string($after) && str_starts_with($after, url('/')) ? redirect()->to($after) : redirect()->route('home');
    }

    public function start(): RedirectResponse
    {
        $desks = Desks::of(Tenant::member(), Tenant::org());
        if (Tenant::org()->setup_done_at === null && Tenant::member()->may('settings')) {
            return redirect()->route('setup');
        }

        return redirect()->route('desk', $desks[0]['key'] ?? 'none');
    }

    /** A link the owner sent. The person signs in with an account of their own. */
    public function invitation(Request $request, string $token): RedirectResponse
    {
        if (! Auth::check()) {
            $request->session()->put('invitation', $token);

            return redirect()->route('login');
        }
        $this->join($token, $request->user());

        return redirect()->route('home');
    }

    private function join(string $token, User $user): void
    {
        $found = Invitation::withoutGlobalScope('org')->where('token_hash', hash('sha256', $token))->whereNull('used_at')->where('expires_at', '>', now())->first();
        if ($found === null) {
            return;
        }
        Tenant::run(Org::findOrFail($found->org_id), fn () => DB::transaction(function () use ($found, $user) {
            $row = Invitation::whereKey($found->id)->whereNull('used_at')->lockForUpdate()->first();
            if ($row !== null && ! Member::where('user_id', $user->id)->exists()) {
                Member::findOrFail($row->member_id)->update(['user_id' => $user->id]);
                $row->update(['used_at' => now()]);
            }
        }));
    }

    /** Another organisation of the same person. */
    public function change(Request $request): RedirectResponse
    {
        $member = $request->user()->memberships()->firstWhere('id', (int) $request->input('member')) ?? abort(404);
        $request->session()->put('member_id', $member->id);
        $request->session()->forget(['pin_org', 'locked']);

        return redirect()->route('home');
    }

    public function logout(Request $request): RedirectResponse
    {
        $hub = $request->user()?->hub_id;
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->away($hub ? Hub::closeUrl($hub) : Hub::url('/'))->withoutCookie('desk');
    }

    // ------------------------------------------------------------------ the counter

    /** Makes this computer a counter. The key stays in this browser; the server only knows its hash. */
    public function pair(Request $request): JsonResponse
    {
        $counter = Counter::where('active', true)->findOrFail((int) $request->input('counter'));
        if ($counter->device_hash !== null && ! $request->boolean('replace')) {
            throw new Refused('এই কাউন্টারে আরেকটি কম্পিউটার যুক্ত আছে। বদলালে আগেরটি আর বিল করতে পারবে না।', 'PAIRED', status: 409);
        }
        $key = Str::random(64);
        $counter->update(['device_hash' => hash('sha256', $key)]);

        return response()->json(['ok' => true, 'counter' => $counter->only(['id', 'letter', 'name', 'next_bill'])])->withCookie(Cookie::make('counter', $key, 60 * 24 * 365 * 2, $request->getBasePath() ?: '/', null, $request->isSecure(), true, false, 'lax'));
    }

    public function people(Request $request): JsonResponse
    {
        $paired = Shell::counter($request) !== null;

        return response()->json($paired ? Member::where('active', true)->whereNotNull('pin')->orderBy('name')->get(['id', 'name', 'roles']) : Member::whereKey(Tenant::member()->id)->get(['id', 'name', 'roles']));
    }

    public function lock(Request $request): JsonResponse
    {
        Tenant::member()->pin !== null && $request->session()->put('locked', true);

        return response()->json(['locked' => (bool) $request->session()->get('locked')]);
    }

    /** The same person comes back, or on a paired computer somebody else takes over. */
    public function enter(Request $request): JsonResponse
    {
        $member = Member::where('active', true)->findOrFail((int) $request->input('member', Tenant::member()->id));
        if ($member->id !== Tenant::member()->id && Shell::counter($request) === null) {
            throw new Refused('PIN দিয়ে বদল শুধু যুক্ত করা কাউন্টারে হয়।', 'NOT_PAIRED', status: 403);
        }
        Pins::check($member, $request->input('pin'));
        $request->session()->put(['member_id' => $member->id, 'pin_org' => $member->org_id]);
        $request->session()->forget('locked');

        return response()->json(['ok' => true, 'desk' => Desks::of($member, Tenant::org())[0]['key'] ?? 'none']);
    }

    public function pin(Request $request): JsonResponse
    {
        $me = Tenant::member();
        if ($me->pin !== null) {
            Pins::check($me, $request->input('old'));
        } elseif ($me->user_id !== $request->user()->id) {
            throw new Refused('নিজের অ্যাকাউন্টে ঢুকে PIN বসান।', 'OWN_ACCOUNT', status: 403);
        }
        Pins::set($me, (string) $request->input('pin'));

        return response()->json(['ok' => true]);
    }

    public function locale(Request $request): JsonResponse
    {
        $request->user()->update(['locale' => $request->input('locale') === 'en' ? 'en' : 'bn']);

        return response()->json(['ok' => true]);
    }
}
