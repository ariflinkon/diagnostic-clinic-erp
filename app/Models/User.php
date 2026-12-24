<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Auth\User as Authenticatable;

/** An account of the website. There is no password here. */
class User extends Authenticatable
{
    protected $guarded = ['id'];

    protected $casts = ['two_factor' => 'boolean'];

    /** Where this person works. Read across organisations, because it is asked before one is chosen. */
    public function memberships(): Collection
    {
        return Member::withoutGlobalScope('org')->where('user_id', $this->id)->where('active', true)->orderBy('id')->get();
    }
}
