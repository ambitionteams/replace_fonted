{{-- The path of a Residential VPS: server in India, line of an internet provider, the internet (hero of /residential-vps). --}}
<figure {{ $attributes->class('mock') }} aria-label="Example: your server reaches the internet through a residential IP of an Indian internet provider">
    <div class="mock-bar">
        <span class="flex items-center gap-2 text-sm font-semibold text-ink"><x-lucide name="house-wifi" class="size-4 text-cobalt" />Residential VPS</span>
        <x-ui.badge variant="muted">Example</x-ui.badge>
    </div>
    <svg viewBox="0 0 560 250" class="w-full bg-linear-to-b from-cobalt-tint to-paper" aria-hidden="true" xmlns="http://www.w3.org/2000/svg">
        <defs><linearGradient id="isp-line" x1="0" x2="1"><stop stop-color="#2563EB" /><stop offset="1" stop-color="#7C3AED" /></linearGradient></defs>
        <ellipse cx="280" cy="222" rx="250" ry="14" fill="#DBEAFE" />
        <path d="M150 140C190 90 220 90 250 124M330 124c34-44 66-40 96-6" fill="none" stroke="url(#isp-line)" stroke-width="5" stroke-linecap="round" stroke-dasharray="2 13" />
        <g stroke="#93C5FD" stroke-width="2"><rect x="46" y="92" width="110" height="34" rx="8" fill="#FFFFFF" /><rect x="46" y="134" width="110" height="34" rx="8" fill="#FFFFFF" /><rect x="46" y="176" width="110" height="34" rx="8" fill="#FFFFFF" /></g>
        <g><circle cx="64" cy="109" r="5" fill="#10B981" /><circle cx="64" cy="151" r="5" fill="#10B981" /><circle cx="64" cy="193" r="5" fill="#F59E0B" /></g>
        <g fill="#BFDBFE"><rect x="82" y="105" width="58" height="8" rx="4" /><rect x="82" y="147" width="58" height="8" rx="4" /><rect x="82" y="189" width="58" height="8" rx="4" /></g>
        <path d="M212 150l78-62 78 62" fill="none" stroke="#4F46E5" stroke-width="10" stroke-linecap="round" stroke-linejoin="round" />
        <path d="M230 142l60-48 60 48v68H230z" fill="#FFFFFF" stroke="#C7D2FE" stroke-width="2" />
        <g fill="none" stroke="#2563EB" stroke-width="6" stroke-linecap="round"><path d="M264 158q26-22 52 0" /><path d="M274 172q16-13 32 0" /></g><circle cx="290" cy="186" r="5" fill="#2563EB" />
        <circle cx="460" cy="150" r="56" fill="#F5F3FF" stroke="#A78BFA" stroke-width="3" />
        <path d="M404 150h112M460 94c30 32 30 80 0 112M460 94c-30 32-30 80 0 112M413 122h94M413 178h94" fill="none" stroke="#A78BFA" stroke-width="2.5" />
    </svg>
    <ul class="grid grid-cols-3 divide-x divide-line-sky border-t border-line-sky text-center text-sm" role="list">
        @foreach ([['Your server', 'India'], ['IP address', 'ISP residential'], ['Access', 'Root or admin']] as [$label, $value])
            <li class="px-2 py-3.5"><span class="block">{{ $label }}</span><span class="block font-semibold text-ink">{{ $value }}</span></li>
        @endforeach
    </ul>
</figure>
