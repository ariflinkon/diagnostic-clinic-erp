<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Org extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['settings' => 'array', 'access' => 'array', 'access_at' => 'datetime', 'suspended_at' => 'datetime', 'tried_at' => 'datetime', 'paid_at' => 'datetime', 'is_demo' => 'boolean', 'setup_done_at' => 'datetime', 'last_used_at' => 'datetime'];

    public const KINDS = ['chamber', 'diagnostic', 'lab', 'clinic', 'both'];

    /** What an organisation starts with. Limits with a medical meaning are empty until a qualified person sets them. */
    public const DEFAULTS = [
        'steps' => 3, 'max_discount' => '100', 'refund_after_sample' => 'approve', 'keep_days' => 7, 'busy_factor' => true,
        'delta_percent' => null, 'delta_days' => null, 'westgard' => ['1-3s', 'R-4s', '2-2s'], 'draw_order' => [], 'critical_minutes' => 30,
        'paper' => ['mode' => 'plain', 'size' => 'A4', 'top' => 45, 'bottom' => 25, 'left' => 12, 'right' => 12], 'tubes' => null, 'whatsapp_share' => true, 'home_collection' => false,
        'referral' => false, 'link' => true, 'lock_minutes' => 2, 'night' => null, 'reading_ai' => false, 'auto' => ['channel' => null, 'kinds' => []], 'consent_text' => [],
    ];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function setting(string $key): mixed
    {
        return data_get($this->settings, $key, data_get(self::DEFAULTS, $key));
    }

    public function put(string $key, mixed $value): void
    {
        $settings = $this->settings ?? [];
        data_set($settings, $key, $value);
        $this->update(['settings' => $settings]);
    }

    public function hasLab(): bool
    {
        return in_array($this->kind, ['diagnostic', 'lab', 'both'], true);
    }

    public function hasClinic(): bool
    {
        return in_array($this->kind, ['clinic', 'both'], true);
    }
}
