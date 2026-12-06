{{--
    Decorative server rack (SVG), light: white-to-sky panels with sky borders, cobalt/indigo/emerald LEDs and meters.
    Hex values mirror the palette tokens (paper, cloud, cloud-deep, line, line-sky, line-strong, cobalt, indigo, violet,
    emerald-bright). LEDs blink gently; prefers-reduced-motion stops them.
--}}
<figure {{ $attributes->class('relative') }} aria-hidden="true">
    <div class="pointer-events-none absolute inset-x-6 bottom-0 top-10 rounded-full bg-cobalt/15 blur-[70px]"></div>
    <svg class="art-rack relative w-full" viewBox="0 0 320 430" fill="none" xmlns="http://www.w3.org/2000/svg">
        <defs>
            <linearGradient id="rack-face" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0" stop-color="#ffffff" />
                <stop offset="1" stop-color="#eef4ff" />
            </linearGradient>
            <linearGradient id="rack-unit" x1="0" y1="0" x2="1" y2="0">
                <stop offset="0" stop-color="#ffffff" />
                <stop offset=".55" stop-color="#f4f7fe" />
                <stop offset="1" stop-color="#eef4ff" />
            </linearGradient>
            <linearGradient id="rack-edge" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0" stop-color="#2563eb" stop-opacity=".45" />
                <stop offset="1" stop-color="#2563eb" stop-opacity="0" />
            </linearGradient>
        </defs>
        {{-- frame --}}
        <rect x="20" y="8" width="280" height="414" rx="14" fill="url(#rack-face)" stroke="#dbeafe" />
        <rect x="20.5" y="8.5" width="279" height="413" rx="13.5" stroke="url(#rack-edge)" stroke-opacity=".6" />
        <rect x="34" y="22" width="12" height="386" rx="3" fill="#e2e8f0" />
        <rect x="274" y="22" width="12" height="386" rx="3" fill="#e2e8f0" />
        @for ($y = 30; $y < 400; $y += 22)
            <circle cx="40" cy="{{ $y }}" r="1.6" fill="#cbd5e1" /><circle cx="280" cy="{{ $y }}" r="1.6" fill="#cbd5e1" />
        @endfor

        {{-- server units --}}
        @foreach (range(0, 7) as $i)
            @php $y = 26 + $i * 48; @endphp
            <g transform="translate(52 {{ $y }})">
                <rect width="216" height="40" rx="5" fill="url(#rack-unit)" stroke="#dbeafe" />
                {{-- drive bays --}}
                @foreach (range(0, 5) as $d)
                    <rect x="{{ 10 + $d * 17 }}" y="8" width="13" height="24" rx="2" fill="#f8fafc" stroke="#cbd5e1" />
                    <rect x="{{ 13 + $d * 17 }}" y="27" width="7" height="2" rx="1" fill="{{ ($d + $i) % 3 ? '#dbeafe' : '#2563eb' }}" />
                @endforeach
                {{-- vent --}}
                @foreach (range(0, 6) as $v)
                    <rect x="{{ 118 + $v * 6 }}" y="12" width="2.5" height="16" rx="1.25" fill="#dbeafe" />
                @endforeach
                {{-- LEDs --}}
                <circle class="art-led" cx="176" cy="14" r="2.6" fill="#10b981" style="animation-delay: {{ $i * 370 }}ms" />
                <circle class="art-led art-led-slow" cx="186" cy="14" r="2.6" fill="#4f46e5" style="animation-delay: {{ $i * 610 }}ms" />
                <circle cx="196" cy="14" r="2.6" fill="#e2e8f0" />
                <rect x="172" y="24" width="34" height="6" rx="3" fill="#e2e8f0" />
                <rect class="art-meter" x="172" y="24" width="{{ [22, 30, 16, 26, 12, 28, 20, 24][$i] }}" height="6" rx="3" fill="{{ $i % 3 === 1 ? '#7c3aed' : '#2563eb' }}" opacity=".85" style="animation-delay: {{ $i * 450 }}ms" />
            </g>
        @endforeach
        {{-- base --}}
        <rect x="52" y="410" width="216" height="4" rx="2" fill="#cbd5e1" />
    </svg>
</figure>
