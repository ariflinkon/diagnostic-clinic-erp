<?php

namespace App\Models;

use App\Casts\Sealed;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Delivery extends TenantModel
{
    protected $table = 'deliveries';

    protected $casts = ['taken_by' => Sealed::class, 'told_correction_at' => 'datetime'];

    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class, 'report_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_id');
    }
}
