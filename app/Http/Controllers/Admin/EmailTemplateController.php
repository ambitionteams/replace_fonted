<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\MassMailMessage;
use App\Models\EmailLog;
use App\Services\Mail\EmailTemplateManager;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;

/**
 * WHMCS-style Admin Email Template Editor at /{admin}/email-templates.
 * Supports viewing/editing subject & body overrides, sending a test email, and resetting back to built-in defaults.
 */
class EmailTemplateController extends Controller
{
    public function __construct(private readonly EmailTemplateManager $templates) {}

    public function index(): View
    {
        return view('admin.email-templates.index', [
            'templates' => $this->templates->all(),
        ]);
    }

    public function edit(string $slug): View
    {
        $template = $this->templates->find($slug);
        abort_unless($template !== null, 404);

        return view('admin.email-templates.edit', [
            'template' => $template,
            'samplePreview' => $this->templates->render($slug, $this->sampleVariables()),
        ]);
    }

    public function update(Request $request, string $slug): RedirectResponse
    {
        abort_unless($this->templates->find($slug) !== null, 404);

        $data = $request->validate([
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:10000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $this->templates->save($slug, $data['subject'], $data['body'], $request->boolean('is_active'), $request->user());
        Audit::log('mail.template_updated', null, ['slug' => $slug, 'active' => $request->boolean('is_active')]);

        return redirect()->route('admin.email-templates.edit', $slug)
            ->with('status', 'Template saved.');
    }

    public function reset(string $slug): RedirectResponse
    {
        abort_unless($this->templates->find($slug) !== null, 404);

        $this->templates->reset($slug);
        Audit::log('mail.template_reset', null, ['slug' => $slug]);

        return redirect()->route('admin.email-templates.edit', $slug)
            ->with('status', 'Template reset to the built-in default.');
    }

    public function test(Request $request, string $slug): RedirectResponse
    {
        abort_unless($this->templates->find($slug) !== null, 404);

        $staff = $request->user();
        $rendered = $this->templates->render($slug, $this->sampleVariables());

        Mail::to($staff->email)->send(new MassMailMessage(
            '[Test] '.$rendered['subject'],
            $rendered['body'],
            $staff->id,
            'TemplateTest:'.$slug
        ));

        EmailLog::create([
            'user_id' => $staff->id,
            'to_email' => strtolower($staff->email),
            'subject' => mb_substr('[Test] '.$rendered['subject'], 0, 255),
            'body' => $rendered['body'],
            'mailable' => 'TemplateTest:'.$slug,
            'status' => 'queued',
            'sent_by_id' => $staff->id,
            'created_at' => now(),
        ]);

        Audit::log('mail.template_tested', null, ['slug' => $slug, 'to' => $staff->email]);

        return redirect()->route('admin.email-templates.edit', $slug)
            ->with('status', 'Test email queued to '.$staff->email.'.');
    }

    /** @return array<string, string> */
    private function sampleVariables(): array
    {
        return [
            'client_name' => 'Asha Rao',
            'client_email' => 'asha@example.com',
            'client_number' => '#1042',
            'order_number' => 'ORD-2026-0042',
            'invoice_number' => 'AH/2026-27/00042',
            'total' => 'INR 1,180.00',
            'due_date' => now()->addDays(5)->format('j M Y'),
            'ticket_number' => '10042',
            'ticket_subject' => 'DNS assistance',
            'plan_name' => 'VPS KVM 4',
            'service_domain' => 'node1.example.com',
            'ip_address' => '203.0.113.10',
            'domain' => 'example.com',
            'service' => 'Premium Hosting (example.com)',
            'expiry_date' => now()->addDays(7)->format('j M Y'),
            'when' => 'in 7 days',
            'support_email' => (string) config('ambition.contact.support_email'),
            'sales_email' => (string) config('ambition.contact.sales_email'),
        ];
    }
}
