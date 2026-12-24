<?php

namespace App\Models;

class Licence extends TenantModel
{
    protected $table = 'licences';

    protected $casts = ['categories' => 'array', 'starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d'];
}
