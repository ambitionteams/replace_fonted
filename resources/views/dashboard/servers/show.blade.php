@extends('layouts.client', ['title' => 'Server '.($service->domain ?: $service->ip_address), 'noindex' => true])

@php
    $s = $status->toArray();
    $online = $problem === null;
    $serverName = $status->hostname ?: $service->domain ?: $service->ip_address;
    $user = $service->username;
    $sshCommand = 'ssh '.$user.'@'.$service->ip_address.($port !== 22 ? ' -p '.$port : '');
    $location = app(\App\Services\Pricing\PricingService::class)->plan($service->plan_slug)['resources']['location'] ?? null;
    $level = fn (?float $p) => $p === null ? 'ok' : ($p >= 90 ? 'bad' : ($p >= 75 ? 'warn' : 'ok'));
    $meters = [
        ['cpu', 'CPU', 'cpu', $s['cpu']['percent'], null, $s['cpu']['cores'] ? $s['cpu']['cores'].' vCPU' : null],
        ['ram', 'Memory', 'memory-stick', $s['ram']['percent'], $s['ram']['used'], $s['ram']['total']],
        ['disk', 'Disk', 'hard-drive', $s['disk']['percent'], $s['disk']['used'], $s['disk']['total']],
        ['bandwidth', 'Network traffic', 'arrow-down-up', null, $s['bandwidth']['used'], null],
    ];
    $prompt = $user.'@'.\Illuminate\Support\Str::before((string) ($status->hostname ?: $service->ip_address), '.');
@endphp

@section('client')
<x-ui.page-header :title="$serverName" icon="server" :breadcrumb="[['VPS & cloud servers', route('dashboard.vps')], [$serverName]]"
                  :description="$service->name().($location ? ' · '.$location : '')" class="[&_h1]:break-all">
    <p class="mt-2 flex flex-wrap items-center gap-2">
        <span class="{{ $online ? 'pill-good' : 'pill-warn' }}" data-vps-state><span class="pill-dot"></span>{{ $online ? 'Running' : 'Not reachable' }}</span>
        <x-ui.badge variant="info" icon="terminal">Managed over SSH</x-ui.badge>
    </p>
    <x-slot:actions>
        <x-ui.button variant="outline" icon="receipt-indian-rupee" :href="route('dashboard.services.show', $service)">Billing & plan</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

@unless ($active)
    <x-ui.alert variant="destructive" title="This server is suspended{{ $service->suspension_reason ? ': '.$service->suspension_reason : '' }}">
        The controls come back once it's active.
        <x-slot:actions><x-ui.button size="sm" variant="outline" :href="route('dashboard.invoices')">See invoices</x-ui.button></x-slot:actions>
    </x-ui.alert>
@endunless

@if ($problem && $active)
    <x-ui.alert :variant="$problem === 'unreachable' ? 'warning' : 'destructive'" class="mt-6"
                :title="$problem === 'unreachable' ? 'Your server is not answering' : 'We could not log in to your server'">
        {{ \App\Services\Servers\ServerTools::problemText($problem) }}
        @if ($problem === 'unreachable') If it doesn't come back in a few minutes, use <span class="font-semibold text-ink">Force restart</span> below.@endif
    </x-ui.alert>
@endif

@if ($secret)
    <x-ui.alert variant="success" icon="key-round" :title="$secretLabel" class="mt-6">
        <span class="text-ink-strong">Log in as <span class="font-mono">{{ $user }}</span>. Keep it in your password manager.</span>
        <span class="mt-3 block rounded-lg border border-emerald/30 bg-paper px-3 py-2 text-base"><x-copy :value="$secret" /></span>
    </x-ui.alert>
@endif

<div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
    {{-- ============================== DETAILS ============================== --}}
    <x-ui.card as="section" class="min-w-0" aria-labelledby="h-overview">
        <x-ui.card.header><x-ui.card.title id="h-overview">Server details</x-ui.card.title></x-ui.card.header>
        <x-ui.card.content>
            <dl class="grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2">
                <div class="min-w-0"><dt class="text-sm">IP address</dt><dd class="mt-0.5"><x-copy :value="$service->ip_address" /></dd></div>
                <div class="min-w-0"><dt class="text-sm">SSH port</dt><dd class="mt-0.5 font-mono font-semibold text-ink">{{ $port }}</dd></div>
                <div class="min-w-0"><dt class="text-sm">Username</dt><dd class="mt-0.5"><x-copy :value="$user" /></dd></div>
                <div class="min-w-0"><dt class="text-sm">Password</dt>
                    <dd class="mt-0.5">
                        @if ($active && filled($service->password))
                            <form method="POST" action="{{ route('dashboard.servers.reveal', $service) }}">@csrf<x-ui.button size="sm" variant="secondary" icon="eye">Show password</x-ui.button></form>
                        @else
                            <span class="text-ink">In your ticket</span>
                        @endif
                    </dd>
                </div>
                <div class="min-w-0"><dt class="text-sm">Operating system</dt><dd class="mt-0.5"><x-ui.badge variant="info" icon="disc-3">{{ $status->os ?: ($service->providerData('vps.os') ?: 'Linux') }}</x-ui.badge></dd></div>
                <div class="min-w-0"><dt class="text-sm">Uptime</dt><dd class="mt-0.5 font-semibold text-ink">{{ $status->uptime ? \Carbon\CarbonInterval::seconds($status->uptime)->cascade()->forHumans(['parts' => 2, 'short' => true]) : '–' }}</dd></div>
            </dl>
            <div class="mt-5 rounded-lg border border-line-sky bg-ice/60 px-4 py-3 text-sm">
                <p class="font-semibold text-ink">Connect with PuTTY or a terminal</p>
                <p class="mt-1">PuTTY: Host Name {{ $service->ip_address }}, Port {{ $port }}, Connection type SSH, log in as {{ $user }}.</p>
                <p class="mt-1 flex flex-wrap items-center gap-2">Terminal: <x-copy :value="$sshCommand" /></p>
            </div>
            @if ($loginTicket)
                <p class="mt-3 text-sm">Your login details are also in <a href="{{ route('dashboard.tickets.show', $loginTicket) }}" class="font-semibold text-cobalt hover:underline">ticket #{{ $loginTicket->number }}</a>.</p>
            @endif
        </x-ui.card.content>
    </x-ui.card>

    {{-- ============================== POWER ============================== --}}
    <x-ui.card as="section" class="min-w-0" aria-labelledby="h-power">
        <x-ui.card.header>
            <x-ui.card.title id="h-power">Power</x-ui.card.title>
            <x-ui.card.description>Every action asks you to confirm first.</x-ui.card.description>
        </x-ui.card.header>
        <x-ui.card.content class="space-y-4">
            <div class="grid grid-cols-1 gap-3 min-[400px]:grid-cols-2">
                <x-ui.button type="button" size="lg" variant="outline" icon="rotate-cw" data-dialog-open="server-reboot" :disabled="! $active || ! $online" class="w-full text-sm">Reboot</x-ui.button>
                <x-ui.button type="button" size="lg" variant="destructive-outline" icon="power" data-dialog-open="server-force" :disabled="! $active" class="w-full text-sm">Force restart</x-ui.button>
            </div>
            <p class="text-sm"><span class="font-semibold text-ink">Reboot</span> restarts the operating system cleanly (about two minutes).
                <span class="font-semibold text-ink">Force restart</span> is for a frozen server: our team restarts it from the host machine.</p>
            @if ($restartTicket)
                <p class="text-sm font-medium text-amber-strong">Force restart requested: <a href="{{ route('dashboard.tickets.show', $restartTicket) }}" class="text-cobalt hover:underline">ticket #{{ $restartTicket->number }}</a>.</p>
            @endif
            <p class="text-sm">To switch the server off, open a ticket: once it is off, only our team can switch it back on.</p>
        </x-ui.card.content>
    </x-ui.card>

    {{-- ============================== USAGE ============================== --}}
    <x-ui.card as="section" class="min-w-0 xl:col-span-2" aria-labelledby="h-usage" data-vps-status="{{ route('dashboard.servers.status', $service) }}" data-poll="30">
        <x-ui.card.header>
            <x-ui.card.title id="h-usage">Resource usage</x-ui.card.title>
            <x-ui.card.description><span data-vps-updated>Updated {{ now()->timezone('Asia/Kolkata')->format('H:i:s') }}</span></x-ui.card.description>
            <x-ui.card.action><x-ui.badge variant="success" dot>Live</x-ui.badge></x-ui.card.action>
        </x-ui.card.header>
        <x-ui.card.content>
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                @foreach ($meters as [$key, $label, $icon, $pct, $used, $total])
                    <div class="min-w-0 rounded-lg border border-line-sky bg-ice/40 p-4">
                        <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                            <p class="flex items-center gap-2 text-sm font-semibold text-ink"><x-lucide :name="$icon" class="size-4 text-cobalt" />{{ $label }}@if ($key === 'bandwidth') <span class="font-normal text-ink-soft">since last boot</span>@endif</p>
                            <p class="price text-sm">
                                @if ($key === 'cpu')
                                    <span class="font-semibold text-ink" data-vps-field="cpu.percent" data-suffix="%">{{ $pct ?? '–' }}{{ $pct !== null ? '%' : '' }}</span>@if ($total) of {{ $total }}@endif
                                @elseif ($key === 'bandwidth')
                                    <span class="font-semibold text-ink" data-vps-field="bandwidth.used">{{ $used ?? '–' }}</span> in and out
                                @else
                                    <span class="font-semibold text-ink" data-vps-field="{{ $key }}.used">{{ $used ?? '–' }}</span> of <span data-vps-field="{{ $key }}.total">{{ $total ?? '–' }}</span>
                                @endif
                            </p>
                        </div>
                        @if ($key !== 'bandwidth')
                            <div class="meter mt-3 h-2" role="meter" aria-label="{{ $label }} usage" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $pct ?? 0 }}" data-vps-meter="{{ $key }}" data-level="{{ $level($pct) }}">
                                <span style="width: {{ $pct ?? 0 }}%"></span>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
            <p class="mt-4 text-sm">Disk I/O since boot: read <span class="font-semibold text-ink" data-vps-field="disk.read">{{ $s['disk']['read'] ?? '–' }}</span>, written <span class="font-semibold text-ink" data-vps-field="disk.write">{{ $s['disk']['write'] ?? '–' }}</span>.</p>
        </x-ui.card.content>
    </x-ui.card>

    {{-- ============================== WEB CONSOLE ============================== --}}
    <x-ui.card as="section" class="min-w-0 xl:col-span-2" aria-labelledby="h-console" id="console">
        <x-ui.card.header>
            <x-ui.card.title id="h-console" class="flex items-center gap-2"><x-lucide name="square-terminal" class="size-5 text-cobalt" />Web console</x-ui.card.title>
            <x-ui.card.description>Run commands on your server from the browser when PuTTY isn't at hand. Each command runs on its own for up to {{ \App\Services\Servers\ServerTools::COMMAND_TIMEOUT }} seconds.</x-ui.card.description>
        </x-ui.card.header>
        <x-ui.card.content>
            @if ($active)
                <div data-server-terminal data-cwd="~" data-prompt="{{ $prompt }}" class="overflow-hidden rounded-lg border border-line-strong bg-ice">
                    <div data-term-output role="log" aria-live="polite" aria-label="Console output" tabindex="0"
                         class="h-80 overflow-y-auto whitespace-pre-wrap break-all px-4 py-3 font-mono text-[13px] leading-relaxed text-ink">Connected to {{ $service->ip_address }} as {{ $user }}. Type a command and press Enter, for example: df -h</div>
                    <form method="POST" action="{{ route('dashboard.servers.terminal', $service) }}" data-term-form class="flex items-center gap-2 border-t border-line-strong bg-paper px-3 py-2">
                        @csrf
                        <label for="term-cmd" class="shrink-0 font-mono text-[13px] font-semibold text-cobalt" data-term-prompt>{{ $prompt }}:~{{ $user === 'root' ? '#' : '$' }}</label>
                        <input id="term-cmd" name="command" type="text" autocomplete="off" autocapitalize="off" spellcheck="false" maxlength="2000" required
                               class="min-w-0 flex-1 bg-transparent font-mono text-[13px] text-ink outline-none" placeholder="Type a command">
                        <input type="hidden" name="cwd" value="~">
                        <x-ui.button size="sm" icon="corner-down-left">Run</x-ui.button>
                    </form>
                </div>
                <ul class="mt-3 list-disc space-y-1 pl-5 text-sm">
                    <li>Programs that wait for typing (nano, vim, top, passwd, a yes/no prompt) don't work here: use PuTTY, or add <span class="font-mono">-y</span> to installs.</li>
                    <li>The console reaches your server over SSH. If SSH or the network is down it can't connect either: use <span class="font-semibold text-ink">Force restart</span> or open a ticket.</li>
                </ul>
            @else
                <p class="text-sm">The console comes back once the server is active.</p>
            @endif
        </x-ui.card.content>
    </x-ui.card>

    {{-- ============================== PASSWORD ============================== --}}
    <x-ui.card as="section" class="min-w-0 xl:col-span-2" aria-labelledby="h-password">
        <x-ui.card.header>
            <x-ui.card.title id="h-password" class="flex items-center gap-2"><x-lucide name="key-round" class="size-5 text-cobalt" />Password</x-ui.card.title>
            <x-ui.card.description>Set a new random password for {{ $user }}, or tell us the one you set yourself so this panel keeps working.</x-ui.card.description>
        </x-ui.card.header>
        <x-ui.card.content class="grid gap-6 md:grid-cols-[auto_minmax(0,1fr)] md:items-end">
            <x-ui.button type="button" variant="outline" icon="key-round" data-dialog-open="server-password" :disabled="! $active || ! $online">Reset password</x-ui.button>
            <form method="POST" action="{{ route('dashboard.servers.saved-password', $service) }}" class="grid grid-cols-1 gap-3 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-end" novalidate>
                @csrf
                <x-form.field name="password" id="saved-password" type="password" bag="savedPassword" label="Changed it with passwd? Enter the new password" autocomplete="off" />
                <x-ui.button variant="secondary" icon="check" :disabled="! $active">Save password</x-ui.button>
            </form>
        </x-ui.card.content>
    </x-ui.card>
</div>

@if ($active)
    <x-ui.dialog.confirm id="server-reboot" title="Reboot the server?" :action="route('dashboard.servers.reboot', $service)" variant="primary" icon="rotate-cw" confirm="Yes, reboot">
        The operating system restarts cleanly. Websites and apps are offline for a minute or two.
    </x-ui.dialog.confirm>
    <x-ui.dialog.confirm id="server-force" title="Ask our team to force restart it?" :action="route('dashboard.servers.force-restart', $service)" icon="power" confirm="Send request">
        Use this when the server is frozen and Reboot does not work. We open an urgent ticket and our team restarts it from the host machine. Unsaved data in memory can be lost.
    </x-ui.dialog.confirm>
    <x-ui.dialog.confirm id="server-password" title="Reset the password for {{ $user }}?" :action="route('dashboard.servers.password', $service)" variant="primary" icon="key-round" confirm="Reset password">
        We set a new random password and show it to you. The old password stops working straight away; SSH keys keep working.
    </x-ui.dialog.confirm>
@endif
@endsection
