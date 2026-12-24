<?php

namespace App\Support;

use App\Models\Member;
use App\Models\Org;

/** The desks somebody sees. Only what exists for this kind of organisation and this role. */
final class Desks
{
    /** key => [name, name in English, any of these rights, needs: lab, clinic or null] */
    private const ALL = [
        'reception' => ['রিসেপশন', 'Reception', ['bill.create'], null],
        'samples' => ['নমুনা', 'Samples', ['sample.take', 'sample.receive'], 'lab'],
        'lab' => ['ল্যাব', 'Laboratory', ['result.write'], 'lab'],
        'sign' => ['যাচাই ও সই', 'Verify & sign', ['report.approve'], 'lab'],
        'imaging' => ['ইমেজিং', 'Imaging', ['imaging.view', 'imaging.own'], 'lab'],
        'delivery' => ['ডেলিভারি', 'Delivery', ['deliver'], 'lab'],
        'serials' => ['সিরিয়াল', 'Serials', ['serial'], null],
        'doctor' => ['ডাক্তার', 'Doctor', ['visit'], null],
        'stock' => ['মজুদ', 'Stock', ['stock', 'stock.use'], 'lab'],
        'money' => ['হিসাব', 'Money', ['books.view', 'profit.view', 'audit'], null],
        'law' => ['খাতা', 'Records', ['licence', 'audit', 'export'], null],
    ];

    /** @return list<array{key: string, name: string, name_en: string}> */
    public static function of(Member $member, Org $org): array
    {
        $desks = [];
        foreach (self::ALL as $key => [$name, $en, $rights, $needs]) {
            if (($needs !== 'lab' || $org->hasLab()) && ($needs !== 'clinic' || $org->hasClinic()) && array_filter($rights, fn ($r) => $member->may($r))) {
                $desks[] = ['key' => $key, 'name' => $name, 'name_en' => $en];
            }
        }

        return $desks;
    }
}
