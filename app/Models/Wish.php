<?php

namespace App\Models;

use App\Casts\Sealed;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Wish extends TenantModel
{
    protected $table = 'wishes';

    protected $attributes = ['state' => 'open'];

    protected $casts = ['what' => Sealed::class, 'answer' => Sealed::class, 'answered_at' => 'datetime'];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
