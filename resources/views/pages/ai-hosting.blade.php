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
<section class="on-dark relative overflow-hidden bg-midnight">
    <div aria-hidden="true" class="pointer-events-none absolute inset-0 [background-image:linear-gradient(to_right,#1e293b_1px,transparent_1px),linear-gradient(to_bottom,#1e293b_1px,transparent_1px)] [background-size:56px_56px] [mask-image:radial-gradient(ellipse_at_30%_0%,black_25%,transparent_70%)] opacity-60"></div>
    <div aria-hidden="true" class="pointer-events-none absolute -right-40 -top-40 size-[36rem] rounded-full bg-cobalt/20 blur-[120px]"></div>
    <div class="relative mx-auto grid max-w-7xl items-center gap-12 px-4 py-16 md:py-24 lg:grid-cols-[1.05fr_1fr]">
        <div>
            <p class="inline-flex items-center gap-2 rounded-full border border-line-dark bg-paper/5 px-3 py-1 text-sm font-medium text-paper">
                <span class="status-dot" aria-hidden="true"></span> New: AI Hosting
            </p>
            <h1 class="mt-6 text-[2.75rem] font-bold leading-[1.02] md:text-[4.25rem]">Your own AI, running on servers in India.</h1>
            <p class="mt-6 max-w-xl text-lg leading-relaxed">
                Host open models like Llama, Qwen and Mistral, build agents with n8n, and keep every prompt and document on hardware you control. Ollama, Open WebUI and Qdrant come preinstalled.
            </p>
            <div class="mt-8 flex flex-wrap items-center gap-3">
                <a href="#plans" class="btn-primary">See AI plans</a>
                <a href="{{ route('contact') }}" class="btn-ghost-light">Talk to an engineer</a>
            </div>
            @if ($entry)
                <p class="mt-6">From <x-price :plan="$entry" class="font-display text-2xl font-bold text-paper" />/mo, billed {{ strtolower(\App\Enums\BillingCycle::from($pricing->defaultCycle($entry))->label()) }}. <x-tax-note class="text-sm" /></p>
            @endif
        </div>

        <figure class="rounded-[var(--radius-panel)] border border-line-dark bg-navy shadow-2xl shadow-black/50" aria-label="Example: a private model answering on an AmbitionHost AI server">
            <div class="flex items-center gap-2 border-b border-line-dark px-4 py-3">
                <span class="size-3 rounded-full bg-line-dark"></span><span class="size-3 rounded-full bg-line-dark"></span><span class="size-3 rounded-full bg-line-dark"></span>
                <span class="ml-3 font-mono text-xs text-mute">root@ai-builder:~</span>
            </div>
            <pre class="min-h-[19rem] overflow-x-auto whitespace-pre-wrap px-5 py-5 font-mono text-[13.5px] leading-relaxed text-paper"><span class="text-emerald-bright">$</span> ollama run qwen2.5:14b
<span class="text-mute">&gt;&gt;&gt;</span> Summarise this customer email for our support team in 3 points.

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
                ['box', 'Ollama', 'Download and run open models with one command. Swap models without rebuilding the server.'],
                ['messages-square', 'Open WebUI', 'A private, ChatGPT-style chat for your team, with accounts and document upload.'],
                ['workflow', 'n8n', 'Connect models to WhatsApp, Gmail, Sheets and your CRM to build agents that do real work.'],
                ['database', 'Qdrant', 'A vector database for retrieval: answer questions from your own PDFs, policies and catalogues.'],
                ['git-fork', 'Flowise', 'Build RAG pipelines and chatbots visually, then embed them on your website.'],
                ['plug', 'OpenAI-compatible API', 'Point existing apps at your own endpoint by changing a base URL.'],
            ] as [$icon, $tool, $what])
                <div class="flex gap-4 border-t border-line py-5">
                    <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide :name="$icon" /></span>
                    <div>
                        <dt class="font-display text-lg font-semibold text-ink">{{ $tool }}</dt>
                        <dd class="mt-1 text-ink-soft">{{ $what }}</dd>
                    </div>
                </div>
            @endforeach
        </dl>
    </div>
</section>

{{-- PLANS --}}
<section id="plans" class="scroll-mt-20 bg-ice py-20" data-cycle-scope data-cycle="{{ $defaultCycle }}">
    <div class="mx-auto max-w-7xl px-4">
        <div class="flex flex-wrap items-end justify-between gap-6">
            <div>
                <h2 class="text-4xl font-bold">AI Hosting plans</h2>
                <p class="mt-3 max-w-xl text-lg text-ink-soft">Dedicated vCPUs and memory, sized by the largest model you want to run. Upgrade in place as you grow.</p>
            </div>
            @if (count($cycles) > 1)
                <x-cycle-toggle :cycles="$cycles" :selected="$defaultCycle" :savings="$pricing->cycleSavings('ai')" class="bg-paper" />
            @endif
        </div>

        <div class="mt-10 grid gap-6 lg:grid-cols-3">
            @foreach ($plans as $plan)
                <x-plan-card :plan="$plan" :cycle="$defaultCycle" />
            @endforeach
        </div>
    </div>
</section>

{{-- MODEL SIZE GUIDE --}}
<section class="mx-auto max-w-7xl px-4 py-20">
    <h2 class="text-4xl font-bold">Which plan runs which model?</h2>
    <p class="mt-3 max-w-2xl text-lg text-ink-soft">Memory decides the largest model you can load. These figures are for 4-bit quantised models, the format Ollama uses by default.</p>
    <div class="relative mt-8 overflow-x-auto rounded-[var(--radius-panel)] border border-line">
        <table class="w-full min-w-[640px] text-left">
            <thead class="bg-ice text-sm text-ink-soft">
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
                        <th scope="row" class="px-5 py-4 font-display font-semibold text-ink">{{ $size }}</th>
                        <td class="px-5 py-4 text-ink-soft">{{ $models }}</td>
                        <td class="px-5 py-4 text-ink">{{ $memory }}</td>
                        <td class="px-5 py-4"><a href="#plans" class="font-semibold text-cobalt underline-offset-2 hover:underline">{{ $pricing->plan($slug)['name'] ?? '' }}</a></td>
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
            <span class="grid size-11 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide name="map-pin" /></span>
            <h3 class="mt-4 text-xl font-bold">Your data stays in India</h3>
            <p class="mt-2 text-ink-soft">Prompts, chats and uploaded files never go to a third-party AI API. That makes DPDP Act compliance much simpler to show.</p>
        </div>
        <div>
            <span class="grid size-11 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide name="receipt-indian-rupee" /></span>
            <h3 class="mt-4 text-xl font-bold">No per-token bills</h3>
            <p class="mt-2 text-ink-soft">You pay one fixed monthly price, however many questions your team or customers ask.</p>
        </div>
        <div>
            <span class="grid size-11 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide name="badge-indian-rupee" /></span>
            <h3 class="mt-4 text-xl font-bold">Pay in rupees, get a GST invoice</h3>
            <p class="mt-2 text-ink-soft">Pay by UPI, RuPay or net banking. Every payment comes with a GST invoice your business can claim input credit on.</p>
        </div>
    </div>
</section>

{{-- GPU --}}
<section class="mx-auto max-w-7xl px-4 pt-20">
    <div class="flex flex-col items-start justify-between gap-6 rounded-[var(--radius-panel)] border border-line bg-cobalt-tint px-8 py-10 md:flex-row md:items-center">
        <div class="max-w-2xl">
            <h2 class="flex items-center gap-3 text-3xl font-bold"><x-lucide name="cpu" class="size-8 text-cobalt" />Need a GPU for faster answers or fine-tuning?</h2>
            <p class="mt-2 text-lg text-ink-soft">Tell us which model you want to run and how many people will use it. An engineer will size a GPU server and send you a quote.</p>
        </div>
        <a href="{{ route('contact') }}" class="btn-primary shrink-0">Request a GPU quote</a>
    </div>
</section>

{{-- FAQ --}}
<section class="mx-auto max-w-3xl px-4 py-20">
    <h2 class="text-4xl font-bold">AI Hosting questions</h2>
    <x-faq class="mt-8" :items="[
            ['Do I need to know Linux to use AI Hosting?', 'No. Open WebUI and n8n run in your browser, and the server arrives with them set up. If you do know Linux, you get full root access.'],
            ['Can I run ChatGPT or Claude on these servers?', 'Those models are only available through their companies\' APIs. You can run open models such as Llama, Qwen, Mistral, Gemma and Phi, or call any external API from n8n.'],
            ['Can I upgrade to a bigger plan later?', 'Yes. Upgrades keep your data and models, and you only pay the difference for the rest of your billing period.'],
            ['Is this a GPU server?', 'These plans use fast dedicated CPUs and large memory, which suits models up to about 32B parameters. For GPU servers, request a quote above.'],
        ]" />
</section>

<style>
    .ai-caret { animation: ai-blink 1s steps(1) infinite; color: var(--color-cobalt-bright); }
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
