<?php

namespace App\Support;

use App\Models\Member;
use App\Models\Org;
use LogicException;

/** The organisation of this request. It comes from the session, a counter or a link that was checked, never from what somebody sent. */
final class Tenant
{
    private static ?Org $org = null;

    private static ?Member $member = null;

    public static function enter(Org $org, ?Member $member = null): void
    {
        if ($member !== null && $member->org_id !== $org->id) {
            throw new LogicException('This person belongs to another organisation.');
        }
        self::$org = $org;
        self::$member = $member;
    }

    public static function leave(): void
    {
        self::$org = self::$member = null;
    }

    public static function id(): int
    {
        return self::org()->id;
    }

    public static function org(): Org
    {
        return self::$org ?? throw new LogicException('No organisation is chosen, so nothing of one can be read.');
    }

    public static function known(): bool
    {
        return self::$org !== null;
    }

    public static function member(): ?Member
    {
        return self::$member;
    }

    /** Work inside an organisation, and back to the one before. */
    public static function run(Org $org, callable $work, ?Member $member = null): mixed
    {
        $before = [self::$org, self::$member];
        self::enter($org, $member);
        try {
            return $work();
        } finally {
            [self::$org, self::$member] = $before;
        }
    }
}
