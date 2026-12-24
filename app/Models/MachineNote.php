<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MachineNote extends TenantModel
{
    protected $table = 'machine_notes';

    protected $casts = ['next_on' => 'date:Y-m-d'];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_id');
    }
}
