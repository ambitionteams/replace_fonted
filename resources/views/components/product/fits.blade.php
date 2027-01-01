{{-- "What it does / what it does not do": two honest lists side by side (Windows RDP, Residential VPS). --}}
@props(['fits', 'limits', 'title' => 'What it does, and what it does not', 'surface' => 'bg-paper'])
<section {{ $attributes->class(['py-16 md:py-20', $surface, 'border-y border-line-sky' => $surface === 'bg-cloud']) }} aria-labelledby="fits-title">
    <div class="mx-auto max-w-7xl px-4">
        <x-section-heading id="fits-title" :title="$title" />
        <div class="mt-10 grid gap-5 md:grid-cols-2">
            @foreach ([['How it helps you', 'check', 'var(--color-emerald-strong)', $fits], ['Know before you order', 'info', 'var(--color-amber-strong)', $limits]] as [$heading, $icon, $colour, $items])
                <div class="tile tile-wash p-6" style="--tile: {{ $colour }}">
                    <h3 class="flex items-center gap-3 font-display text-xl font-semibold text-ink"><span class="tile-chip" aria-hidden="true"><x-lucide :name="$icon" class="size-5" /></span>{{ $heading }}</h3>
                    <ul class="mt-5 space-y-3.5">
                        @foreach ($items as $item)
                            <li class="flex gap-3"><x-lucide :name="$icon" class="mt-1 size-4.5 shrink-0 text-(--tile)" />{{ $item }}</li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>
    </div>
</section>
