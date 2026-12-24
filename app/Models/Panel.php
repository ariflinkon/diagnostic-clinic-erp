<?php

namespace App\Models;

class Panel extends TenantModel
{
    protected $table = 'panels';

    protected $casts = ['test_ids' => 'array', 'active' => 'boolean'];
}
