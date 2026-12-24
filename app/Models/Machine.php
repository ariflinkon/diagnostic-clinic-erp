<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Machine extends TenantModel
{
    protected $table = 'machines';

    protected $attributes = ['active' => true];

    protected $casts = ['map' => 'array', 'test_ids' => 'array', 'calibrated_on' => 'date:Y-m-d', 'calibrate_by' => 'date:Y-m-d', 'down_since' => 'datetime', 'active' => 'boolean', 'pairing_until' => 'datetime', 'last_seen_at' => 'datetime'];

    public function notes(): HasMany
    {
        return $this->hasMany(MachineNote::class, 'machine_id');
    }
}
