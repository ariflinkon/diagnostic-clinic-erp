<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attendance extends TenantModel
{
    protected $table = 'attendances';

    protected $attributes = ['kind' => 'present'];

    protected $casts = ['day' => 'date:Y-m-d', 'in_at' => 'datetime', 'out_at' => 'datetime'];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
