<?php

namespace App\Models;

/** What went into and out of an account on a day. Only Ledger::post adds to it. */
class AccountDay extends TenantModel
{
    protected $casts = ['day' => 'date:Y-m-d'];
}
