<?php

namespace App\Models;

use App\Casts\Sealed;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CriticalCall extends TenantModel
{
    use AppendOnly;

    protected $table = 'critical_calls';

    protected $casts = ['told_to' => Sealed::class, 'phone' => Sealed::class, 'reached' => 'boolean', 'read_back' => 'boolean'];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_id');
    }
}
