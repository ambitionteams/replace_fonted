@extends('layouts.client', ['title' => 'Server '.($status->hostname ?: $service->domain ?: $service->name())])

@php
    $pills = ['running' => ['Running', 'pill-good'], 'stopped' => ['Stopped', 'pill-muted'], 'suspended' => ['Suspended', 'pill-bad'], 'unknown' => ['Status unknown', 'pill-warn']];
    [$stateText, $stateClass] = $pills[$status->state] ?? $pills['unknown'];
    $s = $status->toArray();
    $running = $status->state === 'running';
    $stopped = $status->state === 'stopped';
    $simulated = $node->driver === 'simulator';
    $level = fn (?float $p) => $p === null ? 'ok' : ($p >= 90 ? 'bad' : ($p >= 75 ? 'warn' : 'ok'));
    $meters = [
        ['cpu', 'CPU', $s['cpu']['percent'], $s['cpu']['percent'] === null ? null : $s['cpu']['percent'].'%', $s['cpu']['cores'] ? $s['cpu']['cores'].' vCPU' : null],
        ['ram', 'Memory', $s['ram']['percent'], $s['ram']['used'], $s['ram']['total']],
        ['disk', 'Disk', $s['disk']['percent'], $s['disk']['used'], $s['disk']['total']],
        ['bandwidth', 'Bandwidth', $s['bandwidth']['percent'], $s['bandwidth']['used'], $s['bandwidth']['total']],
    ];
    $power = [
        'start' => ['play', 'Start', 'Boot the server.', ! $running],
        'stop' => ['square', $features['graceful_stop'] ? 'Stop' : 'Stop (power off)', $features['graceful_stop'] ? 'Ask the operating system to shut down cleanly. Websites and apps go offline until you start it again.' : 'This panel can only cut power: unsaved data in memory is lost. Websites and apps go offline until you start it again.', ! $stopped],
        'reboot' => ['rotate-cw', 'Graceful reboot', 'Restart the operating system cleanly. Expect a minute or two of downtime.', ! $stopped],
        'poweroff' => ['power', 'Force power off', 'Cut power immediately, like pulling the plug. Use it only if the server is frozen: unsaved data can be lost.', ! $stopped],
    ];
@endphp

@section('client')
<nav aria-label="Breadcrumb" class="text-sm"><a href="{{ route('dashboard.vps') }}" class="font-semibold text-cobalt hover:underline">VPS & cloud servers</a> <span aria-hidden="true">/</span> {{ $status->hostname ?: $service->domain ?: 'Server' }}</nav>

<div class="mt-3 flex flex-wrap items-center gap-3">
    <h1 class="break-all text-3xl font-bold">{{ $status->hostname ?: $service->domain ?: $service->name() }}</h1>
    <span class="{{ $stateClass }}" data-vps-state><span class="pill-dot"></span>{{ $stateText }}</span>
    @if ($simulated)<span class="pill-info">Simulated server (test mode)</span>@endif
</div>
<p class="mt-1">{{ $service->name() }}@if ($node->location) · {{ $node->location }}@endif</p>

@unless ($active)
    <p class="mt-5 rounded-[var(--radius-control)] border border-danger/30 bg-danger-tint px-4 py-3 font-medium text-danger">
        This server is suspended{{ $service->suspension_reason ? ': '.$service->suspension_reason : '' }}. Power and reinstall controls come back once it's active.
        <a href="{{ route('dashboard.invoices') }}" class="underline underline-offset-2">See invoices</a>
    </p>
@endunless

@if ($secret)
    <section class="mt-6 rounded-[var(--radius-panel)] border border-emerald/40 bg-emerald-tint p-5" aria-labelledby="h-secret">
        <h2 id="h-secret" class="flex items-center gap-2 text-lg font-bold text-emerald-strong"><x-lucide name="key-round" class="size-5" />{{ $secretLabel }}</h2>
        <p class="mt-1 text-sm text-ink-strong">Shown once: save it in your password manager now. We don't store it. Log in as <span class="font-mono">root</span>.</p>
        <p class="mt-3 text-lg"><x-copy :value="$secret" /></p>
    </section>
@endif

@if ($console)
    <section class="mt-6 card p-5" aria-labelledby="h-vnc">
        <h2 id="h-vnc" class="flex items-center gap-2 text-lg font-bold"><x-lucide name="monitor" class="size-5 text-cobalt" />VNC console details</h2>
        <p class="mt-1 text-sm">Open these in a VNC viewer (TigerVNC, RealVNC, Remmina). The password works for this session only.</p>
        <dl class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div><dt class="text-sm">Host</dt><dd class="mt-0.5"><x-copy :value="$console->host" /></dd></div>
            <div><dt class="text-sm">Port</dt><dd class="mt-0.5"><x-copy :value="(string) $console->port" /></dd></div>
            <div><dt class="text-sm">Password</dt><dd class="mt-0.5">@if ($console->password)<x-copy :value="$console->password" />@else<span>None</span>@endif</dd></div>
        </dl>
    </section>
@endif

<div class="mt-8 grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
    {{-- ============================== OVERVIEW ============================== --}}
    <section class="card min-w-0 p-6" aria-labelledby="h-overview">
        <h2 id="h-overview" class="text-xl font-bold">Server details</h2>
        <dl class="mt-4 grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2">
            <div class="min-w-0"><dt class="text-sm">Primary IPv4</dt><dd class="mt-0.5">@if ($status->ipv4)<x-copy :value="$status->ipv4[0]" />@else<span class="text-ink">–</span>@endif</dd></div>
            <div class="min-w-0"><dt class="text-sm">IPv6</dt><dd class="mt-0.5">@if ($status->ipv6)<x-copy :value="$status->ipv6[0]" />@else<span class="text-ink">–</span>@endif</dd></div>
            <div class="min-w-0"><dt class="text-sm">Hostname</dt><dd class="mt-0.5 break-all font-semibold text-ink">{{ $status->hostname ?: '–' }}</dd></div>
            <div class="min-w-0"><dt class="text-sm">Operating system</dt><dd class="mt-0.5"><span class="pill-info"><x-lucide name="disc-3" class="size-3.5" />{{ $status->os ?: 'Unknown' }}</span></dd></div>
            <div class="min-w-0"><dt class="text-sm">Location</dt><dd class="mt-0.5 font-semibold text-ink">{{ $node->location ?: '–' }}</dd></div>
            <div class="min-w-0"><dt class="text-sm">Uptime</dt><dd class="mt-0.5 font-semibold text-ink">{{ $status->uptime ? \Carbon\CarbonInterval::seconds($status->uptime)->cascade()->forHumans(['parts' => 2, 'short' => true]) : '–' }}</dd></div>
        </dl>
        @if (count($status->ipv4) > 1)
            <p class="mt-4 text-sm">More IPv4: @foreach (array_slice($status->ipv4, 1) as $ip)<x-copy :value="$ip" class="mr-3 text-sm" />@endforeach</p>
        @endif
    </section>

    {{-- ============================== POWER ============================== --}}
    <section class="card min-w-0 p-6" aria-labelledby="h-power">
        <h2 id="h-power" class="text-xl font-bold">Power</h2>
        <p class="mt-1 text-sm">Every action asks you to confirm first.</p>
        <div class="mt-4 grid grid-cols-2 gap-3">
            @foreach ($power as $action => [$icon, $label, $help, $enabled])
                <button type="button" popovertarget="power-{{ $action }}" @disabled(! $active || ! $enabled)
                        @class(['inline-flex items-center justify-center gap-2 rounded-[var(--radius-control)] border px-3 py-3 text-sm font-semibold disabled:cursor-not-allowed disabled:opacity-50',
                            'border-line-strong bg-paper text-ink hover:border-cobalt hover:text-cobalt' => $action !== 'poweroff',
                            'border-danger/40 bg-paper text-danger hover:bg-danger-tint' => $action === 'poweroff'])>
                    <x-lucide :name="$icon" class="size-4" />{{ $label }}
                </button>
            @endforeach
        </div>
    </section>

    {{-- ============================== TELEMETRY ============================== --}}
    <section class="card min-w-0 p-6 xl:col-span-2" aria-labelledby="h-usage" data-vps-status="{{ route('dashboard.vps.status', $service) }}" data-poll="{{ config('virtualization.poll_seconds') }}">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="h-usage" class="text-xl font-bold">Resource usage</h2>
            <p class="flex items-center gap-2 text-sm">
                @if ($simulated)<span class="pill-info">Example figures</span>@endif
                <span class="pill-good"><span class="pill-dot"></span>Live</span>
                <span data-vps-updated>Updated {{ now()->format('H:i:s') }}</span>
            </p>
        </div>
        <div class="mt-5 grid grid-cols-1 gap-6 md:grid-cols-2">
            @foreach ($meters as [$key, $label, $pct, $used, $total])
                <div class="min-w-0">
                    <div class="flex items-baseline justify-between gap-3">
                        <p class="font-semibold text-ink">{{ $label }}@if ($key === 'bandwidth') <span class="text-sm font-normal text-ink-soft" data-vps-field="bandwidth.period">{{ $s['bandwidth']['period'] }}</span>@endif</p>
                        <p class="price text-sm">
                            @if ($key === 'cpu')
                                <span class="font-semibold text-ink" data-vps-field="cpu.percent" data-suffix="%">{{ $pct ?? '–' }}{{ $pct !== null ? '%' : '' }}</span>@if ($total) of {{ $total }}@endif
                            @else
                                <span class="font-semibold text-ink" data-vps-field="{{ $key }}.used">{{ $used ?? '–' }}</span> of <span data-vps-field="{{ $key }}.total">{{ $total ?? 'unmetered' }}</span>
                            @endif
                        </p>
                    </div>
                    <div class="meter mt-2" role="meter" aria-label="{{ $label }} usage" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $pct ?? 0 }}" data-vps-meter="{{ $key }}" data-level="{{ $level($pct) }}">
                        <span style="width: {{ $pct ?? 0 }}%"></span>
                    </div>
                </div>
            @endforeach
        </div>
        <p class="mt-5 text-sm">Disk I/O since boot: read <span class="font-semibold text-ink" data-vps-field="disk.read">{{ $s['disk']['read'] ?? '–' }}</span>, written <span class="font-semibold text-ink" data-vps-field="disk.write">{{ $s['disk']['write'] ?? '–' }}</span>.</p>
    </section>

    {{-- ============================== CONSOLE ============================== --}}
    <section class="card min-w-0 p-6" aria-labelledby="h-console">
        <h2 id="h-console" class="flex items-center gap-2 text-xl font-bold"><x-lucide name="monitor" class="size-5 text-cobalt" />Console</h2>
        <p class="mt-1 text-sm">Reach the server's screen even when SSH or the network is down, for example to fix a firewall rule.</p>
        @if ($features['console'])
            <button type="button" popovertarget="modal-console" class="btn-primary mt-4" @disabled(! $active || ! $running)><x-lucide name="square-terminal" class="size-4" />Launch HTML5 VNC console</button>
            @unless ($running)<p class="mt-2 text-sm">Start the server to open its console.</p>@endunless
        @else
            <p class="mt-4 text-sm">The console isn't available for this server from the client area. <a href="{{ route('dashboard.tickets.create') }}" class="font-semibold text-cobalt hover:underline">Open a ticket</a> and we'll help.</p>
        @endif
    </section>

    {{-- ============================== ROOT PASSWORD + REINSTALL ============================== --}}
    <section class="card min-w-0 p-6" aria-labelledby="h-system">
        <h2 id="h-system" class="flex items-center gap-2 text-xl font-bold"><x-lucide name="hard-drive" class="size-5 text-cobalt" />System</h2>
        <div class="mt-4 flex flex-wrap gap-3">
            @if ($features['password'])
                <button type="button" popovertarget="modal-password" class="btn-outline" @disabled(! $active)><x-lucide name="key-round" class="size-4" />Reset root password</button>
            @endif
            @if ($features['reinstall'] && $systems)
                <button type="button" popovertarget="modal-reinstall" class="inline-flex items-center gap-2 rounded-[var(--radius-control)] border border-danger/40 bg-paper px-4 py-2.5 font-semibold text-danger hover:bg-danger-tint disabled:cursor-not-allowed disabled:opacity-50" @disabled(! $active)><x-lucide name="refresh-ccw" class="size-4" />Reinstall OS</button>
            @endif
        </div>
        @if ($errors->has('os') || $errors->has('confirm'))
            <p class="field-error mt-3" role="alert">Reinstall not started: {{ $errors->first('confirm') ?: $errors->first('os') }}</p>
        @endif
        @if (! $features['reinstall'] || ! $systems)
            <p class="mt-3 text-sm">Need a fresh operating system? <a href="{{ route('dashboard.tickets.create') }}" class="font-semibold text-cobalt hover:underline">Open a ticket</a> and we'll reinstall it for you.</p>
        @endif
    </section>

    {{-- ============================== SSH KEYS ============================== --}}
    <section class="card min-w-0 p-6 xl:col-span-2" aria-labelledby="h-keys">
        <h2 id="h-keys" class="flex items-center gap-2 text-xl font-bold"><x-lucide name="key-square" class="size-5 text-cobalt" />SSH keys</h2>
        <p class="mt-1 text-sm">Keys saved on your account. Pick them when you reinstall a server and they're added for root, so you can log in without a password.</p>
        @if ($keys->isNotEmpty())
            <ul class="mt-4 divide-y divide-line-sky rounded-[var(--radius-control)] border border-line-sky">
                @foreach ($keys as $key)
                    <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                        <span class="min-w-0"><span class="block font-semibold text-ink">{{ $key->name }}</span><span class="block break-all font-mono text-xs">{{ $key->fingerprint }}</span></span>
                        <form method="POST" action="{{ route('dashboard.ssh-keys.destroy', $key) }}" data-confirm="Delete the SSH key {{ $key->name }}?">
                            @csrf @method('DELETE')
                            <button class="text-sm font-semibold text-danger hover:underline">Delete<span class="sr-only"> {{ $key->name }}</span></button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif
        <form method="POST" action="{{ route('dashboard.ssh-keys.store') }}" class="mt-5 grid grid-cols-1 gap-3 md:grid-cols-[14rem_minmax(0,1fr)_auto] md:items-end" novalidate>
            @csrf
            <x-form.field name="name" id="ssh-name" label="Key name" bag="ssh" placeholder="Laptop" maxlength="60" />
            <div class="min-w-0">
                <label for="ssh-key" class="field-label">Public key</label>
                <textarea id="ssh-key" name="public_key" rows="1" class="field font-mono text-sm" spellcheck="false" placeholder="ssh-ed25519 AAAA… you@laptop"
                          @error('public_key', 'ssh') aria-invalid="true" aria-describedby="ssh-key-error" @enderror>{{ old('public_key') }}</textarea>
                @error('public_key', 'ssh')<p id="ssh-key-error" class="field-error">{{ $message }}</p>@enderror
            </div>
            <button class="btn-outline"><x-lucide name="plus" class="size-4" />Add key</button>
        </form>
    </section>
</div>

{{-- ============================== MODALS ============================== --}}
@if ($active)
    @foreach ($power as $action => [$icon, $label, $help, $enabled])
        <x-modal :id="'power-'.$action" :title="$label.'?'">
            <p>{{ $help }}</p>
            <form method="POST" action="{{ route('dashboard.vps.power', $service) }}" class="mt-5 flex flex-wrap justify-end gap-3">
                @csrf<input type="hidden" name="action" value="{{ $action }}">
                <button type="button" popovertarget="power-{{ $action }}" popovertargetaction="hide" class="btn-outline">Cancel</button>
                @if ($action === 'poweroff')
                    <button class="inline-flex items-center gap-2 rounded-[var(--radius-control)] border border-danger bg-danger-tint px-4 py-2.5 font-semibold text-danger hover:border-danger"><x-lucide :name="$icon" class="size-4" />Yes, force power off</button>
                @else
                    <button class="btn-primary"><x-lucide :name="$icon" class="size-4" />Yes, {{ \Illuminate\Support\Str::lower($label) }}</button>
                @endif
            </form>
        </x-modal>
    @endforeach

    @if ($features['console'])
        <x-modal id="modal-console" title="Launch the HTML5 console">
            <p>The console opens in a new tab. You'll see the server's screen and can log in as root with your password.</p>
            <form method="POST" action="{{ route('dashboard.vps.console', $service) }}" target="_blank" class="mt-5 flex flex-wrap justify-end gap-3">
                @csrf
                <button type="button" popovertarget="modal-console" popovertargetaction="hide" class="btn-outline">Cancel</button>
                <button class="btn-primary"><x-lucide name="external-link" class="size-4" />Open console</button>
            </form>
        </x-modal>
    @endif

    @if ($features['password'])
        <x-modal id="modal-password" title="Reset the root password?">
            <p>We'll set a new random root password and show it to you once. The old password stops working straight away; SSH keys keep working.</p>
            @unless ($running)<p class="mt-2 text-sm font-medium text-amber-strong">Your server is not running. Most panels need it running to change the password.</p>@endunless
            <form method="POST" action="{{ route('dashboard.vps.password', $service) }}" class="mt-5 flex flex-wrap justify-end gap-3">
                @csrf
                <button type="button" popovertarget="modal-password" popovertargetaction="hide" class="btn-outline">Cancel</button>
                <button class="btn-primary"><x-lucide name="key-round" class="size-4" />Reset password</button>
            </form>
        </x-modal>
    @endif

    @if ($features['reinstall'] && $systems)
        <x-modal id="modal-reinstall" title="Reinstall the operating system">
            <form method="POST" action="{{ route('dashboard.vps.reinstall', $service) }}" class="space-y-5" novalidate>
                @csrf
                <fieldset>
                    <legend class="field-label">Operating system</legend>
                    <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2">
                        @foreach ($systems as $slug => $name)
                            <label class="flex cursor-pointer items-center gap-3 rounded-[var(--radius-control)] border border-line-strong px-3 py-2.5 has-checked:border-cobalt has-checked:bg-cobalt-tint">
                                <input type="radio" name="os" value="{{ $slug }}" class="size-4 accent-cobalt" @checked(old('os', array_key_first($systems)) === $slug) required>
                                <span class="text-sm font-semibold text-ink">{{ $name }}</span>
                            </label>
                        @endforeach
                    </div>
                    @error('os')<p class="field-error">{{ $message }}</p>@enderror
                </fieldset>
                @if ($keys->isNotEmpty())
                    <fieldset>
                        <legend class="field-label">Install these SSH keys for root</legend>
                        @foreach ($keys as $key)
                            <label class="mt-2 flex items-center gap-2 text-sm"><input type="checkbox" name="ssh_keys[]" value="{{ $key->id }}" class="size-4 accent-cobalt" checked> {{ $key->name }}</label>
                        @endforeach
                    </fieldset>
                @endif
                <label class="flex items-start gap-3 rounded-[var(--radius-control)] border border-danger/30 bg-danger-tint px-3 py-3 text-sm font-medium text-danger">
                    <input type="checkbox" name="confirm" value="1" class="mt-0.5 size-4 accent-cobalt" required>
                    I understand that every file, database and setting on this server will be erased.
                </label>
                @error('confirm')<p class="field-error">{{ $message }}</p>@enderror
                <div class="flex flex-wrap justify-end gap-3">
                    <button type="button" popovertarget="modal-reinstall" popovertargetaction="hide" class="btn-outline">Cancel</button>
                    <button class="btn-primary"><x-lucide name="refresh-ccw" class="size-4" />Erase and reinstall</button>
                </div>
            </form>
        </x-modal>
    @endif
@endif
@endsection
