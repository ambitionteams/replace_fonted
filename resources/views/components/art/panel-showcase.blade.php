{{--
    "Migration & control panel" showcase: accessible tabs (resources/js/ui.js) with a mock UI per tab.
    Tab titles/descriptions: config('ambition.home.showcase'). Mock UIs use example data and say so.
    Without JS every panel is visible, stacked.
--}}
@props(['tabs' => config('ambition.home.showcase'), 'selected' => null, 'id' => 'showcase'])
@php
    $selected ??= $tabs[0][0] ?? null;
    $tools = [
        ['folder-open', 'File Manager'], ['mail', 'Email Accounts'], ['database', 'MySQL Databases'], ['globe', 'Domains'],
        ['lock', 'SSL/TLS'], ['archive-restore', 'JetBackup'], ['code', 'MultiPHP Manager'], ['clock', 'Cron Jobs'],
        ['zap', 'LiteSpeed Cache'], ['shield-check', 'Imunify360'], ['layout-template', 'WordPress Toolkit'], ['chart-column', 'Metrics'],
    ];
    $usage = [['Disk', '4.2 GB of 75 GB', 6], ['Inodes', '38,412 of 600,000', 7], ['CPU', '12% of 2 cores', 12], ['Entry processes', '3 of 40', 8]];
    $migration = [
        ['circle-check', 'Request received', 'Engineer assigned, old host details checked', 'done'],
        ['circle-check', 'Files, databases & email copied', 'Your old site stays live the whole time', 'done'],
        ['loader-circle', 'Preview link ready to test', 'Click through your site before anything changes', 'active'],
        ['circle', 'Switch DNS', 'Visitors move over gradually, with no downtime', 'todo'],
    ];
@endphp
<div {{ $attributes->class('grid grid-cols-1 gap-8 lg:grid-cols-[minmax(0,0.9fr)_minmax(0,1.5fr)] lg:items-start') }} data-tabs>
    <div role="tablist" aria-label="Control panel and migration" aria-orientation="vertical" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-1">
        @foreach ($tabs as [$key, $title, $icon, $headline, $body])
            <button type="button" role="tab" id="{{ $id }}-tab-{{ $key }}" aria-controls="{{ $id }}-panel-{{ $key }}" aria-selected="{{ $key === $selected ? 'true' : 'false' }}" data-tab="{{ $key }}"
                    class="group flex items-start gap-4 rounded-[var(--radius-panel)] border border-transparent p-4 text-left transition-colors hover:border-line-sky hover:bg-paper/60">
                <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-cobalt-tint text-cobalt group-aria-selected:bg-indigo group-aria-selected:text-paper"><x-lucide :name="$icon" class="size-5" /></span>
                <span>
                    <span class="block font-display text-lg font-semibold text-ink">{{ $title }}</span>
                    <span class="mt-0.5 block text-[0.9375rem] leading-snug text-ink-soft">{{ $headline }}</span>
                </span>
            </button>
        @endforeach
    </div>

    <div class="relative">
        <div class="pointer-events-none absolute -inset-4 max-sm:inset-0 rounded-[2rem] bg-cobalt/10 blur-2xl"></div>
        <div class="relative overflow-hidden rounded-[calc(var(--radius-panel)+4px)] border border-line-sky bg-paper shadow-[var(--shadow-mock)]">
            {{-- window chrome --}}
            <div class="flex items-center gap-2 border-b border-line-sky bg-cloud px-4 py-3">
                <span class="size-3 rounded-full bg-line"></span><span class="size-3 rounded-full bg-line"></span><span class="size-3 rounded-full bg-line"></span>
                <span class="ml-3 flex min-w-0 flex-1 items-center gap-2 rounded-md border border-line-sky bg-paper px-3 py-1 text-xs text-ink-soft"><x-lucide name="lock" class="size-3.5 text-emerald" /><span class="truncate">mybrand.in:2083 · example account</span></span>
            </div>

            @foreach ($tabs as [$key, $title, $icon, $headline, $body])
                <div role="tabpanel" id="{{ $id }}-panel-{{ $key }}" aria-labelledby="{{ $id }}-tab-{{ $key }}" data-tab-panel="{{ $key }}" tabindex="0" class="p-5 sm:p-7">
                    <p class="max-w-xl text-[0.9375rem]">{{ $body }}</p>

                    @if ($key === 'wordpress')
                        <div class="mt-5 rounded-[var(--radius-panel)] border border-line-sky" data-play-root>
                            <div class="flex items-center justify-between border-b border-line-sky px-4 py-3">
                                <p class="flex items-center gap-2 font-semibold text-ink"><x-lucide name="layout-template" class="size-4 text-cobalt" />WordPress Toolkit · Install</p>
                                <span class="rounded bg-cloud px-2 py-0.5 text-xs font-semibold text-ink-soft">Demo</span>
                            </div>
                            <div class="grid gap-3 p-4 text-sm sm:grid-cols-3">
                                @foreach (['Domain' => 'mybrand.in', 'Site title' => 'My Brand', 'Admin email' => 'you@mybrand.in'] as $k => $v)
                                    <div><p class="text-xs text-ink-soft">{{ $k }}</p><p class="mt-1 truncate rounded-md border border-line-sky bg-cloud px-3 py-2 font-medium text-ink">{{ $v }}</p></div>
                                @endforeach
                            </div>
                            <ul class="grid gap-2 px-4 pb-4 text-sm sm:grid-cols-3">
                                @foreach (['LiteSpeed Cache, tuned', 'Auto-updates with rollback', 'Security hardening'] as $opt)
                                    <li class="flex items-center gap-2 text-ink"><x-lucide name="square-check" class="size-4 text-cobalt" />{{ $opt }}</li>
                                @endforeach
                            </ul>
                            <div class="flex flex-wrap items-center gap-4 border-t border-line-sky bg-cloud px-4 py-4">
                                <button type="button" class="btn-primary px-4 py-2 text-sm" data-play><x-lucide name="play" class="size-4" />Try the install</button>
                                <div class="min-w-[12rem] flex-1">
                                    <div class="h-2 rounded-full bg-line"><div class="bar-fill h-2 rounded-full bg-cobalt" data-play-target style="--w: 0%"></div></div>
                                    <p class="mt-1.5 text-xs text-ink-soft" data-play-status data-steps="Creating database…|Downloading WordPress…|Installing LiteSpeed Cache…|Securing wp-config.php…|Done. mybrand.in is live." aria-live="polite">Ready when you are.</p>
                                </div>
                            </div>
                        </div>
                    @elseif ($key === 'cpanel')
                        <div class="mt-5 grid gap-4 md:grid-cols-[1fr_13rem]">
                            <div class="rounded-[var(--radius-panel)] border border-line-sky">
                                <div class="flex items-center gap-2 border-b border-line-sky px-4 py-2.5">
                                    <span class="font-display font-bold text-ink">cPanel</span>
                                    <span class="ml-auto flex items-center gap-2 rounded-md border border-line-sky bg-cloud px-2.5 py-1 text-xs text-ink-soft"><x-lucide name="search" class="size-3.5" />Search tools</span>
                                </div>
                                <ul class="grid grid-cols-3 gap-1 p-3 sm:grid-cols-4">
                                    @foreach ($tools as [$ti, $tn])
                                        <li class="flex flex-col items-center gap-1.5 rounded-lg px-1 py-3 text-center text-[0.75rem] font-medium leading-tight text-ink hover:bg-cloud">
                                            <span class="grid size-9 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide :name="$ti" class="size-[18px]" /></span>{{ $tn }}
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                            <div class="rounded-[var(--radius-panel)] border border-line-sky p-4">
                                <p class="text-sm font-semibold text-ink">Statistics</p>
                                <dl class="mt-3 space-y-3 text-xs">
                                    @foreach ($usage as [$k, $v, $pct])
                                        <div>
                                            <div class="flex justify-between gap-2"><dt class="text-ink-soft">{{ $k }}</dt><dd class="font-semibold text-ink">{{ $v }}</dd></div>
                                            <div class="mt-1 h-1.5 rounded-full bg-cloud"><div class="h-1.5 rounded-full bg-linear-to-r from-cobalt to-indigo" style="width: {{ $pct }}%"></div></div>
                                        </div>
                                    @endforeach
                                </dl>
                                <p class="mt-3 text-[0.75rem] text-ink-soft">Example account</p>
                            </div>
                        </div>
                    @elseif ($key === 'migration')
                        <ol class="mt-5 space-y-0">
                            @foreach ($migration as [$mi, $mt, $md, $state])
                                <li class="relative flex gap-4 pb-6 last:pb-0">
                                    @unless ($loop->last)<span @class(['absolute left-[19px] top-10 h-[calc(100%-2.5rem)] w-0.5', 'bg-emerald' => $state === 'done', 'bg-line' => $state !== 'done'])></span>@endunless
                                    <span @class(['grid size-10 shrink-0 place-items-center rounded-full border-2',
                                        'border-emerald bg-emerald-tint text-emerald-strong' => $state === 'done',
                                        'border-cobalt bg-cobalt-tint text-cobalt' => $state === 'active',
                                        'border-line-sky bg-paper text-ink-soft' => $state === 'todo'])>
                                        <x-lucide :name="$mi" :class="$state === 'active' ? 'size-5 animate-spin [animation-duration:2.4s]' : 'size-5'" />
                                    </span>
                                    <div class="pt-1.5">
                                        <p class="font-semibold text-ink">{{ $mt }}</p>
                                        <p class="text-sm text-ink-soft">{{ $md }}</p>
                                    </div>
                                    @if ($state === 'active')
                                        <span class="ml-auto mt-1.5 h-fit shrink-0 rounded-full bg-cobalt-tint px-2.5 py-1 text-xs font-bold text-cobalt">In progress</span>
                                    @endif
                                </li>
                            @endforeach
                        </ol>
                        <div class="mt-5 grid gap-3 text-sm sm:grid-cols-2">
                            <p class="flex items-center gap-2 rounded-lg border border-line-sky bg-cloud px-3.5 py-2.5"><span class="status-dot" aria-hidden="true"></span>Old host: still serving visitors</p>
                            <p class="flex items-center gap-2 rounded-lg border border-line-sky bg-cloud px-3.5 py-2.5"><x-lucide name="eye" class="size-4 text-cobalt" />New server: preview ready</p>
                        </div>
                    @elseif ($key === 'support')
                        <div class="mt-5 rounded-[var(--radius-panel)] border border-line-sky">
                            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 border-b border-line-sky px-4 py-3 text-sm">
                                <span class="font-semibold text-ink">Ticket: Checkout slow after plugin update</span>
                                <span class="rounded-full bg-emerald-tint px-2 py-0.5 text-xs font-bold text-emerald-strong">Resolved</span>
                                <span class="ml-auto text-xs text-ink-soft">Example conversation</span>
                            </div>
                            <div class="space-y-4 p-4 text-[0.9375rem]">
                                <div class="flex gap-3">
                                    <span class="grid size-8 shrink-0 place-items-center rounded-full bg-cloud text-xs font-bold text-ink">RS</span>
                                    <p class="max-w-[85%] rounded-2xl rounded-tl-sm bg-cloud px-4 py-2.5 text-ink">Plugin update ke baad mera WooCommerce checkout bahut slow ho gaya hai. Please check karein.</p>
                                </div>
                                <div class="flex flex-row-reverse gap-3">
                                    <span class="grid size-8 shrink-0 place-items-center rounded-full bg-cobalt text-paper"><x-lucide name="headset" class="size-4" /></span>
                                    <div class="max-w-[85%]">
                                        <p class="rounded-2xl rounded-tr-sm bg-cobalt px-4 py-2.5 text-paper">Namaste! The update had switched off LSCache's ESI for logged-in carts. Maine use wapas on kar diya hai aur Redis object cache bhi enable kar diya. Checkout now loads in under a second.</p>
                                        <p class="mt-1 text-right text-xs text-ink-soft">Support engineer · replied in Hindi and English</p>
                                    </div>
                                </div>
                                <div class="flex gap-3">
                                    <span class="grid size-8 shrink-0 place-items-center rounded-full bg-cloud text-xs font-bold text-ink">RS</span>
                                    <p class="rounded-2xl rounded-tl-sm bg-cloud px-4 py-2.5 text-ink">Perfect, thank you!</p>
                                </div>
                            </div>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
</div>
