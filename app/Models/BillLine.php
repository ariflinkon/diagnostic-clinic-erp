<?php

namespace App\Models;

class BillLine extends TenantModel
{
    protected $table = 'bill_lines';

    protected $casts = ['cancelled_at' => 'datetime'];
}
