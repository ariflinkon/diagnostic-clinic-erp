<?php

namespace App\Models;

class Branch extends TenantModel
{
    protected $table = 'branches';

    protected $casts = ['is_collection' => 'boolean', 'active' => 'boolean'];
}
