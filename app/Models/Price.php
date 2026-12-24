<?php

namespace App\Models;

class Price extends TenantModel
{
    protected $table = 'prices';

    protected $casts = ['starts_on' => 'date:Y-m-d'];
}
