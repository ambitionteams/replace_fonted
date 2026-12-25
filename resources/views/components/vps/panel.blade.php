{{--
    The live VPS control panel (status, power, telemetry, console, root password, OS reinstall), shared by the client
    page (dashboard/vps/show) and the staff screen (admin/services/show). $routes names the endpoints:
    ['status' => ..., 'power' => ..., 'console' => ..., 'password' => ..., 'reinstall' => ...], each taking the service.
    One-time secrets ($secret, $console) are passed only by the POST response that created them. The slot adds cards
    at the end of the grid (the client's SSH keys). Confirmations are x-ui dialogs (ids power-{action}, modal-console,
    modal-password, modal-reinstall); the reinstall dialog reopens on load after a validation error.
    Telemetry meters keep the .meter markup of x-ui.progress so resources/js/ui.js can update [data-vps-meter] live.
--}}
@props(['service', 'node', 'status', 'features', 'systems', 'keys', 'routes', 'active', 'secret' => null, 'secretLabel' => null, 'console' => null, 'ticketUrl' => null])
@php
    $s = $status->toArray();
    $running = $status->state === 'running';
    $stopped = $status->state === 'stopped';
    $simulated = $node->driver === 'simulator';
    $level = fn (?float $p) => $p === null ? 'ok' : ($p >= 90 ? 'bad' : ($p >= 75 ? 'warn' : 'ok'));
    $meters = [
        ['cpu', 'CPU', 'cpu', $s['cpu']['percent'], $s['cpu']['percent'] === null ? null : $s['cpu']['percent'].'%', $s['cpu']['cores'] ? $s['cpu']['cores'].' vCPU' : null],
        ['ram', 'Memory', 'memory-stick', $s['ram']['percent'], $s['ram']['used'], $s['ram']['total']],
        ['disk', 'Disk', 'hard-drive', $s['disk']['percent'], $s['disk']['used'], $s['disk']['total']],
        ['bandwidth', 'Bandwidth', 'arrow-down-up', $s['bandwidth']['percent'], $s['bandwidth']['used'], $s['bandwidth']['total']],
    ];
    $power = [
        'start' => ['play', 'Start', 'Boot the server.', ! $running],
        'stop' => ['square', $features['graceful_stop'] ? 'Stop' : 'Stop (power off)', $features['graceful_stop'] ? 'Ask the operating system to shut down cleanly. Websites and apps go offline until you start it again.' : 'This panel can only cut power: unsaved data in memory is lost. Websites and apps go offline until you start it again.', ! $stopped],
        'reboot' => ['rotate-cw', 'Graceful reboot', 'Restart the operating system cleanly. Expect a minute or two of downtime.', ! $stopped],
        'poweroff' => ['power', 'Force power off', 'Cut power immediately, like pulling the plug. Use it only if the server is frozen: unsaved data can be lost.', ! $stopped],
    ];
    $reinstallError = $errors->has('os') || $errors->has('confirm');
@endphp
@if ($secret)
    <x-ui.alert variant="success" icon="key-round" :title="$secretLabel" class="mt-6">
        <span class="text-ink-strong">Shown once: save it in your password manager now. We don't store it. Log in as <span class="font-mono">root</span>.</span>
        <span class="mt-3 block rounded-lg border border-emerald/30 bg-paper px-3 py-2 text-base"><x-copy :value="$secret" /></span>
    </x-ui.alert>
@endif

@if ($console)
    <x-ui.card as="section" class="mt-6" aria-labelledby="h-vnc">
        <x-ui.card.header>
            <x-ui.card.title id="h-vnc" class="flex items-center gap-2"><x-lucide name="monitor" class="size-5 text-cobalt" />VNC console details</x-ui.card.title>
            <x-ui.card.description>Open these in a VNC viewer (TigerVNC, RealVNC, Remmina). The password works for this session only.</x-ui.card.description>
        </x-ui.card.header>
        <x-ui.card.content>
            <dl class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <div class="min-w-0 rounded-lg border border-line-sky bg-ice/60 px-4 py-3"><dt class="text-sm">Host</dt><dd class="mt-0.5"><x-copy :value="$console->host" /></dd></div>
                <div class="min-w-0 rounded-lg border border-line-sky bg-ice/60 px-4 py-3"><dt class="text-sm">Port</dt><dd class="mt-0.5"><x-copy :value="(string) $console->port" /></dd></div>
                <div class="min-w-0 rounded-lg border border-line-sky bg-ice/60 px-4 py-3"><dt class="text-sm">Password</dt><dd class="mt-0.5">@if ($console->password)<x-copy :value="$console->password" />@else<span>None</span>@endif</dd></div>
            </dl>
        </x-ui.card.content>
    </x-ui.card>
@endif

<div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
    {{-- ============================== OVERVIEW ============================== --}}
    <x-ui.card as="section" class="min-w-0" aria-labelledby="h-overview">
        <x-ui.card.header><x-ui.card.title id="h-overview">Server details</x-ui.card.title></x-ui.card.header>
        <x-ui.card.content>
            <dl class="grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2">
                <div class="min-w-0"><dt class="text-sm">Primary IPv4</dt><dd class="mt-0.5">@if ($status->ipv4)<x-copy :value="$status->ipv4[0]" />@else<span class="text-ink">–</span>@endif</dd></div>
                <div class="min-w-0"><dt class="text-sm">IPv6</dt><dd class="mt-0.5">@if ($status->ipv6)<x-copy :value="$status->ipv6[0]" />@else<span class="text-ink">–</span>@endif</dd></div>
                <div class="min-w-0"><dt class="text-sm">Hostname</dt><dd class="mt-0.5 break-all font-semibold text-ink">{{ $status->hostname ?: '–' }}</dd></div>
                <div class="min-w-0"><dt class="text-sm">Operating system</dt><dd class="mt-0.5"><x-ui.badge variant="info" icon="disc-3">{{ $status->os ?: 'Unknown' }}</x-ui.badge></dd></div>
                <div class="min-w-0"><dt class="text-sm">Location</dt><dd class="mt-0.5 font-semibold text-ink">{{ $node->location ?: '–' }}</dd></div>
                <div class="min-w-0"><dt class="text-sm">Uptime</dt><dd class="mt-0.5 font-semibold text-ink">{{ $status->uptime ? \Carbon\CarbonInterval::seconds($status->uptime)->cascade()->forHumans(['parts' => 2, 'short' => true]) : '–' }}</dd></div>
            </dl>
            @if (count($status->ipv4) > 1)
                <p class="mt-4 text-sm">More IPv4: @foreach (array_slice($status->ipv4, 1) as $ip)<x-copy :value="$ip" class="mr-3 text-sm" />@endforeach</p>
            @endif
        </x-ui.card.content>
    </x-ui.card>

    {{-- ============================== POWER ============================== --}}
    <x-ui.card as="section" class="min-w-0" aria-labelledby="h-power">
        <x-ui.card.header>
            <x-ui.card.title id="h-power">Power</x-ui.card.title>
            <x-ui.card.description>Every action asks you to confirm first.</x-ui.card.description>
        </x-ui.card.header>
        <x-ui.card.content>
            <div class="grid grid-cols-1 gap-3 min-[400px]:grid-cols-2">
                @foreach ($power as $action => [$icon, $label, $help, $enabled])
                    <x-ui.button type="button" size="lg" :variant="$action === 'poweroff' ? 'destructive-outline' : 'outline'" :icon="$icon"
                                 data-dialog-open="power-{{ $action }}" :disabled="! $active || ! $enabled" class="w-full text-sm">{{ $label }}</x-ui.button>
                @endforeach
            </div>
        </x-ui.card.content>
    </x-ui.card>

    {{-- ============================== TELEMETRY ============================== --}}
    <x-ui.card as="section" class="min-w-0 xl:col-span-2" aria-labelledby="h-usage" data-vps-status="{{ route($routes['status'], $service) }}" data-poll="{{ config('virtualization.poll_seconds') }}">
        <x-ui.card.header>
            <x-ui.card.title id="h-usage">Resource usage</x-ui.card.title>
            <x-ui.card.description><span data-vps-updated>Updated {{ now()->timezone('Asia/Kolkata')->format('H:i:s') }}</span></x-ui.card.description>
            <x-ui.card.action>
                @if ($simulated)<x-ui.badge variant="info">Example figures</x-ui.badge>@endif
                <x-ui.badge variant="success" dot>Live</x-ui.badge>
            </x-ui.card.action>
        </x-ui.card.header>
        <x-ui.card.content>
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                @foreach ($meters as [$key, $label, $icon, $pct, $used, $total])
                    <div class="min-w-0 rounded-lg border border-line-sky bg-ice/40 p-4">
                        <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                            <p class="flex items-center gap-2 text-sm font-semibold text-ink"><x-lucide :name="$icon" class="size-4 text-cobalt" />{{ $label }}@if ($key === 'bandwidth') <span class="font-normal text-ink-soft" data-vps-field="bandwidth.period">{{ $s['bandwidth']['period'] }}</span>@endif</p>
                            <p class="price text-sm">
                                @if ($key === 'cpu')
                                    <span class="font-semibold text-ink" data-vps-field="cpu.percent" data-suffix="%">{{ $pct ?? '–' }}{{ $pct !== null ? '%' : '' }}</span>@if ($total) of {{ $total }}@endif
                                @else
                                    <span class="font-semibold text-ink" data-vps-field="{{ $key }}.used">{{ $used ?? '–' }}</span> of <span data-vps-field="{{ $key }}.total">{{ $total ?? 'unmetered' }}</span>
                                @endif
                            </p>
                        </div>
                        <div class="meter mt-3 h-2" role="meter" aria-label="{{ $label }} usage" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $pct ?? 0 }}" data-vps-meter="{{ $key }}" data-level="{{ $level($pct) }}">
                            <span style="width: {{ $pct ?? 0 }}%"></span>
                        </div>
                    </div>
                @endforeach
            </div>
            <p class="mt-4 text-sm">Disk I/O since boot: read <span class="font-semibold text-ink" data-vps-field="disk.read">{{ $s['disk']['read'] ?? '–' }}</span>, written <span class="font-semibold text-ink" data-vps-field="disk.write">{{ $s['disk']['write'] ?? '–' }}</span>.</p>
        </x-ui.card.content>
    </x-ui.card>

    {{-- ============================== CONSOLE ============================== --}}
    <x-ui.card as="section" class="min-w-0" aria-labelledby="h-console">
        <x-ui.card.header>
            <x-ui.card.title id="h-console" class="flex items-center gap-2"><x-lucide name="monitor" class="size-5 text-cobalt" />Console</x-ui.card.title>
            <x-ui.card.description>Reach the server's screen even when SSH or the network is down, for example to fix a firewall rule.</x-ui.card.description>
        </x-ui.card.header>
        <x-ui.card.content>
            @if ($features['console'])
                <x-ui.button type="button" icon="square-terminal" data-dialog-open="modal-console" :disabled="! $active || ! $running">Launch HTML5 VNC console</x-ui.button>
                @unless ($running)<p class="mt-2 text-sm">Start the server to open its console.</p>@endunless
            @else
                <p class="text-sm">The console isn't available for this server here.@if ($ticketUrl) <a href="{{ $ticketUrl }}" class="font-semibold text-cobalt hover:underline">Open a ticket</a> and we'll help.@else Open it in the {{ $node->driverLabel() }} panel.@endif</p>
            @endif
        </x-ui.card.content>
    </x-ui.card>

    {{-- ============================== ROOT PASSWORD + REINSTALL ============================== --}}
    <x-ui.card as="section" class="min-w-0" aria-labelledby="h-system">
        <x-ui.card.header>
            <x-ui.card.title id="h-system" class="flex items-center gap-2"><x-lucide name="hard-drive" class="size-5 text-cobalt" />System</x-ui.card.title>
            <x-ui.card.description>Reset the root password or start again with a fresh operating system.</x-ui.card.description>
        </x-ui.card.header>
        <x-ui.card.content>
            <div class="flex flex-wrap gap-3">
                @if ($features['password'])
                    <x-ui.button type="button" variant="outline" icon="key-round" data-dialog-open="modal-password" :disabled="! $active">Reset root password</x-ui.button>
                @endif
                @if ($features['reinstall'] && $systems)
                    <x-ui.button type="button" variant="destructive-outline" icon="refresh-ccw" data-dialog-open="modal-reinstall" :disabled="! $active">Reinstall OS</x-ui.button>
                @endif
            </div>
            @if ($reinstallError)
                <p class="mt-3 flex items-center gap-1.5 text-sm font-medium text-danger" role="alert"><x-lucide name="circle-alert" class="size-4" />Reinstall not started: {{ $errors->first('confirm') ?: $errors->first('os') }}</p>
            @endif
            @if (! $features['reinstall'] || ! $systems)
                <p class="mt-3 text-sm">@if ($ticketUrl)Need a fresh operating system? <a href="{{ $ticketUrl }}" class="font-semibold text-cobalt hover:underline">Open a ticket</a> and we'll reinstall it for you.@else Reinstall isn't available through this panel's API, or the node maps no OS templates.@endif</p>
            @endif
        </x-ui.card.content>
    </x-ui.card>

    {{ $slot }}
</div>

{{-- ============================== DIALOGS ============================== --}}
@if ($active)
    @foreach ($power as $action => [$icon, $label, $help, $enabled])
        <x-ui.dialog.confirm :id="'power-'.$action" :title="$label.'?'" :action="route($routes['power'], $service)" :icon="$icon"
                             :variant="in_array($action, ['poweroff', 'stop'], true) ? 'destructive' : 'primary'"
                             :confirm="$action === 'poweroff' ? 'Yes, force power off' : 'Yes, '.\Illuminate\Support\Str::lower($label)">
            <x-slot:fields><input type="hidden" name="action" value="{{ $action }}"></x-slot:fields>
            {{ $help }}
        </x-ui.dialog.confirm>
    @endforeach

    @if ($features['console'])
        <x-ui.dialog id="modal-console" title="Launch the HTML5 console" size="sm"
                     description="The console opens in a new tab. You'll see the server's screen and can log in as root with your password.">
            <form method="POST" action="{{ route($routes['console'], $service) }}" target="_blank" class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                @csrf
                <x-ui.button type="button" variant="outline" data-dialog-close>Cancel</x-ui.button>
                <x-ui.button variant="primary" icon="external-link" data-dialog-close>Open console</x-ui.button>
            </form>
        </x-ui.dialog>
    @endif

    @if ($features['password'])
        <x-ui.dialog.confirm id="modal-password" title="Reset the root password?" :action="route($routes['password'], $service)" variant="primary" icon="key-round" confirm="Reset password">
            We'll set a new random root password and show it to you once. The old password stops working straight away; SSH keys keep working.
            @unless ($running)<span class="mt-2 block font-medium text-amber-strong">Your server is not running. Most panels need it running to change the password.</span>@endunless
        </x-ui.dialog.confirm>
    @endif

    @if ($features['reinstall'] && $systems)
        <x-ui.dialog id="modal-reinstall" title="Reinstall the operating system" size="lg" :open="$reinstallError"
                     description="Pick an operating system. The server is wiped and rebuilt; this takes a few minutes.">
            <form method="POST" action="{{ route($routes['reinstall'], $service) }}" class="space-y-5" novalidate>
                @csrf
                <fieldset>
                    <legend class="text-sm font-semibold text-ink">Operating system</legend>
                    <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2">
                        @foreach ($systems as $slug => $name)
                            <x-ui.radio variant="card" name="os" :value="$slug" :label="$name" :id="'os-'.$loop->index" :checked="old('os', array_key_first($systems)) === $slug" required class="p-3" />
                        @endforeach
                    </div>
                    @error('os')<p class="mt-2 text-sm font-medium text-danger">{{ $message }}</p>@enderror
                </fieldset>
                @if ($keys->isNotEmpty())
                    <fieldset class="grid gap-2">
                        <legend class="text-sm font-semibold text-ink">Install these SSH keys for root</legend>
                        @foreach ($keys as $key)
                            <x-ui.checkbox name="ssh_keys[]" :value="$key->id" :label="$key->name" :id="'rk-'.$key->id" checked class="mt-1" />
                        @endforeach
                    </fieldset>
                @endif
                <div class="rounded-lg border border-danger/30 bg-danger-tint px-3 py-3 [&_label]:text-danger">
                    <x-ui.checkbox name="confirm" value="1" id="reinstall-confirm" required label="I understand that every file, database and setting on this server will be erased." />
                </div>
                @error('confirm')<p class="text-sm font-medium text-danger">{{ $message }}</p>@enderror
                <div class="flex flex-col-reverse gap-2 border-t border-line-sky pt-4 sm:flex-row sm:justify-end">
                    <x-ui.button type="button" variant="outline" data-dialog-close>Cancel</x-ui.button>
                    <x-ui.button variant="destructive" icon="refresh-ccw">Erase and reinstall</x-ui.button>
                </div>
            </form>
        </x-ui.dialog>
    @endif
@endif
