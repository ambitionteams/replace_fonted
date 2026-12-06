@php
    $copy = config('ambition.products.vps');
    $cloud = config('ambition.products.cloud');
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $vpsPlans = $pricing->plans('vps');
    $planData = collect($vpsPlans)->map(fn ($p) => ['slug' => $p['slug'], 'name' => $p['name'], 'cpu' => $p['specs']['cpu'] ?? '', 'ram' => $p['specs']['ram'] ?? '', 'disk' => $p['specs']['storage'] ?? ''])->values();
    $osData = collect($copy['os'])->map(fn ($o) => ['id' => $o[0], 'name' => $o[1], 'version' => $o[2], 'pkg' => $o[3]])->values();
    $defaultPlan = $planData->firstWhere('slug', collect($vpsPlans)->firstWhere('featured', true)['slug'] ?? null) ?? $planData->first();
@endphp
@extends('layouts.app', ['title' => $copy['seo_title'], 'description' => $copy['intro']])

@section('content')
<x-page-hero :title="$copy['headline']" :intro="$copy['intro']">
    <div class="mt-8 flex flex-wrap items-center gap-3">
        <a href="#plans" class="btn-primary">See VPS plans</a>
        <a href="#cloud" class="btn-ghost-light">Managed cloud plans</a>
    </div>
    <x-slot:aside>
        {{-- Signature interaction: pick an OS and size, see the server you get. --}}
        <div class="rounded-[calc(var(--radius-panel)+6px)] border border-line-dark bg-navy/80 p-2 shadow-2xl shadow-black/50 backdrop-blur" data-vps-picker>
            <div class="rounded-[var(--radius-panel)] border border-line-dark bg-midnight p-5">
                <fieldset>
                    <legend class="text-sm font-semibold text-paper">Operating system</legend>
                    <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4">
                        @foreach ($osData as $i => $os)
                            <label class="cursor-pointer rounded-lg border border-line-dark px-3 py-2 text-sm has-[:checked]:border-cobalt-bright has-[:checked]:bg-cobalt/15 has-[:focus-visible]:outline has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-cobalt-bright">
                                <input type="radio" name="vps-os" value="{{ $os['id'] }}" class="sr-only" @checked($i === 0)>
                                <span class="block font-semibold text-paper">{{ $os['name'] }}</span>
                                <span class="text-xs">{{ $os['version'] }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <fieldset class="mt-4">
                    <legend class="text-sm font-semibold text-paper">Server size</legend>
                    <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4">
                        @foreach ($planData as $plan)
                            <label class="cursor-pointer rounded-lg border border-line-dark px-3 py-2 text-sm has-[:checked]:border-cobalt-bright has-[:checked]:bg-cobalt/15 has-[:focus-visible]:outline has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-cobalt-bright">
                                <input type="radio" name="vps-plan" value="{{ $plan['slug'] }}" class="sr-only" @checked($plan['slug'] === $defaultPlan['slug'])>
                                <span class="block font-semibold text-paper">{{ $plan['name'] }}</span>
                                <span class="text-xs"><x-price :plan="$plan['slug']" />/mo</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <pre class="mt-5 min-h-[11.5rem] overflow-x-auto rounded-lg border border-line-dark bg-[#05080f] p-4 font-mono text-[12.5px] leading-relaxed text-paper" aria-live="polite" data-vps-terminal></pre>
            </div>
        </div>
    </x-slot:aside>
</x-page-hero>

<x-product.plans group="vps" title="Self-managed KVM VPS" intro="Full root access, your choice of Linux, NVMe storage and DDoS protection. Ready in about 5 minutes." />

<section class="on-dark relative overflow-hidden bg-midnight py-24">
    <div aria-hidden="true" class="pointer-events-none absolute -left-40 top-1/4 size-[30rem] rounded-full bg-cobalt/15 blur-[120px]"></div>
    <div class="relative mx-auto grid max-w-7xl gap-12 px-4 lg:grid-cols-[1fr_1.5fr] lg:items-center">
        <div>
            <h2 class="text-4xl font-bold">KVM specifications</h2>
            <p class="mt-4 max-w-md text-lg">Real hardware virtualisation: your own kernel, your own resources, no oversold containers.</p>
            <x-art.server-rack class="mt-10 hidden w-56 lg:block" />
        </div>
        <dl class="divide-y divide-line-dark overflow-hidden rounded-[var(--radius-panel)] border border-line-dark">
            @foreach ($copy['kvm_specs'] as $row)
                @php [$k, $v] = $row; @endphp
                <div class="grid items-center gap-x-4 gap-y-1 bg-navy/40 px-5 py-4 sm:grid-cols-[13rem_1fr]">
                    <dt class="flex items-center gap-3 font-medium"><span class="grid size-9 shrink-0 place-items-center rounded-lg bg-cobalt/15 text-cobalt-bright"><x-lucide :name="$row[2] ?? 'check'" class="size-[18px]" /></span>{{ $k }}</dt>
                    <dd class="font-semibold text-paper">{{ $v }}</dd>
                </div>
            @endforeach
        </dl>
    </div>
</section>

<x-product.compare group="vps" title="Compare VPS plans" />

<section class="border-y border-line bg-ice py-20" aria-labelledby="nvme-title">
    <div class="mx-auto grid max-w-7xl gap-12 px-4 lg:grid-cols-[1.1fr_1fr] lg:items-center">
        <x-art.iops-chart />
        <div>
            <h2 id="nvme-title" class="text-3xl font-bold md:text-4xl">NVMe Gen4 under every server</h2>
            <p class="mt-4 text-lg">Databases, build caches and queues live or die on random reads. Every VPS and cloud plan runs on enterprise NVMe Gen4 drives in RAID-10, never SATA.</p>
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

<x-product.plans id="cloud" group="cloud" :title="$cloud['headline'].' plans'" :intro="$cloud['intro']" />

<section class="mx-auto max-w-7xl px-4 py-20">
    <h2 class="text-3xl font-bold md:text-4xl">Self-managed VPS or managed cloud?</h2>
    <div class="relative mt-8 overflow-x-auto rounded-[var(--radius-panel)] border border-line shadow-[var(--shadow-card)]">
        <table class="w-full min-w-[640px] text-left">
            <thead class="bg-ice">
                <tr>
                    <th scope="col" class="px-5 py-4 text-sm font-semibold text-ink-soft"><span class="sr-only">Feature</span></th>
                    <th scope="col" class="px-5 py-4 font-display text-lg font-semibold text-ink"><a href="#plans" class="hover:text-cobalt">VPS</a></th>
                    <th scope="col" class="px-5 py-4 font-display text-lg font-semibold text-ink"><a href="#cloud" class="hover:text-cobalt">Managed cloud</a></th>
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

<x-product.faq-section :items="$copy['faq']" title="Cloud & VPS questions" />
<x-product.schema group="vps" :description="$copy['intro']" />
<x-product.schema group="cloud" :description="$cloud['intro']" />

<script>
    (() => {
        const root = document.querySelector('[data-vps-picker]');
        if (!root) return;
        const os = @json($osData);
        const plans = @json($planData);
        const term = root.querySelector('[data-vps-terminal]');
        const render = () => {
            const o = os.find((x) => x.id === root.querySelector('[name=vps-os]:checked').value);
            const p = plans.find((x) => x.slug === root.querySelector('[name=vps-plan]:checked').value);
            const host = p.name.toLowerCase().replace(/\s+/g, '-');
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
    })();
</script>
@endsection
