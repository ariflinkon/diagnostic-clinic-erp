<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdmissionPayment extends TenantModel
{
    protected $table = 'admission_payments';

    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
