/**
 * Small progressive-enhancement behaviours shared by the illustrations and mockups.
 * Every block works (shows sensible static content) without JS.
 *
 *  details[data-specs-sync]         plan-card spec drawers in one [data-cycle-scope] open/close together
 *  [data-tabs]                      role=tablist buttons [data-tab=ID] + panels [data-tab-panel=ID]
 *  [data-speed-model]               checkboxes [data-saves=ms] reduce [data-baseline=ms]; writes [data-speed-*]
 *  [data-ticker] [data-ticker-tld]  TLD ticker: fills the domain search named by data-ticker and runs it
 *  [data-purge]                     "Purge all" demo button: shows the sibling [data-purge-done] message
 *  [data-play]                      plays a [data-play-target] progress bar once (installer demo)
 *  [data-country]                   billing country select: shows [data-for-country="IN"] or "other" fields
 *  [data-print]                     prints the page (invoice "Print / save as PDF")
 *  [data-confirm]                   asks before submitting a form (close ticket, upgrade)
 *  [data-confirm-click] on a button asks before that button submits its form (terminate)
 *  [data-autosubmit]                submits its form on change (auto-renew switch)
 *  [data-razorpay]                  opens Razorpay Checkout with the JSON options in the attribute
 */
const reduceMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

function initSpecsSync() {
    let syncing = false;
    document.addEventListener('toggle', (e) => {
        const d = e.target;
        if (syncing || !(d instanceof HTMLDetailsElement) || !d.matches('[data-specs-sync]')) return;
        const scope = d.closest('[data-cycle-scope]') ?? document;
        syncing = true;
        scope.querySelectorAll('details[data-specs-sync]').forEach((o) => { if (o !== d) o.open = d.open; });
        syncing = false;
    }, true);
}

function initTabs() {
    document.querySelectorAll('[data-tabs]').forEach((root) => {
        const tabs = [...root.querySelectorAll('[data-tab]')];
        const panels = [...root.querySelectorAll('[data-tab-panel]')];
        const select = (tab, focus = false) => {
            tabs.forEach((t) => {
                const on = t === tab;
                t.setAttribute('aria-selected', String(on));
                t.tabIndex = on ? 0 : -1;
            });
            panels.forEach((p) => { p.hidden = p.dataset.tabPanel !== tab.dataset.tab; });
            if (focus) tab.focus();
        };
        tabs.forEach((t, i) => {
            t.addEventListener('click', () => select(t));
            t.addEventListener('keydown', (e) => {
                const step = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 }[e.key];
                if (step) { e.preventDefault(); select(tabs[(i + step + tabs.length) % tabs.length], true); }
                if (e.key === 'Home') { e.preventDefault(); select(tabs[0], true); }
                if (e.key === 'End') { e.preventDefault(); select(tabs[tabs.length - 1], true); }
            });
        });
        select(tabs.find((t) => t.getAttribute('aria-selected') === 'true') ?? tabs[0]);
    });
}

function animateNumber(node, to, suffix = '') {
    const from = Number(node.dataset.value ?? to);
    node.dataset.value = to;
    if (reduceMotion() || from === to) { node.textContent = `${Math.round(to).toLocaleString('en-IN')}${suffix}`; return; }
    const start = performance.now();
    const step = (now) => {
        const k = Math.min(1, (now - start) / 450);
        const v = from + (to - from) * (1 - (1 - k) ** 3);
        node.textContent = `${Math.round(v).toLocaleString('en-IN')}${suffix}`;
        if (k < 1) requestAnimationFrame(step);
    };
    requestAnimationFrame(step);
}

function initSpeedModels() {
    document.querySelectorAll('[data-speed-model]').forEach((root) => {
        const baseline = Number(root.dataset.baseline);
        const floor = Number(root.dataset.floor ?? 40);
        const inputs = [...root.querySelectorAll('input[data-saves]')];
        const update = () => {
            const ms = Math.max(floor, inputs.reduce((t, i) => t - (i.checked ? Number(i.dataset.saves) : 0), baseline));
            root.querySelectorAll('[data-speed-ms]').forEach((n) => animateNumber(n, ms, ' ms'));
            root.querySelectorAll('[data-speed-x]').forEach((n) => { n.textContent = `${(baseline / ms).toFixed(1)}x`; });
            root.querySelectorAll('[data-speed-bar]').forEach((n) => { n.style.setProperty('--w', `${Math.max(3, (ms / baseline) * 100)}%`); });
            root.querySelectorAll('[data-speed-grade]').forEach((n) => {
                const [label, cls] = ms <= 200 ? ['Fast', 'good'] : ms <= 500 ? ['Needs work', 'warn'] : ['Slow', 'bad'];
                n.textContent = label;
                n.dataset.grade = cls;
            });
        };
        inputs.forEach((i) => i.addEventListener('change', update));
        update();
    });
}

function initTicker() {
    document.querySelectorAll('[data-ticker]').forEach((root) => {
        const form = document.getElementById(`${root.dataset.ticker}-input`)?.closest('form');
        root.addEventListener('click', (e) => {
            const btn = e.target.closest('[data-ticker-tld]');
            if (!btn || !form) return;
            const input = form.querySelector('input[name="domain"]');
            const base = input.value.trim().split('.')[0];
            input.value = `${base || ''}${base ? '.' : ''}${btn.dataset.tickerTld}`;
            if (base) form.requestSubmit(); else { input.value = ''; input.placeholder = `yourname.${btn.dataset.tickerTld}`; }
            input.focus({ preventScroll: false });
            input.scrollIntoView({ block: 'center', behavior: reduceMotion() ? 'auto' : 'smooth' });
        });
    });
}

function initDemos() {
    document.addEventListener('click', (e) => {
        const purge = e.target.closest('[data-purge]');
        if (purge) {
            const done = purge.parentElement.querySelector('[data-purge-done]');
            if (done) { done.hidden = false; setTimeout(() => { done.hidden = true; }, 2600); }
        }
        const play = e.target.closest('[data-play]');
        if (play) {
            const root = play.closest('[data-play-root]');
            const bar = root?.querySelector('[data-play-target]');
            const status = root?.querySelector('[data-play-status]');
            if (!bar) return;
            play.disabled = true;
            bar.style.setProperty('--w', '0%');
            let pct = 0;
            const steps = (status?.dataset.steps ?? '').split('|');
            const tick = () => {
                pct = Math.min(100, pct + (reduceMotion() ? 100 : 4));
                bar.style.setProperty('--w', `${pct}%`);
                if (status && steps.length) status.textContent = steps[Math.min(steps.length - 1, Math.floor((pct / 100) * steps.length))];
                if (pct < 100) setTimeout(tick, 70); else play.disabled = false;
            };
            tick();
        }
    });
}

function initForms() {
    document.querySelectorAll('[data-country]').forEach((select) => {
        const form = select.closest('form');
        const sync = () => {
            const india = select.value === 'IN';
            form.querySelectorAll('[data-for-country]').forEach((el) => {
                const show = (el.dataset.forCountry === 'IN') === india;
                el.hidden = !show;
                el.querySelectorAll('input, select').forEach((c) => { c.disabled = !show; });
            });
        };
        select.addEventListener('change', sync);
        sync();
    });

    document.addEventListener('click', (e) => {
        if (e.target.closest('[data-print]')) window.print();
    });
    document.addEventListener('submit', (e) => {
        // A form-level question, or one on the button that submitted it (data-confirm-click).
        const msg = e.submitter?.dataset.confirmClick ?? e.target.closest('[data-confirm]')?.dataset.confirm;
        if (msg && !window.confirm(msg)) e.preventDefault();
    });
    document.addEventListener('change', (e) => {
        if (e.target.matches('[data-autosubmit]')) e.target.form?.requestSubmit();
    });
}

/** Razorpay Standard Checkout. The verified callback form is posted by the handler. */
function initRazorpay() {
    const root = document.querySelector('[data-razorpay]');
    if (!root) return;
    const options = JSON.parse(root.dataset.razorpay);
    const form = document.querySelector(root.dataset.callbackForm);
    const open = () => {
        if (!window.Razorpay) return;
        const rzp = new window.Razorpay({
            ...options,
            handler: (r) => {
                ['razorpay_payment_id', 'razorpay_order_id', 'razorpay_signature'].forEach((k) => { form.elements[k].value = r[k]; });
                form.submit();
            },
        });
        rzp.open();
    };
    root.querySelector('[data-razorpay-open]')?.addEventListener('click', open);
    // The SDK loads in parallel with this module: open the window as soon as it is ready (about 10 s at most).
    let tries = 0;
    const wait = () => { if (window.Razorpay) open(); else if (tries++ < 40) setTimeout(wait, 250); };
    wait();
}

export function initUi() {
    initForms();
    initRazorpay();
    initSpecsSync();
    initTabs();
    initSpeedModels();
    initTicker();
    initDemos();
}
