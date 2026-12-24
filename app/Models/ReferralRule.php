<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReferralRule extends TenantModel
{
    protected $table = 'referral_rules';

    protected $attributes = ['active' => true];

    protected $casts = ['active' => 'boolean'];

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(Referrer::class);
    }

    public function test(): BelongsTo
    {
        return $this->belongsTo(Test::class);
    }
}
