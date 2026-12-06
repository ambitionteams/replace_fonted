import { formatMoney, currentCurrency } from './currency';

/**
 * Live domain search (RDAP via GET /domains/check).
 *   form[data-domain-search][data-endpoint][data-results=ID]  input[name=domain]
 *   #ID  results container (hidden until first search)
 * Without JS the form submits to /domains?domain=..., which auto-runs the search there.
 */
const STATUS = {
    available: { label: 'Available', cls: 'bg-emerald-tint text-emerald-strong' },
    registered: { label: 'Taken', cls: 'bg-ice text-ink-soft' },
    unknown: { label: "Couldn't check", cls: 'bg-ice text-ink-soft' },
    unsupported: { label: 'Not offered yet', cls: 'bg-ice text-ink-soft' },
};

const el = (tag, cls, text) => {
    const n = document.createElement(tag);
    if (cls) n.className = cls;
    if (text !== undefined) n.textContent = text;
    return n;
};

function message(box, text) {
    box.hidden = false;
    box.replaceChildren(el('p', 'px-5 py-4 text-ink-soft', text));
}

function render(box, data) {
    const code = currentCurrency();
    const list = el('ul', 'divide-y divide-line');
    data.results.forEach((r) => {
        const li = el('li', 'flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-4');
        const name = el('div', 'min-w-0 flex-1');
        name.append(el('p', 'truncate font-display text-lg font-semibold text-ink', r.domain));
        const s = STATUS[r.status] ?? STATUS.unknown;
        name.append(el('span', `mt-1 inline-block rounded-md px-2 py-0.5 text-xs font-bold ${s.cls}`, s.label));
        li.append(name);

        if (r.status === 'available' && r.register) {
            const price = el('div', 'text-right');
            price.append(el('p', 'price text-lg font-bold text-ink', `${formatMoney(r.register[code], code)}/yr`));
            if (r.renew) price.append(el('p', 'text-xs text-ink-soft', `Renews at ${formatMoney(r.renew[code], code)}/yr`));
            const btn = el('button', 'btn-primary px-4 py-2 text-sm', 'Add to cart');
            btn.type = 'button';
            btn.dataset.addDomain = r.domain;
            li.append(price, btn);
        }
        list.append(li);
    });
    box.hidden = false;
    box.replaceChildren(list);
}

async function addDomain(btn) {
    const token = document.querySelector('meta[name="csrf-token"]')?.content;
    btn.disabled = true;
    btn.textContent = 'Adding…';
    try {
        const res = await fetch(btn.closest('[data-cart-endpoint]')?.dataset.cartEndpoint ?? '/cart/add', {
            method: 'POST',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
            body: JSON.stringify({ type: 'domain', domain: btn.dataset.addDomain, action: 'register' }),
        });
        const data = await res.json();
        if (!res.ok) throw new Error(data.message);
        document.querySelectorAll('[data-cart-count]').forEach((c) => { c.textContent = data.count; c.hidden = false; });
        const link = el('a', 'btn-outline px-4 py-2 text-sm', 'In cart: view');
        link.href = data.cart_url;
        btn.replaceWith(link);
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
            message(box, `Checking ${q}…`);
            try {
                const res = await fetch(`${form.dataset.endpoint}?domain=${encodeURIComponent(q)}`, { headers: { Accept: 'application/json' } });
                const data = await res.json();
                if (!res.ok) throw new Error(data.message);
                last = data;
                render(box, data);
            } catch (err) {
                message(box, err.message || "We couldn't check availability right now. Try again in a minute.");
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
