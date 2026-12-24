<?php

namespace App\Models;

use App\Casts\Sealed;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Study extends TenantModel
{
    protected $table = 'studies';

    protected $attributes = ['state' => 'waiting', 'seen_all' => false, 'pregnancy_asked' => false];

    protected $casts = ['sections' => Sealed::class.':json', 'measures' => Sealed::class.':json', 'pregnancy' => Sealed::class.':json', 'pictures' => 'array', 'films' => 'array', 'seen_all' => 'boolean', 'pregnancy_asked' => 'boolean', 'scheduled_at' => 'datetime', 'taken_at' => 'datetime'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function reader(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'reader_id');
    }
}
