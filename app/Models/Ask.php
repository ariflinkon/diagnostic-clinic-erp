<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Ask extends TenantModel
{
    protected $table = 'requests';

    protected $attributes = ['state' => 'open'];

    protected $casts = ['data' => 'array', 'decided_at' => 'datetime'];

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class, 'bill_id');
    }

    public function asker(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'asked_by');
    }
}
