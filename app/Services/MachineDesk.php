<?php

namespace App\Services;

use App\Domain\Analyzer\Astm;
use App\Domain\Analyzer\Csv;
use App\Domain\Analyzer\Hl7;
use App\Domain\Number;
use App\Domain\Units;
use App\Exceptions\Refused;
use App\Models\Machine;
use App\Models\MachineMessage;
use App\Models\MachineResult;
use App\Models\Order;
use App\Models\Sample;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** What a machine sends waits in front of a technologist. Nothing goes into a report by itself, and an unknown number is never given to somebody by a guess. */
final class MachineDesk
{
    /** @return array{new: bool, message: MachineMessage} */
    public function take(Machine $machine, string $raw): array
    {
        return DB::transaction(function () use ($machine, $raw) {
            Machine::whereKey($machine->id)->lockForUpdate()->first();
            $machine->forceFill(['last_seen_at' => now()])->save();
            $hash = hash('sha256', $raw);
            if ($known = MachineMessage::where('machine_id', $machine->id)->where('hash', $hash)->first()) {
                return ['new' => false, 'message' => $known];
            }
            $hl7 = str_starts_with(ltrim($raw, "\x0b\r\n "), 'MSH');
            $csv = ! $hl7 && Csv::looks($raw);
            $orders = $error = null;
            try {
                $orders = $hl7 ? Hl7::parse($raw) : ($csv ? Csv::parse($raw) : Astm::parse($raw));
            } catch (InvalidArgumentException $e) {
                $error = $e->getMessage();
            }
            $message = MachineMessage::create(['machine_id' => $machine->id, 'hash' => $hash, 'raw' => base64_encode($raw), 'protocol' => $hl7 ? 'hl7' : ($csv ? 'csv' : 'astm'), 'error' => $error]);
            foreach ($orders ?? [] as $order) {
                if ($order['results'] === []) {
                    continue;
                }
                $sample = $order['sample'] === null ? null : Sample::where('barcode', $order['sample'])->whereIn('state', ['received', 'testing', 'stored'])->first();
                // The same results in a new envelope (a machine that sends again after a restart) are still the same results.
                $same = MachineResult::where('machine_id', $machine->id)->where('sample_no', $order['sample'])->get()->first(fn ($r) => $r->results === $order['results']);
                $same ?? MachineResult::create(['message_id' => $message->id, 'machine_id' => $machine->id, 'sample_no' => $order['sample'] === null ? null : mb_substr($order['sample'], 0, 40), 'sample_id' => $sample?->id, 'results' => $order['results'], 'state' => $sample ? 'waiting' : 'unknown']);
            }

            return ['new' => true, 'message' => $message];
        });
    }

    /** A technologist looked at them and takes them over. */
    public function accept(MachineResult $row, ?string $deltaChecked = null): int
    {
        return DB::transaction(function () use ($row, $deltaChecked) {
            $row = MachineResult::whereKey($row->id)->lockForUpdate()->firstOrFail();
            if ($row->state !== 'waiting' || $row->sample_id === null) {
                throw new Refused('এই ফল কোনো গ্রহণ করা নমুনার সঙ্গে মেলেনি, বা আগেই নেওয়া হয়েছে।', 'STATE', status: 409);
            }
            $map = $row->machine->map ?? [];
            $done = 0;
            foreach (Order::where('sample_id', $row->sample_id)->whereIn('state', ['received', 'entered', 'repeat'])->with('test.fields')->get() as $order) {
                $values = [];
                foreach ($row->results as $result) {
                    $to = $map[$result['code']] ?? null;
                    $field = $to === null ? null : $order->test->fields->firstWhere('code', $to['field']);
                    if ($field !== null && $field->formula === null) {
                        $factor = $to['factor'] ?? '1';
                        $values[$field->code] = $factor === '1' || ! Number::valid($result['value']) ? $result['value'] : Units::convert($result['value'], $factor, $to['decimals'] ?? $field->decimals ?? 2);
                    }
                }
                if ($values !== []) {
                    app(LabDesk::class)->enter($order, $values, ['source' => 'machine', 'machine_id' => $row->machine_id, 'delta_checked' => $deltaChecked]);
                    $done++;
                }
            }
            $done > 0 || throw new Refused('যন্ত্রের কোডের সঙ্গে এই নমুনার কোনো টেস্ট মেলেনি। যন্ত্রের নকশা দেখুন।', 'NO_MAP');
            $row->update(['state' => 'taken', 'handled_by' => Tenant::member()->id]);

            return $done;
        });
    }

    public function dismiss(MachineResult $row): void
    {
        $row->update(['state' => 'dismissed', 'handled_by' => Tenant::member()->id]);
    }
}
