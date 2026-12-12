{{--
    Sales hero: an example WhatsApp-style chat with the sales team (messages appear one by one, then a typing
    indicator). Labelled "Example"; decorative (aria-hidden). Lines come from ambition.sales.chat.
--}}
@php $chat = config('ambition.sales.chat', []); @endphp
<div class="relative mx-auto w-full max-w-md pb-8 pt-12" aria-hidden="true">
    <div class="mock float-y relative">
        <div class="mock-bar">
            <span class="flex items-center gap-3">
                <span class="relative grid size-10 place-items-center rounded-full bg-linear-to-br from-emerald-strong to-cyan text-paper">
                    <x-lucide name="headset" class="size-5" />
                    <span class="absolute -bottom-0.5 -right-0.5 size-3 rounded-full border-2 border-paper bg-emerald-bright"></span>
                </span>
                <span class="leading-tight">
                    <span class="block font-semibold text-ink">{{ config('ambition.brand') }} sales</span>
                    <span class="block text-xs text-emerald-strong">Online</span>
                </span>
            </span>
            <span class="rounded-full bg-paper px-2 py-0.5 text-[0.6875rem] font-semibold text-ink-soft ring-1 ring-inset ring-line">Example</span>
        </div>
        <div class="space-y-3 bg-linear-to-b from-cloud to-paper px-4 py-5 text-sm">
            @foreach ($chat as $i => [$who, $text])
                <div @class(['chat-in flex', 'justify-end' => $who === 'you']) style="animation-delay: {{ $i * 1.1 }}s">
                    <p @class([
                        'max-w-[80%] rounded-2xl px-3.5 py-2 leading-snug shadow-xs',
                        'rounded-br-md bg-emerald-tint text-ink' => $who === 'you',
                        'rounded-bl-md border border-line-sky bg-paper text-ink-strong' => $who !== 'you',
                    ])>{{ $text }}</p>
                </div>
            @endforeach
            <div class="chat-in flex" style="animation-delay: {{ count($chat) * 1.1 }}s">
                <span class="flex gap-1 rounded-2xl rounded-bl-md border border-line-sky bg-paper px-3.5 py-3">
                    <span class="typing-dot size-1.5 rounded-full bg-ink-soft"></span><span class="typing-dot size-1.5 rounded-full bg-ink-soft"></span><span class="typing-dot size-1.5 rounded-full bg-ink-soft"></span>
                </span>
            </div>
        </div>
    </div>

    <div class="float-y float-y-slow absolute -right-1 top-0 sm:-right-4" style="--tile: var(--color-rose)">
        <span class="flex items-center gap-2 rounded-xl border border-line-sky bg-paper px-3 py-2 shadow-[var(--shadow-card)]">
            <span class="tile-chip size-8 rounded-lg"><x-lucide name="tag" class="size-4" /></span>
            <span class="text-sm font-semibold text-ink">Personal offers</span>
        </span>
    </div>
    <div class="float-y float-y-late absolute -left-1 bottom-0 sm:-left-4" style="--tile: var(--color-cobalt)">
        <span class="flex items-center gap-2 rounded-xl border border-line-sky bg-paper px-3 py-2 shadow-[var(--shadow-card)]">
            <span class="tile-chip size-8 rounded-lg"><x-lucide name="receipt-indian-rupee" class="size-4" /></span>
            <span class="text-sm font-semibold text-ink">Instant invoice</span>
        </span>
    </div>
</div>
