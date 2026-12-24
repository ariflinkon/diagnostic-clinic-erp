<?php

namespace App\Models;

use App\Casts\Sealed;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Incident extends TenantModel
{
    protected $table = 'incidents';

    protected $attributes = ['state' => 'open'];

    protected $casts = ['at' => 'datetime', 'what' => Sealed::class, 'cause' => Sealed::class, 'changed' => Sealed::class];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
