<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TestItem extends TenantModel
{
    protected $table = 'test_items';

    protected $attributes = ['qty' => 1];

    public function test(): BelongsTo
    {
        return $this->belongsTo(Test::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
