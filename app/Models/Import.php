<?php

namespace App\Models;

use App\Casts\Sealed;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Import extends TenantModel
{
    protected $table = 'imports';

    protected $attributes = ['state' => 'ready'];

    protected $casts = ['rows' => Sealed::class.':json', 'map' => 'array', 'made' => 'array', 'errors' => 'array'];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
