<?php

namespace App\Http\Controllers;

use App\Mail\InquiryReceived;
use App\Models\Inquiry;
use App\Services\Security\Captcha;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class ContactController extends Controller
{
    public function show(): View
    {
        return view('pages.contact');
    }

    public function store(Request $request): RedirectResponse
    {
        // Honeypot: real people never see or fill the "website" field. Pretend success, store nothing.
        if (filled($request->input('website'))) {
            return redirect()->route('contact')->with('inquiry_sent', 'there');
        }

        $data = $request->validate([
            'department' => ['required', Rule::in(array_keys(config('ambition.contact.departments')))],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9+\-\s()]{7,}$/'],
            'company' => ['nullable', 'string', 'max:160'],
            'gstin' => ['nullable', 'string', 'regex:/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/i'],
            'subject' => ['required', 'string', 'max:160'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
        ], [
            'department.required' => 'Choose who should answer your message.',
            'phone.regex' => 'Enter a phone number using digits, spaces, + or -.',
            'gstin.regex' => 'That GSTIN doesn\'t look right. It has 15 characters, like 27ABCDE1234F1Z5.',
            'message.min' => 'Tell us a little more so we can help, at least 10 characters.',
        ]);

        app(Captcha::class)->check($request);

        $inquiry = $this->deliver($request, [...$data, 'gstin' => isset($data['gstin']) ? strtoupper($data['gstin']) : null]);

        return redirect()->route('contact')
            ->with('inquiry_sent', Str::before($inquiry->name, ' '))
            ->with('inquiry_id', $inquiry->id);
    }

    /** POST /windows-rdp/linux: "Need Linux instead?" on the Windows RDP page (owner 2027-01-01). Goes to the support address like every form. */
    public function linuxRdp(Request $request): RedirectResponse
    {
        $back = route('hosting.rdp').'#linux';
        if (filled($request->input('website'))) { // honeypot, as above
            return redirect()->to($back)->with('inquiry_sent', 'there');
        }

        try {
            $data = $request->validate([
                'name' => ['required', 'string', 'max:120'],
                'email' => ['required', 'email', 'max:255'],
                'phone' => ['required', 'string', 'max:32', 'regex:/^[0-9+\-\s()]{7,}$/'],
                'message' => ['required', 'string', 'min:10', 'max:5000'],
            ], [
                'phone.regex' => 'Enter a phone number using digits, spaces, + or -.',
                'message.required' => 'Tell us what you need.',
                'message.min' => 'Tell us a little more so we can help, at least 10 characters.',
            ]);
            app(Captcha::class)->check($request);
        } catch (ValidationException $e) {
            throw $e->redirectTo($back); // back to the form, not to the top of the page
        }

        $inquiry = $this->deliver($request, [...$data, 'department' => 'support', 'subject' => 'Linux RDP requirement']);

        return redirect()->to($back)->with('inquiry_sent', Str::before($inquiry->name, ' '))->with('inquiry_id', $inquiry->id);
    }

    /** Saves the enquiry and mails it to the support address. */
    private function deliver(Request $request, array $data): Inquiry
    {
        $inquiry = Inquiry::create([
            ...$data,
            'ip' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
        ]);

        // Every form goes to one mailbox, support (owner 2026-12-31). The enquiry is already saved; a mail failure must not lose it or show an error.
        try {
            Mail::to(config('ambition.contact.support_email'))->send(new InquiryReceived($inquiry));
        } catch (Throwable $e) {
            Log::warning('Inquiry notification failed', ['inquiry' => $inquiry->id, 'error' => $e->getMessage()]);
        }

        return $inquiry;
    }
}
