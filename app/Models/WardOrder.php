<?php

namespace App\Models;

use App\Casts\Sealed;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WardOrder extends TenantModel
{
    protected $table = 'ward_orders';

    protected $casts = ['text' => Sealed::class, 'times' => 'array', 'stopped_at' => 'datetime'];

    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
