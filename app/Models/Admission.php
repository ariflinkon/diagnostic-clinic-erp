<?php

namespace App\Models;

use App\Casts\Sealed;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Admission extends TenantModel
{
    protected $table = 'admissions';

    protected $attributes = ['state' => 'admitted'];

    protected $casts = ['guardian' => Sealed::class, 'guardian_phone' => Sealed::class, 'reason' => Sealed::class, 'discharge' => Sealed::class.':json', 'consents' => 'array', 'admitted_at' => 'datetime', 'ended_at' => 'datetime', 'discharge_at' => 'datetime'];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'doctor_id');
    }

    public function bed(): BelongsTo
    {
        return $this->belongsTo(Bed::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function operations(): HasMany
    {
        return $this->hasMany(Operation::class);
    }

    public function births(): HasMany
    {
        return $this->hasMany(Birth::class);
    }

    public function stays(): HasMany
    {
        return $this->hasMany(Stay::class);
    }

    public function charges(): HasMany
    {
        return $this->hasMany(Charge::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(AdmissionPayment::class);
    }
}
