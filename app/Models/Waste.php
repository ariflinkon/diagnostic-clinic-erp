<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Waste extends TenantModel
{
    protected $table = 'waste';

    protected $casts = ['day' => 'date:Y-m-d'];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
