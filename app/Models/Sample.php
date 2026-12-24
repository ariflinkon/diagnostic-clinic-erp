<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sample extends TenantModel
{
    protected $table = 'samples';

    protected $attributes = ['state' => 'waiting'];

    protected $casts = ['taken_at' => 'datetime', 'sent_at' => 'datetime', 'received_at' => 'datetime', 'stored_at' => 'datetime', 'discarded_at' => 'datetime', 'rejected_at' => 'datetime', 'keep_until' => 'date:Y-m-d'];

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class, 'bill_id');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'sample_id');
    }

    public function taker(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'taken_by');
    }
}
