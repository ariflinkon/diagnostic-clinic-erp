<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Stay extends TenantModel
{
    protected $table = 'stays';

    protected $casts = ['from_at' => 'datetime', 'to_at' => 'datetime'];

    public function bed(): BelongsTo
    {
        return $this->belongsTo(Bed::class);
    }

    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }
}
