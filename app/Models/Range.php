<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Range extends TenantModel
{
    protected $table = 'ranges';

    protected $casts = ['pregnant' => 'boolean', 'starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'approved_at' => 'datetime'];

    public function field(): BelongsTo
    {
        return $this->belongsTo(TestField::class, 'field_id');
    }
}
