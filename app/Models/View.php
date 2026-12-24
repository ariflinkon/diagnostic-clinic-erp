<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class View extends TenantModel
{
    use AppendOnly;

    protected $table = 'views';

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_id');
    }
}
