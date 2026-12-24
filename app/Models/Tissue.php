<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Tissue extends TenantModel
{
    protected $table = 'tissues';

    protected $casts = ['blocks' => 'array', 'pictures' => 'array'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
