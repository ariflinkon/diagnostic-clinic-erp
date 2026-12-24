<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Shift extends TenantModel
{
    protected $table = 'shifts';

    protected $casts = ['day' => 'date:Y-m-d', 'opened_at' => 'datetime', 'closed_at' => 'datetime', 'counted' => 'array', 'expected' => 'array'];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_id');
    }

    public function counter(): BelongsTo
    {
        return $this->belongsTo(Counter::class, 'counter_id');
    }
}
