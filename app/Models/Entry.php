<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Entry extends TenantModel
{
    use AppendOnly;

    protected $table = 'entries';

    protected $casts = ['day' => 'date:Y-m-d'];

    public function lines(): HasMany
    {
        return $this->hasMany(EntryLine::class, 'entry_id');
    }
}
