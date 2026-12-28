<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\ImportRun;
use App\Models\ServiceTransfer;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Throwable;

/** Writes the audit log. Never throws: an audit failure must not break the action being audited. */
final class Audit
{
    /** Keys whose values are replaced before anything is stored. */
    private const SECRET = '/pass|secret|token|key|epp|auth_?code|credential|(^|_)pin$/i';

    public static function log(string $action, ?Model $subject = null, array $meta = [], ?int $userId = null): void
    {
        try {
            $request = request();
            if ($staff = Impersonation::current()) {
                $meta['by_staff'] = $staff['id']; // done by staff signed in as this client
            }
            AuditLog::create([
                'user_id' => $userId ?? Auth::id(),
                'client_id' => self::clientOf($subject, $meta),
                'action' => $action,
                'subject_type' => $subject?->getMorphClass(),
                'subject_id' => $subject?->getKey(),
                'meta' => $meta ? self::redact($meta) : null,
                'ip_address' => $request?->ip(),
                'user_agent' => $request ? Str::limit((string) $request->userAgent(), 250, '') : null,
                'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** The client this line is about (their log): the owner of the record, else the client who is signed in. */
    private static function clientOf(?Model $subject, array $meta): ?int
    {
        $id = match (true) {
            $subject instanceof User => self::isClient($subject) ? $subject->id : null,
            $subject instanceof ServiceTransfer => $subject->from_user_id,
            $subject instanceof ImportRun => null, // its user_id is the staff member who started it
            $subject !== null => $subject->getAttribute('user_id'),
            default => is_int($meta['client'] ?? null) ? $meta['client'] : null, // a deleted record
        };

        return $id ?? (self::isClient(Auth::user()) ? Auth::id() : null);
    }

    private static function isClient(mixed $user): bool
    {
        return $user instanceof User && ! in_array($user->role, User::STAFF_ROLES, true); // a new account has no role loaded yet
    }

    private static function redact(array $meta): array
    {
        foreach ($meta as $key => $value) {
            if (is_array($value)) {
                $meta[$key] = self::redact($value);
            } elseif (is_string($key) && preg_match(self::SECRET, $key)) {
                $meta[$key] = '[redacted]';
            }
        }

        return $meta;
    }
}
