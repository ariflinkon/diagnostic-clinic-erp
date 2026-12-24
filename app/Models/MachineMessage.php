<?php

namespace App\Models;

use App\Casts\Sealed;

class MachineMessage extends TenantModel
{
    use AppendOnly;

    protected $table = 'machine_messages';

    protected $casts = ['raw' => Sealed::class];
}
