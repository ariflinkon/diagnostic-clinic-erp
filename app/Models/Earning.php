<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Earning extends TenantModel
{
    protected $table = 'earnings';

    protected $attributes = ['centre' => 0, 'tax' => 0];

    protected $casts = ['day' => 'date:Y-m-d'];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
