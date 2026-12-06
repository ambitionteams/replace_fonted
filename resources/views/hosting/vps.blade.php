@php
    $copy = config('ambition.products.vps');
    $managedCopy = config('ambition.products.vps-managed');
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $vpsPlans = collect($pricing->plans('vps'));
    $planData = $vpsPlans->map(fn ($p) => ['slug' => $p['slug'], 'name' => $p['name'], 'cpu' => $p['specs']['cpu'] ?? '', 'ram' => $p['specs']['ram'] ?? '', 'disk' => $p['specs']['storage'] ?? '']);
    // The hero picker shows four sizes across the range; the full list of plans lives in the filterable list below.
    $sizes = $planData->unique(fn ($p) => $p['cpu'].$p['ram'])->sortBy(fn ($p) => (int) $p['ram'])->values();
    $pickerPlans = $sizes->count() > 4
        ? collect([0, (int) floor($sizes->count() / 4), (int) floor($sizes->count() * 0.6), $sizes->count() - 1])->map(fn ($i) => $sizes[$i])
        : $sizes;
    $osData = collect($copy['os'])->map(fn ($o) => ['id' => $o[0], 'name' => $o[1], 'version' => $o[2], 'pkg' => $o[3]])->values();
    $defaultPlan = $pickerPlans->first();
    $filterOptions = fn (string $key) => $vpsPlans->map(fn ($p) => (int) ($p['specs'][$key] ?? 0) * (str_contains($p['specs'][$key] ?? '', 'TB') ? 1000 : 1))->filter()->unique()->sort()->values();
    $locations = $vpsPlans->pluck('specs.location')->filter()->unique()->values();
    $filters = [
        'cpu' => ['Minimum vCPU', $filterOptions('cpu'), fn ($v) => "{$v} vCPU+"],
        'ram' => ['Minimum memory', $filterOptions('ram'), fn ($v) => "{$v} GB+"],
        'disk' => ['Minimum storage', $filterOptions('storage'), fn ($v) => ($v >= 1000 ? ($v / 1000).' TB' : "{$v} GB").'+'],
    ];
    $tabs = [
        'unmanaged' => ['vps', $pricing->group('vps')['name'] ?? 'Self-Managed VPS', 'terminal', count($vpsPlans).' Linux plans in '.$locations->join(', ', ' and ').'. Full root access.'],
        'managed' => ['vps-managed', $pricing->group('vps-managed')['name'] ?? 'Fully Managed VPS', 'server-cog', 'Add our server team to any VPS: setup, control panel, LiteSpeed and support.'],
    ];
@endphp
@extends('layouts.app', ['title' => $copy['seo_title'], 'description' => $copy['intro']])

@section('content')
<x-page-hero :title="$copy['headline']" :intro="$copy['intro']">
    <div class="mt-8 flex flex-wrap items-center gap-3">
        <a href="#plans" class="btn-primary" data-open-tab="unmanaged">Find your VPS</a>
        <a href="#managed" class="btn-outline" data-open-tab="managed">Fully managed VPS</a>
    </div>
    <x-slot:aside>
        {{-- Signature interaction: pick an OS and size, see the server you get. --}}
        <div class="rounded-[calc(var(--radius-panel)+6px)] border border-line-sky bg-paper/60 p-2 shadow-[var(--shadow-mock)] backdrop-blur" data-vps-picker>
            <div class="rounded-[var(--radius-panel)] border border-line-sky bg-paper p-5">
                <fieldset>
                    <legend class="text-sm font-semibold text-ink">Operating system</legend>
                    <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4">
                        @foreach ($osData as $i => $os)
                            <label class="cursor-pointer rounded-lg border border-line-sky px-3 py-2 text-sm has-[:checked]:border-cobalt has-[:checked]:bg-cobalt-tint has-[:focus-visible]:outline has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-cobalt">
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
                            <label class="cursor-pointer rounded-lg border border-line-sky px-3 py-2 text-sm has-[:checked]:border-cobalt has-[:checked]:bg-cobalt-tint has-[:focus-visible]:outline has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-cobalt">
                                <input type="radio" name="vps-plan" value="{{ $plan['slug'] }}" class="sr-only" @checked($plan['slug'] === $defaultPlan['slug'])>
                                <span class="block font-semibold text-ink">{{ $plan['cpu'] }} · {{ $plan['ram'] }}</span>
                                <span class="text-xs"><x-price :plan="$plan['slug']" />/mo</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <pre class="mt-5 min-h-[11.5rem] overflow-x-auto rounded-lg border border-line-sky bg-cloud p-4 font-mono text-[12.5px] leading-relaxed text-ink-strong" aria-live="polite" data-vps-terminal></pre>
            </div>
        </div>
    </x-slot:aside>
</x-page-hero>

<section id="plans" class="scroll-mt-20 border-y border-line-sky bg-cloud py-20" aria-labelledby="servers-title">
    <span id="managed" class="block scroll-mt-20" aria-hidden="true"></span>
    <div class="mx-auto max-w-7xl px-4" data-tabs data-server-filter>
        <div class="max-w-2xl">
            <h2 id="servers-title" class="text-4xl font-bold">Choose your server</h2>
            <p class="mt-3 text-lg">{{ count($vpsPlans) }} Linux VPS plans in {{ $locations->join(', ', ' and ') }}. Filter by location and the minimum resources you need. Prices are per month; yearly is 12 months at the same rate.</p>
        </div>

        <div class="mt-8 grid gap-3 sm:grid-cols-2" role="tablist" aria-label="Server type">
            @foreach ($tabs as $key => [$group, $label, $icon, $note])
                <button type="button" role="tab" id="vps-tab-{{ $key }}" aria-controls="vps-panel-{{ $key }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" @unless ($loop->first) tabindex="-1" @endunless data-tab="{{ $key }}"
                    class="flex items-start gap-3.5 rounded-[var(--radius-panel)] border border-line-sky bg-paper p-5 text-left transition hover:border-cobalt aria-selected:border-cobalt aria-selected:ring-2 aria-selected:ring-cobalt focus-visible:outline-2 focus-visible:outline-cobalt">
                    <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide :name="$icon" /></span>
                    <span class="min-w-0">
                        <span class="block font-display text-xl font-bold text-ink">{{ $label }}</span>
                        <span class="mt-0.5 block text-sm">{{ $note }}</span>
                        <span class="mt-1.5 block text-sm">From <x-price :plan="$pricing->cheapestPlan($group)" class="font-bold text-ink" />/mo</span>
                    </span>
                </button>
            @endforeach
        </div>

        <div role="tabpanel" id="vps-panel-unmanaged" aria-labelledby="vps-tab-unmanaged" data-tab-panel="unmanaged" tabindex="0" class="mt-6">
            <form class="grid gap-4 rounded-[var(--radius-panel)] border border-line-sky bg-paper p-5 sm:grid-cols-2 lg:grid-cols-[repeat(4,minmax(0,1fr))_auto] lg:items-end" aria-label="Filter servers" data-server-filter-form onsubmit="return false">
                <label class="block text-sm">
                    <span class="font-semibold text-ink">Location</span>
                    <select name="location" class="mt-1.5 w-full rounded-lg border border-line-strong bg-paper px-3 py-2.5 text-ink focus:border-cobalt focus:outline-2 focus:outline-cobalt">
                        <option value="">All locations</option>
                        @foreach ($locations as $loc)<option value="{{ $loc }}">{{ $loc }}</option>@endforeach
                    </select>
                </label>
                @foreach ($filters as $key => [$label, $options, $format])
                    <label class="block text-sm">
                        <span class="font-semibold text-ink">{{ $label }}</span>
                        <select name="{{ $key }}" class="mt-1.5 w-full rounded-lg border border-line-strong bg-paper px-3 py-2.5 text-ink focus:border-cobalt focus:outline-2 focus:outline-cobalt">
                            <option value="0">Any</option>
                            @foreach ($options as $value)
                                <option value="{{ $value }}">{{ $format($value) }}</option>
                            @endforeach
                        </select>
                    </label>
                @endforeach
                <button type="reset" class="btn-soft">Clear filters</button>
            </form>
            <x-product.server-list group="vps" id="vps-unmanaged" class="mt-8" />
        </div>

        <div role="tabpanel" id="vps-panel-managed" aria-labelledby="vps-tab-managed" data-tab-panel="managed" tabindex="0" class="mt-6" hidden data-cycle-scope data-cycle="monthly">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <p class="max-w-2xl">{{ $managedCopy['intro'] }}</p>
                <x-cycle-toggle :cycles="$pricing->cycles($pricing->cheapestPlan('vps-managed'))" selected="monthly" name="vps-managed-cycle" class="bg-paper" />
            </div>
            <div class="mt-8 grid gap-6 lg:grid-cols-3">
                @foreach ($pricing->plans('vps-managed') as $plan)
                    <x-plan-card :plan="$plan" cycle="monthly" />
                @endforeach
            </div>
            <p class="mt-6 text-sm">Management is added to a VPS you choose on the first tab. <a href="{{ route('hosting.managed-vps') }}" class="font-semibold text-cobalt hover:underline">More about managed VPS</a></p>
        </div>
    </div>
</section>

<section class="relative overflow-hidden bg-paper py-24">
    <div class="relative mx-auto grid max-w-7xl gap-12 px-4 lg:grid-cols-[1fr_1.5fr] lg:items-center">
        <div>
            <h2 class="text-4xl font-bold">VPS specifications</h2>
            <p class="mt-4 max-w-md text-lg text-ink-soft">Clear specifications on every plan: CPU, memory, storage type, transfer and location.</p>
            <x-art.server-rack class="mt-10 hidden w-56 lg:block" />
        </div>
        <dl class="divide-y divide-line-sky overflow-hidden rounded-[var(--radius-panel)] border border-line-sky bg-paper shadow-[var(--shadow-card)]">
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

<section class="border-y border-line-sky bg-cloud py-20" aria-labelledby="nvme-title">
    <div class="mx-auto grid max-w-7xl gap-12 px-4 lg:grid-cols-[1.1fr_1fr] lg:items-center">
        <x-art.iops-chart />
        <div>
            <h2 id="nvme-title" class="text-3xl font-bold md:text-4xl">Pick NVMe for heavy workloads</h2>
            <p class="mt-4 text-lg">Databases, build caches and queues live or die on random reads. Business NVMe, Optimised and most Europe plans run on NVMe; each plan lists its storage type.</p>
            <ul class="mt-8 space-y-5">
                @foreach ([
                    ['database-zap', 'Faster databases', 'MySQL, PostgreSQL and Redis spend less time waiting on disk.'],
                    ['shield', 'Mirrored for safety', 'RAID-10 keeps your server running if a drive fails.'],
                    ['history', 'Snapshots you can roll back', 'Weekly or daily snapshots, restored from the client area.'],
                ] as [$icon, $t, $d])
                    <li class="flex gap-4">
                        <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-paper text-cobalt shadow-[var(--shadow-card)]"><x-lucide :name="$icon" /></span>
                        <span><span class="block font-semibold text-ink">{{ $t }}</span><span class="block">{{ $d }}</span></span>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</section>

<section class="mx-auto max-w-7xl px-4 py-20">
    <h2 class="text-3xl font-bold md:text-4xl">Self-managed or fully managed?</h2>
    <div class="relative mt-8 overflow-x-auto rounded-[var(--radius-panel)] border border-line shadow-[var(--shadow-card)]">
        <table class="w-full min-w-[640px] text-left">
            <thead class="bg-ice">
                <tr>
                    <th scope="col" class="px-5 py-4 text-sm font-semibold text-ink-soft"><span class="sr-only">Feature</span></th>
                    <th scope="col" class="px-5 py-4 font-display text-lg font-semibold text-ink"><a href="#plans" class="hover:text-cobalt" data-open-tab="unmanaged">Self-managed VPS</a></th>
                    <th scope="col" class="px-5 py-4 font-display text-lg font-semibold text-ink"><a href="#managed" class="hover:text-cobalt" data-open-tab="managed">Fully managed VPS</a></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-line">
                @foreach ($copy['managed_compare'] as [$k, $vps, $managed])
                    <tr>
                        <th scope="row" class="px-5 py-3.5 font-medium text-ink-soft">{{ $k }}</th>
                        <td class="px-5 py-3.5 font-semibold text-ink">{{ $vps }}</td>
                        <td class="px-5 py-3.5 font-semibold text-ink">{{ $managed }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>

<x-product.faq-section :items="$copy['faq']" title="VPS questions" />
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

        // Server finder: tabs follow #managed / #plans links; filters hide rows below the chosen minimums.
        const finder = document.querySelector('[data-server-filter]');
        if (!finder) return;
        const form = finder.querySelector('[data-server-filter-form]');
        const openTab = (key) => finder.querySelector(`[data-tab="${key}"]`)?.click();
        const fromHash = () => { if (location.hash === '#managed') openTab('managed'); };
        document.addEventListener('DOMContentLoaded', fromHash);
        window.addEventListener('hashchange', fromHash);
        document.querySelectorAll('[data-open-tab]').forEach((a) => a.addEventListener('click', () => openTab(a.dataset.openTab)));

        const apply = () => {
            const min = Object.fromEntries(['cpu', 'ram', 'disk'].map((k) => [k, Number(form.elements[k].value)]));
            const location = form.elements.location.value;
            finder.querySelectorAll('[data-tab-panel]').forEach((panel) => {
                let shown = 0;
                panel.querySelectorAll('[data-server-row]').forEach((row) => {
                    const ok = (!location || row.dataset.location === location) && ['cpu', 'ram', 'disk'].every((k) => Number(row.dataset[k]) >= min[k]);
                    row.hidden = !ok;
                    shown += ok ? 1 : 0;
                });
                const empty = panel.querySelector('[data-server-empty]');
                if (empty) empty.hidden = shown > 0;
                const count = panel.querySelector('[data-server-count]');
                if (count) count.textContent = `${shown} ${shown === 1 ? 'server' : 'servers'}`;
            });
        };
        form.addEventListener('change', apply);
        form.addEventListener('reset', () => setTimeout(apply));
    })();
</script>
@endsection
