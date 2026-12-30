<?php

namespace App\Support;

use App\Models\User;

/** Who may change a staff account (owner 2026-12-22): one rule for the Staff page and the client pages. A disabled staff account counts too. */
final class StaffAccess
{
    public const ADMIN_ONLY = 'Only an Administrator can make someone an Administrator or change an Administrator.';

    /** Giving or taking the Administrator role, or touching an Administrator, is refused for this person. */
    public static function needsAdministrator(User $actor, ?User $account, bool $toAdministrator = false): bool
    {
        return ! $actor->isAdministrator() && ($toAdministrator || $account?->role === 'admin');
    }

    /** Client pages (status, role, login email, two-step, bulk): a staff account is changed there only by an Administrator. */
    public static function mayChange(User $actor, User $account): bool
    {
        return $actor->isAdministrator() || ! in_array($account->role, User::STAFF_ROLES, true);
    }
}
