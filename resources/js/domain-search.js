import { formatMoney, currentCurrency } from './currency';

/**
 * Live domain search (GET /domains/check; the source is chosen at Admin > Settings > Domain search).
 *   form[data-domain-search][data-endpoint][data-results=ID]  input[name=domain]
 *   #ID  results container (hidden until first search); [data-transfer-url] on the wrapper links taken names to transfers
 * results.0 is the exact match (shown as a large card), the rest are the same name on other extensions.
 * Without JS the form submits to /domains?domain=..., which auto-runs the search there.
 */
const STATUS = {
    available: { label: 'Available', icon: 'check', cls: 'bg-emerald-tint text-emerald-strong ring-emerald/25' },
    registered: { label: 'Taken', icon: 'x', cls: 'bg-ice text-ink-soft ring-line' },
    unknown: { label: "Couldn't check", icon: 'help', cls: 'bg-amber-tint text-amber-strong ring-amber/25' },
    unsupported: { label: 'Not offered yet', icon: 'help', cls: 'bg-ice text-ink-soft ring-line' },
};
const TLD_COLOURS = ['var(--color-cobalt)', 'var(--color-violet)', 'var(--color-emerald-strong)', 'var(--color-rose)', 'var(--color-cyan)', 'var(--color-amber-strong)', 'var(--color-indigo)'];

// Small inline icons (Lucide paths) so results need no extra markup from the server.
const ICONS = {
    zap: '<path d="M4 14a1 1 0 0 1-.78-1.63l9.9-10.2a.5.5 0 0 1 .86.46l-1.92 6.02A1 1 0 0 0 13 10h7a1 1 0 0 1 .78 1.63l-9.9 10.2a.5.5 0 0 1-.86-.46l1.92-6.02A1 1 0 0 0 11 14z"/>',
    check: '<path d="M20 6 9 17l-5-5"/>',
    x: '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
    help: '<circle cx="12" cy="12" r="10"/><path d="M9.1 9a3 3 0 0 1 5.8 1c0 2-3 3-3 3"/><path d="M12 17h.01"/>',
    cart: '<circle cx="8" cy="21" r="1"/><circle cx="19" cy="21" r="1"/><path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12"/>',
    swap: '<path d="m16 3 4 4-4 4"/><path d="M20 7H4"/><path d="m8 21-4-4 4-4"/><path d="M4 17h16"/>',
    sparkles: '<path d="M9.94 14.06 4 20"/><path d="m12 2 1.5 4.5L18 8l-4.5 1.5L12 14l-1.5-4.5L6 8l4.5-1.5Z"/><path d="M20 14v4"/><path d="M22 16h-4"/>',
    alert: '<circle cx="12" cy="12" r="10"/><path d="M12 8v4"/><path d="M12 16h.01"/>',
    globe: '<circle cx="12" cy="12" r="10"/><path d="M12 2a14.5 14.5 0 0 0 0 20 14.5 14.5 0 0 0 0-20"/><path d="M2 12h20"/>',
};
function icon(name, cls = 'size-4') {
    const span = document.createElement('span');
    span.className = 'inline-flex shrink-0';
    span.setAttribute('aria-hidden', 'true');
    span.innerHTML = `<svg class="${cls}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">${ICONS[name]}</svg>`;
    return span;
}

const el = (tag, cls, text) => {
    const n = document.createElement(tag);
    if (cls) n.className = cls;
    if (text !== undefined) n.textContent = text;
    return n;
};

function pill(status) {
    const s = STATUS[status] ?? STATUS.unknown;
    const p = el('span', `inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-bold ring-1 ring-inset ${s.cls}`);
    p.append(icon(s.icon, 'size-3.5'), document.createTextNode(s.label));
    return p;
}

/** "mybrand" + ".co.in" with the extension in its colour. */
function domainName(r, cls, colour) {
    const p = el('p', `min-w-0 break-all font-display font-bold text-ink ${cls}`);
    const tld = r.tld ? `.${r.tld}` : '';
    p.append(document.createTextNode(tld ? r.domain.slice(0, -tld.length) : r.domain));
    if (tld) {
        const t = el('span', '', tld);
        t.style.color = colour;
        p.append(t);
    }
    return p;
}

/** "Buy now" (straight to checkout) + "Add to cart" side by side; they wrap on narrow phones. */
function cartButton(r, big = false) {
    const size = big ? 'px-6 py-3 text-base' : 'px-4 py-2 text-sm';
    const wrap = el('div', 'flex shrink-0 flex-wrap items-center gap-2');
    const buy = el('button', `btn-outline shrink-0 ${size}`);
    buy.type = 'button';
    buy.dataset.addDomain = r.domain;
    buy.dataset.buyNow = '';
    buy.append(icon('zap', big ? 'size-5' : 'size-4'), document.createTextNode('Buy now'));
    const btn = el('button', `btn-primary shrink-0 ${size}`);
    btn.type = 'button';
    btn.dataset.addDomain = r.domain;
    btn.append(icon('cart', big ? 'size-5' : 'size-4'), document.createTextNode('Add to cart'));
    wrap.dataset.cartActions = '';
    wrap.append(buy, btn);
    return wrap;
}

function transferLink(box, r, cls) {
    const url = box.closest('[data-transfer-url]')?.dataset.transferUrl;
    if (!url) return null;
    const a = el('a', cls);
    a.href = `${url}?domain=${encodeURIComponent(r.domain)}`;
    a.append(icon('swap', 'size-4'), document.createTextNode('Own it? Transfer'));
    return a;
}

/** An extension we do not sell, or a registry that stays silent: the sales team looks into it. */
function salesLink(box, r, cls) {
    const url = box.closest('[data-sales-url]')?.dataset.salesUrl;
    if (!url) return null;
    const a = el('a', cls, 'Contact our sales team');
    a.href = `${url}${encodeURIComponent(` ${r.domain}`)}`;
    a.target = '_blank';
    a.rel = 'noopener';
    return a;
}

/** The name can be the free domain of a yearly plan in the cart (the server decides the price). */
const isFree = (box, r) => (box.closest('[data-free-tlds]')?.dataset.freeTlds ?? '').split(' ').includes(r.tld);

function exactCard(box, r, code) {
    const available = r.status === 'available' && r.register;
    const card = el('div', `relative overflow-hidden p-5 sm:p-6 ${available ? 'bg-linear-to-br from-emerald-tint via-paper to-paper' : 'bg-linear-to-br from-cloud via-paper to-paper'}`);
    const strip = el('span', `absolute inset-x-0 top-0 h-1 ${available ? 'bg-emerald' : r.status === 'registered' ? 'bg-line-strong' : 'bg-amber'}`);
    strip.setAttribute('aria-hidden', 'true');
    card.append(strip);

    const row = el('div', 'flex flex-wrap items-center gap-x-6 gap-y-4');
    const left = el('div', 'min-w-0 basis-full sm:basis-0 sm:flex-1');
    const head = el('p', 'flex flex-wrap items-center gap-2 text-sm font-semibold');
    if (available) {
        head.className += ' text-emerald-strong';
        head.append(icon('sparkles', 'size-4'), document.createTextNode('Great news, it is available'));
    } else {
        head.append(pill(r.status));
        if (r.status === 'registered') head.append(el('span', 'text-ink-soft', 'Someone already owns this name'));
        if (r.status === 'unknown') head.append(el('span', 'text-ink-soft', 'The registry did not answer. Try again in a minute.'));
        if (r.status === 'unsupported') head.append(el('span', 'text-ink-soft', 'We do not offer this extension online. Please contact our sales team.'));
    }
    left.append(head, domainName(r, 'mt-2 text-2xl sm:text-3xl', 'var(--color-cobalt)'));
    row.append(left);

    if (available) {
        const price = el('div', 'text-left sm:text-right');
        const amount = el('p', 'price font-display text-3xl font-bold text-ink', formatMoney(r.register[code], code));
        amount.append(el('span', 'ml-1 text-base font-medium text-ink-soft', '/yr'));
        price.append(amount);
        if (isFree(box, r)) price.append(el('p', 'text-sm font-semibold text-emerald-strong', 'Free for the first year'));
        if (r.min_years > 1) price.append(el('p', 'text-sm font-semibold text-ink', `${r.min_years}-year minimum`));
        if (r.renew) price.append(el('p', 'text-sm text-ink-soft', `Renews at ${formatMoney(r.renew[code], code)}/yr`));
        row.append(price, cartButton(r, true));
    } else if (r.status === 'registered') {
        const link = transferLink(box, r, 'btn-outline shrink-0 gap-2 px-5 py-2.5');
        if (link) row.append(link);
    } else {
        const link = salesLink(box, r, 'btn-outline shrink-0 gap-2 px-5 py-2.5');
        if (link) row.append(link);
    }
    card.append(row);
    return card;
}

function altRow(box, r, i, code) {
    const colour = TLD_COLOURS[i % TLD_COLOURS.length];
    const available = r.status === 'available' && r.register;
    const li = el('li', `group flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-3.5 transition-colors ${available ? 'hover:bg-cloud' : 'bg-ice/40'}`);
    const chip = el('span', 'grid size-10 shrink-0 place-items-center rounded-lg text-xs font-bold text-paper');
    chip.style.background = available ? colour : 'var(--color-line-strong)';
    chip.textContent = r.tld ? `.${r.tld}`.slice(0, 4) : '?';
    chip.setAttribute('aria-hidden', 'true');

    const name = el('div', 'min-w-0 flex-1 basis-[11rem]');
    name.append(domainName(r, `text-lg ${available ? '' : 'opacity-70'}`, available ? colour : 'var(--color-ink-soft)'));
    name.append(pill(r.status));
    li.append(chip, name);

    if (available) {
        const price = el('div', 'text-right');
        const amount = el('p', 'price text-lg font-bold text-ink', formatMoney(r.register[code], code));
        amount.append(el('span', 'text-sm font-medium text-ink-soft', '/yr'));
        price.append(amount);
        if (isFree(box, r)) price.append(el('p', 'text-xs font-semibold text-emerald-strong', 'Free for the first year'));
        if (r.min_years > 1) price.append(el('p', 'text-xs font-semibold text-ink', `${r.min_years}-year minimum`));
        if (r.renew) price.append(el('p', 'text-xs text-ink-soft', `Renews ${formatMoney(r.renew[code], code)}`));
        li.append(price, cartButton(r));
    } else if (r.status === 'registered') {
        const link = transferLink(box, r, 'inline-flex items-center gap-1.5 text-sm font-semibold text-cobalt hover:underline');
        if (link) li.append(link);
    }
    return li;
}

function message(box, text, kind = 'info') {
    box.hidden = false;
    const p = el('p', `flex items-start gap-3 px-5 py-4 ${kind === 'error' ? 'text-danger' : 'text-ink-soft'}`);
    p.append(icon(kind === 'error' ? 'alert' : 'globe', 'mt-0.5 size-5'), el('span', '', text));
    box.replaceChildren(p);
}

function loading(box, q) {
    box.hidden = false;
    const wrap = el('div', 'p-5');
    const head = el('p', 'flex items-center gap-2 text-sm font-medium text-ink-soft');
    head.append(el('span', 'size-4 animate-spin rounded-full border-2 border-cobalt/25 border-t-cobalt'), document.createTextNode(`Checking ${q} across extensions…`));
    wrap.append(head);
    [0, 1, 2].forEach((i) => {
        const row = el('div', 'mt-4 flex items-center gap-4');
        row.append(el('span', 'size-10 shrink-0 animate-pulse rounded-lg bg-cloud'));
        const lines = el('div', 'flex-1');
        lines.append(el('span', `block h-4 animate-pulse rounded bg-cloud ${['w-1/2', 'w-2/5', 'w-1/3'][i]}`), el('span', 'mt-2 block h-3 w-20 animate-pulse rounded bg-cloud'));
        row.append(lines, el('span', 'hidden h-9 w-28 animate-pulse rounded-lg bg-cloud sm:block'));
        wrap.append(row);
    });
    box.replaceChildren(wrap);
}

function render(box, data) {
    const code = currentCurrency();
    const [exact, ...rest] = data.results;
    const frag = document.createDocumentFragment();
    if (exact) frag.append(exactCard(box, exact, code));

    if (rest.length) {
        const free = rest.filter((r) => r.status === 'available').length;
        const bar = el('div', 'flex flex-wrap items-center justify-between gap-2 border-y border-line-sky bg-cloud px-5 py-2.5 text-sm');
        bar.append(el('p', 'font-semibold text-ink', 'More extensions for this name'), el('p', 'text-ink-soft', `${free} of ${rest.length} available`));
        const list = el('ul', 'divide-y divide-line');
        // Available names first, keeping the catalogue order inside each group.
        [...rest].sort((a, b) => (b.status === 'available') - (a.status === 'available'))
            .forEach((r, i) => list.append(altRow(box, r, i, code)));
        frag.append(bar, list);
    }
    box.hidden = false;
    box.replaceChildren(frag);
}

async function addDomain(btn) {
    const token = document.querySelector('meta[name="csrf-token"]')?.content;
    const buyNow = 'buyNow' in btn.dataset;
    btn.disabled = true;
    btn.textContent = buyNow ? 'Going to checkout…' : 'Adding…';
    try {
        const res = await fetch(btn.closest('[data-cart-endpoint]')?.dataset.cartEndpoint ?? '/cart/add', {
            method: 'POST',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
            body: JSON.stringify({ type: 'domain', domain: btn.dataset.addDomain, action: 'register' }),
        });
        const data = await res.json();
        if (res.status === 422) { // registered meanwhile: say so, there is nothing to try again
            (btn.closest('[data-cart-actions]') ?? btn).replaceWith(el('p', 'max-w-sm text-sm font-medium text-danger', data.message));
            return;
        }
        if (!res.ok) throw new Error(data.message);
        if (buyNow && data.checkout_url) {
            window.location.assign(data.checkout_url);
            return;
        }
        document.querySelectorAll('[data-cart-count]').forEach((c) => { c.textContent = data.count; c.hidden = false; });
        const link = el('a', 'btn-outline shrink-0 gap-2 px-4 py-2 text-sm');
        link.append(icon('check', 'size-4 text-emerald-strong'), document.createTextNode('In cart: view'));
        link.href = data.cart_url;
        (btn.closest('[data-cart-actions]') ?? btn).replaceWith(link);
    } catch {
        btn.disabled = false;
        btn.textContent = 'Try again';
    }
}

export function initDomainSearch() {
    document.querySelectorAll('[data-domain-search]').forEach((form) => {
        const box = document.getElementById(form.dataset.results);
        const input = form.querySelector('input[name="domain"]');
        let last = null;

        const run = async () => {
            const q = input.value.trim();
            if (!q) return message(box, 'Type a name to search, like mybrand or mybrand.in.');
            box.setAttribute('aria-busy', 'true');
            loading(box, q);
            try {
                const res = await fetch(`${form.dataset.endpoint}?domain=${encodeURIComponent(q)}`, { headers: { Accept: 'application/json' } });
                const data = await res.json();
                if (!res.ok) throw new Error(data.message);
                last = data;
                render(box, data);
            } catch (err) {
                message(box, err.message || "We couldn't check availability right now. Try again in a minute.", 'error');
            } finally {
                box.removeAttribute('aria-busy');
            }
        };

        form.addEventListener('submit', (e) => { e.preventDefault(); run(); });
        form.querySelectorAll('[data-tld-chip]').forEach((chip) => chip.addEventListener('click', () => {
            const base = input.value.trim().split('.')[0];
            input.value = base ? `${base}.${chip.dataset.tldChip}` : '';
            input.focus();
            if (base) run();
        }));
        window.addEventListener('currency:change', () => last && render(box, last));
        if (input.value.trim() && form.hasAttribute('data-autorun')) run();
    });

    document.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-add-domain]');
        if (btn) addDomain(btn);
    });
}
