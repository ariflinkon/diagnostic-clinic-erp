<?php

namespace App\Services;

use App\Domain\Flow;
use App\Exceptions\Refused;
use App\Models\Critical;
use App\Models\CriticalCall;
use App\Support\Tenant;
use App\Support\Trail;
use Illuminate\Support\Facades\DB;

/** The clock of a dangerous result stops only when somebody was told and read it back. Unpaid bills do not matter here. */
final class CriticalDesk
{
    public function call(Critical $critical, string $to, ?string $phone, bool $reached, bool $readBack): Critical
    {
        if (blank($to)) {
            throw new Refused('কাকে জানানো হলো তাঁর নাম লিখুন।', 'WHO');
        }

        return DB::transaction(function () use ($critical, $to, $phone, $reached, $readBack) {
            $critical = Critical::whereKey($critical->id)->lockForUpdate()->firstOrFail();
            $state = $reached && $readBack ? 'told' : ($reached ? 'trying' : 'unreached');
            if ($critical->state !== $state) {
                Flow::can('critical', $critical->state, $state) || throw new Refused('এই ফল আগেই জানানো হয়েছে।', 'STATE', status: 409);
            }
            CriticalCall::create(['critical_id' => $critical->id, 'told_to' => $to, 'phone' => $phone, 'reached' => $reached, 'read_back' => $readBack, 'member_id' => Tenant::member()->id]);
            $critical->update(['state' => $state, 'told_at' => $state === 'told' ? now() : null]);
            Trail::note($critical->order, 'critical_'.$state);

            return $critical;
        });
    }

    /** Every minute: what nobody was told about in time goes on the owner's page. */
    public function escalate(): int
    {
        return Critical::where('state', '!=', 'told')->whereNull('escalated_at')->where('found_at', '<=', now()->subMinutes((int) Tenant::org()->setting('critical_minutes')))->update(['escalated_at' => now()]);
    }
}
