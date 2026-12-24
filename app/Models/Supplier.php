<?php

namespace App\Models;

class Supplier extends TenantModel
{
    protected $table = 'suppliers';

    protected $attributes = ['active' => true];

    protected $casts = ['active' => 'boolean'];
}
