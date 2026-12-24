<?php

namespace App\Models;

use App\Casts\Sealed;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends TenantModel
{
    protected $table = 'orders';

    protected $attributes = ['state' => 'billed', 'run' => 1, 'urgent' => false];

    protected $casts = ['comment' => Sealed::class, 'urgent' => 'boolean', 'promised_at' => 'datetime', 'entered_at' => 'datetime', 'verified_at' => 'datetime', 'approved_at' => 'datetime', 'delivered_at' => 'datetime'];

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class, 'bill_id');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id');
    }

    public function test(): BelongsTo
    {
        return $this->belongsTo(Test::class, 'test_id');
    }

    public function sample(): BelongsTo
    {
        return $this->belongsTo(Sample::class, 'sample_id');
    }

    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class, 'machine_id');
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(BillLine::class, 'bill_line_id');
    }

    public function results(): HasMany
    {
        return $this->hasMany(Result::class, 'order_id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(Report::class, 'order_id');
    }
}
