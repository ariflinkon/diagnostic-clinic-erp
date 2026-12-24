<?php

namespace App\Models;

class Corporate extends TenantModel
{
    protected $table = 'corporates';

    protected $casts = ['valid_until' => 'date:Y-m-d', 'check_on' => 'date:Y-m-d', 'active' => 'boolean'];
}
