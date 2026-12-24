<?php

namespace App\Models;

use App\Casts\Sealed;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MachineResult extends TenantModel
{
    protected $table = 'machine_results';

    protected $casts = ['results' => Sealed::class.':json'];

    public function sample(): BelongsTo
    {
        return $this->belongsTo(Sample::class, 'sample_id');
    }

    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class, 'machine_id');
    }
}
