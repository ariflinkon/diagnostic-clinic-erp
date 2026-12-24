<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Critical extends TenantModel
{
    protected $table = 'criticals';

    protected $attributes = ['state' => 'found'];

    protected $casts = ['found_at' => 'datetime', 'told_at' => 'datetime', 'escalated_at' => 'datetime'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function result(): BelongsTo
    {
        return $this->belongsTo(Result::class, 'result_id');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id');
    }

    public function calls(): HasMany
    {
        return $this->hasMany(CriticalCall::class, 'critical_id');
    }
}
