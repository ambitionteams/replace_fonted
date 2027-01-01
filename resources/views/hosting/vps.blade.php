@php
    $copy = config('ambition.products.vps');
    $managedCopy = config('ambition.products.vps-managed');
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $vpsPlans = collect($pricing->plans('vps'));
    $planData = $vpsPlans->map(fn ($p) => ['slug' => $p['slug'], 'name' => $p['name'], 'cpu' => $p['specs']['cpu'] ?? '', 'ram' => $p['specs']['ram'] ?? '', 'disk' => $p['specs']['storage'] ?? '']);
    // The hero picker shows four sizes across the range; every plan is in the sections below.
    $sizes = $planData->unique(fn ($p) => $p['cpu'].$p['ram'])->sortBy(fn ($p) => (int) $p['ram'])->values();
    $pickerPlans = $sizes->count() > 4
        ? collect([0, (int) floor($sizes->count() / 4), (int) floor($sizes->count() * 0.6), $sizes->count() - 1])->map(fn ($i) => $sizes[$i])
        : $sizes;
    $osData = collect($copy['os'])->map(fn ($o) => ['id' => $o[0], 'name' => $o[1], 'version' => $o[2], 'pkg' => $o[3]])->values();
    $defaultPlan = $pickerPlans->first();
    $locations = $vpsPlans->pluck('specs.location')->filter()->unique()->values();
    $cart = app(\App\Services\Cart\Cart::class);
    $waitingManagement = $cart->count() > 0 && $cart->needsServer($cart->lines(), auth()->user());
    $series = collect($copy['series'])->map(function ($sec) use ($vpsPlans, $pricing) {
        $sec['tracks'] = collect($sec['options'])->map(fn ($label, $prefix) => ['label' => $label, 'plans' => $vpsPlans->filter(fn ($p) => str_starts_with($p['slug'], $prefix))->values()->all()])->filter(fn ($t) => $t['plans'])->all();
        $all = collect($sec['tracks'])->flatMap(fn ($t) => $t['plans']);
        $sec['cheapest'] = $all->sortBy(fn ($p) => $pricing->quote($p['slug'], 'monthly')['per_unit'] ?? INF)->first()['slug'] ?? null;

        return $sec;
    })->filter(fn ($sec) => $sec['tracks'])->all();
@endphp
@extends('layouts.app', ['title' => $copy['seo_title'], 'description' => $copy['intro']])

@section('content')
<x-page-hero :title="$copy['headline']" :intro="$copy['intro']">
    <div class="mt-8 flex flex-wrap items-center gap-3">
        <x-ui.button href="#plans" variant="primary" size="lg" icon-right="arrow-down">Find your VPS</x-ui.button>
        <x-ui.button href="#business" variant="outline" size="lg">Explore Business VPS</x-ui.button>
    </div>
    <x-slot:aside>
        {{-- Signature interaction: pick an OS and size, see the server you get. --}}
        <div class="rounded-[calc(var(--radius-panel)+6px)] border border-line-sky bg-paper/60 p-2 shadow-[var(--shadow-mock)] backdrop-blur" data-vps-picker>
            <div class="rounded-[var(--radius-panel)] border border-line-sky bg-paper p-5">
                <fieldset>
                    <legend class="text-sm font-semibold text-ink">Operating system</legend>
                    <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4">
                        @foreach ($osData as $i => $os)
                            <label class="cursor-pointer rounded-lg border border-line-sky bg-paper px-3 py-2 text-sm shadow-xs transition-colors hover:border-cobalt/50 has-[:checked]:border-cobalt has-[:checked]:bg-cobalt-tint has-[:checked]:ring-1 has-[:checked]:ring-cobalt has-[:focus-visible]:outline has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-cobalt">
                                <input type="radio" name="vps-os" value="{{ $os['id'] }}" class="sr-only" @checked($i === 0)>
                                <span class="block font-semibold text-ink">{{ $os['name'] }}</span>
                                <span class="text-xs">{{ $os['version'] }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <fieldset class="mt-4">
                    <legend class="text-sm font-semibold text-ink">Server size</legend>
                    <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4">
                        @foreach ($pickerPlans as $plan)
                            <label class="cursor-pointer rounded-lg border border-line-sky bg-paper px-3 py-2 text-sm shadow-xs transition-colors hover:border-cobalt/50 has-[:checked]:border-cobalt has-[:checked]:bg-cobalt-tint has-[:checked]:ring-1 has-[:checked]:ring-cobalt has-[:focus-visible]:outline has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-cobalt">
                                <input type="radio" name="vps-plan" value="{{ $plan['slug'] }}" class="sr-only" @checked($plan['slug'] === $defaultPlan['slug'])>
                                <span class="block font-semibold text-ink">{{ $plan['cpu'] }} · {{ $plan['ram'] }}</span>
                                <span class="text-xs"><x-price :plan="$plan['slug']" />/mo</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <pre class="mt-5 min-h-[11.5rem] overflow-x-auto rounded-lg border border-line-sky bg-cloud p-4 font-mono text-[0.78125rem] leading-relaxed text-ink-strong" aria-live="polite" data-vps-terminal></pre>
            </div>
        </div>
    </x-slot:aside>
</x-page-hero>

{{-- Quick links to the four plan sections (as on the live site). --}}
<section class="border-b border-line-sky bg-paper" aria-label="VPS plan ranges">
    <ul class="mx-auto grid max-w-7xl grid-cols-2 gap-3 px-4 py-6 lg:grid-cols-4" role="list">
        @foreach ($series as $key => $sec)
            <li class="feature-tile tile">
                <a href="#{{ $key }}" class="tile-wash group flex h-full items-center gap-3 p-4">
                    <span class="tile-chip"><x-lucide :name="$sec['icon']" class="size-5" /></span>
                    <span class="min-w-0"><span class="block font-semibold text-ink group-hover:text-cobalt">{{ preg_replace('/ VPS$/', '', $sec['title']) }}</span>
                        <span class="block text-sm">From <x-price :plan="$sec['cheapest']" class="font-semibold text-ink" />/mo</span></span>
                </a>
            </li>
        @endforeach
    </ul>
</section>

<div id="plans" class="scroll-mt-28" data-cycle-scope data-cycle="monthly">
    @php $nextStep = session('status') || $waitingManagement; @endphp
    @if ($nextStep)
        {{-- After a management plan is added: a clear "step 2" panel, then the plans (owner, 2026-12-12). --}}
        <div class="mx-auto max-w-7xl px-4 pt-8 md:pt-10">
            <div class="tile tile-wash p-5 md:p-6" style="--tile: var(--color-emerald-strong)" role="status">
                <div class="flex flex-col gap-5 md:flex-row md:items-center">
                    <span class="tile-chip size-12 rounded-xl"><x-lucide name="server-cog" class="size-6" /></span>
                    <div class="min-w-0 flex-1">
                        <ol class="flex flex-col gap-1 text-sm font-semibold sm:flex-row sm:flex-wrap sm:items-center sm:gap-x-3" aria-label="Order steps">
                            <li class="flex items-center gap-1.5 text-emerald-strong"><x-lucide name="circle-check" class="size-4" />Management plan added</li>
                            <li aria-hidden="true" class="hidden text-line-strong sm:block">/</li>
                            <li class="flex items-center gap-1.5 text-cobalt"><span class="grid size-4 place-items-center rounded-full bg-cobalt text-[0.625rem] text-paper">2</span>Choose your VPS</li>
                        </ol>
                        <p class="mt-2 text-pretty text-ink-strong">{{ session('status') ?: 'Your management plan is in the cart. Choose the VPS it runs on below.' }}</p>
                    </div>
                    <div class="flex flex-col gap-2 sm:flex-row md:shrink-0">
                        <x-ui.button :href="'#'.array_key_first($series)" variant="primary" icon-right="arrow-down" class="justify-center">Choose a VPS</x-ui.button>
                        <x-ui.button :href="route('cart.index')" variant="outline" icon="shopping-cart" class="justify-center">View cart</x-ui.button>
                    </div>
                </div>
            </div>
        </div>
    @endif
    <div @class(['mx-auto max-w-7xl px-4 pb-10 md:pb-12', 'pt-10 md:pt-14' => $nextStep, 'pt-16 md:pt-20' => ! $nextStep])>
        <x-section-heading title="One platform. Five ways to cloud." :intro="count($vpsPlans).' Linux VPS plans in '.$locations->join(', ', ' and ').'. Compare clear specifications, switch the location where available, and pick your plan.'">
            <x-slot:actions><x-cycle-toggle :cycles="\App\Services\Pricing\CatalogCompiler::STANDARD_CYCLES" selected="monthly" name="vps-cycle" class="bg-paper" /></x-slot:actions>
        </x-section-heading>
    </div>

    @foreach ($series as $key => $sec)
        <section id="{{ $key }}" @class(['scroll-mt-20 py-14 md:py-16', 'bg-cloud border-y border-line-sky' => $loop->odd, 'bg-paper' => $loop->even]) aria-labelledby="{{ $key }}-title" data-vps-series>
            <div class="mx-auto max-w-7xl px-4">
                <div class="flex flex-wrap items-end justify-between gap-6">
                    <div class="max-w-2xl">
                        <h3 id="{{ $key }}-title" class="flex items-center gap-3 text-2xl font-bold tracking-tight md:text-3xl"><span class="tile-chip" aria-hidden="true"><x-lucide :name="$sec['icon']" class="size-5" /></span>{{ $sec['title'] }}</h3>
                        <p class="mt-2 text-lg">{{ $sec['intro'] }}</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        @if (count($sec['tracks']) > 1)
                            <div class="segmented bg-paper" role="group" aria-label="{{ $key === 'europe' ? 'Tier' : 'Location' }}">
                                @foreach ($sec['tracks'] as $prefix => $track)
                                    <button type="button" data-vps-option="{{ $prefix }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}"
                                            class="rounded-full px-4 py-1.5 text-sm font-semibold aria-pressed:bg-cobalt aria-pressed:text-paper">{{ $track['label'] }}</button>
                                @endforeach
                            </div>
                        @endif
                        <div class="flex gap-2">
                            <button type="button" data-vps-scroll="-1" class="grid size-10 place-items-center rounded-full border border-line-strong bg-paper text-ink shadow-xs transition-colors hover:border-cobalt hover:text-cobalt disabled:pointer-events-none disabled:opacity-40" aria-label="Previous {{ $sec['title'] }} plans"><x-lucide name="arrow-left" class="size-4" /></button>
                            <button type="button" data-vps-scroll="1" class="grid size-10 place-items-center rounded-full border border-line-strong bg-paper text-ink shadow-xs transition-colors hover:border-cobalt hover:text-cobalt disabled:pointer-events-none disabled:opacity-40" aria-label="Next {{ $sec['title'] }} plans"><x-lucide name="arrow-right" class="size-4" /></button>
                        </div>
                    </div>
                </div>
                @foreach ($sec['tracks'] as $prefix => $track)
                    <div data-vps-track="{{ $prefix }}" @unless ($loop->first) hidden @endunless>
                        <p class="mt-6 flex items-center gap-2 text-sm font-semibold text-ink"><x-lucide name="layers" class="size-4 text-cobalt" />{{ count($track['plans']) }} Linux plans · {{ $key === 'europe' ? $track['label'].' tier, Europe' : $track['label'].' location' }}</p>
                        <div class="relative -mx-4 mt-4 flex snap-x snap-mandatory scroll-px-4 gap-5 overflow-x-auto px-4 pb-6 pt-1 [scrollbar-width:thin]" data-vps-cards tabindex="0" aria-label="{{ $sec['title'] }}, {{ $track['label'] }}">
                            @foreach ($track['plans'] as $plan)
                                <x-product.vps-card :plan="$plan" :region="$key === 'europe' ? 'Europe · '.$track['label'] : $track['label']" />
                            @endforeach
                        </div>
                    </div>
                @endforeach
                @if ($sec['note'])<p class="mt-2 text-sm">{{ $sec['note'] }}</p>@endif
            </div>
        </section>
    @endforeach
</div>

{{-- Management add-on: cPanel & WHM + our server team on any VPS. --}}
<section id="panel" class="scroll-mt-20 border-y border-line-sky bg-cloud py-20 md:py-24" aria-labelledby="panel-title" data-cycle-scope data-cycle="monthly">
    <span id="managed" class="block scroll-mt-20" aria-hidden="true"></span>
    <div class="mx-auto max-w-7xl px-4">
        <x-section-heading id="panel-title" :title="$copy['panel_addon']['title']" :intro="$copy['panel_addon']['intro']">
            <x-slot:actions><x-cycle-toggle :cycles="\App\Services\Pricing\CatalogCompiler::STANDARD_CYCLES" selected="monthly" name="vps-managed-cycle" class="bg-paper" /></x-slot:actions>
        </x-section-heading>
        <div class="mt-12 grid gap-6 lg:grid-cols-3">
            @foreach ($pricing->plans('vps-managed') as $plan)
                <x-plan-card :plan="$plan" cycle="monthly" />
            @endforeach
        </div>
        <p class="mt-6 text-sm">Add the VPS and the management plan to the same cart, or add management later to a VPS you already have. <a href="{{ route('hosting.managed-vps') }}" class="font-semibold text-cobalt hover:underline">How managed VPS works</a></p>
    </div>
</section>
<section class="relative overflow-hidden bg-paper py-20 md:py-24" aria-labelledby="vps-specs-title">
    <div class="relative mx-auto grid max-w-7xl gap-12 px-4 lg:grid-cols-[1fr_1.5fr] lg:items-center [&>*]:min-w-0">
        <div>
            <x-section-heading id="vps-specs-title" title="VPS specifications" intro="Clear specifications on every plan: CPU, memory, storage type, transfer and location." />
            <x-art.server-rack class="mt-10 hidden w-56 lg:block" />
        </div>
        <dl class="divide-y divide-line-sky overflow-hidden rounded-xl border border-line-sky bg-paper shadow-[var(--shadow-card)]">
            @foreach ($copy['kvm_specs'] as $row)
                @php [$k, $v] = $row; @endphp
                <div class="grid items-center gap-x-4 gap-y-1 bg-paper px-5 py-4 sm:grid-cols-[13rem_1fr]">
                    <dt class="flex items-center gap-3 font-medium"><span class="grid size-9 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide :name="$row[2] ?? 'check'" class="size-[18px]" /></span>{{ $k }}</dt>
                    <dd class="font-semibold text-ink">{{ $v }}</dd>
                </div>
            @endforeach
        </dl>
    </div>
</section>

<section class="border-y border-line-sky bg-cloud py-20 md:py-24" aria-labelledby="nvme-title">
    <div class="mx-auto grid max-w-7xl gap-12 px-4 lg:grid-cols-[1.1fr_1fr] lg:items-center [&>*]:min-w-0">
        <x-art.iops-chart />
        <div>
            <x-section-heading id="nvme-title" title="Pick NVMe for heavy workloads" intro="Databases, build caches and queues live or die on random reads. Business NVMe and most Europe plans run on NVMe; each plan lists its storage type." />
            <ul class="mt-8 space-y-5">
                @foreach ([
                    ['database-zap', 'Faster databases', 'MySQL, PostgreSQL and Redis spend less time waiting on disk.'],
                    ['shield', 'Mirrored for safety', 'RAID-10 keeps your server running if a drive fails.'],
                ] as [$icon, $t, $d])
                    <li class="flex gap-4">
                        <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-paper text-cobalt shadow-[var(--shadow-card)] ring-1 ring-inset ring-line-sky" aria-hidden="true"><x-lucide :name="$icon" class="size-5" /></span>
                        <span><span class="block font-semibold text-ink">{{ $t }}</span><span class="block">{{ $d }}</span></span>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</section>

<section class="bg-paper py-20 md:py-24" aria-labelledby="vps-managed-compare">
    <div class="mx-auto max-w-7xl px-4">
        <x-section-heading id="vps-managed-compare" title="Self-managed, or add management?" />
        <div class="relative mt-10 overflow-x-auto rounded-xl border border-line-sky bg-paper shadow-[var(--shadow-card)]" role="region" aria-label="Self-managed VPS compared with a VPS plus a management plan" tabindex="0">
            <table class="w-full min-w-[640px] text-left text-[0.9375rem]">
                <thead class="border-b border-line bg-ice/80">
                    <tr>
                        <th scope="col" class="w-[30%] px-5 py-4 text-sm font-semibold text-ink-soft"><span class="sr-only">Feature</span></th>
                        <th scope="col" class="px-5 py-4"><a href="#plans" class="inline-flex items-center gap-2 font-display text-lg font-semibold text-ink hover:text-cobalt"><x-lucide name="terminal" class="size-4.5 text-cobalt" />Self-managed VPS</a></th>
                        <th scope="col" class="px-5 py-4"><a href="#panel" class="inline-flex items-center gap-2 font-display text-lg font-semibold text-ink hover:text-cobalt"><x-lucide name="server-cog" class="size-4.5 text-cobalt" />VPS + management plan</a></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($copy['managed_compare'] as [$k, $vps, $managed])
                        <tr class="border-b border-line transition-colors last:border-0 hover:bg-ice/60">
                            <th scope="row" class="px-5 py-3.5 font-medium text-ink-soft">{{ $k }}</th>
                            <td class="px-5 py-3.5 font-semibold text-ink">{{ $vps }}</td>
                            <td class="px-5 py-3.5 font-semibold text-ink">{{ $managed }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</section>

<x-product.why-us set="vps" surface="bg-cloud" />

<x-product.use-cases :items="$copy['use_cases'] ?? []" surface="bg-paper" />

<x-product.cross-sell :items="['vps-managed', 'domains', 'email', 'workspace']" title="Complete your server setup" intro="Add management, a domain and business email to your VPS, all on one invoice." surface="bg-cloud" />

<x-product.cross-sell :items="['rdp', 'residential', 'agent']" title="Need Windows or an Indian ISP IP?" intro="Servers for one job: a ready Windows computer, a residential IP, or AI agents." />

<x-product.faq-section :items="$copy['faq']" title="VPS questions" surface="bg-paper" />

<x-cta-band copy="vps" primary-href="#plans" :secondary-href="route('sales')" />
<x-product.schema group="vps" :description="$copy['intro']" />
<x-product.schema group="vps-managed" :description="$managedCopy['intro']" />

<script>
    (() => {
        const root = document.querySelector('[data-vps-picker]');
        if (root) {
            const os = @json($osData);
            const plans = @json($planData->values());
            const term = root.querySelector('[data-vps-terminal]');
            const render = () => {
                const o = os.find((x) => x.id === root.querySelector('[name=vps-os]:checked').value);
                const p = plans.find((x) => x.slug === root.querySelector('[name=vps-plan]:checked').value);
                const host = p.slug;
                const install = o.pkg === 'apt' ? 'apt update && apt install -y nginx' : 'dnf install -y nginx';
                term.textContent =
`$ ssh root@your-server-ip
Welcome to ${o.name} ${o.version}
root@${host}:~# nproc; free -h | grep Mem; df -h /
${p.cpu}  ·  ${p.ram} RAM  ·  ${p.disk}
root@${host}:~# ${install}
Done. Your server is yours.`;
            };
            root.addEventListener('change', render);
            render();
        }

        // Plan sections: location / tier toggle shows one track; arrows scroll the visible cards.
        document.querySelectorAll('[data-vps-series]').forEach((sec) => {
            const visible = () => sec.querySelector('[data-vps-track]:not([hidden]) [data-vps-cards]');
            const arrows = () => {
                const el = visible(); if (!el) return;
                const max = el.scrollWidth - el.clientWidth;
                sec.querySelectorAll('[data-vps-scroll]').forEach((b) => { b.disabled = Number(b.dataset.vpsScroll) < 0 ? el.scrollLeft < 8 : el.scrollLeft >= max - 8; });
            };
            sec.querySelectorAll('[data-vps-option]').forEach((btn) => btn.addEventListener('click', () => {
                sec.querySelectorAll('[data-vps-option]').forEach((b) => b.setAttribute('aria-pressed', String(b === btn)));
                sec.querySelectorAll('[data-vps-track]').forEach((t) => { t.hidden = t.dataset.vpsTrack !== btn.dataset.vpsOption; });
                visible().scrollLeft = 0;
                arrows();
            }));
            sec.querySelectorAll('[data-vps-scroll]').forEach((b) => b.addEventListener('click', () => {
                const el = visible(); const card = el.querySelector('article');
                el.scrollBy({ left: Number(b.dataset.vpsScroll) * ((card?.offsetWidth ?? 300) + 20) * 2, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
            }));
            sec.querySelectorAll('[data-vps-cards]').forEach((el) => el.addEventListener('scroll', arrows, { passive: true }));
            window.addEventListener('resize', arrows);
            arrows();
        });
    })();
</script>
@endsection
