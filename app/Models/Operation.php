<?php

namespace App\Models;

use App\Casts\Sealed;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Operation extends TenantModel
{
    protected $table = 'operations';

    protected $attributes = ['minutes' => 60, 'surgeon_fee' => 0, 'charge' => 0, 'state' => 'planned'];

    protected $casts = ['name' => Sealed::class, 'note' => Sealed::class, 'starts_at' => 'datetime', 'started_at' => 'datetime', 'done_at' => 'datetime', 'before' => 'array', 'after' => 'array', 'used' => 'array'];

    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }

    public function surgeon(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'surgeon_id');
    }

    public function assistant(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'assistant_id');
    }

    public function anaesthetist(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'anaesthetist_id');
    }
}
