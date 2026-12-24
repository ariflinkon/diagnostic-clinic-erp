<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Lot extends TenantModel
{
    protected $table = 'lots';

    protected $casts = ['expires_on' => 'date:Y-m-d', 'opened_on' => 'date:Y-m-d'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }
}
