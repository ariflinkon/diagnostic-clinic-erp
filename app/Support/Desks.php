<?php

namespace App\Support;

use App\Models\Admission;
use App\Models\Member;
use App\Models\Order;
use App\Models\Org;
use App\Services\Access;

/** The desks somebody sees. Only what exists for this kind of organisation and this role. */
final class Desks
{
    /** key => [name, name in English, any of these rights, needs: lab, clinic, any of both, or null] */
    private const ALL = [
        'owner' => ['আজ', 'Today', ['overview'], null],
        'reception' => ['রিসেপশন', 'Reception', ['bill.create'], null],
        'samples' => ['নমুনা', 'Samples', ['sample.take', 'sample.receive'], 'lab'],
        'lab' => ['ল্যাব', 'Laboratory', ['result.write'], 'lab'],
        'sign' => ['যাচাই ও সই', 'Verify & sign', ['report.approve'], 'lab'],
        'quality' => ['মান', 'Quality', ['qc.manage'], 'lab'],
        'imaging' => ['ইমেজিং', 'Imaging', ['imaging.view', 'imaging.own'], 'lab'],
        'delivery' => ['ডেলিভারি', 'Delivery', ['deliver'], 'lab'],
        'serials' => ['সিরিয়াল', 'Serials', ['serial'], null],
        'doctor' => ['ডাক্তার', 'Doctor', ['visit'], null],
        'ward' => ['ওয়ার্ড', 'Wards', ['admit', 'ward.view', 'ward.order'], 'clinic'],
        'stock' => ['মজুদ', 'Stock', ['stock', 'stock.use'], 'any'],
        'money' => ['হিসাব', 'Money', ['books.view', 'profit.view', 'audit'], null],
        'law' => ['খাতা', 'Records', ['licence', 'audit', 'export'], null],
    ];

    /** @return list<array{key: string, name: string, name_en: string}> */
    public static function of(Member $member, Org $org): array
    {
        $desks = [];
        foreach (self::ALL as $key => [$name, $en, $rights, $needs]) {
            // An owner finds the signs of quality on the first desk.
            if ($key === 'quality' && $member->may('overview')) {
                continue;
            }
            if (($needs === null || self::has($org, $needs)) && array_filter($rights, fn ($r) => $member->may($r))) {
                $desks[] = ['key' => $key, 'name' => $name, 'name_en' => $en];
            }
        }

        return $desks;
    }

    /** A desk is there when the organisation is of that kind and its package has it, or when work was already done at it: reports and patients do not vanish with a smaller package. */
    private static function has(Org $org, string $needs): bool
    {
        if ($needs === 'any') {
            return self::has($org, 'lab') || self::has($org, 'clinic');
        }
        $kind = $needs === 'lab' ? $org->hasLab() : $org->hasClinic();

        return $kind && (Access::has($org, $needs) || ($needs === 'lab' ? Order::exists() : Admission::exists()));
    }
}
