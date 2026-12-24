<?php

namespace App\Services;

use App\Exceptions\Refused;
use App\Models\Member;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/** The six digits for changing places at a counter and for signing. Five mistakes close it for 15 minutes. */
final class Pins
{
    private const TRIES = 5;

    private const MINUTES = 15;

    public static function set(Member $member, string $pin): void
    {
        if (! preg_match('/^\d{6}$/', $pin) || preg_match('/^(\d)\1{5}$/', $pin) || str_contains('01234567890 09876543210', $pin)) {
            throw new Refused('PIN ৬ সংখ্যার হবে, আর 111111 বা 123456-এর মতো সহজ হবে না।', 'PIN_WEAK');
        }
        $member->forceFill(['pin' => Hash::make($pin), 'pin_failed' => 0, 'pin_locked_until' => null])->save();
    }

    public static function check(Member $member, ?string $pin): void
    {
        // The row is locked, so many tries at once count one by one. The count is kept although the request is refused.
        $refused = DB::transaction(function () use ($member, $pin): ?Refused {
            $row = Member::whereKey($member->id)->lockForUpdate()->firstOrFail();
            if ($row->pin === null) {
                return new Refused('আগে নিজের PIN বসান।', 'PIN_MISSING');
            }
            if ($row->pin_locked_until?->isFuture()) {
                return new Refused('৫ বার ভুল হয়েছে। ১৫ মিনিট পরে আবার চেষ্টা করুন।', 'PIN_LOCKED', status: 429);
            }
            if (is_string($pin) && Hash::check($pin, $row->pin)) {
                $row->forceFill(['pin_failed' => 0, 'pin_locked_until' => null])->save();

                return null;
            }
            $failed = $row->pin_failed + 1;
            $row->forceFill(['pin_failed' => $failed >= self::TRIES ? 0 : $failed, 'pin_locked_until' => $failed >= self::TRIES ? now()->addMinutes(self::MINUTES) : null])->save();

            return new Refused('PIN মেলেনি।', 'PIN_WRONG', ['left' => max(0, self::TRIES - $failed)]);
        });
        if ($refused !== null) {
            throw $refused;
        }
    }
}
