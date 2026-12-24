<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Support extends TenantModel
{
    protected $table = 'supports';

    protected $attributes = ['looked' => 0];

    protected $casts = ['until' => 'datetime', 'ended_at' => 'datetime'];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
