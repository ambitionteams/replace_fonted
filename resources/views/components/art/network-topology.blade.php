{{--
    Network topology: the brand data center linked to Indian metros and upstream networks.
    Metro positions are a loose geographic arrangement, deliberately NOT a map outline.
    Packet flow is a CSS dash animation (stopped by prefers-reduced-motion).
--}}
@props(['metros' => config('ambition.home.metros')])
@php
    $dc = [300, 228];
    $pos = [
        'Delhi NCR' => [262, 70], 'Ahmedabad' => [118, 170], 'Kolkata' => [478, 168], 'Mumbai' => [104, 282],
        'Pune' => [170, 336], 'Hyderabad' => [330, 330], 'Bengaluru' => [250, 402], 'Chennai' => [404, 396],
    ];
    $curve = function (array $a, array $b, float $bend = 0.16): string {
        [$x1, $y1] = $a; [$x2, $y2] = $b;
        $mx = ($x1 + $x2) / 2 - ($y2 - $y1) * $bend;
        $my = ($y1 + $y2) / 2 + ($x2 - $x1) * $bend;

        return sprintf('M%d %d Q%.1f %.1f %d %d', $x1, $y1, $mx, $my, $x2, $y2);
    };
    $nodes = array_filter(array_map(fn ($m) => isset($pos[$m]) ? [$m, $pos[$m]] : null, $metros));
@endphp
<figure {{ $attributes->class('relative') }}>
    <svg class="art-net w-full" viewBox="0 0 580 460" fill="none" xmlns="http://www.w3.org/2000/svg" role="img" aria-labelledby="net-title net-desc">
        <title id="net-title">{{ config('ambition.brand') }} network</title>
        <desc id="net-desc">Our Indian data center connects to multiple upstream carriers and serves visitors across {{ implode(', ', array_column($nodes, 0)) }}.</desc>
        <defs>
            <radialGradient id="net-glow" cx="0.5" cy="0.5" r="0.5">
                <stop offset="0" stop-color="#2563eb" stop-opacity=".22" />
                <stop offset="1" stop-color="#2563eb" stop-opacity="0" />
            </radialGradient>
            <pattern id="net-dots" width="22" height="22" patternUnits="userSpaceOnUse">
                <circle cx="1.5" cy="1.5" r="1.2" fill="#dbeafe" />
            </pattern>
        </defs>
        <rect width="580" height="460" fill="url(#net-dots)" opacity=".9" />

        {{-- upstream links --}}
        @foreach ([[[60, 40], 'Upstream carrier'], [[520, 40], 'Upstream carrier'], [[540, 300], 'CDN edge']] as [$p, $label])
            <path d="{{ $curve($dc, $p, -0.12) }}" stroke="#cbd5e1" stroke-width="1.2" stroke-dasharray="3 5" />
        @endforeach

        {{-- metro links + moving packets --}}
        @foreach ($nodes as $i => [$name, $p])
            <path d="{{ $curve($dc, $p) }}" stroke="#c7d2fe" stroke-width="1.6" />
            <path class="art-flow" pathLength="100" d="{{ $curve($dc, $p) }}" stroke="#4f46e5" stroke-width="2.4" stroke-linecap="round" style="animation-delay: -{{ $i * 0.45 }}s" />
        @endforeach

        {{-- metro nodes --}}
        @foreach ($nodes as $i => [$name, [$x, $y]])
            @php $right = $x > $dc[0]; @endphp
            <g>
                <circle cx="{{ $x }}" cy="{{ $y }}" r="11" fill="#2563eb" opacity=".12" />
                <circle cx="{{ $x }}" cy="{{ $y }}" r="5" fill="#ffffff" stroke="#2563eb" stroke-width="2.2" />
                <text x="{{ $right ? $x + 14 : $x - 14 }}" y="{{ $y + 4 }}" text-anchor="{{ $right ? 'start' : 'end' }}" class="fill-ink text-[0.8125rem] font-semibold" paint-order="stroke" stroke="#ffffff" stroke-width="5" stroke-linejoin="round" font-family="var(--font-sans)">{{ $name }}</text>
            </g>
        @endforeach

        {{-- upstream nodes --}}
        @foreach ([[[60, 40], 'Upstream carrier', 'start'], [[520, 40], 'Upstream carrier', 'end'], [[540, 300], 'CDN edge', 'end']] as [[$x, $y], $label, $anchor])
            <g>
                <rect x="{{ $x - 6 }}" y="{{ $y - 6 }}" width="12" height="12" rx="3" fill="#ffffff" stroke="#a5b4fc" stroke-width="1.5" />
                <text x="{{ $anchor === 'start' ? $x + 14 : $x - 14 }}" y="{{ $y + 4 }}" text-anchor="{{ $anchor }}" class="fill-ink-soft text-[0.75rem]" font-family="var(--font-sans)">{{ $label }}</text>
            </g>
        @endforeach

        {{-- data center --}}
        <circle cx="{{ $dc[0] }}" cy="{{ $dc[1] }}" r="78" fill="url(#net-glow)" />
        <circle class="art-pulse" cx="{{ $dc[0] }}" cy="{{ $dc[1] }}" r="34" stroke="#4f46e5" stroke-opacity=".45" />
        <rect x="{{ $dc[0] - 28 }}" y="{{ $dc[1] - 28 }}" width="56" height="56" rx="14" fill="#eff6ff" stroke="#2563eb" stroke-width="2" />
        <g transform="translate({{ $dc[0] - 14 }} {{ $dc[1] - 14 }})" stroke="#2563eb" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <rect x="1" y="1" width="26" height="10" rx="2.5" /><rect x="1" y="17" width="26" height="10" rx="2.5" />
            <path d="M6 6h.01M6 22h.01" stroke-width="3" />
        </g>
        <text x="{{ $dc[0] }}" y="{{ $dc[1] + 52 }}" text-anchor="middle" class="fill-ink text-sm font-bold" paint-order="stroke" stroke="#ffffff" stroke-width="6" stroke-linejoin="round" font-family="var(--font-display)">{{ config('ambition.brand') }} data center</text>
        <text x="{{ $dc[0] }}" y="{{ $dc[1] + 69 }}" text-anchor="middle" class="fill-ink-soft text-[0.75rem]" paint-order="stroke" stroke="#ffffff" stroke-width="5" font-family="var(--font-sans)">India</text>
    </svg>
</figure>
