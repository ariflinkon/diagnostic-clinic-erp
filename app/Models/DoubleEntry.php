<?php

namespace App\Models;

use App\Casts\Sealed;

class DoubleEntry extends TenantModel
{
    protected $table = 'double_entries';

    protected $casts = ['values' => Sealed::class.':json'];
}
