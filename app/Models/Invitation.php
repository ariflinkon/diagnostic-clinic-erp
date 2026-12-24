<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Invitation extends TenantModel
{
    protected $table = 'invitations';

    protected $casts = ['expires_at' => 'datetime', 'used_at' => 'datetime'];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_id');
    }
}
