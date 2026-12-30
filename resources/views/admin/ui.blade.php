@extends('layouts.admin', ['title' => 'UI kit'])
{{--
    Living style guide of the UI kit (resources/views/components/ui, notes/UI-KIT.md). Staff only (admin.ui), noindex via the shell.
    Every component and variant renders here with example data; page work should match what this page shows.
--}}
@php
    $demoRows = collect([
        ['AH-2041', 'Riya Sharma', 'paid', 2484.00, 'INR'],
        ['AH-2040', 'Northwind Labs', 'unpaid', 11800.00, 'INR'],
        ['AH-2039', 'Kumar Traders', 'overdue', 708.00, 'INR'],
        ['AH-2038', 'Example Inc.', 'cancelled', 59.88, 'USD'],
    ]);
    $paginator = new \Illuminate\Pagination\LengthAwarePaginator($demoRows, 120, 10, (int) request('page', 3), ['path' => route('admin.ui'), 'pageName' => 'page']);
    $sections = ['tokens' => 'Tokens', 'buttons' => 'Buttons', 'forms' => 'Forms', 'cards' => 'Cards & stats', 'badges' => 'Badges & alerts',
        'table' => 'Table', 'tabs' => 'Tabs', 'overlays' => 'Dialog, sheet, menu', 'misc' => 'Feedback & misc'];
@endphp

@section('admin')
<x-ui.page-header title="UI kit" description="Every component of the light shadcn-style kit, on the Daylight & Cobalt tokens. Use x-ui.* for new UI; notes/UI-KIT.md lists the props." icon="swatch-book">
    <x-slot:actions>
        <x-ui.button variant="outline" type="button" icon="bell" onclick="uiToast('This is how a toast looks.', { tone: 'good' })">Show a toast</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

<nav aria-label="Sections" class="mb-8 flex flex-wrap gap-2">
    @foreach ($sections as $anchor => $label)<a href="#{{ $anchor }}" class="rounded-full border border-line-strong bg-paper px-3 py-1 text-sm font-semibold text-ink-strong shadow-xs hover:border-cobalt hover:text-cobalt">{{ $label }}</a>@endforeach
</nav>

<div class="grid grid-cols-[minmax(0,1fr)] gap-10">
    {{-- ============================== TOKENS ============================== --}}
    <section id="tokens" aria-labelledby="h-tokens" class="scroll-mt-24">
        <h2 id="h-tokens" class="text-xl font-bold">Tokens</h2>
        <p class="mt-1 text-sm">Semantic aliases (shadcn names) point at the brand tokens. Use either; never raw hex.</p>
        <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
            @foreach ([
                ['bg-background', 'background / paper'], ['bg-accent', 'accent / cloud'], ['bg-muted', 'muted / ice'], ['bg-cloud-deep', 'cloud-deep'],
                ['bg-secondary', 'secondary / cobalt-tint'], ['bg-sky', 'sky (footer)'], ['bg-primary', 'primary / cobalt'], ['bg-indigo', 'indigo'],
                ['bg-emerald-strong', 'success / emerald-strong'], ['bg-amber-strong', 'warning / amber-strong'], ['bg-destructive', 'destructive / danger'], ['bg-paper text-ink', 'foreground / ink (text only)'],
            ] as [$swatch, $name])
                <div class="overflow-hidden rounded-xl border border-line-sky bg-paper">
                    <div class="grid h-14 place-items-center border-b border-line font-display text-2xl font-bold {{ $swatch }}">{{ str_contains($swatch, 'text-') ? 'Aa' : '' }}</div>
                    <p class="px-3 py-2 text-xs font-semibold text-ink-strong">{{ $name }}</p>
                </div>
            @endforeach
        </div>
        <div class="mt-4 flex flex-wrap items-end gap-4 text-sm">
            @foreach (['rounded-sm' => 'sm', 'rounded-md' => 'md', 'rounded-lg' => 'lg (controls)', 'rounded-xl' => 'xl (cards)', 'rounded-2xl' => '2xl'] as $r => $label)
                <div class="grid justify-items-center gap-1.5"><span class="size-14 border border-cobalt/40 bg-cobalt-tint {{ $r }}"></span><span>{{ $label }}</span></div>
            @endforeach
            @foreach (['shadow-xs' => 'shadow-xs', 'shadow-sm' => 'shadow-sm', 'shadow-[var(--shadow-card)]' => 'card', 'shadow-[var(--shadow-popover)]' => 'popover'] as $sh => $label)
                <div class="grid justify-items-center gap-1.5"><span class="size-14 rounded-lg border border-line-sky bg-paper {{ $sh }}"></span><span>{{ $label }}</span></div>
            @endforeach
        </div>
    </section>

    {{-- ============================== BUTTONS ============================== --}}
    <section id="buttons" aria-labelledby="h-buttons" class="scroll-mt-24">
        <x-ui.card>
            <x-ui.card.header border>
                <x-ui.card.title id="h-buttons">Buttons</x-ui.card.title>
                <x-ui.card.description>x-ui.button: variants, sizes, icons, links and the loading state.</x-ui.card.description>
            </x-ui.card.header>
            <x-ui.card.content class="grid gap-5 pt-5">
                <div class="flex flex-wrap items-center gap-2">
                    <x-ui.button type="button" variant="primary" icon="shopping-cart">Primary (CTA)</x-ui.button>
                    <x-ui.button type="button">Default</x-ui.button>
                    <x-ui.button type="button" variant="secondary">Secondary</x-ui.button>
                    <x-ui.button type="button" variant="outline">Outline</x-ui.button>
                    <x-ui.button type="button" variant="ghost">Ghost</x-ui.button>
                    <x-ui.button type="button" variant="destructive" icon="trash-2">Destructive</x-ui.button>
                    <x-ui.button type="button" variant="destructive-outline">Destructive outline</x-ui.button>
                    <x-ui.button type="button" variant="link">Link</x-ui.button>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <x-ui.button type="button" size="sm" variant="outline">Small</x-ui.button>
                    <x-ui.button type="button" variant="outline">Default</x-ui.button>
                    <x-ui.button type="button" size="lg" variant="primary" icon-right="arrow-right">Large</x-ui.button>
                    <x-ui.button type="button" size="icon" variant="outline" aria-label="Settings"><x-lucide name="settings" /></x-ui.button>
                    <x-ui.button type="button" size="icon-sm" variant="ghost" aria-label="More"><x-lucide name="ellipsis" /></x-ui.button>
                    <x-ui.button type="button" loading>Saving</x-ui.button>
                    <x-ui.button type="button" variant="outline" disabled>Disabled</x-ui.button>
                    <x-ui.button :href="route('admin.dashboard')" variant="outline" icon="layout-dashboard">As a link</x-ui.button>
                </div>
                <p class="text-sm">Legacy classes still work and share the polish: <span class="btn-primary px-4 py-2 text-sm">.btn-primary</span> <span class="btn-outline px-4 py-2 text-sm">.btn-outline</span> <span class="btn-soft px-4 py-2 text-sm">.btn-soft</span></p>
            </x-ui.card.content>
        </x-ui.card>
    </section>

    {{-- ============================== FORMS ============================== --}}
    <section id="forms" aria-labelledby="h-forms" class="scroll-mt-24">
        <x-ui.card title="Forms" description="x-ui.field wraps label, control, hint and the validation error. Inputs, select, textarea, checkbox, radio, switch.">
            <form class="grid gap-6 lg:grid-cols-2" onsubmit="event.preventDefault()">
                <div class="grid gap-5">
                    <x-ui.field name="demo_name" label="Full name" placeholder="Riya Sharma" hint="As it should appear on the GST invoice." required />
                    <x-ui.field name="demo_email" label="Email" type="email" placeholder="you@example.com" />
                    <div class="grid gap-2">
                        <x-ui.label for="demo-invalid">With an error</x-ui.label>
                        <x-ui.input id="demo-invalid" value="27ABCDE1234F1Z" invalid aria-describedby="demo-invalid-error" />
                        <p id="demo-invalid-error" class="flex items-center gap-1.5 text-sm font-medium text-danger"><x-lucide name="circle-alert" class="size-4" />The GSTIN checksum does not match.</p>
                    </div>
                    <x-ui.input name="demo_search" type="search" icon="search" placeholder="Input with an icon" aria-label="Search example" />
                    <x-ui.field name="demo_cycle" label="Billing cycle" type="select" :options="['monthly' => 'Monthly', 'annually' => 'Yearly', 'triennially' => 'Every 3 years']" value="annually" />
                    <x-ui.field name="demo_notes" label="Notes" type="textarea" rows="3" placeholder="Anything our team should know" />
                </div>
                <div class="grid content-start gap-5">
                    <x-ui.checkbox name="demo_terms" value="1" label="I agree to the terms of service" description="You can cancel within 30 days for a refund." checked />
                    <x-ui.checkbox name="demo_news" value="1" label="Email me product news" />
                    <fieldset class="grid gap-3">
                        <legend class="mb-1 text-sm font-semibold text-ink">Plan (radio cards)</legend>
                        <x-ui.radio name="demo_plan" value="a" variant="card" label="Business" description="3 websites, daily backups" checked />
                        <x-ui.radio name="demo_plan" value="b" variant="card" label="Pro" description="Unlimited websites, priority support" />
                    </fieldset>
                    <fieldset class="flex flex-wrap gap-5">
                        <legend class="mb-2 text-sm font-semibold text-ink">Plain radios</legend>
                        <x-ui.radio name="demo_r" value="1" label="Option one" checked />
                        <x-ui.radio name="demo_r" value="2" label="Option two" />
                    </fieldset>
                    <x-ui.separator />
                    <x-ui.switch name="demo_renew" value="1" label="Auto-renew" description="Renew 7 days before the due date." checked />
                    <x-ui.switch name="demo_2fa" value="1" label="Require two-factor for staff" />
                    <div class="flex gap-2"><x-ui.button variant="primary">Save changes</x-ui.button><x-ui.button type="reset" variant="outline">Reset</x-ui.button></div>
                </div>
            </form>
        </x-ui.card>
    </section>

    {{-- ============================== CARDS & STATS ============================== --}}
    <section id="cards" aria-labelledby="h-cards" class="scroll-mt-24">
        <h2 id="h-cards" class="text-xl font-bold">Cards & stats</h2>
        <div class="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-ui.stat label="Active clients" value="1,284" icon="users" delta="+32" trend="up" hint="Example · this month" :href="route('admin.ui')" />
            <x-ui.stat label="Revenue" icon="indian-rupee" tone="emerald" delta="+8%" trend="up" hint="Example · vs last month"><x-money :amount="482300" currency="INR" /></x-ui.stat>
            <x-ui.stat label="Overdue invoices" value="7" icon="alarm-clock" tone="danger" delta="-3" trend="down" :good="true" hint="Example · falling is good" />
            <x-ui.stat label="Tickets waiting" value="12" icon="life-buoy" tone="indigo" hint="Example · open or replied" />
        </div>
        <div class="mt-4 grid gap-4 lg:grid-cols-2">
            <x-ui.card>
                <x-ui.card.header>
                    <x-ui.card.title>Card with sub-components</x-ui.card.title>
                    <x-ui.card.description>Header, action, content and footer.</x-ui.card.description>
                    <x-ui.card.action><x-ui.button size="sm" variant="outline" type="button">Edit</x-ui.button></x-ui.card.action>
                </x-ui.card.header>
                <x-ui.card.content>
                    <dl class="grid grid-cols-2 gap-3 text-sm">
                        <dt>Plan</dt><dd class="font-semibold text-ink">Business (example)</dd>
                        <dt>Next due</dt><dd class="font-semibold text-ink">12 Jan 2027</dd>
                    </dl>
                </x-ui.card.content>
                <x-ui.card.footer><x-ui.button size="sm" variant="primary" type="button">Renew now</x-ui.button><x-ui.button size="sm" variant="ghost" type="button">Details</x-ui.button></x-ui.card.footer>
            </x-ui.card>
            <x-ui.card title="Card shorthand" description="title + description props, the body in the slot.">
                <x-slot:actions><x-ui.badge variant="success" dot>Active</x-ui.badge></x-slot:actions>
                <div class="grid gap-4">
                    <x-ui.progress :value="38" :max="100" label="Disk" show-value="38 of 100 GB" />
                    <x-ui.progress :value="86" :max="100" label="Bandwidth" show-value="86%" />
                    <x-ui.progress :value="97" :max="100" label="Inodes" show-value="97%" />
                </div>
            </x-ui.card>
        </div>
    </section>

    {{-- ============================== BADGES & ALERTS ============================== --}}
    <section id="badges" aria-labelledby="h-badges" class="scroll-mt-24">
        <x-ui.card title="Badges & alerts" description="x-ui.badge maps onto the status pills; x-status still renders a record status.">
            <div class="flex flex-wrap items-center gap-2">
                @foreach (['default', 'solid', 'secondary', 'outline', 'success', 'warning', 'info', 'danger', 'muted', 'popular'] as $v)
                    <x-ui.badge :variant="$v" :dot="in_array($v, ['success', 'warning', 'danger'], true)">{{ ucfirst($v) }}</x-ui.badge>
                @endforeach
                <x-ui.badge variant="success" icon="badge-check">With icon</x-ui.badge>
                <x-status status="active" /><x-status status="unpaid" /><x-status status="suspended" />
            </div>
            <div class="mt-6 grid gap-3">
                <x-ui.alert title="Default alert">A neutral note on a white surface.</x-ui.alert>
                <x-ui.alert variant="info" title="DNS changes take a few minutes">Records are published to the nameservers right away; caches may take up to an hour.</x-ui.alert>
                <x-ui.alert variant="success" title="Payment received">Invoice AH-2041 is paid. The receipt is on its way.</x-ui.alert>
                <x-ui.alert variant="warning" title="Renewal due in 3 days" dismissible>Turn on auto-renew or pay now to keep the site online.</x-ui.alert>
                <x-ui.alert variant="destructive" title="Provisioning failed">
                    The server refused the package name. <a href="{{ route('admin.dashboard') }}">Open the audit log</a> for details.
                    <x-slot:actions><x-ui.button size="sm" variant="destructive-outline" type="button">Retry</x-ui.button></x-slot:actions>
                </x-ui.alert>
            </div>
        </x-ui.card>
    </section>

    {{-- ============================== TABLE ============================== --}}
    <section id="table" aria-labelledby="h-table" class="scroll-mt-24">
        <h2 id="h-table" class="text-xl font-bold">Table</h2>
        <p class="mt-1 text-sm">x-ui.table: hairline rows, tabular numerals, right-aligned amounts (class="num"), row actions in a dropdown, paginator below. Example data.</p>
        <x-ui.table class="mt-4" label="Example invoices">
            <x-slot:head><th>Invoice</th><th>Client</th><th>Status</th><th class="num">Total</th><th><span class="sr-only">Actions</span></th></x-slot:head>
            @foreach ($demoRows as [$number, $client, $status, $total, $cur])
                <tr>
                    <td class="font-semibold text-ink">{{ $number }}</td>
                    <td>{{ $client }}</td>
                    <td><x-status :status="$status" /></td>
                    <td class="num"><x-money :amount="$total" :currency="$cur" /></td>
                    <td class="w-0 text-right">
                        <x-ui.dropdown id="row-{{ $loop->index }}" label="Actions for {{ $number }}" width="w-48">
                            <x-slot:trigger><x-lucide name="ellipsis" class="size-4" /></x-slot:trigger>
                            <x-ui.dropdown.item :href="route('admin.ui')" icon="eye">View</x-ui.dropdown.item>
                            <x-ui.dropdown.item icon="send">Email to client</x-ui.dropdown.item>
                            <x-ui.dropdown.separator />
                            <x-ui.dropdown.item icon="trash-2" variant="destructive" data-dialog-open="demo-confirm">Cancel invoice</x-ui.dropdown.item>
                        </x-ui.dropdown>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        <x-ui.pagination :paginator="$paginator" />
        <div class="mt-6 grid gap-4 lg:grid-cols-2">
            <x-ui.table :empty="true" empty-title="No invoices yet" empty-text="Invoices appear here after the first order." empty-icon="receipt-indian-rupee">
                <x-slot:head><th>Invoice</th><th class="num">Total</th></x-slot:head>
            </x-ui.table>
            <x-ui.empty-state icon="globe" title="No domains yet" description="Search for a name to register your first domain.">
                <x-ui.button :href="route('domains.index')" variant="primary" icon="search">Find a domain</x-ui.button>
            </x-ui.empty-state>
        </div>
    </section>

    {{-- ============================== TABS ============================== --}}
    <section id="tabs" aria-labelledby="h-tabs" class="scroll-mt-24">
        <x-ui.card title="Tabs" description="Pill (default) and line variants. Arrow keys move between tabs; hash keeps #tab in the URL.">
            <div class="grid gap-8">
                <x-ui.tabs id="demo-pill" :tabs="['overview' => ['Overview', 'layout-grid'], 'billing' => ['Billing', 'receipt-indian-rupee', 2], 'dns' => ['DNS', 'network']]" label="Example sections">
                    <x-ui.tabs.panel name="overview"><p class="text-sm">Overview panel: service summary, usage and quick actions.</p></x-ui.tabs.panel>
                    <x-ui.tabs.panel name="billing"><p class="text-sm">Billing panel: invoices and the payment method.</p></x-ui.tabs.panel>
                    <x-ui.tabs.panel name="dns"><p class="text-sm">DNS panel: the zone editor goes here.</p></x-ui.tabs.panel>
                </x-ui.tabs>
                <x-ui.tabs id="demo-line" variant="line" :tabs="['profile' => 'Profile', 'security' => 'Security', 'wallet' => 'Wallet']" label="Example account tabs">
                    <x-ui.tabs.panel name="profile"><p class="text-sm">Profile panel.</p></x-ui.tabs.panel>
                    <x-ui.tabs.panel name="security"><p class="text-sm">Security panel.</p></x-ui.tabs.panel>
                    <x-ui.tabs.panel name="wallet"><p class="text-sm">Wallet panel.</p></x-ui.tabs.panel>
                </x-ui.tabs>
            </div>
        </x-ui.card>
    </section>

    {{-- ============================== OVERLAYS ============================== --}}
    <section id="overlays" aria-labelledby="h-overlays" class="scroll-mt-24">
        <x-ui.card title="Dialog, sheet, dropdown, tooltip" description="Native <dialog> (focus trap, Esc, backdrop click) and the popover API.">
            <div class="flex flex-wrap items-center gap-3">
                <x-ui.button type="button" variant="outline" icon="square-pen" data-dialog-open="demo-dialog">Open dialog</x-ui.button>
                <x-ui.button type="button" variant="destructive-outline" icon="trash-2" data-dialog-open="demo-confirm">Confirm (destructive)</x-ui.button>
                <x-ui.button type="button" variant="outline" icon="panel-right" data-dialog-open="demo-sheet">Open sheet</x-ui.button>
                <x-ui.dropdown id="demo-menu" align="start" label="Account menu example" trigger-class="inline-flex h-9.5 items-center gap-2 rounded-lg border border-line-strong bg-paper px-3 text-sm font-semibold text-ink shadow-xs hover:bg-cloud">
                    <x-slot:trigger>Dropdown <x-lucide name="chevron-down" class="size-4" /></x-slot:trigger>
                    <x-ui.dropdown.label>My account</x-ui.dropdown.label>
                    <x-ui.dropdown.item :href="route('admin.ui')" icon="user-round" shortcut="P">Profile</x-ui.dropdown.item>
                    <x-ui.dropdown.item :href="route('admin.ui')" icon="credit-card">Billing</x-ui.dropdown.item>
                    <x-ui.dropdown.item icon="lock" disabled>Locked item</x-ui.dropdown.item>
                    <x-ui.dropdown.separator />
                    <x-ui.dropdown.item icon="log-out" variant="destructive">Sign out</x-ui.dropdown.item>
                </x-ui.dropdown>
                <x-ui.tooltip text="Copies the IP address"><x-ui.button type="button" size="icon" variant="outline" aria-label="Copy"><x-lucide name="copy" /></x-ui.button></x-ui.tooltip>
                <x-ui.tooltip text="Shown below" side="bottom"><x-ui.button type="button" variant="ghost">Tooltip below</x-ui.button></x-ui.tooltip>
            </div>
        </x-ui.card>

        <x-ui.dialog id="demo-dialog" title="Change nameservers" description="Changes reach the registry within a few minutes.">
            <div class="grid gap-4">
                <x-ui.field name="ns1" label="Nameserver 1" value="ns1.example.net" />
                <x-ui.field name="ns2" label="Nameserver 2" value="ns2.example.net" />
            </div>
            <x-slot:footer>
                <x-ui.button type="button" variant="outline" data-dialog-close>Cancel</x-ui.button>
                <x-ui.button type="button" variant="primary" data-dialog-close>Save nameservers</x-ui.button>
            </x-slot:footer>
        </x-ui.dialog>
        <x-ui.dialog.confirm id="demo-confirm" title="Cancel this invoice?" :action="route('admin.ui')" method="GET" confirm="Cancel invoice">
            The client can no longer pay it. Example only: this demo just reloads the page.
        </x-ui.dialog.confirm>
        <x-ui.sheet id="demo-sheet" side="right" title="Filters" description="Sheets slide in from the side.">
            <div class="grid gap-4">
                <x-ui.field name="f_status" label="Status" type="select" :options="['' => 'All', 'paid' => 'Paid', 'unpaid' => 'Unpaid']" />
                <x-ui.checkbox name="f_overdue" value="1" label="Only overdue" />
            </div>
            <x-slot:footer><x-ui.button type="button" variant="primary" class="w-full" data-dialog-close>Apply filters</x-ui.button></x-slot:footer>
        </x-ui.sheet>
    </section>

    {{-- ============================== MISC ============================== --}}
    <section id="misc" aria-labelledby="h-misc" class="scroll-mt-24">
        <x-ui.card title="Feedback & misc" description="Breadcrumb, avatar, skeleton, separator, keyboard hint, toast.">
            <div class="grid gap-6">
                <x-ui.breadcrumb :items="[['Admin', route('admin.dashboard')], ['Clients', route('admin.ui')], ['Riya Sharma']]" />
                <div class="flex flex-wrap items-center gap-3">
                    <x-ui.avatar name="Riya Sharma" size="sm" /><x-ui.avatar name="Riya Sharma" /><x-ui.avatar name="Northwind Labs" size="lg" />
                    <x-ui.avatar name="Kumar Traders" variant="soft" /><x-ui.avatar name="Asha" variant="soft" size="lg" />
                    <x-ui.separator orientation="vertical" class="h-8" />
                    <span class="text-sm">Press <x-ui.kbd>/</x-ui.kbd> or <x-ui.kbd>Ctrl</x-ui.kbd><x-ui.kbd>K</x-ui.kbd> to search</span>
                </div>
                <div class="flex items-center gap-4" aria-label="Loading example">
                    <x-ui.skeleton class="size-12 rounded-full" />
                    <div class="grid flex-1 gap-2"><x-ui.skeleton class="h-4 w-2/3" /><x-ui.skeleton class="h-4 w-1/3" /></div>
                </div>
                <div class="flex flex-wrap gap-2">
                    <x-ui.button type="button" variant="outline" size="sm" onclick="uiToast('Settings saved.', { tone: 'good' })">Success toast</x-ui.button>
                    <x-ui.button type="button" variant="outline" size="sm" onclick="uiToast('Your session ends in 5 minutes.', { tone: 'warn' })">Warning toast</x-ui.button>
                    <x-ui.button type="button" variant="outline" size="sm" onclick="uiToast('The registrar did not answer.', { tone: 'bad' })">Error toast</x-ui.button>
                </div>
            </div>
        </x-ui.card>
    </section>
</div>
@endsection
