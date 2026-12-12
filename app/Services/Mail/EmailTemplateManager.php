<?php

namespace App\Services\Mail;

use App\Models\EmailTemplate;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Built-in transactional email templates + database overrides edited at /{admin}/email-templates.
 * Always renders merge tags ({{client_name}}, {{invoice_number}}, etc.) with literal strtr() — never eval/Blade.
 * No links (owner, 2026-12-12): no *_url tags; FormatOutgoingEmail also strips web addresses from every mail.
 */
class EmailTemplateManager
{
    /** @var array<string, array{name:string, category:string, subject:string, body:string, variables:list<string>}> */
    public const DEFAULTS = [
        'order_confirmation' => [
            'name' => 'Order Confirmation',
            'category' => 'orders',
            'subject' => 'Order {{order_number}} confirmed | {{brand}}',
            'body' => "Hi {{client_name}},\n\nThank you for your order {{order_number}}.\n\nOrder: {{order_number}}\nInvoice: {{invoice_number}}\nTotal: {{total}}\n\nWe are setting up your services. Your invoice is in your {{brand}} client area under Invoices.\n\nRegards,\n{{brand}}",
            'variables' => ['client_name', 'client_email', 'order_number', 'total', 'invoice_number', 'brand'],
        ],
        'invoice_reminder' => [
            'name' => 'Invoice Upcoming / Reminder',
            'category' => 'billing',
            'subject' => 'Reminder: invoice {{invoice_number}} due {{due_date}} | {{brand}}',
            'body' => "Hi {{client_name}},\n\nThis is a reminder that your invoice is due soon.\n\nInvoice: {{invoice_number}}\nAmount due: {{total}}\nDue date: {{due_date}}\n\nTo pay online, log in to your {{brand}} client area and open Invoices.\n\nRegards,\n{{brand}}",
            'variables' => ['client_name', 'client_email', 'invoice_number', 'total', 'due_date', 'brand'],
        ],
        'invoice_overdue' => [
            'name' => 'Overdue Payment / Suspension Notice',
            'category' => 'billing',
            'subject' => 'Overdue notice: invoice {{invoice_number}} | {{brand}}',
            'body' => "Hi {{client_name}},\n\nYour invoice is past its due date. Please pay it now to avoid or lift the suspension of your services.\n\nInvoice: {{invoice_number}}\nAmount due: {{total}}\nDue date: {{due_date}}\n\nTo pay online, log in to your {{brand}} client area and open Invoices.\n\nRegards,\n{{brand}}",
            'variables' => ['client_name', 'client_email', 'invoice_number', 'total', 'due_date', 'brand'],
        ],
        'ticket_replied' => [
            'name' => 'Support Ticket Reply',
            'category' => 'support',
            'subject' => '[Ticket #{{ticket_number}}] {{ticket_subject}} | {{brand}}',
            'body' => "Hi {{client_name}},\n\nOur team replied to your ticket #{{ticket_number}} ({{ticket_subject}}).\n\nTo read it or reply, log in to your {{brand}} client area and open Support.\n\nRegards,\n{{brand}}",
            'variables' => ['client_name', 'ticket_number', 'ticket_subject', 'brand'],
        ],
        'vps_ready' => [
            'name' => 'KVM / VPS Server Ready',
            'category' => 'provisioning',
            'subject' => 'Your VPS {{service_domain}} is ready | {{brand}}',
            'body' => "Hi {{client_name}},\n\nYour VPS has been deployed.\n\nPlan: {{plan_name}}\nIP address: {{ip_address}}\n\nManage it (power, console, root password) in your {{brand}} client area under VPS servers.\n\nRegards,\n{{brand}}",
            'variables' => ['client_name', 'plan_name', 'service_domain', 'ip_address', 'brand'],
        ],
        // Sent once when a client account is created, after the sign-up email code when that is on (WelcomeEmail).
        'welcome_client' => [
            'name' => 'Client Welcome Email',
            'category' => 'general',
            'subject' => 'Welcome to {{brand}}, {{client_name}}',
            'body' => "Hi {{client_name}},\n\nWelcome to {{brand}}! Your client account is ready.\n\nClient number: {{client_number}}\nLogin email: {{client_email}}\n\nIn your {{brand}} client area you can order domains, hosting, VPS and business email, pay invoices and open support tickets.\n\nNeed help? Open a ticket from your client area or write to {{support_email}}. Our team is here 24/7.\n\nRegards,\n{{brand}}",
            'variables' => ['client_name', 'client_email', 'client_number', 'support_email', 'brand'],
        ],
    ];

    /** @return Collection<string, array<string, mixed>> */
    public function all(): Collection
    {
        $overrides = EmailTemplate::all()->keyBy('slug');

        return collect(self::DEFAULTS)->map(function (array $def, string $slug) use ($overrides): array {
            /** @var EmailTemplate|null $row */
            $row = $overrides->get($slug);

            return [
                'slug' => $slug,
                'name' => $row?->name ?? $def['name'],
                'category' => $row?->category ?? $def['category'],
                'subject' => $row?->subject ?? $def['subject'],
                'body' => $row?->body ?? $def['body'],
                'is_active' => $row ? (bool) $row->is_active : true,
                'customized' => $row !== null,
                'variables' => $def['variables'],
                'updated_at' => $row?->updated_at,
                'updated_by' => $row?->updatedBy?->name,
            ];
        });
    }

    public function find(string $slug): ?array
    {
        if (! isset(self::DEFAULTS[$slug])) {
            return null;
        }

        $def = self::DEFAULTS[$slug];
        $row = EmailTemplate::with('updatedBy:id,name')->where('slug', $slug)->first();

        return [
            'slug' => $slug,
            'name' => $row?->name ?? $def['name'],
            'category' => $row?->category ?? $def['category'],
            'subject' => $row?->subject ?? $def['subject'],
            'body' => $row?->body ?? $def['body'],
            'is_active' => $row ? (bool) $row->is_active : true,
            'customized' => $row !== null,
            'variables' => $def['variables'],
            'updated_at' => $row?->updated_at,
            'updated_by' => $row?->updatedBy?->name,
        ];
    }

    public function save(string $slug, string $subject, string $body, bool $isActive, ?User $staff = null): EmailTemplate
    {
        $def = self::DEFAULTS[$slug];

        return EmailTemplate::updateOrCreate(
            ['slug' => $slug],
            [
                'name' => $def['name'],
                'category' => $def['category'],
                'subject' => trim($subject),
                'body' => trim($body),
                'is_active' => $isActive,
                'updated_by_id' => $staff?->id,
            ]
        );
    }

    public function reset(string $slug): void
    {
        EmailTemplate::where('slug', $slug)->delete();
    }

    /**
     * Safe literal token replacement ({{key}} => string value), never evaluating Blade or PHP.
     *
     * @param  array<string, scalar|null>  $vars
     * @return array{subject:string, body:string}
     */
    public function render(string $slug, array $vars): array
    {
        $tpl = $this->find($slug);
        if (! $tpl) {
            return ['subject' => '', 'body' => ''];
        }

        $vars += ['brand' => (string) config('ambition.brand', 'AmbitionHost')];
        $map = [];
        foreach ($vars as $k => $v) {
            $map['{{'.$k.'}}'] = (string) ($v ?? '');
        }

        return [
            'subject' => strtr($tpl['subject'], $map),
            'body' => strtr($tpl['body'], $map),
        ];
    }
}
