<?php

namespace App\Http\Middleware;

use App\Models\Counter;
use App\Services\Access;
use App\Services\Channels;
use App\Services\ReferralDesk;
use App\Services\SampleDesk;
use App\Services\SupportDesk;
use App\Support\Brand;
use App\Support\Desks;
use App\Support\Roles;
use App\Support\Tenant;
use Database\Seeders\DemoSeeder;
use Illuminate\Http\Request;
use Inertia\Middleware;

/** What every page of the tool knows. */
class Shell extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        return [...parent::share($request), 'brand' => fn () => Brand::now(), 'base' => rtrim($request->getBasePath(), '/'), 'locale' => app()->getLocale(), 'locked' => fn () => (bool) ($request->hasSession() && $request->session()->get('locked')),
            'work' => fn () => Tenant::known() && Tenant::member() !== null ? $this->work($request) : null];
    }

    private function work(Request $request): array
    {
        [$org, $me] = [Tenant::org(), Tenant::member()];
        $counter = self::counter($request);

        return [
            'me' => ['id' => $me->id, 'name' => $me->name, 'roles' => $me->roles, 'may' => Roles::of($me), 'has_pin' => $me->pin !== null, 'discount_limit' => $me->discount_limit],
            'org' => ['id' => $org->id, 'name' => $org->name, 'kind' => $org->kind, 'demo' => $org->is_demo, 'walk' => $org->is_demo && config('clinic.demo_login') ? DemoSeeder::PIN : null, 'share' => Channels::open($org, Channels::SHARE) && $org->setting('whatsapp_share'), 'lock_minutes' => $org->setting('lock_minutes'), 'home' => SampleDesk::homeAllowed(), 'referral' => ReferralDesk::on(now()->format('Y-m-d')), 'steps' => (int) $org->setting('steps'), 'setup_done' => $org->setup_done_at !== null],
            'support' => SupportDesk::phone(), 'counter' => $counter?->only(['id', 'letter', 'name', 'next_bill', 'branch_id']), 'desks' => Desks::of($me, $org), 'access' => Access::of($org) + ['over' => $me->isA('owner') && ! $org->is_demo && ($size = Access::size($org))['limit'] !== null && $size['used'] > $size['limit'] ? $size : null],
        ];
    }

    /** The counter this computer is paired with. */
    public static function counter(Request $request): ?Counter
    {
        $key = $request->cookie('counter');

        return is_string($key) && $key !== '' ? Counter::where('device_hash', hash('sha256', $key))->where('active', true)->first() : null;
    }
}
