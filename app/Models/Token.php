<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Token extends TenantModel
{
    protected $table = 'tokens';

    protected $attributes = ['state' => 'waiting', 'priority' => 0];

    protected $casts = ['day' => 'date:Y-m-d', 'called_at' => 'datetime'];

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class, 'bill_id');
    }
}
