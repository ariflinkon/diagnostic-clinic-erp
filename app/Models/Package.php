<?php

namespace App\Models;

class Package extends TenantModel
{
    protected $table = 'packages';

    protected $attributes = ['active' => true];

    protected $casts = ['active' => 'boolean'];
}
