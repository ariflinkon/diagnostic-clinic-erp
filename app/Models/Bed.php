<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Bed extends TenantModel
{
    protected $table = 'beds';

    protected $attributes = ['kind' => 'bed', 'rate' => 0, 'col' => 1, 'row' => 1, 'state' => 'free', 'active' => true];

    protected $casts = ['active' => 'boolean'];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
