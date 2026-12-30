{{--
    Cookie question (owner 2026-12-30, on all our websites): a small bar that comes up from the bottom edge, two small buttons, nothing else.
    initCookieBar() in ui.js shows it until the visitor chooses. The site sets only cookies it needs (login, cart, security, currency);
    anything optional added later (analytics, ads) must first check cookieConsent() === 'accept'.
--}}
<div data-cookie-bar hidden role="region" aria-label="Cookies" class="cookie-bar fixed inset-x-0 bottom-0 z-50 border-t border-line-sky bg-paper px-4 py-2.5 shadow-[var(--shadow-card)] print:hidden">
    <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-center gap-x-5 gap-y-2 text-xs text-ink-soft sm:text-sm">
        <p>We use cookies to run this website. <a href="{{ route('legal.privacy') }}" class="font-semibold text-cobalt hover:underline">Privacy policy</a></p>
        <div class="flex gap-2">
            <button type="button" data-cookie-choice="reject" class="rounded-md border border-line-strong bg-paper px-3 py-1.5 text-xs font-semibold text-ink-strong transition-colors hover:bg-cloud">Reject all cookies</button>
            <button type="button" data-cookie-choice="accept" class="rounded-md border border-cobalt bg-cobalt px-3 py-1.5 text-xs font-semibold text-paper transition-colors hover:bg-cobalt-hover">Accept all cookies</button>
        </div>
    </div>
</div>
