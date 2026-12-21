<?php

namespace App\Support;

/**
 * HQ MIS roles allowed in Transfer Chat (excludes agent + company).
 */
final class MisTransferRole
{
    /**
     * @param  array<string,mixed>|string|null  $misRoleOrStaff
     */
    public static function isEligible(array|string|null $misRoleOrStaff): bool
    {
        if (is_array($misRoleOrStaff)) {
            $accountType = strtolower(trim((string) ($misRoleOrStaff['account_type'] ?? '')));
            if ($accountType === 'company') {
                return false;
            }
            $role = (string) ($misRoleOrStaff['mis_role'] ?? $misRoleOrStaff['role'] ?? '');
        } else {
            $role = (string) ($misRoleOrStaff ?? '');
        }

        $compact = strtolower(trim($role));
        $compact = preg_replace('/[\s_\-]+/u', '', $compact) ?? $compact;

        if ($compact === '' || $compact === 'agent' || $compact === 'company' || str_contains($compact, 'company')) {
            return false;
        }

        return in_array($compact, [
            'staff',
            'staffadmin',
            'superadmin',
            'director',
            'secretary',
            'accountant',
            'admissionmanager',
            'admin',
        ], true);
    }
}
