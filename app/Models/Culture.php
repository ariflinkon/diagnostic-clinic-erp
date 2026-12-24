<?php

namespace App\Models;

use App\Casts\Sealed;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Culture extends TenantModel
{
    protected $table = 'cultures';

    protected $attributes = ['final' => false];

    protected $casts = ['organisms' => Sealed::class.':json', 'final' => 'boolean'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
