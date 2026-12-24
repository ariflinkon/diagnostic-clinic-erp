<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Charge extends TenantModel
{
    protected $table = 'charges';

    protected $attributes = ['qty' => 1, 'in_package' => false];

    protected $casts = ['day' => 'date:Y-m-d', 'in_package' => 'boolean'];

    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }
}
