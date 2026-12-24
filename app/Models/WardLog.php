<?php

namespace App\Models;

use App\Casts\Sealed;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WardLog extends TenantModel
{
    protected $table = 'ward_logs';

    protected $casts = ['data' => Sealed::class.':json', 'at' => 'datetime'];

    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function wardOrder(): BelongsTo
    {
        return $this->belongsTo(WardOrder::class, 'ward_order_id');
    }
}
