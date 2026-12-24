<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Control extends TenantModel
{
    protected $table = 'controls';

    protected $casts = ['expires_on' => 'date:Y-m-d', 'active' => 'boolean'];

    public function field(): BelongsTo
    {
        return $this->belongsTo(TestField::class, 'field_id');
    }

    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class, 'machine_id');
    }
}
