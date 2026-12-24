<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payslip extends TenantModel
{
    protected $table = 'payslips';

    protected $attributes = ['cut' => 0, 'advance' => 0];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
