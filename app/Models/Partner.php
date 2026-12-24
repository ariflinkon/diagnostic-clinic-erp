<?php

namespace App\Models;

class Partner extends TenantModel
{
    protected $table = 'partners';

    protected $attributes = ['active' => true];

    protected $casts = ['active' => 'boolean'];
}
