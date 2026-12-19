<?php

namespace App\Support;

use App\Models\AuditLog;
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
