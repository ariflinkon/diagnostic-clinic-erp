<?php

namespace App\Models;

class OutsideLab extends TenantModel
{
    protected $table = 'outside_labs';

    protected $casts = ['rates' => 'array', 'active' => 'boolean'];
}
