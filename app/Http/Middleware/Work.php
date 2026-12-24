<?php

namespace App\Http\Middleware;

use App\Models\Member;
use App\Models\Org;
use App\Services\Hub;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Opens the organisation of this session. Its number is only ever in the session. */
class Work
{
    public function handle(Request $request, Closure $next, string $ability = ''): Response
    {
        $user = $request->user();
        if ($user === null) {
            $request->isMethod('GET') && ! $request->expectsJson() && $request->session()->put('after_login', $request->fullUrl());

            return $request->expectsJson() ? response()->json(['message' => 'আবার সাইন ইন করুন।', 'reason' => 'SIGN_IN'], 401) : redirect()->route('login');
        }
        // At a paired counter somebody else may have taken over with a PIN.
        $id = $request->session()->get('member_id');
        $member = $id === null ? null : Member::withoutGlobalScope('org')->where('active', true)->find($id);
        if ($member === null || ($member->user_id !== $user->id && $member->org_id !== $request->session()->get('pin_org'))) {
            $member = $user->memberships()->first();
            if ($member === null) {
                return redirect()->away(Hub::startUrl());
            }
            $request->session()->put('member_id', $member->id);
        }
        $org = Org::findOrFail($member->org_id);
        Tenant::enter($org, $member);
        try {
            if ($request->session()->get('locked') && ! $request->routeIs('pin.*', 'logout')) {
                // A page opens as the lock itself. Papers and answers stay shut, also when their address is typed.
                if ($request->is('api/*') || $request->expectsJson() || ! $request->isMethod('GET')) {
                    return response()->json(['message' => 'পর্দা ঢাকা। PIN দিন।', 'reason' => 'LOCKED'], 423);
                }

                return $next($request);
            }
            Hub::refresh($org);
            $org->last_used_at?->gt(now()->subMinutes(10)) || $org->forceFill(['last_used_at' => now()])->saveQuietly();
            if ($ability !== '' && ! collect(explode('|', $ability))->contains(fn ($a) => $member->may($a))) {
                return $request->expectsJson() ? response()->json(['message' => 'এই কাজের অনুমতি আপনার নেই।', 'reason' => 'FORBIDDEN'], 403) : abort(403);
            }

            return $next($request);
        } finally {
            app()->runningUnitTests() || Tenant::leave();
        }
    }
}
