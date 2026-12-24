<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReportTemplate extends TenantModel
{
    protected $table = 'report_templates';

    protected $attributes = ['is_normal' => false, 'active' => true];

    protected $casts = ['sections' => 'array', 'phrases' => 'array', 'is_normal' => 'boolean', 'active' => 'boolean'];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
