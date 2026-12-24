<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ControlRun extends TenantModel
{
    protected $table = 'control_runs';

    protected $casts = ['values' => 'array', 'run_at' => 'datetime', 'fixed_at' => 'datetime'];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_id');
    }
}
