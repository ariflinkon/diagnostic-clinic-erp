<?php

namespace App\Support;

use App\Models\Event;
use App\Models\View;
use Illuminate\Database\Eloquent\Model;

/** Who did what, and who looked at whose report. */
final class Trail
{
    /** @param array<string, mixed>|null $data */
    public static function note(Model $subject, string $what, ?array $data = null): void
    {
        Event::create(['subject_type' => $subject->getTable(), 'subject_id' => $subject->getKey(), 'what' => $what, 'member_id' => Tenant::member()?->id, 'data' => $data]);
    }

    public static function seen(Model $subject, int $patient, string $way, ?string $reason = null): void
    {
        View::create(['patient_id' => $patient, 'subject_type' => $subject->getTable(), 'subject_id' => $subject->getKey(), 'way' => $way, 'reason' => $reason, 'member_id' => Tenant::member()?->id]);
    }
}
