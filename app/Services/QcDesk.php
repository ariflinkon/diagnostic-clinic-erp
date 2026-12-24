<?php

namespace App\Services;

use App\Domain\Number;
use App\Domain\Westgard;
use App\Exceptions\Refused;
use App\Models\Control;
use App\Models\ControlRun;
use App\Models\Machine;
use App\Support\Tenant;
use Illuminate\Support\Collection;

final class QcDesk
{
    /** @param array<int, string> $values by control */
    public function run(Machine $machine, int $field, array $values): ControlRun
    {
        $controls = Control::where('machine_id', $machine->id)->where('field_id', $field)->where('active', true)->whereIn('id', array_keys($values))->get()->keyBy('id');
        if ($controls->isEmpty() || $controls->count() !== count($values)) {
            throw new Refused('এই যন্ত্রের কন্ট্রোল বাছুন।', 'CONTROL');
        }
        $last = $this->last($machine->id, $field);
        if ($last?->verdict === 'rejected' && $last->fixed_at === null) {
            throw new Refused('আগের কন্ট্রোল বাতিল হয়েছে। কী ঠিক করলেন তা আগে লিখুন।', 'FIX_NOTE');
        }
        $run = [];
        foreach ($values as $id => $value) {
            Number::valid($value) || throw new Refused('কন্ট্রোলের মান সংখ্যা হবে।', 'NUMBER');
            $c = $controls[$id];
            if ($c->expires_on !== null && $c->expires_on->format('Y-m-d') < now()->format('Y-m-d')) {
                throw new Refused("কন্ট্রোল {$c->level}-এর মেয়াদ শেষ।", 'EXPIRED');
            }
            $run[] = ['control' => $id, 'level' => $c->level, 'value' => $value, 'z' => (string) Number::of($value)->minus($c->mean)->dividedBy($c->sd, 6, Number::UP)];
        }
        // Counted from the last correction on: what was before it belongs to the old state of the machine.
        $before = $this->history($machine->id, $field, 12)->takeUntil(fn ($r) => $r->verdict === 'rejected')->reverse()->map(fn ($r) => array_column($r->values, 'z'))->values()->all();
        [$verdict, $rule] = Westgard::judgeZ([...$before, array_column($run, 'z')], Tenant::org()->setting('westgard'));

        $made = ControlRun::create(['machine_id' => $machine->id, 'field_id' => $field, 'values' => $run, 'verdict' => $verdict, 'rule' => $rule, 'run_at' => now(), 'member_id' => Tenant::member()->id]);
        app(StockDesk::class)->control($made);

        return $made;
    }

    public function fix(ControlRun $run, string $note): void
    {
        $run->update(['fix_note' => $note, 'fixed_by' => Tenant::member()->id, 'fixed_at' => now()]);
    }

    /** A rejected control closes this test on this machine until a later control is good. */
    public static function blocked(int $machine, int $field): bool
    {
        return (new self)->last($machine, $field)?->verdict === 'rejected';
    }

    private function last(int $machine, int $field): ?ControlRun
    {
        return $this->history($machine, $field, 1)->first();
    }

    /** @return Collection<int, ControlRun> newest first */
    public function history(int $machine, int $field, int $count = 30): Collection
    {
        return ControlRun::where('machine_id', $machine)->where('field_id', $field)->orderByDesc('run_at')->orderByDesc('id')->limit($count)->get();
    }
}
