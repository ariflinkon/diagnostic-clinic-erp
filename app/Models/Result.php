<?php

namespace App\Models;

use App\Casts\Sealed;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Result extends TenantModel
{
    protected $table = 'results';

    protected $attributes = ['run' => 1, 'current' => true, 'delta_open' => false];

    protected $casts = ['value' => Sealed::class, 'note' => Sealed::class, 'range' => 'array', 'current' => 'boolean', 'delta_open' => 'boolean', 'sample_at' => 'datetime'];

    public function field(): BelongsTo
    {
        return $this->belongsTo(TestField::class, 'field_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class, 'machine_id');
    }
}
