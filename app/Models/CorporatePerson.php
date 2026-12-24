<?php

namespace App\Models;

use App\Casts\Sealed;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CorporatePerson extends TenantModel
{
    protected $table = 'corporate_people';

    protected $casts = ['name' => Sealed::class];

    public function corporate(): BelongsTo
    {
        return $this->belongsTo(Corporate::class);
    }
}
