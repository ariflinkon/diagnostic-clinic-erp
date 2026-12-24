<?php

namespace App\Models;

use App\Casts\Sealed;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Birth extends TenantModel
{
    protected $table = 'births';

    protected $casts = ['born_at' => 'datetime', 'details' => Sealed::class.':json'];

    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }

    public function baby(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'baby_id');
    }
}
