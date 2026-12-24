<?php

namespace App\Http\Controllers;

use App\Models\Test;
use App\Support\Tenant;

abstract class Controller
{
    /** The name of a test as this person may see it. */
    protected function testName(Test $test): string
    {
        return $test->secret && ! $this->seesSecret() ? 'বিশেষ পরীক্ষা' : $test->name;
    }

    protected function testCode(Test $test): string
    {
        return $test->secret && ! $this->seesSecret() ? 'SP' : $test->code;
    }

    protected function seesSecret(): bool
    {
        $me = Tenant::member();

        return $me !== null && ($me->sees_secret || ($me->isA('signer') && $me->qualified));
    }
}
