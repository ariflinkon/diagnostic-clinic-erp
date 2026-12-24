<?php

namespace App\Models;

use App\Casts\Sealed;

class Message extends TenantModel
{
    protected $table = 'messages';

    protected $attributes = ['state' => 'waiting', 'cost' => 0];

    protected $casts = ['phone' => Sealed::class, 'text' => Sealed::class];
}
