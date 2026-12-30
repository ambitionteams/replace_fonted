<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * "Log in as client" (owner 2026-12-19, like WHMCS): a staff member opens a client's own client area to help them
 * (e.g. fix the billing address). The staff id is kept in the session; "Back to admin" signs the staff member in again.
 * While it is on, BlockWhileImpersonating locks passwords, two-step, AI access, transfers and EPP codes,
 * the email-code gate is skipped, and every audit line carries `by_staff`.
 */
class Impersonation
{
    public const KEY = 'impersonator';

    public static function canTarget(User $client): bool
    {
        return $client->role === 'client' && ! $client->isStaff() && $client->status !== 'closed';
    }

    public static function start(Request $request, User $staff, User $client): void
    {
        Audit::log('client.login_as', $client, ['staff' => $staff->id, 'staff_name' => $staff->name], $staff->id);
        Auth::login($client);
        $request->session()->regenerate();
        $request->session()->put(self::KEY, ['id' => $staff->id, 'client' => $client->id, 'name' => $staff->name, 'key' => Auth::hashPasswordForCookie($staff->getAuthPassword()), 'at' => now()->timestamp]);
    }

    /** Signs the staff member back in. Null when the session holds no valid staff member any more. */
    public static function stop(Request $request): ?User
    {
        $data = $request->session()->pull(self::KEY);
        $staff = self::validStaff($data);
        $clientId = $data['client'] ?? null;

        Auth::logoutCurrentDevice(); // not logout(): that would also end the client's own "remember me" sign-ins
        $request->session()->regenerate();
        $request->session()->regenerateToken();
        if (! $staff) {
            return null;
        }
        Auth::login($staff);
        $request->session()->regenerate();
        Audit::log('client.login_as_ended', $clientId ? User::find($clientId) : null, ['staff' => $staff->id], $staff->id);

        return $staff;
    }

    /** The staff member behind this session, or null when they may no longer go on (not staff now, closed, or a new password since). */
    public static function staff(): ?User
    {
        return self::validStaff(self::current());
    }

    private static function validStaff(mixed $data): ?User
    {
        $staff = is_array($data) ? User::find($data['id'] ?? 0) : null;

        return $staff?->isStaff() && ! $staff->isClosed()
            && hash_equals(Auth::hashPasswordForCookie($staff->getAuthPassword()), (string) ($data['key'] ?? '')) ? $staff : null;
    }

    /** @return array{id: int, client: int, name: string, key: string, at: int}|null */
    public static function current(): ?array
    {
        $request = request();
        if (! $request || ! $request->hasSession()) {
            return null;
        }
        $data = $request->session()->get(self::KEY);

        return is_array($data) && (int) ($data['client'] ?? 0) === (int) Auth::id() ? $data : null;
    }

    public static function active(): bool
    {
        return self::current() !== null;
    }
}
