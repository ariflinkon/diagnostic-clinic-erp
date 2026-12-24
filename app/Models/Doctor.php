<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Doctor extends TenantModel
{
    protected $table = 'doctors';

    protected $attributes = ['fee_new' => 0, 'fee_old' => 0, 'fee_report' => 0, 'old_days' => 30, 'centre_percent' => '0', 'tax_percent' => '0', 'minutes' => 10, 'daily_limit' => 40, 'late_minutes' => 0, 'online' => false, 'active' => true];

    protected $casts = ['hours' => 'array', 'away' => 'array', 'own' => 'array', 'late_on' => 'date:Y-m-d', 'online' => 'boolean', 'active' => 'boolean'];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
