@extends('layouts.admin', ['title' => 'Brand'])

@php
    $staff = auth()->user();
    $sections = array_filter([
        'brand' => $staff->can('settings.brand') ? ['Brand', 'palette'] : null,
        'order-number' => $staff->can('settings.brand') ? ['Order number', 'shopping-cart'] : null,
        'invoice-number' => $staff->can('settings.brand') ? ['Invoice number', 'receipt-indian-rupee'] : null,
        'admin-url' => $staff->can('settings.admin_path') ? ['Admin URL', 'link'] : null,
        'captcha' => $staff->can('settings.admin_path') ? ['Login captcha', 'shield-check'] : null,
        'smtp' => isset($smtp) && $staff->can('settings.notifications') ? ['Outgoing email', 'send'] : null,
        'order-alerts' => isset($alerts) && $staff->can('settings.notifications') ? ['Order alerts', 'bell'] : null,
        'domain-search' => isset($domainSearch) && $staff->can('registrars.manage') ? ['Domain search', 'search'] : null,
        'email-provider' => isset($emailProvider) && $staff->can('servers.manage') ? ['Email provider', 'mail'] : null,
        'other-dashboards' => $staff->can('settings.brand') ? ['Other dashboards', 'arrow-left-right'] : null,
    ]);
@endphp

@section('admin')
<x-ui.page-header icon="palette" tone="rose" title="Brand & settings" description="Your company details for the whole site, outgoing email and GST invoices. Saving applies them immediately; invoices print the company details entered here." />

<div class="grid grid-cols-[minmax(0,1fr)] gap-6 lg:grid-cols-[12rem_minmax(0,1fr)]">
    @if (count($sections) > 1)
        <nav aria-label="Settings sections" class="lg:sticky lg:top-24 lg:self-start">
            <ul class="flex gap-1 overflow-x-auto lg:flex-col">
                @foreach ($sections as $anchor => [$label, $icon])
                    <li><a href="#{{ $anchor }}" class="flex h-9 items-center gap-2 whitespace-nowrap rounded-md px-3 text-sm font-medium text-ink-strong transition-colors hover:bg-paper hover:text-cobalt [&>svg]:size-4 [&>svg]:text-ink-soft"><x-lucide :name="$icon" />{{ $label }}</a></li>
                @endforeach
            </ul>
        </nav>
    @endif

    <div @class(['grid min-w-0 gap-6', 'lg:col-span-2' => count($sections) <= 1])>
        @can('settings.brand')
        <form id="brand" method="POST" action="{{ route('admin.settings.update') }}" class="scroll-mt-24" novalidate>
            @csrf @method('PUT')
            <x-ui.card :padding="false">
                <x-ui.card.header border>
                    <x-ui.card.title>Brand</x-ui.card.title>
                    <x-ui.card.description>Name, logo and contact details of the site and emails. The GST and invoice addresses are printed on invoices only, never on public pages.</x-ui.card.description>
                </x-ui.card.header>
                <div class="grid grid-cols-1 gap-5 p-6 md:grid-cols-2">
                    @foreach ($fields as $key => [$path, $label, $type])
                        @continue(in_array($type, ['admin_path', 'list'], true))
                        @if ($type === 'textarea')
                            <x-ui.field class="md:col-span-2" :name="$key" :id="'s-'.$key" :label="$label" type="textarea" rows="3" :value="$values[$key]" />
                        @elseif ($type === 'theme')
                            <div class="grid gap-2">
                                <p class="text-sm font-semibold text-ink">{{ $label }}</p>
                                <p class="flex h-9.5 flex-wrap items-center justify-between gap-3 rounded-lg border border-line-sky bg-cloud px-3 text-sm text-ink">
                                    <span class="font-semibold">{{ $themes[$activeTheme] ?? $activeTheme }}</span>
                                    <a href="{{ route('admin.themes') }}" class="font-semibold text-cobalt hover:underline">Change in Themes</a>
                                </p>
                                <p class="text-sm">Preview, activate or upload themes in the theme gallery; billing and APIs are unaffected.</p>
                            </div>
                        @else
                            <x-form.field :name="$key" :id="'s-'.$key" :label="$label" :type="$type" :value="$values[$key]" :required="$key === 'brand_name'" />
                        @endif
                    @endforeach
                </div>
                <x-ui.card.footer><x-ui.button variant="primary" icon="check">Save settings</x-ui.button></x-ui.card.footer>
            </x-ui.card>
        </form>
        @endcan

        @can('settings.admin_path')
        <form id="admin-url" method="POST" action="{{ route('admin.settings.admin-path') }}" class="scroll-mt-24" novalidate>
            @csrf @method('PUT')
            <x-ui.card :padding="false">
                <x-ui.card.header border>
                    <x-ui.card.title>Admin URL</x-ui.card.title>
                    <x-ui.card.description>The admin area and its staff login live under this path. Pick one that is hard to guess; after saving, the old address stops working (404) and you are taken to the new one. Bookmark it.</x-ui.card.description>
                </x-ui.card.header>
                <div class="grid gap-2 p-6">
                    <x-ui.label for="s-admin-path" required>Admin URL path</x-ui.label>
                    <div class="flex max-w-xl items-stretch">
                        <span class="flex items-center truncate rounded-l-lg border border-r-0 border-input bg-ice px-3 text-sm text-ink-strong">{{ rtrim(url('/'), '/') }}/</span>
                        <input id="s-admin-path" name="admin_path" value="{{ old('admin_path', $values['admin_path']) }}" autocomplete="off" spellcheck="false" required
                               class="h-9.5 w-full min-w-0 rounded-r-lg border border-input bg-paper px-3 font-mono text-sm text-ink shadow-xs outline-none transition-[color,box-shadow,border-color] focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/25 aria-invalid:border-danger aria-invalid:ring-[3px] aria-invalid:ring-danger/15"
                               @error('admin_path') aria-invalid="true" aria-describedby="s-admin-path-error" @else aria-describedby="s-admin-path-hint" @enderror>
                    </div>
                    @error('admin_path')<p id="s-admin-path-error" class="flex items-center gap-1.5 text-sm font-medium text-danger"><x-lucide name="circle-alert" class="size-4" />{{ $message }}</p>@else<p id="s-admin-path-hint" class="text-sm">3 to 40 lowercase letters, numbers and dashes. Staff login: <span class="break-all font-mono text-xs text-ink">{{ rtrim(url('/'), '/') }}/{{ $values['admin_path'] }}/login</span></p>@enderror
                </div>
                <x-ui.card.footer><x-ui.button variant="outline" icon="link">Change admin URL</x-ui.button></x-ui.card.footer>
            </x-ui.card>
        </form>
        @endcan

        @can('settings.brand')
        <form id="order-number" method="POST" action="{{ route('admin.settings.order-number') }}" class="scroll-mt-24" novalidate>
            @csrf @method('PUT')
            <x-ui.card :padding="false">
                <x-ui.card.header border>
                    <x-ui.card.title>Order number</x-ui.card.title>
                    <x-ui.card.description>New orders are numbered from here, one after the other. Type only a number (1001) or text and a number (AH-1001, then AH-1002). Orders already placed keep their number.</x-ui.card.description>
                </x-ui.card.header>
                <x-ui.card.content class="pt-6">
                    <x-form.field name="order_number" id="s-order-number" label="Next order number" :value="old('order_number', $nextOrderNumber)" bag="orderNumber" maxlength="20" autocomplete="off" spellcheck="false" required class="max-w-xs" hint="Letters, digits, - _ / . and #, up to 20 characters." />
                </x-ui.card.content>
                <x-ui.card.footer><x-ui.button variant="outline" icon="check">Save order number</x-ui.button></x-ui.card.footer>
            </x-ui.card>
        </form>
        @endcan

        @can('settings.brand')
        <form id="invoice-number" method="POST" action="{{ route('admin.settings.invoice-number') }}" class="scroll-mt-24" novalidate>
            @csrf @method('PUT')
            <x-ui.card :padding="false">
                <x-ui.card.header border>
                    <x-ui.card.title>Invoice number</x-ui.card.title>
                    <x-ui.card.description>An invoice gets its number when it is paid. A client with a GSTIN gets a GST invoice, everyone else a normal invoice; each kind has its own series. Invoices that have a number keep it.</x-ui.card.description>
                </x-ui.card.header>
                <x-ui.card.content class="grid gap-5 pt-6 sm:grid-cols-2">
                    <x-form.field name="invoice_number" id="s-invoice-number" label="Next invoice number" :value="old('invoice_number', $nextInvoiceNumber)" bag="invoiceNumber" maxlength="16" autocomplete="off" spellcheck="false" required hint="Keep it above the WHMCS numbers while WHMCS still makes invoices." />
                    <x-form.field name="gst_invoice_number" id="s-gst-number" label="Next GST invoice number" :value="old('gst_invoice_number', $gstNumberYearly ? '' : $nextGstNumber)" bag="invoiceNumber" maxlength="16" autocomplete="off" spellcheck="false" :placeholder="$nextGstNumber" hint="Empty = automatic, starts again every financial year. Next: {{ $nextGstNumber }}" />
                </x-ui.card.content>
                <x-ui.card.footer><x-ui.button variant="outline" icon="check">Save invoice numbers</x-ui.button></x-ui.card.footer>
            </x-ui.card>
        </form>
        @endcan

        @can('settings.admin_path')
            @include('admin.partials.captcha')
        @endcan

        @if (isset($smtp) && auth()->user()->can('settings.notifications'))
            @include('admin.partials.smtp')
        @endif

        @can('settings.notifications')
        <form id="email-code" method="POST" action="{{ route('admin.settings.email-code') }}" class="scroll-mt-24" novalidate>
            @csrf @method('PUT')
            <x-ui.card :padding="false">
                <x-ui.card.header border>
                    <x-ui.card.title>Sign-up email code</x-ui.card.title>
                    <x-ui.card.description>New accounts get a 6-digit code by email before the client area and checkout. Keep it off until outgoing email (SMTP above) works, or sign-ups wait for a code that never arrives. Staff accounts are never asked.</x-ui.card.description>
                </x-ui.card.header>
                <x-ui.card.content class="pt-6">
                    <input type="hidden" name="email_verification" value="0">
                    <x-ui.switch name="email_verification" value="1" id="s-email-code" :checked="$emailVerification ?? true" label="Ask new accounts for the email code" :description="($emailVerification ?? true) ? 'On' : 'Off: accounts open straight away.'" />
                </x-ui.card.content>
                <x-ui.card.footer><x-ui.button variant="outline" icon="check">Save</x-ui.button></x-ui.card.footer>
            </x-ui.card>
        </form>
        @endcan

        @can('settings.brand')
        <x-ui.card id="mcp" class="scroll-mt-24" :padding="false">
            <x-ui.card.header border>
                <x-ui.card.title>AI assistants (MCP) for clients</x-ui.card.title>
                <x-ui.card.description>Clients connect Claude, ChatGPT, Cursor and other AI apps to their own account at {{ $mcp['endpoint'] }}. Switch it off in an emergency: every AI app is refused at once and connections come back when you switch it on. AI apps can never get an auth (EPP) code, delete or cancel anything, or see passwords.</x-ui.card.description>
            </x-ui.card.header>
            <x-ui.card.content class="grid gap-4 pt-6">
                <form method="POST" action="{{ route('admin.settings.mcp') }}" class="flex flex-wrap items-center justify-between gap-4" novalidate>
                    @csrf @method('PUT')
                    <input type="hidden" name="mcp_enabled" value="0">
                    <div class="grid gap-4">
                        <x-ui.switch name="mcp_enabled" value="1" id="s-mcp" :checked="$mcp['enabled']" label="Allow AI assistant access (MCP)" :description="$mcp['enabled'] ? 'On: clients can connect.' : 'Off: /mcp refuses every request.'" />
                        <input type="hidden" name="mcp_actions" value="0">
                        <x-ui.switch name="mcp_actions" value="1" id="s-mcp-actions" :checked="$mcp['actions']" label="Allow actions (changes and payments)" :description="$mcp['actions'] ? 'On: AI apps can change nameservers / DNS, renew, open tickets, VPS power, and pay or change details when the client ticked it.' : 'Off: every AI app is read only.'" />
                    </div>
                    <x-ui.button variant="outline" icon="check">Save</x-ui.button>
                </form>
                <p class="text-sm">{{ $mcp['connections'] }} active {{ \Illuminate\Support\Str::plural('connection', $mcp['connections']) }} from {{ $mcp['clients'] }} {{ \Illuminate\Support\Str::plural('client', $mcp['clients']) }}.</p>
            </x-ui.card.content>
            <x-ui.card.footer>
                <x-ui.button type="button" variant="destructive-outline" icon="unplug" data-dialog-open="mcp-revoke">Disconnect all AI apps</x-ui.button>
            </x-ui.card.footer>
        </x-ui.card>
        <x-ui.dialog.confirm id="mcp-revoke" title="Disconnect every AI app?" :action="route('admin.settings.mcp.revoke')" confirm="Disconnect all">
            Every client's tokens and signed-in apps stop working now. Clients must connect again from AI assistants in their client area.
        </x-ui.dialog.confirm>
        @endcan

        @if (isset($alerts) && auth()->user()->can('settings.notifications'))
            @include('admin.partials.order-alerts')
        @endif

        @if (isset($domainSearch) && auth()->user()->can('registrars.manage'))
            @include('admin.partials.domain-search')
        @endif

        @if (isset($emailProvider) && auth()->user()->can('servers.manage'))
            @include('admin.partials.email-provider')
        @endif

        @can('settings.brand')
            @include('admin.partials.other-dashboards', ['otherDashboards' => \App\Support\OtherDashboards::all()])
        @endcan
    </div>
</div>
@endsection
