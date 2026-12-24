<?php

namespace App\Models;

use App\Casts\Sealed;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Report extends TenantModel
{
    protected $table = 'reports';

    protected $attributes = ['printed' => 0];

    protected $casts = ['snapshot' => Sealed::class.':json', 'own_entry' => 'boolean', 'approved_at' => 'datetime', 'signed_at' => 'datetime', 'scanned_at' => 'datetime', 'delivered_at' => 'datetime'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class, 'bill_id');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id');
    }
}
