<?php

namespace App\Models;

class Referrer extends TenantModel
{
    protected $table = 'referrers';

    protected $casts = ['active' => 'boolean'];
}
