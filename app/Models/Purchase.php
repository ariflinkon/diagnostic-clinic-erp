<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Purchase extends TenantModel
{
    protected $table = 'purchases';

    protected $casts = ['day' => 'date:Y-m-d'];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }
}
