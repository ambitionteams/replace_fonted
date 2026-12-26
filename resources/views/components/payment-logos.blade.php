{{-- Payment logos of the footer's last line (owner 2026-12-26): UPI, PayPal, Visa, Mastercard, Discover, RuPay. Drawn here, no outside images. --}}
<ul {{ $attributes->class('flex flex-wrap items-center gap-x-3 gap-y-2') }} aria-label="Payment methods we accept">
    <li>
        <svg viewBox="0 0 62 24" class="h-5 w-auto" role="img" aria-label="UPI">
            <text x="0" y="19" font-family="Arial, Helvetica, sans-serif" font-size="21" font-weight="700" font-style="italic" fill="#64748b">UPI</text>
            <path d="M46 3l5 9-9.500 9z" fill="#16a34a" /><path d="M51 3l5 9-9.500 9z" fill="#f97316" />
        </svg>
    </li>
    <li>
        <svg viewBox="0 0 24 24" class="h-5 w-auto" role="img" aria-label="PayPal">
            <path fill="#1d62c9" d="M7.076 21.337H2.47a.641.641 0 0 1-.633-.74L4.944.901C5.026.382 5.474 0 5.998 0h7.46c2.57 0 4.578.543 5.69 1.81 1.01 1.15 1.304 2.42 1.012 4.287-.023.143-.047.288-.077.437-.983 5.05-4.349 6.797-8.647 6.797h-2.19c-.524 0-.968.382-1.05.9l-1.12 7.106z" />
            <path fill="#179bd7" d="M21.222 6.917a3.35 3.35 0 0 0-.607-.541c-.013.076-.026.175-.041.254-.93 4.778-4.005 7.201-9.138 7.201h-2.19a.563.563 0 0 0-.556.479l-1.187 7.527h-.506l-.24 1.516a.56.56 0 0 0 .554.647h3.882c.46 0 .85-.334.922-.788.06-.26.76-4.852.816-5.09a.932.932 0 0 1 .923-.788h.58c3.76 0 6.705-1.528 7.565-5.946.36-1.847.174-3.388-.777-4.471z" />
        </svg>
    </li>
    <li>
        <svg viewBox="0 0 36 24" class="h-5 w-auto" role="img" aria-label="Visa">
            <rect width="36" height="24" rx="3" fill="#1565c0" />
            <text x="18" y="16.500" text-anchor="middle" font-family="Arial, Helvetica, sans-serif" font-size="12.500" font-weight="700" font-style="italic" fill="#ffffff">VISA</text>
        </svg>
    </li>
    <li>
        <svg viewBox="0 0 36 24" class="h-5 w-auto" role="img" aria-label="Mastercard">
            <circle cx="12" cy="12" r="10.500" fill="#eb001b" /><circle cx="24" cy="12" r="10.500" fill="#f79e1b" />
            <path d="M18 3.383a10.500 10.500 0 0 1 0 17.234 10.500 10.500 0 0 1 0-17.234z" fill="#ff5f00" />
        </svg>
    </li>
    <li>
        <svg viewBox="0 0 36 24" class="h-5 w-auto" role="img" aria-label="Discover">
            <rect x=".5" y=".5" width="35" height="23" rx="3" fill="#ffffff" stroke="#cbd5e1" />
            <path d="M35 14v6.500a2.500 2.500 0 0 1-2.500 2.500H12c9-1.500 17-4.500 23-9z" fill="#f97316" />
            <text x="18" y="12.500" text-anchor="middle" font-family="Arial, Helvetica, sans-serif" font-size="6.200" font-weight="700" fill="#475569">DISCOVER</text>
        </svg>
    </li>
    <li>
        <svg viewBox="0 0 36 24" class="h-5 w-auto" role="img" aria-label="RuPay">
            <rect x=".5" y=".5" width="35" height="23" rx="3" fill="#ffffff" stroke="#cbd5e1" />
            <text x="15" y="15" text-anchor="middle" font-family="Arial, Helvetica, sans-serif" font-size="8.500" font-weight="700" font-style="italic" fill="#2563eb">RuPay</text>
            <path d="M28 8l2.500 4-4.500 4z" fill="#16a34a" /><path d="M30.500 8l2.500 4-4.500 4z" fill="#f97316" />
        </svg>
    </li>
</ul>
