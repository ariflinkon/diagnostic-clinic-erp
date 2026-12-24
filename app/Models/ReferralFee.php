<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReferralFee extends TenantModel
{
    protected $table = 'referral_fees';

    protected $attributes = ['to_patient' => false];

    protected $casts = ['day' => 'date:Y-m-d', 'to_patient' => 'boolean'];

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(Referrer::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
