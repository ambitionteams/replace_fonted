{{-- "Why choose {brand}" cards. set = a key of config('ambition.why_us') (hosting, domains, vps, managed, email).
     stats: show the trust strip (uptime, support, data center) from config('ambition.trust'). surface: bg-paper | bg-cloud. --}}
@props([
    'first' => null, // [icon, title, text] in place of the first card (WordPress plans bring no free domain)
    'set' => 'hosting', 'stats' => false, 'surface' => 'bg-paper'])
@php
    $why = config("ambition.why_us.$set");
    if ($first && $why) {
        $why['items'][0] = $first;
    }
    $trust = config('ambition.trust');
@endphp
@if ($why)
<section {{ $attributes->class(['py-16 md:py-20', $surface, 'border-y border-line-sky' => $surface === 'bg-cloud']) }} aria-labelledby="why-{{ $set }}-title">
    <div class="mx-auto max-w-7xl px-4">
        <x-section-heading :id="'why-'.$set.'-title'" :title="'Why choose '.config('ambition.brand').($why['suffix'] ?? '')" :intro="$why['intro']">
            @if ($stats)
                <x-slot:actions>
                    <ul class="flex flex-wrap gap-2">
                        @foreach (array_filter([[$trust['uptime'] ?? null, 'activity'], ['24/7 support', 'headset'], [$trust['datacenter'] ?? null, 'building-2']], fn ($s) => $s[0]) as [$label, $icon])
                            <li><x-ui.badge variant="outline" :icon="$icon" class="px-3 py-1.5 text-sm [&_svg]:size-4 [&_svg]:text-cobalt">{{ $label }}</x-ui.badge></li>
                        @endforeach
                    </ul>
                </x-slot:actions>
            @endif
        </x-section-heading>
        <ul class="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($why['items'] as [$icon, $title, $text])
                <x-feature-card :icon="$icon" :title="$title">{{ $text }}</x-feature-card>
            @endforeach
        </ul>
    </div>
</section>
@endif
