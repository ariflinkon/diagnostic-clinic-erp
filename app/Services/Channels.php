<?php

namespace App\Services;

use App\Exceptions\Refused;
use App\Models\ChannelUse;
use App\Models\Org;
use App\Support\Platform;

/** Which ways of writing to a patient exist at all, by package. A closed channel leaves no trace: no button, no setting, and calls are refused. */
final class Channels
{
    /** The software writes by itself, through a company that sends. */
    public const AUTO = ['whatsapp', 'sms', 'email'];

    /** Opens the WhatsApp of the centre itself with a finished text. Nothing is sent from here. */
    public const SHARE = 'share';

    public const ALL = ['whatsapp', 'sms', 'email', 'share'];

    /** The packages of section 11, smallest first. A size or a term is not a package of its own here. */
    public const PLANS = ['trial', 'chamber', 'diagnostic', 'both'];

    /** @return array<string, array{mode: string, cost: int, plans: array<string, array{on: bool, quota: ?int}>}> cost of one message in poisha */
    public static function now(): array
    {
        $saved = Platform::get('channels') ?? [];
        $all = [];
        foreach (self::ALL as $c) {
            $share = $c === self::SHARE;
            $one = $saved[$c] ?? [];
            $mode = $one['mode'] ?? ($share ? 'on' : 'off');
            $all[$c] = ['mode' => in_array($mode, ['off', 'test', 'on'], true) ? $mode : 'off', 'cost' => (int) ($one['cost'] ?? 0),
                'plans' => collect(self::PLANS)->mapWithKeys(fn ($p) => [$p => ['on' => (bool) ($one['plans'][$p]['on'] ?? $share), 'quota' => isset($one['plans'][$p]['quota']) ? (int) $one['plans'][$p]['quota'] : null]])->all()];
        }

        return $all;
    }

    /** @param array<string, mixed> $wanted */
    public static function save(array $wanted): void
    {
        foreach (self::AUTO as $c) {
            ($wanted[$c]['mode'] ?? 'off') === 'on' && ! Carrier::ready($c) && throw new Refused("$c cannot be switched on: the account of the sender is not complete.", 'CARRIER');
        }
        Platform::put('channels', array_intersect_key($wanted, array_flip(self::ALL)) + self::now());
    }

    public static function plan(Org $org): string
    {
        $plan = (string) ($org->access['plan'] ?? '');

        return match (true) {
            (bool) ($org->access['trial'] ?? false) => 'trial', str_starts_with($plan, 'chamber') => 'chamber', str_starts_with($plan, 'both') => 'both', default => 'diagnostic'
        };
    }

    public static function open(Org $org, string $channel): bool
    {
        $one = self::now()[$channel] ?? null;

        return $one !== null && $one['mode'] !== 'off' && ! ($org->is_demo && $channel !== self::SHARE) && $one['plans'][self::plan($org)]['on']
            && ($channel === self::SHARE || ! isset($org->access['entitlements']) || Access::has($org, 'auto_messages'));
    }

    public static function testing(string $channel): bool
    {
        return self::now()[$channel]['mode'] === 'test';
    }

    /** @return list<string> */
    public static function of(Org $org): array
    {
        return array_values(array_filter(self::AUTO, fn ($c) => self::open($org, $c)));
    }

    /** One message out of the month, in a single UPDATE that also checks the number. */
    public static function take(Org $org, string $channel): bool
    {
        $quota = self::now()[$channel]['plans'][self::plan($org)]['quota'];
        $key = ['channel' => $channel, 'month' => now()->format('Y-m')];
        ChannelUse::insertOrIgnore($key + ['org_id' => $org->id, 'created_at' => now(), 'updated_at' => now()]);

        return ChannelUse::where($key)->when($quota !== null, fn ($q) => $q->where('used', '<', $quota))->increment('used', 1, ['updated_at' => now()]) === 1;
    }

    /** 160 letters of the plain alphabet are one SMS, or 70 as soon as one Bangla letter is among them. */
    public static function parts(string $text): int
    {
        $plain = preg_match('/[^\x0A\x0D\x20-\x7E]/', $text) !== 1;
        $size = $plain ? strlen($text) : intdiv(strlen(mb_convert_encoding($text, 'UTF-16BE', 'UTF-8')), 2);
        [$one, $more] = $plain ? [160, 153] : [70, 67];

        return $size <= $one ? 1 : (int) ceil($size / $more);
    }
}
