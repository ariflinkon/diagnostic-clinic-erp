<?php

namespace App\Models;

class Item extends TenantModel
{
    protected $table = 'items';

    protected $attributes = ['kind' => 'reagent', 'unit' => 'test', 'controlled' => false, 'lead_days' => 7, 'sell' => 0, 'active' => true];

    protected $casts = ['controlled' => 'boolean', 'active' => 'boolean'];
}
