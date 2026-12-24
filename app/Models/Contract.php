<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Contract extends TenantModel
{
    protected $table = 'contracts';

    protected $attributes = ['monthly' => 0, 'min_tests' => 0, 'profit_per_test' => 0];

    protected $casts = ['starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d'];

    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class);
    }
}
