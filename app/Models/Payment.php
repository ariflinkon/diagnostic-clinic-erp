<?php

namespace App\Models;

class Payment extends TenantModel
{
    use AppendOnly;

    protected $table = 'payments';
}
