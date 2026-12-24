<?php

namespace App\Models;

use App\Casts\Sealed;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Bill extends TenantModel
{
    protected $table = 'bills';

    protected $casts = ['day' => 'date:Y-m-d', 'urgent' => 'boolean', 'pregnant' => 'boolean', 'practice' => 'boolean', 'promised_at' => 'datetime', 'link_token' => Sealed::class, 'receipt_code' => Sealed::class,
        'link_until' => 'datetime', 'link_revoked_at' => 'datetime'];

    protected $hidden = ['org_id', 'link_hash', 'link_token', 'receipt_code'];

    public function lines(): HasMany
    {
        return $this->hasMany(BillLine::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function samples(): HasMany
    {
        return $this->hasMany(Sample::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function counter(): BelongsTo
    {
        return $this->belongsTo(Counter::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function due(): int
    {
        return max(0, $this->net - $this->paid);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
