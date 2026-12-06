@extends('layouts.app', [
    'title' => 'AI Hosting in India: Private LLM & AI Agent Servers',
    'description' => 'Run Llama, Qwen, Mistral and your own AI agents on NVMe servers in India. Ollama, Open WebUI, n8n and Qdrant preinstalled. Pay in rupees with UPI.',
])

@php
    /** @var \App\Services\Pricing\PricingService $pricing */
    $pricing = app(\App\Services\Pricing\PricingService::class);
    $plans = $pricing->plans('ai');
    $cycles = $plans ? $pricing->cycles($plans[0]['slug']) : [];
    $defaultCycle = $plans ? $pricing->defaultCycle($plans[0]['slug']) : null;
    $specLabels = ['cpu' => 'CPU', 'ram' => 'Memory', 'storage' => 'Storage', 'models' => 'Model size', 'ip' => 'IP addresses'];
    $entry = $plans[0]['slug'] ?? null;
@endphp

@section('content')

{{-- HERO: the product itself, a private model answering on your own server. --}}
<section class="relative overflow-hidden bg-peacock-deep text-paper">
    <div aria-hidden="true" class="pointer-events-none absolute inset-0 opacity-[0.07]" style="background-image: radial-gradient(#fff 1px, transparent 1px); background-size: 22px 22px;"></div>
    <div class="relative mx-auto grid max-w-7xl items-center gap-12 px-4 py-16 md:py-24 lg:grid-cols-[1.05fr_1fr]">
        <div>
            <p class="inline-flex items-center gap-2 rounded-full border border-paper/25 px-3 py-1 text-sm font-medium text-paper/90">
                <span class="size-2 rounded-full bg-marigold" aria-hidden="true"></span> New: AI Hosting
            </p>
            <h1 class="mt-6 text-[2.75rem] font-bold leading-[1.02] md:text-[4.25rem]">Your own AI, running on servers in India.</h1>
            <p class="mt-6 max-w-xl text-lg leading-relaxed text-paper/85">
                Host open models like Llama, Qwen and Mistral, build agents with n8n, and keep every prompt and document on hardware you control. Ollama, Open WebUI and Qdrant come preinstalled.
            </p>
            <div class="mt-8 flex flex-wrap items-center gap-3">
                <a href="#plans" class="btn-offer">See AI plans</a>
                <a href="mailto:{{ config('ambition.contact.sales_email') }}?subject=AI%20Hosting" class="btn-ghost-light">Talk to an engineer</a>
            </div>
            @if ($entry)
                <p class="mt-6 text-paper/80">From <x-price :plan="$entry" class="font-display text-2xl font-bold text-paper" />/mo, billed {{ strtolower(\App\Enums\BillingCycle::from($pricing->defaultCycle($entry))->label()) }}. <x-tax-note class="text-sm" /></p>
            @endif
        </div>

        <figure class="rounded-[var(--radius-panel)] border border-paper/15 bg-[#04292a] shadow-2xl shadow-black/30" aria-label="Example: a private model answering on an AmbitionHost AI server">
            <div class="flex items-center gap-2 border-b border-paper/10 px-4 py-3">
                <span class="size-3 rounded-full bg-paper/20"></span><span class="size-3 rounded-full bg-paper/20"></span><span class="size-3 rounded-full bg-paper/20"></span>
                <span class="ml-3 font-mono text-xs text-paper/60">root@ai-builder:~</span>
            </div>
            <pre class="min-h-[19rem] overflow-x-auto whitespace-pre-wrap px-5 py-5 font-mono text-[13.5px] leading-relaxed text-paper/90"><span class="text-marigold">$</span> ollama run qwen2.5:14b
<span class="text-paper/60">&gt;&gt;&gt;</span> Summarise this customer email for our support team in 3 points.

<span id="ai-demo-output" data-text="1. Customer was charged twice for invoice #4821 on 2 Dec.
2. They want the duplicate refunded to their UPI ID.
3. Tone is polite; they need a reply before Friday.

Processed on this server. Nothing left India."></span><span class="ai-caret" aria-hidden="true">▌</span></pre>
        </figure>
    </div>
</section>

{{-- WHAT COMES INSTALLED --}}
<section class="mx-auto max-w-7xl px-4 py-20">
    <div class="grid gap-12 lg:grid-cols-[1fr_1.4fr]">
        <div>
            <h2 class="text-4xl font-bold leading-tight">Ready for AI work the minute it boots.</h2>
            <p class="mt-4 max-w-md text-lg text-ink-soft">Every AI plan ships with an open-source stack we install, patch and keep running. You still get full root access to change anything.</p>
        </div>
        <dl class="grid gap-x-10 sm:grid-cols-2">
            @foreach ([
                ['Ollama', 'Download and run open models with one command. Swap models without rebuilding the server.'],
                ['Open WebUI', 'A private, ChatGPT-style chat for your team, with accounts and document upload.'],
                ['n8n', 'Connect models to WhatsApp, Gmail, Sheets and your CRM to build agents that do real work.'],
                ['Qdrant', 'A vector database for retrieval: answer questions from your own PDFs, policies and catalogues.'],
                ['Flowise', 'Build RAG pipelines and chatbots visually, then embed them on your website.'],
                ['OpenAI-compatible API', 'Point existing apps at your own endpoint by changing a base URL.'],
            ] as [$tool, $what])
                <div class="border-t border-line py-5">
                    <dt class="font-display text-lg font-semibold">{{ $tool }}</dt>
                    <dd class="mt-1 text-ink-soft">{{ $what }}</dd>
                </div>
            @endforeach
        </dl>
    </div>
</section>

{{-- PLANS --}}
<section id="plans" class="scroll-mt-24 bg-mist py-20" data-cycle-scope data-cycle="{{ $defaultCycle }}">
    <div class="mx-auto max-w-7xl px-4">
        <div class="flex flex-wrap items-end justify-between gap-6">
            <div>
                <h2 class="text-4xl font-bold">AI Hosting plans</h2>
                <p class="mt-3 max-w-xl text-lg text-ink-soft">Dedicated vCPUs and memory, sized by the largest model you want to run. Upgrade in place as you grow.</p>
            </div>
            @if (count($cycles) > 1)
                <x-cycle-toggle :cycles="$cycles" :selected="$defaultCycle" class="bg-paper" />
            @endif
        </div>

        <div class="mt-10 grid gap-6 lg:grid-cols-3">
            @foreach ($plans as $plan)
                @php
                    $savings = [];
                    foreach ($pricing->cycles($plan['slug']) as $c) {
                        $pct = $pricing->quote($plan['slug'], $c)['savings_percent'] ?? 0;
                        $savings[$c] = $pct > 0 ? "Save {$pct}%" : '';
                    }
                @endphp
                <article @class([
                    'relative flex flex-col rounded-[var(--radius-panel)] bg-paper p-7',
                    'border-2 border-peacock shadow-xl shadow-peacock/10' => $plan['featured'],
                    'border border-line' => ! $plan['featured'],
                ])>
                    @if ($plan['featured'])
                        <p class="absolute -top-3.5 left-7 rounded-full bg-marigold px-3 py-1 text-sm font-bold text-ink">Most popular</p>
                    @endif
                    <h3 class="text-2xl font-bold">{{ $plan['name'] }}</h3>
                    <p class="mt-2 min-h-12 text-ink-soft">{{ $plan['tagline'] }}</p>

                    <div class="mt-6 flex items-center gap-3">
                        <x-price :plan="$plan['slug']" field="list_per_unit" all-cycles class="text-ink-soft line-through" />
                        <span class="rounded-md bg-peacock-tint px-2 py-0.5 text-sm font-bold text-peacock-deep" data-cycle-text='@json($savings)'>{{ $savings[$defaultCycle] ?? '' }}</span>
                    </div>
                    <p class="mt-1 flex items-baseline gap-1">
                        <x-price :plan="$plan['slug']" all-cycles class="font-display text-5xl font-bold tracking-tight" />
                        <span class="text-lg font-semibold text-ink-soft">/mo</span>
                    </p>
                    <p class="mt-2 text-sm text-ink-soft">Renews at <x-price :plan="$plan['slug']" field="renewal_per_unit" all-cycles class="font-semibold text-ink" />/mo. <x-tax-note /></p>

                    <x-add-to-cart :plan="$plan['slug']" :cycle="$defaultCycle" :variant="$plan['featured'] ? 'btn-primary' : 'btn-outline'" class="mt-6">
                        Get {{ $plan['name'] }}
                    </x-add-to-cart>

                    <dl class="mt-7 divide-y divide-line border-y border-line text-[15px]">
                        @foreach ($plan['specs'] as $key => $value)
                            <div class="flex justify-between gap-4 py-2.5">
                                <dt class="text-ink-soft">{{ $specLabels[$key] ?? ucfirst($key) }}</dt>
                                <dd class="text-right font-semibold">{{ $value }}</dd>
                            </div>
                        @endforeach
                    </dl>

                    <ul class="mt-6 space-y-2.5 text-[15px]">
                        @foreach ($plan['features'] as $feature)
                            <li class="flex gap-2.5">
                                <svg class="mt-0.5 size-5 shrink-0 text-success" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-8 8a1 1 0 0 1-1.4 0l-4-4a1 1 0 1 1 1.4-1.4L8 12.6l7.3-7.3a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                                {{ $feature }}
                            </li>
                        @endforeach
                    </ul>
                </article>
            @endforeach
        </div>
    </div>
</section>

{{-- MODEL SIZE GUIDE --}}
<section class="mx-auto max-w-7xl px-4 py-20">
    <h2 class="text-4xl font-bold">Which plan runs which model?</h2>
    <p class="mt-3 max-w-2xl text-lg text-ink-soft">Memory decides the largest model you can load. These figures are for 4-bit quantised models, the format Ollama uses by default.</p>
    <div class="mt-8 overflow-x-auto rounded-[var(--radius-panel)] border border-line">
        <table class="w-full min-w-[640px] text-left">
            <thead class="bg-mist text-sm text-ink-soft">
                <tr>
                    <th scope="col" class="px-5 py-3 font-semibold">Model size</th>
                    <th scope="col" class="px-5 py-3 font-semibold">Open models in this size</th>
                    <th scope="col" class="px-5 py-3 font-semibold">Memory used</th>
                    <th scope="col" class="px-5 py-3 font-semibold">Smallest plan</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-line">
                @foreach ([
                    ['3B – 4B', 'Llama 3.2 3B, Phi-3 Mini, Qwen2.5 3B', 'about 3 GB', 'ai-starter'],
                    ['7B – 8B', 'Llama 3.1 8B, Mistral 7B, Qwen2.5 7B', 'about 5–6 GB', 'ai-starter'],
                    ['12B – 14B', 'Gemma 3 12B, Phi-4, Qwen2.5 14B', 'about 9–10 GB', 'ai-builder'],
                    ['27B – 32B', 'Gemma 3 27B, Qwen2.5 32B', 'about 18–22 GB', 'ai-scale'],
                ] as [$size, $models, $memory, $slug])
                    <tr>
                        <th scope="row" class="px-5 py-4 font-display font-semibold">{{ $size }}</th>
                        <td class="px-5 py-4 text-ink-soft">{{ $models }}</td>
                        <td class="px-5 py-4">{{ $memory }}</td>
                        <td class="px-5 py-4"><a href="#plans" class="font-semibold text-peacock underline-offset-2 hover:underline">{{ $pricing->plan($slug)['name'] ?? '' }}</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p class="mt-4 text-sm text-ink-soft">These plans run models on CPU. Small models answer in real time; 30B-class models are better for background jobs like summarising documents overnight.</p>
</section>

{{-- WHY HOST AI IN INDIA --}}
<section class="border-y border-line">
    <div class="mx-auto grid max-w-7xl gap-10 px-4 py-16 md:grid-cols-3">
        <div>
            <h3 class="text-xl font-bold">Your data stays in India</h3>
            <p class="mt-2 text-ink-soft">Prompts, chats and uploaded files never go to a third-party AI API. That makes DPDP Act compliance much simpler to show.</p>
        </div>
        <div>
            <h3 class="text-xl font-bold">No per-token bills</h3>
            <p class="mt-2 text-ink-soft">You pay one fixed monthly price, however many questions your team or customers ask.</p>
        </div>
        <div>
            <h3 class="text-xl font-bold">Pay in rupees, get a GST invoice</h3>
            <p class="mt-2 text-ink-soft">Pay by UPI, RuPay or net banking. Every payment comes with a GST invoice your business can claim input credit on.</p>
        </div>
    </div>
</section>

{{-- GPU --}}
<section class="mx-auto max-w-7xl px-4 pt-20">
    <div class="flex flex-col items-start justify-between gap-6 rounded-[var(--radius-panel)] bg-marigold-tint px-8 py-10 md:flex-row md:items-center">
        <div class="max-w-2xl">
            <h2 class="text-3xl font-bold">Need a GPU for faster answers or fine-tuning?</h2>
            <p class="mt-2 text-lg text-ink-soft">Tell us which model you want to run and how many people will use it. An engineer will size a GPU server and send you a quote.</p>
        </div>
        <a href="mailto:{{ config('ambition.contact.sales_email') }}?subject=GPU%20server%20quote" class="btn-primary shrink-0">Request a GPU quote</a>
    </div>
</section>

{{-- FAQ --}}
<section class="mx-auto max-w-3xl px-4 py-20">
    <h2 class="text-4xl font-bold">AI Hosting questions</h2>
    <div class="mt-8 divide-y divide-line border-y border-line">
        @foreach ([
            ['Do I need to know Linux to use AI Hosting?', 'No. Open WebUI and n8n run in your browser, and the server arrives with them set up. If you do know Linux, you get full root access.'],
            ['Can I run ChatGPT or Claude on these servers?', 'Those models are only available through their companies\' APIs. You can run open models such as Llama, Qwen, Mistral, Gemma and Phi, or call any external API from n8n.'],
            ['Can I upgrade to a bigger plan later?', 'Yes. Upgrades keep your data and models, and you only pay the difference for the rest of your billing period.'],
            ['Is this a GPU server?', 'These plans use fast dedicated CPUs and large memory, which suits models up to about 32B parameters. For GPU servers, request a quote above.'],
        ] as [$q, $a])
            <details class="group py-5">
                <summary class="flex cursor-pointer list-none items-center justify-between gap-4 font-display text-lg font-semibold">
                    {{ $q }}
                    <span class="text-2xl leading-none text-peacock transition-transform group-open:rotate-45" aria-hidden="true">+</span>
                </summary>
                <p class="mt-3 text-ink-soft">{{ $a }}</p>
            </details>
        @endforeach
    </div>
</section>

<style>
    .ai-caret { animation: ai-blink 1s steps(1) infinite; color: var(--color-marigold); }
    @keyframes ai-blink { 50% { opacity: 0; } }
</style>
<script>
    // One orchestrated moment: the model's answer streams in once, like real token output.
    (() => {
        const out = document.getElementById('ai-demo-output');
        if (!out) return;
        const text = out.dataset.text;
        if (matchMedia('(prefers-reduced-motion: reduce)').matches) { out.textContent = text; return; }
        const tokens = text.match(/\S+\s*|\s+/g) || [];
        let i = 0;
        setTimeout(function tick() {
            if (i >= tokens.length) return;
            out.textContent += tokens[i++];
            setTimeout(tick, 45 + Math.random() * 70);
        }, 900);
    })();
</script>
@endsection
