<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TestField extends TenantModel
{
    protected $table = 'test_fields';

    protected $attributes = ['kind' => 'number'];

    protected $casts = ['choices' => 'array'];

    public function test(): BelongsTo
    {
        return $this->belongsTo(Test::class, 'test_id');
    }

    public function ranges(): HasMany
    {
        return $this->hasMany(Range::class, 'field_id');
    }
}
