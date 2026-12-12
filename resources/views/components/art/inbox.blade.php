{{-- Webmail inbox preview for the email page (light), with authentication checks. Example messages. --}}
@php
    $mail = [
        ['Razorpay', 'Payment received for invoice AH-2026-0412', 'Your settlement is complete and on its way to your bank.', '09:42', true],
        ['Priya Nair', 'Re: Proposal for Diwali campaign', 'Looks great. Can we move the launch to Friday?', '09:15', true],
        ['Accounts team', 'November statement is ready', 'Monthly summary attached for your records.', 'Yesterday', false],
        ['Team calendar', 'Weekly sync moved to 4 pm', 'Updated invitation from accounts@yourbrand.in', 'Mon', false],
    ];
@endphp
<figure {{ $attributes->class('relative') }} aria-label="Example: a business inbox on your own domain">
    <div class="pointer-events-none absolute -inset-5 max-sm:inset-0 rounded-[2rem] bg-cobalt/10 blur-2xl"></div>
    <div class="relative overflow-hidden rounded-[calc(var(--radius-panel)+4px)] border border-line-sky bg-paper shadow-[var(--shadow-mock)]">
        <div class="flex items-center gap-3 border-b border-line-sky bg-cloud px-4 py-3">
            <span class="grid size-8 place-items-center rounded-full bg-cobalt text-sm font-bold text-paper">A</span>
            <div class="min-w-0 flex-1"><p class="truncate text-sm font-semibold text-ink">accounts@yourbrand.in</p><p class="text-xs text-ink-soft">Inbox · 2 unread</p></div>
            <span class="flex items-center gap-1.5 rounded-md border border-line-sky bg-paper px-2.5 py-1 text-xs text-ink-soft"><x-lucide name="search" class="size-3.5" />Search mail</span>
        </div>
        <ul class="divide-y divide-line-sky">
            @foreach ($mail as [$from, $subject, $preview, $time, $unread])
                <li class="flex gap-3 px-4 py-3">
                    <span @class(['mt-2 size-2 shrink-0 rounded-full', 'bg-cobalt' => $unread, 'bg-transparent' => ! $unread])></span>
                    <div class="min-w-0 flex-1">
                        <div class="flex justify-between gap-3"><p @class(['truncate text-sm text-ink', 'font-bold' => $unread, 'font-medium' => ! $unread])>{{ $from }}</p><p class="shrink-0 text-xs text-ink-soft">{{ $time }}</p></div>
                        <p @class(['truncate text-sm', 'font-semibold text-ink' => $unread, 'text-ink-soft' => ! $unread])>{{ $subject }}</p>
                        <p class="truncate text-xs text-ink-soft">{{ $preview }}</p>
                    </div>
                </li>
            @endforeach
        </ul>
        <div class="flex flex-wrap items-center gap-2 border-t border-line-sky bg-cloud px-4 py-3 text-xs">
            <span class="font-semibold text-ink">Authentication</span>
            @foreach (['SPF', 'DKIM', 'DMARC'] as $check)
                <span class="inline-flex items-center gap-1 rounded-full bg-emerald-tint px-2 py-0.5 font-bold text-emerald-strong"><x-lucide name="circle-check" class="size-3.5" />{{ $check }} pass</span>
            @endforeach
            <span class="ml-auto text-ink-soft">Example inbox</span>
        </div>
    </div>
</figure>
