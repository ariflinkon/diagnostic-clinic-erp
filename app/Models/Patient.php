<?php

namespace App\Models;

use App\Casts\Sealed;
use App\Domain\Age;
use App\Domain\Phone;
use App\Support\Search;
use DateTimeInterface;

class Patient extends TenantModel
{
    protected $table = 'patients';

    protected $casts = ['name' => Sealed::class, 'phone' => Sealed::class, 'nid' => Sealed::class, 'address' => Sealed::class, 'allergies' => Sealed::class, 'conditions' => Sealed::class,
        'born_at' => 'datetime', 'is_known' => 'boolean', 'consent_at' => 'datetime'];

    protected $hidden = ['org_id', 'phone_hash', 'name_hash', 'nid'];

    protected static function booted(): void
    {
        parent::booted();
        static::saving(function (self $patient) {
            $patient->phone = $patient->phone === null ? null : (Phone::normal($patient->phone) ?? $patient->phone);
            $patient->phone_hash = $patient->phone === null ? null : Search::phone($patient->phone);
            $patient->name_hash = Search::name($patient->name);
        });
        static::saved(fn (self $patient) => $patient->wasRecentlyCreated || $patient->wasChanged(['name_hash', 'phone_hash']) ? Search::index($patient) : null);
    }

    public function ageDays(DateTimeInterface $at): ?int
    {
        return $this->born_at === null ? null : Age::days($this->born_at, $at);
    }

    public function age(?DateTimeInterface $at = null, string $locale = 'bn'): string
    {
        return $this->born_at === null ? '' : ($this->born_kind === 'about' ? '~' : '').Age::label($this->born_at, $at ?? now(), $locale, $this->born_kind === 'time');
    }

    /** For a list: enough to tell a family with one phone apart. */
    public function brief(): array
    {
        return ['id' => $this->id, 'code' => $this->code, 'name' => $this->name, 'phone' => $this->phone, 'age' => $this->age(), 'sex' => $this->sex, 'allergies' => $this->allergies, 'conditions' => $this->conditions];
    }
}
