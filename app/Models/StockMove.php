<?php

namespace App\Models;

use App\Casts\Sealed;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMove extends TenantModel
{
    use AppendOnly;

    protected $table = 'stock_moves';

    protected $attributes = ['cost' => 0];

    protected $casts = ['day' => 'date:Y-m-d', 'note' => Sealed::class];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
