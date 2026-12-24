<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Expense extends TenantModel
{
    protected $table = 'expenses';

    protected $casts = ['day' => 'date:Y-m-d'];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
