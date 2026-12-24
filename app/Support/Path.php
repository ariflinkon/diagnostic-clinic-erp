<?php

namespace App\Support;

use App\Models\Event;
use App\Models\Member;
use App\Models\Order;
use App\Models\Report;
use App\Models\Study;

/** The way of a sample: billed, taken, in the laboratory, result, verified, signed, handed over. With the time and the person of each step, and where it stands still. */
final class Path
{
    public const STEPS = ['billed', 'taken', 'received', 'entered', 'verified', 'signed', 'delivered'];

    /** @return array{steps: list<array{key: string, at: ?string, by: ?string}>, at: string, waiting: int, late: bool, note: ?string} */
    public static function of(Order $order): array
    {
        static $names = [];
        $sample = $order->sample;
        $report = in_array($order->state, ['approved', 'delivered'], true) ? Report::where('order_id', $order->id)->latest('version')->first() : null;
        $picture = $order->test->kind === 'imaging' ? Study::where('order_id', $order->id)->first(['taken_at', 'taken_by']) : null;
        $times = ['billed' => [$order->created_at, null], 'taken' => [$sample?->taken_at, $sample?->taken_by], 'received' => [$picture->taken_at ?? $sample?->received_at, $picture->taken_by ?? $sample?->received_by], 'entered' => [$order->entered_at, $order->entered_by],
            'verified' => [$order->verified_at, $order->verified_by], 'signed' => [$order->approved_at, $order->approved_by], 'delivered' => [$order->delivered_at ?? $report?->delivered_at, null]];
        $steps = array_values(array_filter(self::STEPS, fn ($s) => $order->test->kind === 'lab' || ! in_array($s, ['taken', 'verified'], true)));
        $ids = array_filter(array_unique(array_column($times, 1)), fn ($id) => $id !== null && ! isset($names[Tenant::id()][$id]));
        if ($ids !== []) {
            $names[Tenant::id()] = ($names[Tenant::id()] ?? []) + Member::whereIn('id', $ids)->pluck('name', 'id')->all();
        }
        $done = $last = null;
        $rows = [];
        foreach ($steps as $step) {
            [$at, $by] = $times[$step];
            $at === null || [$done, $last] = [$step, $at];
            $rows[] = ['key' => $step, 'at' => $at?->toIso8601String(), 'by' => $by === null ? null : ($names[Tenant::id()][$by] ?? null)];
        }

        return ['steps' => $rows, 'at' => $done, 'waiting' => $done === 'delivered' ? 0 : (int) $last->diffInMinutes(now()), 'late' => ! in_array($order->state, ['approved', 'delivered', 'cancelled'], true) && $order->promised_at !== null && $order->promised_at->isPast(),
            'note' => match (true) {
                $sample?->replaces_id !== null && $sample->taken_at === null => 'আবার নমুনা লাগবে', $order->state === 'outside' => 'বাইরের ল্যাবে', $order->state === 'repeat' => 'আবার পরীক্ষা চলছে', default => null
            }];
    }

    /** @return list<array{what: string, at: string, by: ?string}> everything that happened to a sample */
    public static function story(string $type, int $id): array
    {
        return Event::with('member')->where('subject_type', $type)->where('subject_id', $id)->orderBy('id')->get()->map(fn (Event $e) => ['what' => $e->what, 'at' => $e->created_at->toIso8601String(), 'by' => $e->member?->name])->all();
    }
}
