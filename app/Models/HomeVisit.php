<?php

namespace App\Models;

use App\Casts\Sealed;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HomeVisit extends TenantModel
{
    protected $table = 'home_visits';

    protected $attributes = ['state' => 'planned'];

    protected $casts = ['address' => Sealed::class, 'at' => 'datetime'];

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
