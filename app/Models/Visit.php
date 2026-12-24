<?php

namespace App\Models;

use App\Casts\Sealed;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Visit extends TenantModel
{
    protected $table = 'visits';

    protected $attributes = ['printed' => 0];

    protected $casts = ['complaints' => Sealed::class, 'examination' => Sealed::class, 'vitals' => Sealed::class.':json', 'diagnosis' => Sealed::class, 'advice' => Sealed::class, 'medicines' => Sealed::class.':json', 'test_ids' => 'array', 'follow_up' => 'date:Y-m-d', 'finished_at' => 'datetime', 'follow_told_at' => 'datetime'];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function serial(): BelongsTo
    {
        return $this->belongsTo(Serial::class);
    }
}
