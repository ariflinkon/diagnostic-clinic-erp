<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Notice extends TenantModel
{
    protected $table = 'notices';

    protected $casts = ['day' => 'date:Y-m-d', 'sent_at' => 'datetime'];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
