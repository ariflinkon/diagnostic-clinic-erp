<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Test extends TenantModel
{
    protected $table = 'tests';

    protected $attributes = ['kind' => 'lab', 'minutes' => 240, 'run_days' => '1234567', 'active' => true, 'secret' => false, 'double_entry' => false, 'consumables' => 0, 'reader_fee' => 0];

    protected $casts = ['secret' => 'boolean', 'double_entry' => 'boolean', 'active' => 'boolean'];

    public function fields(): HasMany
    {
        return $this->hasMany(TestField::class, 'test_id');
    }
}
