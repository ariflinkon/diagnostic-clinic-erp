<?php

namespace App\Models;

use App\Support\Roles;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Somebody who works in an organisation, with the roles the owner gave. */
class Member extends TenantModel
{
    protected $table = 'members';

    protected $attributes = ['active' => true, 'qualified' => false, 'sees_secret' => false, 'on_licence' => false];

    protected $casts = ['roles' => 'array', 'departments' => 'array', 'pin_locked_until' => 'datetime', 'bmdc_until' => 'date:Y-m-d', 'on_licence' => 'boolean', 'qualified' => 'boolean', 'sees_secret' => 'boolean', 'active' => 'boolean'];

    protected $hidden = ['org_id', 'pin', 'pin_failed', 'pin_locked_until'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function may(string $ability): bool
    {
        return $this->active && Roles::allow($this, $ability);
    }

    public function isA(string $role): bool
    {
        return in_array($role, $this->roles, true);
    }

    /** A doctor of the BMDC whose registration has not run out on a day. */
    public function registered(?string $day = null): bool
    {
        return filled($this->bmdc_no) && $this->bmdc_until !== null && $this->bmdc_until->format('Y-m-d') >= ($day ?? now()->format('Y-m-d'));
    }

    public function sees(string $dept): bool
    {
        return $this->departments === null || $this->departments === [] || in_array($dept, $this->departments, true);
    }
}
