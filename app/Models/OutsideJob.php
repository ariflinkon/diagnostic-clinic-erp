<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OutsideJob extends TenantModel
{
    protected $table = 'outside_jobs';

    protected $casts = ['sent_at' => 'datetime', 'due_at' => 'datetime', 'back_at' => 'datetime'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function lab(): BelongsTo
    {
        return $this->belongsTo(OutsideLab::class, 'outside_lab_id');
    }
}
