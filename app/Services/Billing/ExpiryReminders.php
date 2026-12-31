<?php

namespace App\Services\Billing;

use App\Mail\ExpiryReminderMail;
use App\Models\Domain;
use App\Models\ExpiryReminder;
use App\Models\Service;
use App\Models\SiteSetting;
use App\Services\Brand\BrandService;
use App\Services\Mail\EmailTemplateManager;
use App\Services\Provisioning\Provisioner;
use App\Support\WhmcsSync;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Expiry emails (owner 2026-12-28, compulsory). No renewal invoice is ever raised by itself: the client gets these mails,
 * contacts the support or sales team, or presses Renew (that raises the invoice).
 *   domains  15, 7 and 1 day before the expiry date, 1 day after (expired), 5 days after (will be deleted soon)
 *   services 5 and 1 day before the due date, 1 day after
 * Days in billing.expiry_reminders (positive = before, negative = after). Each stage goes out once per expiry date
 * (unique row in expiry_reminders); a missed day catches up with the latest stage only. Clients imported from WHMCS get
 * them only when staff switch that on, or after "WHMCS is closed". Text: templates domain_* / service_*.
 */
class ExpiryReminders
{
    private const TITLES = [
        'domain_expiring' => 'Your domain name is expiring',
        'domain_expired' => 'Your domain name is expired',
        'domain_deletion' => 'Your domain name will be deleted soon',
        'service_expiring' => 'Your service is about to expire',
        'service_expired' => 'Your service is going to be terminated',
    ];

    public function __construct(private readonly EmailTemplateManager $templates, private readonly BrandService $brand) {}

    public function enabled(): bool
    {
        return filter_var($this->brand->saved()['expiry_mails'] ?? true, FILTER_VALIDATE_BOOLEAN);
    }

    /** Also write to clients imported from WHMCS (off by default: WHMCS still writes to them). */
    public function includesWhmcs(): bool
    {
        return WhmcsSync::closed() || filter_var($this->brand->saved()['expiry_mails_whmcs'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    public function configure(bool $enabled, bool $whmcs): void
    {
        SiteSetting::updateOrCreate(['key' => 'expiry_mails'], ['value' => $enabled ? '1' : '0']);
        SiteSetting::updateOrCreate(['key' => 'expiry_mails_whmcs'], ['value' => $whmcs ? '1' : '0']);
    }

    /** @return list<int> days, positive before the date and negative after it */
    public function stages(string $type): array
    {
        return array_values(array_map('intval', (array) config("billing.expiry_reminders.{$type}")));
    }

    /** The calendar day in India: the day clients and staff mean. */
    public static function today(): Carbon
    {
        return Carbon::parse(now('Asia/Kolkata')->toDateString());
    }

    /** Whole days until the date (0 on it, negative after it). */
    public static function daysLeft(CarbonInterface $date): int
    {
        return (int) self::today()->diffInDays(Carbon::parse($date->toDateString()), false);
    }

    /**
     * The one stage that applies now: before the date the smallest one not below the days left (also on the date itself),
     * after it the latest one reached. Null outside the schedule; the last mail after expiry is not sent when it is more
     * than billing.expiry_catch_up_days late, so old expired records never get one.
     */
    public function stageFor(string $type, CarbonInterface $date): ?int
    {
        $left = self::daysLeft($date);
        if ($left >= 0) {
            $before = array_filter($this->stages($type), fn (int $s) => $s > 0 && $s >= $left);

            return $before ? min($before) : null;
        }
        $after = array_filter($this->stages($type), fn (int $s) => $s < 0);
        $reached = array_filter($after, fn (int $s) => $s >= $left);
        if (! $reached || $left < min($after) - (int) config('billing.expiry_catch_up_days')) {
            return null;
        }

        return min($reached);
    }

    /** @return Collection<int, array{type: string, item: Domain|Service, date: CarbonInterface, stage: int}> mails due now */
    public function due(?bool $whmcs = null): Collection
    {
        $whmcs ??= $this->includesWhmcs();

        return $this->dueOf('domain', $whmcs)->concat($this->dueOf('service', $whmcs));
    }

    /** Sends every mail due now. @return array{domain: int, service: int, failed: int} */
    public function sendDue(bool $dry = false): array
    {
        $count = ['domain' => 0, 'service' => 0, 'failed' => 0];
        if (! $this->enabled()) {
            return $count;
        }
        foreach ($this->due() as $row) {
            $count[$dry || $this->send($row) ? $row['type'] : 'failed']++;
        }

        return $count;
    }

    public static function template(string $type, int $stage): string
    {
        return match (true) {
            $type === 'service' => $stage > 0 ? 'service_expiring' : 'service_expired',
            $stage > 0 => 'domain_expiring',
            $stage > -5 => 'domain_expired',
            default => 'domain_deletion',
        };
    }

    private function dueOf(string $type, bool $whmcs): Collection
    {
        $stages = $this->stages($type);
        if ($stages === []) {
            return collect();
        }
        [$query, $column, $legacy] = $type === 'domain'
            ? [Domain::query()->whereIn('status', ['active', 'expired'])->withoutPendingRenewal(), 'expires_at', 'legacy_whmcs_domain_id']
            : [Service::query()->where(fn (Builder $q) => $q->where('status', 'active')
                ->orWhere(fn ($w) => $w->where('status', 'suspended')->whereNotNull('suspension_reason'))), 'next_due_at', 'legacy_whmcs_service_id'];

        $from = self::today()->addDays(min(0, min($stages)) - (int) config('billing.expiry_catch_up_days'));
        $to = self::today()->addDays(max(0, max($stages)));
        $items = $query->with('user')->when(! $whmcs, fn ($q) => $q->whereNull($legacy))
            ->whereDate($column, '>=', $from)->whereDate($column, '<=', $to)->orderBy($column)->get()
            // A suspended service only when it is suspended for not paying: paying lifts that, never an abuse case.
            ->reject(fn ($item) => $item instanceof Service && $item->status === 'suspended' && ! Provisioner::meansUnpaid((string) $item->suspension_reason));
        // A date moved by a few days (registrar sync, WHMCS) is still the same expiry: ten days either way count as sent.
        $sent = ExpiryReminder::where('item_type', $type)
            ->whereDate('expires_on', '>=', $from->copy()->subDays(10))->whereDate('expires_on', '<=', $to->copy()->addDays(10))
            ->get(['item_id', 'expires_on', 'stage'])->groupBy('item_id');

        return $items->map(function ($item) use ($type, $column, $sent) {
            $date = $item->{$column};
            $stage = $this->stageFor($type, $date);
            $user = $item->user;
            if ($stage === null || ! $user || $user->isClosed() || blank($user->email) || ($item instanceof Service && ! $item->isRecurring())) {
                return null;
            }
            $done = $sent->get($item->id)?->contains(fn (ExpiryReminder $r) => $r->stage <= $stage
                && abs((int) $r->expires_on->diffInDays(Carbon::parse($date->toDateString()), false)) <= 10);

            return $done ? null : compact('type', 'item', 'date', 'stage');
        })->filter()->values();
    }

    /** @param array{type: string, item: Domain|Service, date: CarbonInterface, stage: int} $row */
    private function send(array $row): bool
    {
        ['type' => $type, 'item' => $item, 'date' => $date, 'stage' => $stage] = $row;
        $slug = self::template($type, $stage);
        if (! ($this->templates->find($slug)['is_active'] ?? false)) {
            return false;
        }
        $user = $item->user;
        $name = $item instanceof Domain ? $item->name : $item->name().($item->domain ? ' ('.$item->domain.')' : '');
        $key = ['item_type' => $type, 'item_id' => $item->id, 'expires_on' => $date->toDateString(), 'stage' => $stage];

        // Claimed first, so two runs at once cannot send it twice; given back when the mail could not be queued.
        if (! ExpiryReminder::insertOrIgnore([$key + ['user_id' => $user->id, 'item_name' => mb_substr($name, 0, 255), 'email' => $user->email, 'sent_at' => now()]])) {
            return false;
        }
        $left = self::daysLeft($date);
        $mail = $this->templates->render($slug, [
            'client_name' => $user->name,
            'client_email' => $user->email,
            'domain' => (string) ($item instanceof Domain ? $item->name : $item->domain),
            'service' => $name,
            'expiry_date' => $date->format('j M Y'),
            'when' => match (true) {
                $left > 1 => "in {$left} days",
                $left === 1 => 'tomorrow',
                $left === 0 => 'today',
                default => abs($left).' '.str('day')->plural(abs($left)).' ago',
            },
            'support_email' => (string) config('ambition.contact.support_email'),
            'sales_email' => (string) config('ambition.contact.sales_email'),
        ]);
        try {
            Mail::to($user->email)->queue(new ExpiryReminderMail($mail['subject'], $mail['body'], self::TITLES[$slug]));

            return true;
        } catch (Throwable $e) {
            report($e);
            ExpiryReminder::where('item_type', $type)->where('item_id', $item->id)->where('stage', $stage)->whereDate('expires_on', $date->toDateString())->delete();

            return false;
        }
    }
}
