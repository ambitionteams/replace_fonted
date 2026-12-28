<?php

namespace App\Observers;

use App\Models\AuditLog;
use App\Models\Domain;
use App\Models\HostingPlan;
use App\Models\Server;
use App\Models\Service;
use App\Models\User;
use App\Support\Audit;
use App\Support\Status;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Throwable;

/** Writes old and new value to the log whenever a client's details, service or domain change, whoever changed them (owner 2026-12-28). */
class ClientChangeObserver
{
    /** Set by the WHMCS importer while it runs: the log then says the change came from WHMCS. */
    public static ?string $via = null;

    /** Watched fields and their names in the log. Passwords, codes and PINs are never listed here. */
    private const FIELDS = [
        User::class => ['name' => 'Name', 'phone' => 'Phone', 'company' => 'Company', 'account_type' => 'Account type', 'gstin' => 'GSTIN', 'tax_id' => 'Tax ID',
            'address_line1' => 'Address', 'address_line2' => 'Address line 2', 'city' => 'City', 'state' => 'State', 'postcode' => 'PIN code', 'country' => 'Country', 'status' => 'Account status'],
        Service::class => ['status' => 'Status', 'plan_slug' => 'Plan', 'cycle' => 'Billing period', 'domain' => 'Domain', 'recurring_amount' => 'Renewal price',
            'next_due_at' => 'Next due date', 'server_id' => 'Server', 'username' => 'Username', 'ip_address' => 'IP address', 'user_id' => 'Client ID'],
        Domain::class => ['status' => 'Status', 'name' => 'Domain name', 'recurring_amount' => 'Renewal price per year', 'expires_at' => 'Expiry date', 'user_id' => 'Client ID'],
    ];

    private const ACTIONS = [User::class => 'client.details_changed', Service::class => 'service.changed', Domain::class => 'domain.changed'];

    public function updated(Model $record): void
    {
        try {
            if ($record instanceof User && in_array($record->role, User::STAFF_ROLES, true)) {
                return;
            }
            $fields = self::FIELDS[$record::class] ?? [];
            if ($record instanceof User && self::$via) {
                $fields['email'] = 'Email'; // here only staff change it, and that has its own line with the reason
            }
            $changes = [];
            foreach ($fields as $field => $label) {
                if (! $record->wasChanged($field)) {
                    continue;
                }
                [$old, $new] = [$this->show($field, $record->getOriginal($field)), $this->show($field, $record->getAttribute($field))];
                if ($old !== $new) {
                    $changes[$label] = ['from' => $old, 'to' => $new];
                }
            }
            if ($changes === [] || $this->repeats($record, $changes)) {
                return;
            }
            Audit::log(self::ACTIONS[$record::class], $record, ['changes' => $changes] + (self::$via ? ['via' => self::$via] : []));
        } catch (Throwable $e) {
            report($e); // the log never breaks the change itself
        }
    }

    /** Two automatic sources can disagree on a date (registrar and WHMCS): the same automatic change is written once a week. */
    private function repeats(Model $record, array $changes): bool
    {
        return (self::$via || ! Auth::check()) && AuditLog::where('subject_type', $record->getMorphClass())->where('subject_id', $record->getKey())
            ->where('action', self::ACTIONS[$record::class])->where('created_at', '>=', now()->subWeek())->latest('id')->limit(20)->get()
            ->contains(fn (AuditLog $line) => ($line->meta['changes'] ?? null) == $changes);
    }

    private function show(string $field, mixed $value): string
    {
        return match (true) {
            blank($value) => 'empty',
            $value instanceof DateTimeInterface => $value->format('j M Y'),
            $field === 'status' => Status::pill((string) $value)[0],
            $field === 'plan_slug' => (string) (HostingPlan::where('slug', $value)->value('name') ?? $value),
            $field === 'server_id' => (string) (Server::whereKey($value)->value('name') ?? '#'.$value),
            $field === 'cycle', $field === 'account_type' => ucfirst((string) $value),
            $field === 'state' => (string) (config('billing.states')[$value] ?? $value),
            default => (string) $value,
        };
    }
}
