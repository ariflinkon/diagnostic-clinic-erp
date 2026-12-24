<?php

namespace App\Models;

class Account extends TenantModel
{
    protected $table = 'accounts';

    protected $casts = ['active' => 'boolean'];
}
