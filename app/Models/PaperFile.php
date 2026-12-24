<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaperFile extends TenantModel
{
    protected $table = 'papers';

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
