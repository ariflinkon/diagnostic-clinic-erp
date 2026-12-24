<?php

namespace App\Support;

use App\Models\Member;

/** Section 7 of the specification. What is not listed is not allowed. */
final class Roles
{
    public const ALL = ['owner', 'manager', 'reception', 'technologist', 'signer', 'radiographer', 'radiologist', 'doctor', 'nurse', 'accountant', 'store'];

    private const MAY = [
        'owner' => ['overview', 'patient.view', 'patient.write', 'bill.view', 'bill.create', 'bill.discount', 'bill.cancel', 'bill.approve', 'pay', 'shift', 'sample.view', 'sample.take', 'status.view', 'deliver', 'result.view',
            'profit.view', 'referral.view', 'books.view', 'books.write', 'stock', 'staff', 'settings', 'audit', 'machine.manage', 'imaging.view', 'serial', 'ward.view', 'admit', 'export', 'licence'],
        'manager' => ['overview', 'patient.view', 'patient.write', 'bill.view', 'bill.create', 'bill.discount', 'bill.approve', 'bill.cancel', 'pay', 'shift', 'sample.view', 'sample.take', 'status.view', 'deliver', 'stock', 'serial', 'ward.view', 'admit', 'audit', 'machine.manage'],
        'reception' => ['patient.view', 'patient.write', 'bill.view', 'bill.create', 'bill.discount', 'bill.ask', 'pay', 'shift', 'sample.view', 'sample.take', 'status.view', 'deliver', 'serial', 'admit'],
        'technologist' => ['patient.view', 'bill.view', 'sample.view', 'sample.take', 'sample.receive', 'status.view', 'result.view', 'result.write', 'result.verify', 'range.propose', 'qc.run', 'critical', 'stock.use'],
        'signer' => ['patient.view', 'bill.view', 'sample.view', 'sample.receive', 'status.view', 'result.view', 'result.write', 'result.verify', 'report.approve', 'range.propose', 'range.approve', 'qc.run', 'qc.manage', 'critical', 'earnings.own', 'imaging.view', 'imaging.write'],
        'radiographer' => ['patient.view', 'bill.view', 'status.view', 'imaging.view', 'imaging.take'],
        'radiologist' => ['imaging.own', 'imaging.write', 'report.approve', 'earnings.own'],
        'doctor' => ['serial', 'visit', 'result.own', 'earnings.own', 'status.view', 'patient.own', 'ward.order', 'critical'],
        'nurse' => ['patient.view', 'ward.view', 'ward.write', 'status.view', 'sample.take', 'sample.view', 'critical'],
        'accountant' => ['overview', 'patient.view', 'bill.view', 'bill.refund', 'pay', 'shift', 'profit.view', 'referral.view', 'books.view', 'books.write', 'status.view', 'export'],
        'store' => ['stock', 'stock.use'],
    ];

    /** Rights that need a qualification too. An owner cannot give them away without one. */
    private const QUALIFIED = ['report.approve', 'range.approve', 'qc.manage'];

    public static function allow(Member $member, string $ability): bool
    {
        if (in_array($ability, self::QUALIFIED, true) && ! $member->qualified) {
            return false;
        }
        // An owner who is a pathologist may sign as well.
        if ($ability === 'report.approve' && $member->isA('owner')) {
            return true;
        }
        foreach ($member->roles as $role) {
            if (in_array($ability, self::MAY[$role] ?? [], true)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    public static function of(Member $member): array
    {
        $all = array_unique(array_merge(...array_values(self::MAY)));

        return array_values(array_filter($all, fn ($ability) => self::allow($member, $ability)));
    }
}
