<?php

namespace App\Models;

class Package extends TenantModel
{
    protected $table = 'packages';

    protected $attributes = ['active' => true, 'bed_days' => 0, 'drugs' => false, 'operation' => true];

    protected $casts = ['active' => 'boolean', 'drugs' => 'boolean', 'operation' => 'boolean'];
}
