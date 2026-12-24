<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Counter extends TenantModel
{
    protected $table = 'counters';

    protected $attributes = ['next_bill' => 1, 'active' => true];

    protected $casts = ['active' => 'boolean'];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }
}
