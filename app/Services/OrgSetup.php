<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Counter;
use App\Models\Member;
use App\Models\Org;
use App\Models\User;
use App\Support\Series;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;

final class OrgSetup
{
    /** The organisation, its owner, one branch and the books. Asking twice gives the same one. */
    public function create(User $owner, string $name, string $kind, array $more = []): Org
    {
        return DB::transaction(function () use ($owner, $name, $kind, $more) {
            User::whereKey($owner->id)->lockForUpdate()->first();
            if (! ($more['is_demo'] ?? false) && $known = Org::where('owner_id', $owner->id)->first()) {
                return $known;
            }
            $org = Org::create(['owner_id' => $owner->id, 'name' => $name, 'kind' => in_array($kind, Org::KINDS, true) ? $kind : 'diagnostic', 'settings' => [], 'is_demo' => $more['is_demo'] ?? false, 'address' => $more['address'] ?? null, 'phone' => $more['phone'] ?? null]);
            Tenant::run($org, function () use ($owner) {
                $branch = Branch::create(['name' => 'প্রধান শাখা']);
                Member::create(['user_id' => $owner->id, 'name' => $owner->name, 'roles' => ['owner'], 'branch_id' => null, 'discount_limit' => '100']);
                Ledger::open();
                self::counter($branch, 'কাউন্টার ১');
            });

            return $org;
        });
    }

    public static function counter(Branch $branch, string $name): Counter
    {
        return DB::transaction(function () use ($branch, $name) {
            DB::table('org_locks')->where('org_id', Tenant::id())->lockForUpdate()->first();

            return Counter::create(['branch_id' => $branch->id, 'letter' => Series::letter(Counter::count() + 1), 'name' => $name]);
        });
    }
}
