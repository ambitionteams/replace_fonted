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
    $entry = $plans[0]['slug'] ?? null;
@endphp

@section('content')

{{-- HERO: the product itself, a private model answering on your own server. --}}
<section class="hero-light relative overflow-hidden border-b border-line-sky">
    <div aria-hidden="true" class="hero-grid pointer-events-none absolute inset-0"></div>
    <div aria-hidden="true" class="pointer-events-none absolute -right-40 -top-40 size-[36rem] rounded-full bg-violet/10 blur-[120px]"></div>
    <div class="relative mx-auto grid max-w-7xl items-center gap-12 px-4 py-16 md:py-24 lg:grid-cols-[1.05fr_1fr]">
        <div>
            <p class="inline-flex items-center gap-2 rounded-full border border-line-sky bg-paper/80 px-3 py-1 text-sm font-semibold text-ink shadow-xs backdrop-blur">
                <span class="status-dot" aria-hidden="true"></span> New: AI Hosting
            </p>
            <h1 class="mt-6 text-balance text-[2.75rem] font-bold leading-[1.02] tracking-tight md:text-[4.25rem]">Your own AI, running on servers in India.</h1>
            <p class="mt-6 max-w-xl text-lg leading-relaxed">
                Host open models like Llama, Qwen and Mistral, build agents with n8n, and keep every prompt and document on hardware you control. Ollama, Open WebUI and Qdrant come preinstalled.
            </p>
            <div class="mt-8 flex flex-wrap items-center gap-3">
                <x-ui.button href="#plans" variant="primary" size="lg" icon-right="arrow-down">See AI plans</x-ui.button>
                <x-ui.button :href="route('contact')" variant="outline" size="lg" icon="headset">Talk to an engineer</x-ui.button>
            </div>
            @if ($entry)
                <p class="mt-6 text-ink-soft">From <x-price :plan="$entry" class="font-display text-2xl font-bold text-ink" />/mo, billed {{ strtolower(\App\Enums\BillingCycle::from($pricing->defaultCycle($entry))->label()) }}. <x-tax-note class="text-sm" /></p>
            @endif
        </div>

        <figure class="mock" aria-label="Example: a private model answering on an {{ config('ambition.brand') }} AI server">
            <div class="flex items-center gap-2 border-b border-line-sky bg-cloud px-4 py-3">
                <span class="size-3 rounded-full bg-danger/60"></span><span class="size-3 rounded-full bg-amber"></span><span class="size-3 rounded-full bg-emerald-bright"></span>
                <span class="ml-3 font-mono text-xs text-ink-soft">root@ai-builder:~</span>
            </div>
            <pre class="min-h-[19rem] overflow-x-auto whitespace-pre-wrap px-5 py-5 font-mono text-[0.84375rem] leading-relaxed text-ink"><span class="text-emerald-strong">$</span> ollama run qwen2.5:14b
<span class="text-ink-soft">&gt;&gt;&gt;</span> Summarise this customer email for our support team in 3 points.

<span id="ai-demo-output" data-text="1. Customer was charged twice for invoice #4821 on 2 Dec.
2. They want the duplicate refunded to their UPI ID.
3. Tone is polite; they need a reply before Friday.

Processed on this server. Nothing left India."></span><span class="ai-caret" aria-hidden="true">▌</span></pre>
        </figure>
    </div>
</section>

{{-- WHAT COMES INSTALLED --}}
<section class="bg-paper py-20 md:py-24" aria-labelledby="ai-stack-title">
    <div class="mx-auto grid max-w-7xl gap-12 px-4 lg:grid-cols-[1fr_1.4fr] [&>*]:min-w-0">
        <x-section-heading id="ai-stack-title" title="Ready for AI work the minute it boots." intro="Every AI plan ships with an open-source stack we install, patch and keep running. You still get full root access to change anything." />
        <dl class="grid gap-4 sm:grid-cols-2">
            @foreach ([
                ['box', 'Ollama', 'Download and run open models with one command. Swap models without rebuilding the server.'],
                ['messages-square', 'Open WebUI', 'A private, ChatGPT-style chat for your team, with accounts and document upload.'],
                ['workflow', 'n8n', 'Connect models to WhatsApp, Gmail, Sheets and your CRM to build agents that do real work.'],
                ['database', 'Qdrant', 'A vector database for retrieval: answer questions from your own PDFs, policies and catalogues.'],
                ['git-fork', 'Flowise', 'Build RAG pipelines and chatbots visually, then embed them on your website.'],
                ['plug', 'OpenAI-compatible API', 'Point existing apps at your own endpoint by changing a base URL.'],
            ] as [$icon, $tool, $what])
                <div class="flex gap-4 rounded-xl border border-line-sky bg-paper p-5 shadow-[var(--shadow-card)]">
                    <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-violet-tint text-violet ring-1 ring-inset ring-violet/10" aria-hidden="true"><x-lucide :name="$icon" class="size-5" /></span>
                    <div>
                        <dt class="font-display text-lg font-semibold text-ink">{{ $tool }}</dt>
                        <dd class="mt-1 text-[0.9375rem] leading-relaxed text-ink-soft">{{ $what }}</dd>
                    </div>
                </div>
            @endforeach
        </dl>
    </div>
</section>

{{-- PLANS --}}
<section id="plans" class="scroll-mt-20 border-y border-line-sky bg-cloud py-20 md:py-24" data-cycle-scope data-cycle="{{ $defaultCycle }}" aria-labelledby="ai-plans-title">
    <div class="mx-auto max-w-7xl px-4">
        <x-section-heading id="ai-plans-title" title="AI Hosting plans" intro="Dedicated vCPUs and memory, sized by the largest model you want to run. Upgrade in place as you grow.">
            @if (count($cycles) > 1)
                <x-slot:actions><x-cycle-toggle :cycles="$cycles" :selected="$defaultCycle" :savings="$pricing->cycleSavings('ai')" class="bg-paper" /></x-slot:actions>
            @endif
        </x-section-heading>

        <div class="mt-12 grid gap-6 lg:grid-cols-3">
            @foreach ($plans as $plan)
                <x-plan-card :plan="$plan" :cycle="$defaultCycle" />
            @endforeach
        </div>
    </div>
</section>

{{-- MODEL SIZE GUIDE --}}
<section class="bg-paper py-20 md:py-24" aria-labelledby="ai-models-title">
    <div class="mx-auto max-w-7xl px-4">
        <x-section-heading id="ai-models-title" title="Which plan runs which model?" intro="Memory decides the largest model you can load. These figures are for 4-bit quantised models, the format Ollama uses by default." />
        <div class="relative mt-10 overflow-x-auto rounded-xl border border-line-sky bg-paper shadow-[var(--shadow-card)]" role="region" aria-label="Model sizes and the smallest plan for each" tabindex="0">
            <table class="w-full min-w-[640px] text-left">
                <thead class="border-b border-line bg-ice/80 text-xs text-ink-soft">
                    <tr>
                        <th scope="col" class="px-5 py-3 font-semibold">Model size</th>
                        <th scope="col" class="px-5 py-3 font-semibold">Open models in this size</th>
                        <th scope="col" class="px-5 py-3 font-semibold">Memory used</th>
                        <th scope="col" class="px-5 py-3 font-semibold">Smallest plan</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ([
                        ['3B – 4B', 'Llama 3.2 3B, Phi-3 Mini, Qwen2.5 3B', 'about 3 GB', 'ai-starter'],
                        ['7B – 8B', 'Llama 3.1 8B, Mistral 7B, Qwen2.5 7B', 'about 5–6 GB', 'ai-starter'],
                        ['12B – 14B', 'Gemma 3 12B, Phi-4, Qwen2.5 14B', 'about 9–10 GB', 'ai-builder'],
                        ['27B – 32B', 'Gemma 3 27B, Qwen2.5 32B', 'about 18–22 GB', 'ai-scale'],
                    ] as [$size, $models, $memory, $slug])
                        <tr class="border-b border-line transition-colors last:border-0 hover:bg-ice/60">
                            <th scope="row" class="px-5 py-4 font-display font-semibold text-ink">{{ $size }}</th>
                            <td class="px-5 py-4 text-ink-soft">{{ $models }}</td>
                            <td class="px-5 py-4 text-ink">{{ $memory }}</td>
                            <td class="px-5 py-4"><a href="#plans" class="inline-flex items-center gap-1.5 font-semibold text-cobalt underline-offset-2 hover:underline">{{ $pricing->plan($slug)['name'] ?? '' }}<x-lucide name="arrow-up-right" class="size-4" /></a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="mt-4 text-sm text-ink-soft">These plans run models on CPU. Small models answer in real time; 30B-class models are better for background jobs like summarising documents overnight.</p>

        {{-- GPU --}}
        <div class="mt-12 flex flex-col items-start justify-between gap-6 rounded-xl border border-cobalt/25 bg-cobalt-tint/60 px-6 py-8 sm:px-8 md:flex-row md:items-center">
            <div class="flex max-w-2xl gap-4">
                <span class="grid size-11 shrink-0 place-items-center rounded-lg bg-paper text-cobalt shadow-xs" aria-hidden="true"><x-lucide name="cpu" class="size-6" /></span>
                <div>
                    <h2 class="text-2xl font-bold tracking-tight">Need a GPU for faster answers or fine-tuning?</h2>
                    <p class="mt-2 text-lg text-ink-strong">Tell us which model you want to run and how many people will use it. An engineer will size a GPU server and send you a quote.</p>
                </div>
            </div>
            <x-ui.button :href="route('contact')" variant="outline" size="lg" icon="send" class="shrink-0">Request a GPU quote</x-ui.button>
        </div>
    </div>
</section>

{{-- WHY HOST AI IN INDIA --}}
<section class="border-y border-line-sky bg-cloud py-20 md:py-24" aria-labelledby="ai-india-title">
    <div class="mx-auto max-w-7xl px-4">
        <x-section-heading id="ai-india-title" title="Why host AI in India" />
        <ul class="mt-12 grid gap-5 md:grid-cols-3">
            <x-feature-card icon="map-pin" title="Your data stays in India">Prompts, chats and uploaded files never go to a third-party AI API. That makes DPDP Act compliance much simpler to show.</x-feature-card>
            <x-feature-card icon="receipt-indian-rupee" title="No per-token bills">You pay one fixed monthly price, however many questions your team or customers ask.</x-feature-card>
            <x-feature-card icon="badge-indian-rupee" title="Pay in rupees, get a GST invoice">Pay by UPI, RuPay or net banking. Every payment comes with a GST invoice your business can claim input credit on.</x-feature-card>
        </ul>
    </div>
</section>

<x-product.why-us set="vps" />

<x-product.cross-sell :items="['vps', 'vps-managed', 'domains']" title="More ways to run your stack" surface="bg-cloud" />

<x-product.faq-section title="AI Hosting questions" surface="bg-paper" :items="[
    ['Do I need to know Linux to use AI Hosting?', 'No. Open WebUI and n8n run in your browser, and the server arrives with them set up. If you do know Linux, you get full root access.'],
    ['Can I run ChatGPT or Claude on these servers?', 'Those models are only available through their companies\' APIs. You can run open models such as Llama, Qwen, Mistral, Gemma and Phi, or call any external API from n8n.'],
    ['Can I upgrade to a bigger plan later?', 'Yes. Upgrades keep your data and models, and you only pay the difference for the rest of your billing period.'],
    ['Is this a GPU server?', 'These plans use fast dedicated CPUs and large memory, which suits models up to about 32B parameters. For GPU servers, request a quote above.'],
]" />

<x-cta-band copy="ai" primary-href="#plans" :secondary-href="route('contact')" secondary-icon="headset" />

<style>
    .ai-caret { animation: ai-blink 1s steps(1) infinite; color: var(--color-cobalt); }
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
