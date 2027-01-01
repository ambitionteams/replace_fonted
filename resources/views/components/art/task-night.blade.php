{{-- Homepage, cloud computers: your PC is off for the night, the cloud computer keeps working through its tasks. Example data only. --}}
<figure {{ $attributes->class('mock') }} aria-label="Example: your own PC is switched off at night while the cloud computer works through its tasks">
    <div class="mock-bar">
        <span class="flex items-center gap-2 text-sm font-semibold text-ink"><x-lucide name="cloud" class="size-4 text-cobalt" />Tonight on your cloud computer</span>
        <x-ui.badge variant="muted">Example</x-ui.badge>
    </div>
    <svg viewBox="0 0 560 196" class="w-full bg-linear-to-b from-indigo-tint to-paper" aria-hidden="true" xmlns="http://www.w3.org/2000/svg">
        <defs>
            <linearGradient id="tn-cloud" x1="0" y1="0" x2="1" y2="1"><stop stop-color="#93C5FD" /><stop offset="1" stop-color="#A5B4FC" /></linearGradient>
            <linearGradient id="tn-screen" x1="0" y1="0" x2="1" y2="1"><stop stop-color="#2563EB" /><stop offset="1" stop-color="#7C3AED" /></linearGradient>
        </defs>
        <g fill="#C4B5FD"><circle cx="40" cy="34" r="2.5" /><circle cx="118" cy="22" r="2" /><circle cx="204" cy="40" r="2.5" /><circle cx="530" cy="30" r="2.5" /></g>
        <path d="M84 26a20 20 0 1 0 20 27 16 16 0 0 1-20-27Z" fill="#FCD34D" />
        <ellipse cx="116" cy="176" rx="92" ry="8" fill="#DBEAFE" /><ellipse cx="404" cy="176" rx="136" ry="8" fill="#DBEAFE" />
        <rect x="52" y="84" width="128" height="72" rx="8" fill="#F1F5F9" stroke="#CBD5E1" stroke-width="3" />
        <path d="M100 156h32v14h-32zM84 170h64" fill="#E2E8F0" stroke="#CBD5E1" stroke-width="3" stroke-linecap="round" />
        <g fill="none" stroke="#94A3B8" stroke-width="4" stroke-linecap="round"><path d="M116 106v12" /><path d="M107 111a13 13 0 1 0 18 0" /></g>
        <path d="M196 122H256" stroke="#A5B4FC" stroke-width="4" stroke-linecap="round" stroke-dasharray="1 11" />
        <g class="float-y">
            <path d="M322 168a46 46 0 0 1-8-91 66 66 0 0 1 124-22 52 52 0 0 1 60 60 30 30 0 0 1-8 53Z" fill="url(#tn-cloud)" />
            <rect x="334" y="72" width="128" height="78" rx="9" fill="#FFFFFF" />
            <rect x="340" y="78" width="116" height="66" rx="5" fill="url(#tn-screen)" />
            <path d="M386 97v28l24-14z" fill="#FFFFFF" />
            <circle cx="398" cy="111" r="27" fill="none" stroke="#FFFFFF" stroke-opacity=".55" stroke-width="3" stroke-dasharray="120 50" stroke-linecap="round" />
        </g>
    </svg>
    <div class="grid grid-cols-2 border-y border-line-sky text-center text-sm">
        <p class="px-3 py-2.5">Your PC: <span class="font-semibold text-ink">switched off</span></p>
        <p class="border-l border-line-sky px-3 py-2.5">Cloud computer: <span class="font-semibold text-emerald-strong">working</span></p>
    </div>
    <ul class="divide-y divide-line-sky text-sm" role="list">
        @foreach ([['11:30 pm', 'Download the daily report', 'Done', 'pill-good'], ['02:00 am', 'Update the product list', 'Running', 'pill-info'], ['06:00 am', 'Back up the work folder', 'Next', 'pill-muted']] as [$time, $task, $state, $pill])
            <li class="flex items-center gap-3 px-5 py-3">
                <span class="num w-18 shrink-0 text-ink-soft">{{ $time }}</span>
                <span class="min-w-0 flex-1 font-semibold text-ink">{{ $task }}</span>
                <span class="{{ $pill }}"><span class="pill-dot"></span>{{ $state }}</span>
            </li>
        @endforeach
    </ul>
</figure>
