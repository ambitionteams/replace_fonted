/**
 * AmbitionHost currency + billing-cycle engine (vanilla, no dependencies).
 *
 * Markup contract (rendered by Blade components, never by hand):
 *   [data-amounts='{"INR":69,"USD":1.49}']                 -> price in every currency
 *   [data-amounts='{"monthly":{"INR":..},"annually":{..}}'][data-cycled]
 *                                                          -> price per cycle, follows nearest [data-cycle-scope]
 *   [data-cycle-text='{"monthly":"..","annually":".."}']   -> text that changes with the cycle
 *   [data-cycle-href='{"monthly":"https://.."}']        -> link that changes with the cycle (order on WhatsApp)
 *   [data-currency-option="USD"]                           -> switcher option (an <a> with no-JS fallback href)
 *   [data-currency-show="INR"]                             -> only visible in that currency
 *   [data-reload-on-currency]                              -> page reloads on switch (cart/checkout totals)
 *   [data-cycle-scope] input[data-cycle-option]            -> cycle radio group; updates input[name=cycle] in scope
 *
 * Persistence: localStorage + an unencrypted cookie read by ResolveCurrency middleware,
 * so server-rendered pages, the cart and checkout use the same currency.
 */
const STORAGE_KEY = 'ah_currency';
const config = () => window.AH?.pricing ?? null;
const formatters = {};

function formatter(code) {
    const c = config().currencies[code];
    return (formatters[code] ??= new Intl.NumberFormat(c.locale, {
        style: 'currency',
        currency: code,
        minimumFractionDigits: c.decimals,
        maximumFractionDigits: c.decimals,
    }));
}

export function formatMoney(amount, code = currentCurrency()) {
    if (amount === null || amount === undefined) return '';
    return formatter(code).format(amount);
}

export function currentCurrency() {
    return document.documentElement.dataset.currency || config()?.current;
}

function cycleFor(el) {
    return el.closest('[data-cycle-scope]')?.dataset.cycle;
}

function render(root = document) {
    const code = currentCurrency();

    root.querySelectorAll('[data-amounts]').forEach((el) => {
        let amounts = JSON.parse(el.dataset.amounts);
        if (el.hasAttribute('data-cycled')) amounts = amounts[cycleFor(el)] ?? {};
        const value = amounts[code];
        el.hidden = value === null || value === undefined;
        if (!el.hidden) el.textContent = formatMoney(value, code);
    });

    root.querySelectorAll('[data-cycle-text]').forEach((el) => {
        const text = JSON.parse(el.dataset.cycleText)[cycleFor(el)];
        el.hidden = !text;
        if (text) el.textContent = text;
    });

    root.querySelectorAll('[data-cycle-href]').forEach((el) => {
        const href = JSON.parse(el.dataset.cycleHref)[cycleFor(el)];
        if (href) el.href = href;
    });

    root.querySelectorAll('[data-currency-show]').forEach((el) => {
        el.hidden = el.dataset.currencyShow !== code;
    });

    root.querySelectorAll('[data-currency-option]').forEach((el) => {
        const on = el.dataset.currencyOption === code;
        el.setAttribute('aria-checked', String(on));
        el.tabIndex = on ? 0 : -1; // roving tabindex: Tab lands on the active option, arrows move
    });

    // Currency dropdown button shows the active currency ("₹ INR").
    const symbol = config()?.currencies[code]?.symbol ?? '';
    root.querySelectorAll('[data-currency-label]').forEach((el) => { el.textContent = `${symbol} ${code}`.trim(); });
}

export function setCurrency(code) {
    const cfg = config();
    if (!cfg?.currencies[code]) return;

    document.documentElement.dataset.currency = code;
    try { localStorage.setItem(STORAGE_KEY, code); } catch { /* private mode */ }
    document.cookie = `${cfg.cookie}=${code}; path=/; max-age=31536000; samesite=lax`;

    render();
    window.dispatchEvent(new CustomEvent('currency:change', { detail: { currency: code } }));

    // Server-calculated pages (cart, checkout) re-render in the new currency.
    if (document.querySelector('[data-reload-on-currency]')) window.location.reload();
}

function setCycle(scope, cycle) {
    scope.dataset.cycle = cycle;
    scope.querySelectorAll('input[name="cycle"]:not([data-cycle-option])').forEach((i) => { i.value = cycle; });
    render(scope);
    scope.dispatchEvent(new CustomEvent('cycle:change', { bubbles: true, detail: { cycle } }));
}

export function initCurrency() {
    const cfg = config();
    if (!cfg) return;

    document.documentElement.dataset.currency = cfg.current;

    // Page scripts (calculators, pickers) format money the same way as the components.
    Object.assign(window.AH, { formatMoney, currentCurrency });

    // A stored choice wins over the server default (e.g. the cookie was cleared but localStorage wasn't).
    let stored = null;
    try { stored = localStorage.getItem(STORAGE_KEY); } catch { /* ignore */ }
    if (stored && stored !== cfg.current && cfg.currencies[stored]) setCurrency(stored);
    else render();

    document.addEventListener('click', (e) => {
        const option = e.target.closest('[data-currency-option]');
        if (!option) return;
        e.preventDefault();
        setCurrency(option.dataset.currencyOption);
        option.closest('details[data-currency-menu]')?.removeAttribute('open');
    });

    // Currency dropdown: one open at a time, closes on an outside click or Esc.
    const menus = () => document.querySelectorAll('details[data-currency-menu][open]');
    document.addEventListener('click', (e) => {
        menus().forEach((d) => { if (!d.contains(e.target)) d.removeAttribute('open'); });
    });
    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape') return;
        menus().forEach((d) => { d.removeAttribute('open'); d.querySelector('summary')?.focus(); });
    });

    // Arrow keys move between options in a role="radiogroup" switcher.
    document.addEventListener('keydown', (e) => {
        const option = e.target.closest('[data-currency-option]');
        if (!option || !['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(e.key)) return;
        e.preventDefault();
        const options = [...option.parentElement.querySelectorAll('[data-currency-option]')];
        const next = options[(options.indexOf(option) + (['ArrowRight', 'ArrowDown'].includes(e.key) ? 1 : -1) + options.length) % options.length];
        next.focus();
        setCurrency(next.dataset.currencyOption);
    });

    document.addEventListener('change', (e) => {
        if (!e.target.matches('[data-cycle-option]')) return;
        const scope = e.target.closest('[data-cycle-scope]');
        if (scope) setCycle(scope, e.target.value);
    });
}
