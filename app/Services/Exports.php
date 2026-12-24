<?php

namespace App\Services;

use App\Models;
use App\Support\Sheet;
use App\Support\Tenant;
use App\Support\Trail;

/** Everything a centre wrote, to take away at any time, also after the subscription ends. Read in parts, so a big year does not fill the memory. */
final class Exports
{
    /** key => [name, needs days] */
    public const KINDS = ['patients' => ['রোগী', false], 'bills' => ['বিল ও টাকা', true], 'results' => ['ফল', true], 'visits' => ['ব্যবস্থাপত্র', true], 'books' => ['হিসাবের বই', true], 'stock' => ['মজুদ', true], 'reports' => ['রিপোর্টের PDF', true], 'wards' => ['ভর্তি রোগী', true]];

    private static function t(int $paisa): string
    {
        return sprintf('%s%d.%02d', $paisa < 0 ? '-' : '', intdiv(abs($paisa), 100), abs($paisa) % 100);
    }

    /** @return string an Excel file */
    public function make(string $kind, string $from, string $to): string
    {
        Trail::note(Tenant::org(), 'exported', ['kind' => $kind, 'from' => $from, 'to' => $to]);
        $secret = Tenant::member()->sees_secret;
        $days = [$from.' 00:00:00', $to.' 23:59:59'];

        return Sheet::write(match ($kind) {
            'patients' => ['Patients' => $this->rows(['Code', 'Name', 'Phone', 'Born', 'Sex', 'Address', 'Allergies', 'Conditions', 'Since'], Models\Patient::query(), fn ($p) => [$p->code, $p->name, $p->phone, $p->born_at?->format('Y-m-d'), $p->sex, $p->address, $p->allergies, $p->conditions, $p->created_at->format('Y-m-d')])],
            'bills' => ['Bills' => $this->rows(['Bill', 'Day', 'Patient', 'Code', 'Gross', 'Discount', 'Net', 'Paid', 'Due', 'State', 'By'], Models\Bill::with(['patient', 'member'])->where('practice', false)->whereBetween('day', [$from, $to]), fn ($b) => [$b->no, $b->day->format('Y-m-d'), $b->patient->name, $b->patient->code, self::t($b->gross), self::t($b->discount), self::t($b->net), self::t($b->paid), self::t($b->due()), $b->state, $b->member->name]),
                'Lines' => $this->rows(['Bill', 'Item', 'Department', 'Price', 'Discount', 'Cancelled'], Models\BillLine::with(['bill'])->whereHas('bill', fn ($q) => $q->where('practice', false)->whereBetween('day', [$from, $to])), fn ($l) => [$l->bill->no, ! $secret && Models\Order::where('bill_line_id', $l->id)->whereHas('test', fn ($q) => $q->where('secret', true))->exists() ? 'Special test' : $l->name, $l->dept, self::t($l->price), self::t($l->discount), $l->cancelled_at?->format('Y-m-d H:i')]),
                'Payments' => $this->rows(['Bill', 'Time', 'Way', 'Amount', 'Number', 'By'], Models\Payment::with(['bill', 'member'])->whereBetween('created_at', $days), fn ($p) => [$p->bill->no, $p->created_at->format('Y-m-d H:i'), $p->method, self::t($p->amount), $p->ref, $p->member?->name])],
            'results' => ['Results' => $this->rows(['Bill', 'Patient', 'Test', 'Field', 'Value', 'Unit', 'Flag', 'Source', 'Sample taken', 'Entered'], Models\Result::with(['order.bill', 'order.patient', 'order.test', 'field'])->where('current', true)->whereBetween('created_at', $days)->when(! $secret, fn ($q) => $q->whereHas('order.test', fn ($q) => $q->where('secret', false))), fn ($r) => [$r->order->bill->no, $r->order->patient->name, $r->order->test->name, $r->field->name, $r->value, $r->unit, $r->flag, $r->source, $r->sample_at?->format('Y-m-d H:i'), $r->created_at->format('Y-m-d H:i')])],
            'visits' => ['Visits' => $this->rows(['Day', 'Patient', 'Doctor', 'Complaints', 'Diagnosis', 'Medicines', 'Advice', 'Follow-up'], Models\Visit::with(['patient', 'doctor.member'])->whereBetween('created_at', $days), fn ($v) => [$v->created_at->format('Y-m-d'), $v->patient->name, $v->doctor->member->name, $v->complaints, $v->diagnosis, implode("\n", array_map(fn ($m) => trim(implode(' ', array_filter($m))), $v->medicines ?? [])), $v->advice, $v->follow_up?->format('Y-m-d')])],
            'books' => ['Entries' => $this->rows(['No', 'Day', 'Kind', 'Memo', 'Account', 'Name', 'Debit', 'Credit'], Models\EntryLine::with(['entry', 'account'])->whereHas('entry', fn ($q) => $q->whereBetween('day', [$from, $to])), fn ($l) => [$l->entry->no, $l->entry->day->format('Y-m-d'), $l->entry->kind, $l->entry->memo, $l->account->code, $l->account->name, self::t($l->debit), self::t($l->credit)]),
                'Trial balance' => [['Account', 'Name', 'Debit', 'Credit'], ...app(Books::class)->trial($to)->map(fn ($a) => [$a->code, $a->name, self::t($a->debit), self::t($a->credit)])->all()], 'Profit and loss' => $this->profit($from, $to), 'Balance sheet' => $this->balance($to)],
            'stock' => ['Moves' => $this->rows(['Day', 'Item', 'Lot', 'Kind', 'Quantity', 'Cost', 'Note'], Models\StockMove::with(['item', 'lot'])->whereBetween('day', [$from, $to]), fn ($m) => [$m->day->format('Y-m-d'), $m->item->name, $m->lot->lot, $m->kind, $m->qty, self::t($m->cost), $m->ref_type === 'orders' ? null : $m->note])],
            'wards' => ['Admissions' => $this->rows(['No', 'Patient', 'In', 'Out', 'State', 'Charges', 'Paid'], Models\Admission::with(['patient'])->whereBetween('created_at', $days), fn ($a) => [$a->no, $a->patient->name, $a->admitted_at->format('Y-m-d H:i'), $a->ended_at?->format('Y-m-d H:i'), $a->state, self::t((int) Models\Charge::where('admission_id', $a->id)->sum('amount')), self::t((int) Models\AdmissionPayment::where('admission_id', $a->id)->sum('amount'))])],
        });
    }

    private function rows(array $head, $query, callable $row): \Generator
    {
        yield $head;
        foreach ($query->lazyById(500) as $m) {
            yield $row($m);
        }
    }

    private function profit(string $from, string $to): array
    {
        $p = app(Books::class)->profit($from, $to);

        return [['', $from, $to], ...array_map(fn ($r) => [$r->code, $r->name, self::t($r->amount)], [...$p['income'], ...$p['expense']]), ['', 'Profit', self::t($p['profit'])]];
    }

    private function balance(string $to): array
    {
        $s = app(Books::class)->sheet($to);
        $rows = [['', $to, '']];
        foreach (['asset' => 'Assets', 'liability' => 'Liabilities', 'equity' => 'Equity'] as $k => $n) {
            array_push($rows, ['', $n, ''], ...array_map(fn ($r) => [$r->code, $r->name, self::t($r->amount)], $s[$k]));
        }

        return [...$rows, ['', 'Profit so far', self::t($s['profit'])]];
    }
}
