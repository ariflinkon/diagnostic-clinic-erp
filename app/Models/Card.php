<?php

namespace App\Models;

use App\Casts\Sealed;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Card extends TenantModel
{
    protected $table = 'cards';

    protected $attributes = ['active' => true];

    protected $casts = ['name' => Sealed::class, 'until' => 'date:Y-m-d', 'active' => 'boolean'];

    public function approver(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'approved_by');
    }
}
