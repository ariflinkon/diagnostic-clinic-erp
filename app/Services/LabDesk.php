<?php

namespace App\Services;

use App\Domain\Age;
use App\Domain\Delta;
use App\Domain\Expression;
use App\Domain\Flag;
use App\Domain\Flow;
use App\Domain\Formulas;
use App\Domain\Ranges;
use App\Domain\ResultValue;
use App\Exceptions\Refused;
use App\Models\Critical;
use App\Models\DoubleEntry;
use App\Models\Order;
use App\Models\Range;
use App\Models\Result;
use App\Models\TestField;
use App\Support\Tenant;
use App\Support\Trail;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Results: only from a sample that the laboratory has received, always with their source, their range and the result before. */
final class LabDesk
{
    /**
     * @param  array<string, string>  $values  by field code
     * @param  array{source?: string, machine_id?: ?int, comment?: ?string, delta_checked?: ?string}  $more
     */
    public function enter(Order $order, array $values, array $more = []): Order
    {
        $mismatch = false;
        $order = DB::transaction(function () use ($order, $values, $more, &$mismatch) {
            $order = Order::whereKey($order->id)->lockForUpdate()->with(['test.fields', 'sample'])->firstOrFail();
            if (! in_array($order->state, ['received', 'outside', 'entered', 'repeat'], true)) {
                throw new Refused($order->state === 'billed' ? 'এই নমুনা এখনো ল্যাবে গ্রহণ হয়নি।' : 'এই টেস্টের ফল এখন আর বদলানো যায় না।', 'STATE', ['state' => $order->state], 409);
            }
            $second = null;
            if ($order->test->double_entry) {
                $second = $this->twice($order, $values, $mismatch);
                if ($second === null) {
                    return $order;
                }
            }
            $this->write($order, $values, $more, $second);
            $order->state = Flow::must('test', $order->state, 'entered');
            $order->fill(['entered_by' => Tenant::member()->id, 'entered_at' => now(), 'machine_id' => $more['machine_id'] ?? $order->machine_id, 'comment' => $more['comment'] ?? $order->comment])->save();
            if ($order->sample->state === 'received') {
                $order->sample->update(['state' => 'testing']);
            }
            app(StockDesk::class)->test($order);
            Trail::note($order, 'entered', ['source' => $more['source'] ?? 'hand', 'run' => $order->run]);

            return $order->refresh();
        });
        if ($mismatch) {
            throw new Refused('দুজনের লেখা মেলেনি। নমুনা থেকে আবার পরীক্ষা করুন, দুজনকেই নতুন করে লিখতে হবে।', 'DOUBLE_MISMATCH', status: 409);
        }

        return $order;
    }

    /** Writes a set of results. Also used for a correction of an approved report. */
    public function write(Order $order, array $values, array $more = [], ?int $second = null): void
    {
        $sample = $order->sample;
        if ($sample?->received_at === null || $sample->taken_at === null) {
            throw new Refused('নমুনা নেওয়া ও গ্রহণের সময় ছাড়া ফল লেখা যায় না।', 'NO_SAMPLE', status: 409);
        }
        $source = $more['source'] ?? ($order->state === 'outside' ? 'outside' : 'hand');
        in_array($source, ['hand', 'machine', 'outside'], true) || throw new Refused('ফলের উৎস বাছুন।', 'SOURCE');
        $fields = $order->test->fields()->orderBy('sort')->get()->keyBy('code');
        if ($unknown = array_diff(array_keys($values), $fields->keys()->all())) {
            throw new Refused('এই টেস্টে এই ঘর নেই: '.implode(', ', $unknown), 'FIELD');
        }
        foreach ($fields as $code => $field) {
            if ($field->formula === null && array_key_exists($code, $values) && trim($values[$code]) !== '') {
                $this->put($order, $field, self::clean($field, $values[$code]), ['source' => $source, 'machine_id' => $more['machine_id'] ?? null, 'second' => $second, 'checked' => $more['delta_checked'] ?? null]);
            }
        }
        // Worked out from every result of this bill, so albumin of another test counts too.
        foreach ($fields->whereNotNull('formula') as $field) {
            $known = Result::where('current', true)->whereHas('order', fn ($q) => $q->where('bill_id', $order->bill_id))->with('field')->get()
                ->filter(fn (Result $r) => ResultValue::parse($r->value)['kind'] === 'numeric')->mapWithKeys(fn (Result $r) => [$r->field->code => $r->value])->all();
            $answer = $this->formula($field, $known, $order);
            $this->put($order, $field, $answer['value'] ?? '', ['source' => $source, 'machine_id' => $more['machine_id'] ?? null, 'formula' => $answer['formula'], 'note' => $answer['reason'], 'checked' => $more['delta_checked'] ?? null]);
        }
    }

    private function formula(TestField $field, array $known, Order $order): array
    {
        $patient = $order->patient;
        if (str_starts_with($field->formula, 'fn:')) {
            $years = $patient->born_at === null ? null : Age::years($patient->born_at, $order->sample->taken_at);

            return Formulas::run(substr($field->formula, 3), $known, $years, $patient->sex);
        }
        $value = Expression::evaluate($field->formula, $known, $field->decimals ?? 1);

        return ['value' => $value, 'reason' => $value === null ? 'হিসাবের জন্য দরকারি ফল নেই' : null, 'formula' => $field->formula];
    }

    private static function clean(TestField $field, string $typed): string
    {
        $value = ResultValue::parse($typed);
        if ($field->kind === 'number' && $value['kind'] === 'text') {
            throw new Refused("{$field->name}: সংখ্যা লিখুন, যেমন 12.5 বা <0.01।", 'NUMBER', ['field' => $field->code]);
        }
        if ($field->kind === 'choice' && ! in_array($value['text'], $field->choices ?? [], true)) {
            throw new Refused("{$field->name}: তালিকা থেকে বাছুন।", 'CHOICE', ['field' => $field->code]);
        }

        return $value['text'];
    }

    /** @param array{source: string, machine_id: ?int, second?: ?int, formula?: ?string, note?: ?string, checked?: ?string} $from */
    private function put(Order $order, TestField $field, string $value, array $from): void
    {
        $old = Result::where('order_id', $order->id)->where('field_id', $field->id)->where('current', true)->first();
        if ($old !== null && $old->value === ($value === '' ? null : $value) && $old->run === $order->run && blank($from['checked'] ?? null)) {
            return;
        }
        $old?->update(['current' => false]);
        $range = $this->range($field, $order);
        $flag = $value === '' ? 'none' : ($field->kind === 'text' ? '' : Flag::of($value, $range));
        if ($field->kind === 'choice' && $flag === '?') {
            $flag = $range !== null && filled($range['text'] ?? null) && $range['text'] !== $value ? 'A' : '';
        }
        $before = $this->before($field, $order);
        [$delta, $open] = $value === '' || $before === null ? [null, false] : $this->delta($order, $field, $before, $value);
        $result = Result::create(['order_id' => $order->id, 'sample_id' => $order->sample_id, 'field_id' => $field->id, 'patient_id' => $order->patient_id, 'run' => $order->run, 'value' => $value === '' ? '—' : $value, 'flag' => $flag,
            'range' => $range, 'source' => $from['source'], 'machine_id' => $from['machine_id'], 'method' => $order->test->method, 'unit' => $field->unit, 'formula' => $from['formula'] ?? null,
            'note' => $open && filled($from['checked'] ?? null) ? $from['checked'] : ($from['note'] ?? null), 'delta' => $delta, 'delta_open' => $open && blank($from['checked'] ?? null), 'member_id' => Tenant::member()?->id, 'second_by' => $from['second'] ?? null, 'sample_at' => $order->sample->taken_at]);
        if (Flag::critical($flag) && ! $order->bill->practice) {
            Critical::create(['order_id' => $order->id, 'result_id' => $result->id, 'patient_id' => $order->patient_id, 'found_at' => now()]);
        }
    }

    /** The approved range for the age when the sample was taken. */
    private function range(TestField $field, Order $order): ?array
    {
        $day = $order->sample->taken_at->format('Y-m-d');
        $ranges = Range::where('field_id', $field->id)->whereNotNull('approved_at')->where('starts_on', '<=', $day)->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $day))->get()
            ->map(fn (Range $r) => $r->only(['id', 'sex', 'from_days', 'to_days', 'pregnant', 'method', 'low', 'high', 'crit_low', 'crit_high', 'source']))->all();
        $patient = $order->patient;

        return Ranges::pick($ranges, $patient->ageDays($order->sample->taken_at), $patient->sex, (bool) $order->bill->pregnant, $order->test->method);
    }

    /** The last approved result of this patient in the same field, method and unit. */
    private function before(TestField $field, Order $order): ?Result
    {
        return $this->history($field, $order, 1)->first();
    }

    /** @return Collection<int, Result> newest first */
    public function history(TestField $field, Order $order, int $count = 5): Collection
    {
        return Result::where('patient_id', $order->patient_id)->where('field_id', $field->id)->where('current', true)->where('order_id', '!=', $order->id)
            ->whereHas('order', fn ($q) => $q->whereIn('state', ['approved', 'delivered']))->where('sample_at', '<', $order->sample->taken_at ?? now())->orderByDesc('sample_at')->limit($count)->get();
    }

    /** @return array{?string, bool} */
    private function delta(Order $order, TestField $field, Result $before, string $value): array
    {
        if ($order->test->double_entry) {
            return $before->value === $value ? [null, false] : ["≠ {$before->value}", true];
        }
        $percent = $field->delta_percent ?? Tenant::org()->setting('delta_percent');
        $days = $field->delta_days ?? Tenant::org()->setting('delta_days');
        if ($percent === null || $days === null || $before->unit !== $field->unit || $before->method !== $order->test->method) {
            return [null, false];
        }
        $check = Delta::check($before->value, $value, (int) floor(abs($before->sample_at->diffInDays($order->sample->taken_at))), (string) $percent, (int) $days);

        return [$check['percent'], $check['stop']];
    }

    /** Two people write a blood group without seeing each other's. @return ?int the first person, or null while the second is awaited */
    private function twice(Order $order, array $values, bool &$mismatch): ?int
    {
        $me = Tenant::member()->id;
        ksort($values);
        $values = array_map(fn ($v) => trim($v), $values);
        $other = DoubleEntry::where('order_id', $order->id)->where('run', $order->run)->where('member_id', '!=', $me)->first();
        $mine = DoubleEntry::firstOrNew(['order_id' => $order->id, 'run' => $order->run, 'member_id' => $me]);
        if ($other === null) {
            $mine->fill(['values' => $values])->save();
            Trail::note($order, 'first_entry');

            return null;
        }
        $mine->fill(['values' => $values])->save();
        if ($other->values !== $values) {
            // Kept although the answer is a refusal, so nobody can try until it fits.
            $order->update(['state' => 'repeat', 'run' => $order->run + 1]);
            Trail::note($order, 'double_mismatch');

            $mismatch = true;

            return null;
        }

        return $other->member_id;
    }

    public function verify(Order $order): Order
    {
        return $this->move($order, 'verified', ['verified_by' => Tenant::member()->id, 'verified_at' => now()]);
    }

    /** Both results stay. The reason says why the first one does not count. */
    public function repeat(Order $order, string $reason): Order
    {
        return $this->move($order, 'repeat', ['run' => $order->run + 1, 'verified_at' => null, 'verified_by' => null], ['reason' => $reason]);
    }

    /** The big difference was looked at: which sample, which patient. */
    public function acceptDelta(Result $result, string $note): void
    {
        $result->update(['delta_open' => false, 'note' => $note]);
        Trail::note($result->order, 'delta_checked', ['field' => $result->field_id, 'note' => $note]);
    }

    private function move(Order $order, string $to, array $set, ?array $note = null): Order
    {
        return DB::transaction(function () use ($order, $to, $set, $note) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            Flow::can('test', $order->state, $to) || throw new Refused('এই টেস্ট এখন এই ধাপে যেতে পারে না।', 'STATE', ['state' => $order->state], 409);
            $order->update($set + ['state' => $to]);
            Trail::note($order, $to, $note);

            return $order;
        });
    }
}
