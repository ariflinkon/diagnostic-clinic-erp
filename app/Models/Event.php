<?php

namespace App\Models;

use App\Casts\Sealed;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Event extends TenantModel
{
    use AppendOnly;

    protected $table = 'events';

    protected $casts = ['data' => Sealed::class.':json'];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_id');
    }
}
