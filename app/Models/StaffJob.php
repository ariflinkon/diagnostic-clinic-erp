<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffJob extends TenantModel
{
    protected $table = 'jobs_of_staff';

    protected $attributes = ['salary' => 0, 'shift_from' => '09:00', 'shift_to' => '17:00'];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
