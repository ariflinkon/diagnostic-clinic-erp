<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Rules of the whole country, such as who must sign a report. The super admin writes a new version with a date and a source; old reports keep theirs. */
class Rule extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['value' => 'array', 'starts_on' => 'date:Y-m-d'];

    /** The safe start, used until a rule is written. */
    public const DEFAULTS = [
        'signature' => ['signers' => 1, 'registered' => 1, 'electronic' => false, 'on_licence' => false],
        'referral' => ['allowed' => true],
        'home_collection' => ['allowed' => true, 'warning' => true],
        'price_cap' => [],
    ];

    public static function at(string $key, ?string $day = null): array
    {
        $row = self::where('key', $key)->where('starts_on', '<=', $day ?? now()->format('Y-m-d'))->orderByDesc('starts_on')->orderByDesc('id')->first();

        return ($row?->value ?? []) + self::DEFAULTS[$key] + ['version' => $row?->id ?? 0];
    }
}
