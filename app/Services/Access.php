<?php

namespace App\Services;

use App\Exceptions\Refused;
use App\Models\Bill;
use App\Models\Org;

/** What the package of an organisation allows. Only new bills, serials and admissions stop when it ends: work that has begun, links of patients and the export go on. */
final class Access
{
    private const GRACE_DAYS = 7;

    /** @return array{state: 'active'|'grace'|'ended'|'none', ends_at: ?int, trial: bool, plan: ?string} */
    public static function of(Org $org): array
    {
        $a = $org->access;
        if ($org->is_demo) {
            return ['state' => 'active', 'ends_at' => null, 'trial' => false, 'plan' => 'demo'];
        }
        if ($org->suspended_at !== null) {
            return ['state' => 'ended', 'ends_at' => $a['ends_at'] ?? null, 'trial' => false, 'plan' => $a['plan'] ?? null];
        }
        if ($a === null) {
            return ['state' => 'none', 'ends_at' => null, 'trial' => false, 'plan' => null];
        }
        $end = $a['ends_at'] ?? null;
        $running = ($a['active'] ?? false) && ($end === null || $end > time());
        $grace = ! $running && ! in_array($a['status'] ?? '', ['suspended', 'revoked'], true) && $end !== null && max($a['grace_until'] ?? 0, $end + self::GRACE_DAYS * 86400) > time();

        return ['state' => $running ? 'active' : ($grace ? 'grace' : 'ended'), 'ends_at' => $end, 'trial' => (bool) ($a['trial'] ?? false), 'plan' => $a['plan'] ?? null];
    }

    public static function mustBeOpen(Org $org): void
    {
        if (in_array(self::of($org)['state'], ['ended', 'none'], true)) {
            throw new Refused('প্যাকেজের মেয়াদ শেষ, তাই নতুন বিল বন্ধ। আগে নেওয়া নমুনার রিপোর্ট, ডেলিভারি ও তথ্য নামানো চলবে।', 'ACCESS_ENDED', ['plans' => Hub::url('tools/'.config('clinic.code').'/plans')], 402);
        }
    }

    /** Whether the package has a part. Everything for the safety of patients is in every package and is not asked here. */
    public static function has(Org $org, string $part): bool
    {
        $allowed = $org->access['entitlements'] ?? null;
        if ($org->is_demo) {
            return true;
        }
        if (is_array($allowed)) {
            return (bool) ($allowed[$part] ?? false);
        }
        $plan = (string) ($org->access['plan'] ?? '');

        return in_array($part, match (true) {
            str_starts_with($plan, 'chamber') => ['chamber'], str_starts_with($plan, 'both') => ['chamber', 'lab', 'clinic'], default => ['chamber', 'lab'],
        }, true);
    }

    /** Refuses to begin something the package does not have. What has begun, and what exists, is never held back by this. */
    public static function needs(Org $org, string $part, string $words): void
    {
        self::has($org, $part) || throw new Refused("$words আপনার প্যাকেজে নেই।", 'PACKAGE', ['part' => $part, 'plans' => Hub::url('tools/'.config('clinic.code').'/plans')], 402);
    }

    /** How many branches may be open. Without a number from the licence it is one. */
    public static function branches(Org $org): ?int
    {
        $most = $org->access['entitlements']['max_branches'] ?? 1;

        return $org->is_demo || $most === true || (int) $most <= 0 ? null : (int) $most;
    }

    /** Bills this month and the size that was bought. Passing it never stops the counter; the owner is told, and renews a bigger one. */
    public static function size(Org $org): array
    {
        $limit = $org->access['entitlements']['bills_month'] ?? null;

        return ['used' => Bill::where('day', '>=', now()->startOfMonth()->format('Y-m-d'))->where('practice', false)->count(), 'limit' => is_int($limit) ? $limit : null];
    }
}
