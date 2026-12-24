<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Serial extends TenantModel
{
    protected $table = 'serials';

    protected $attributes = ['kind' => 'new', 'fee' => 0, 'state' => 'taken', 'priority' => 0, 'via' => 'desk'];

    protected $casts = ['day' => 'date:Y-m-d', 'arrived_at' => 'datetime', 'inside_at' => 'datetime', 'done_at' => 'datetime'];

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }
}
