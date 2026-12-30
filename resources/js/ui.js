/**
 * Small progressive-enhancement behaviours shared by the illustrations and mockups.
 * Every block works (shows sensible static content) without JS.
 *
 *  details[data-specs-sync]         plan-card spec drawers in one [data-cycle-scope] open/close together
 *  [data-tabs]                      role=tablist buttons [data-tab=ID] + panels [data-tab-panel=ID] ([data-tabs-hash]: follows #ID)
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
 *  [data-zone-editor]               DNS zone editor: type chips + search filter rows, type-aware record forms,
 *                                   [data-open-on-load] popovers reopen after a validation error
 *  URL #anchor                      re-applied once fonts and images settle, so the sticky header never covers it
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
        // x-ui.tabs hash: open the tab named in the URL hash and keep the hash in step (deep links like #wallet).
        const useHash = root.hasAttribute('data-tabs-hash');
        let userAction = false;
        const select = (tab, focus = false) => {
            tabs.forEach((t) => {
                const on = t === tab;
                t.setAttribute('aria-selected', String(on));
                t.tabIndex = on ? 0 : -1;
            });
            panels.forEach((p) => { p.hidden = p.dataset.tabPanel !== tab.dataset.tab; });
            if (focus) tab.focus();
            if (useHash && userAction) history.replaceState(null, '', `#${tab.dataset.tab}`);
        };
        tabs.forEach((t, i) => {
            t.addEventListener('click', () => { userAction = true; select(t); });
            t.addEventListener('keydown', (e) => {
                const step = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 }[e.key];
                userAction = true;
                if (step) { e.preventDefault(); select(tabs[(i + step + tabs.length) % tabs.length], true); }
                if (e.key === 'Home') { e.preventDefault(); select(tabs[0], true); }
                if (e.key === 'End') { e.preventDefault(); select(tabs[tabs.length - 1], true); }
            });
        });
        const fromHash = useHash && location.hash ? tabs.find((t) => `#${t.dataset.tab}` === location.hash) : null;
        select(fromHash ?? tabs.find((t) => t.getAttribute('aria-selected') === 'true') ?? tabs[0]);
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

/** Indian address: the city list follows the state (or type your own), and the PIN code is checked against the state. */
function initIndianAddress() {
    document.querySelectorAll('[data-india-address]').forEach((el) => {
        const { cities, pins, states } = JSON.parse(el.textContent);
        const form = el.closest('form');
        const country = form.querySelector('[data-country]');
        const state = form.querySelector('[name=state]');
        const input = form.querySelector('[name=city]');
        const pin = form.querySelector('[data-pin]');
        const pickBox = form.querySelector('[data-city-pick]');
        const pick = pickBox.querySelector('select');
        const typeBox = form.querySelector('[data-city-type]');
        const OTHER = '__other';
        const listed = () => (country.value === 'IN' ? cities[state.value] ?? [] : []);

        // A server-side error on the city must stay visible when the text box is hidden.
        const cityError = typeBox.querySelector('#f-city-error');
        if (cityError) typeBox.parentElement.append(cityError);

        const fill = () => {
            const list = listed();
            pickBox.hidden = list.length === 0;
            const own = input.value.trim();
            const match = list.find((c) => c.toLowerCase() === own.toLowerCase());
            pick.replaceChildren(new Option('Choose your city', ''), ...list.map((c) => new Option(c, c)), new Option('My city is not in this list', OTHER));
            pick.value = match ?? (own ? OTHER : '');
            typeBox.hidden = list.length > 0 && pick.value !== OTHER;
        };
        pick.addEventListener('change', () => {
            input.value = pick.value === OTHER ? '' : pick.value;
            typeBox.hidden = pick.value !== OTHER;
            if (pick.value === OTHER) input.focus();
        });

        const note = document.createElement('p');
        note.className = 'field-error';
        note.hidden = true;
        note.setAttribute('role', 'status');
        pin.closest('[data-slot=field]').append(note);
        const serverError = pin.closest('[data-slot=field]').querySelector('#f-postcode-error');
        const recheck = () => { serverError?.remove(); check(); }; // the server's message is about the old values
        const check = () => {
            const code = pin.value.replace(/\s/g, '');
            const ok = country.value !== 'IN' || !state.value || state.value === '97' || !/^[1-8]\d{5}$/.test(code);
            const allowed = pins[code.slice(0, 2)] ?? [];
            note.hidden = ok || allowed.includes(state.value);
            if (note.hidden) return;
            note.textContent = allowed.length
                ? `This PIN code is in ${allowed.slice(0, 3).map((c) => states[c]).join(' or ')}, not ${states[state.value]}.`
                : 'This PIN code does not exist. Check the number.';
        };
        state.addEventListener('change', () => { input.value = ''; fill(); recheck(); });
        country.addEventListener('change', () => { fill(); recheck(); });
        pin.addEventListener('input', recheck);
        fill();
        check();
    });
}

/** The eye in a password box (x-password-reveal). The box is a password box again before the form is sent. */
function initPasswordReveal() {
    document.querySelectorAll('[data-reveal]').forEach((button) => {
        const input = document.getElementById(button.dataset.reveal);
        if (!input) return;
        const set = (show) => {
            input.type = show ? 'text' : 'password';
            button.setAttribute('aria-pressed', String(show));
            button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        };
        button.addEventListener('click', () => set(input.type === 'password'));
        input.form?.addEventListener('submit', () => set(false));
    });
}

/** Password rules: each one turns from a cross to a tick as the person types (x-password-checklist). The server checks the same rules. */
function initPasswordChecklists() {
    document.querySelectorAll('[data-password-checklist]').forEach((list) => {
        const input = document.getElementById(list.dataset.passwordChecklist);
        if (!input) return;
        const tests = {
            letter: (v) => /\p{L}/u.test(v),
            number: (v) => /\p{N}/u.test(v),
            symbol: (v) => /[\p{Z}\p{S}\p{P}]/u.test(v),
            length: (v) => [...v].length >= Number(list.dataset.min),
        };
        const sync = () => list.querySelectorAll('[data-rule]').forEach((row) => {
            const ok = tests[row.dataset.rule](input.value);
            row.toggleAttribute('data-ok', ok);
            row.querySelector('[data-rule-state]').textContent = ok ? ', done' : ', not yet';
        });
        input.addEventListener('input', sync);
        input.addEventListener('change', sync); // password managers
        sync();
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

/**
 * Puts text on the clipboard. The clipboard API exists only on https and may be refused by the browser, so a hidden text box
 * and the old copy command stand in for it. The box sits inside an open dialog, because a modal keeps the focus.
 */
async function copyText(text, near) {
    try {
        await navigator.clipboard.writeText(text);
        return true;
    } catch { /* not available or refused: the old way below */ }
    const box = document.createElement('textarea');
    box.value = text;
    box.readOnly = true;
    box.style.cssText = 'position:fixed;top:0;left:0;width:1px;height:1px;padding:0;border:0;opacity:0;font-size:16px';
    (near.closest('dialog') ?? document.body).append(box);
    box.focus({ preventScroll: true });
    box.select();
    box.setSelectionRange(0, text.length);
    let ok = false;
    try { ok = document.execCommand('copy'); } catch { /* ok stays false */ }
    box.remove();
    near.focus({ preventScroll: true });
    return ok;
}

/** [data-copy="text"] buttons start hidden (the value stays selectable without JS) and copy to the clipboard. */
function initCopy() {
    document.querySelectorAll('[data-copy]').forEach((btn) => {
        btn.hidden = false;
        const label = btn.querySelector('[data-copy-label]');
        const idle = label?.textContent.trim() ?? '';
        if (label) label.textContent = idle;
        let timer;
        btn.addEventListener('click', async () => {
            const ok = await copyText(btn.dataset.copy, btn);
            btn.toggleAttribute('data-copied', ok);
            if (label) label.textContent = ok ? 'Copied' : 'Not copied';
            clearTimeout(timer);
            timer = setTimeout(() => { if (label) label.textContent = idle; btn.removeAttribute('data-copied'); }, 1800);
        });
    });
}

/**
 * VPS telemetry: [data-vps-status="/dashboard/vps/1/status"] polls the JSON while the tab is visible and updates
 * [data-vps-meter], [data-vps-field] and the [data-vps-state] pill. Without JS the server-rendered values stay.
 */
const VPS_STATES = {
    running: ['Running', 'pill-good'], stopped: ['Stopped', 'pill-muted'],
    suspended: ['Suspended', 'pill-bad'], unknown: ['Status unknown', 'pill-warn'],
};

function initVpsStatus() {
    const panel = document.querySelector('[data-vps-status]');
    if (!panel) return;
    const every = Math.max(5, Number(panel.dataset.poll) || 15) * 1000;
    const get = (obj, path) => path.split('.').reduce((o, k) => (o == null ? o : o[k]), obj);

    const apply = (d) => {
        document.querySelectorAll('[data-vps-state]').forEach((pill) => {
            const [text, cls] = VPS_STATES[d.state] ?? VPS_STATES.unknown;
            pill.className = cls;
            pill.innerHTML = `<span class="pill-dot"></span>${text}`;
        });
        document.querySelectorAll('[data-vps-field]').forEach((el) => {
            const v = get(d, el.dataset.vpsField);
            el.textContent = v == null || v === '' ? '–' : `${v}${el.dataset.suffix ?? ''}`;
        });
        document.querySelectorAll('[data-vps-meter]').forEach((m) => {
            const pct = get(d, `${m.dataset.vpsMeter}.percent`) ?? (m.dataset.vpsMeter === 'cpu' ? get(d, 'cpu.percent') : null);
            const bar = m.querySelector('span');
            const value = pct == null ? 0 : pct;
            bar.style.width = `${value}%`;
            m.setAttribute('aria-valuenow', String(value));
            m.dataset.level = value >= 90 ? 'bad' : value >= 75 ? 'warn' : 'ok';
        });
        const stamp = document.querySelector('[data-vps-updated]');
        if (stamp) stamp.textContent = `Updated ${new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' })}`;
    };

    const tick = () => {
        if (document.hidden) return;
        fetch(panel.dataset.vpsStatus, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then((r) => (r.ok ? r.json() : null)).then((d) => d && apply(d)).catch(() => {});
    };
    setInterval(tick, every);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) tick(); });
}

/** DNS zone editor: filter chips, search, and type-aware hints in the add/edit record dialogs. */
function initZoneEditor() {
    document.querySelectorAll('[popover][data-open-on-load]').forEach((p) => p.showPopover?.());
    document.querySelectorAll('[data-zone-editor]').forEach((root) => {
        const rows = [...root.querySelectorAll('[data-zone-row]')];
        const chips = [...root.querySelectorAll('[data-zone-type]')];
        const search = root.querySelector('[data-zone-search]');
        const empty = root.querySelector('[data-zone-empty]');
        let type = '';
        const apply = () => {
            const q = (search?.value ?? '').trim().toLowerCase();
            let shown = 0;
            rows.forEach((r) => {
                const ok = (!type || r.dataset.type === type) && (!q || r.dataset.search.includes(q));
                r.hidden = !ok;
                shown += ok;
            });
            if (empty) empty.hidden = shown > 0 || rows.length === 0;
        };
        chips.forEach((c) => c.addEventListener('click', () => {
            type = c.dataset.zoneType;
            chips.forEach((x) => x.setAttribute('aria-pressed', String(x === c)));
            apply();
        }));
        search?.addEventListener('input', apply);

        const hints = JSON.parse(root.querySelector('[data-dns-hints]')?.textContent || '{}');
        root.querySelectorAll('[data-dns-form]').forEach((form) => {
            const select = form.querySelector('[data-dns-type]');
            const sync = () => {
                const t = select.value;
                const [example, hint] = hints[t] ?? ['', ''];
                const content = form.querySelector('[data-dns-content]');
                if (content) content.placeholder = example;
                const help = form.querySelector('[data-dns-hint]');
                if (help) help.textContent = hint;
                const prio = form.querySelector('[data-dns-priority]');
                if (prio) prio.hidden = !['MX', 'SRV'].includes(t);
                const proxy = form.querySelector('[data-dns-proxy]');
                if (proxy) proxy.hidden = !['A', 'AAAA', 'CNAME'].includes(t);
            };
            select?.addEventListener('change', sync);
        });
    });
}

/* Plan carousels (components/product/plans carousel): arrows scroll one card, counter shows "01–04 / 10", keys work. */
function initCarousels() {
    document.querySelectorAll('[data-carousel]').forEach((root) => {
        const track = root.querySelector('[data-carousel-track]');
        const prev = root.querySelector('[data-carousel-prev]');
        const next = root.querySelector('[data-carousel-next]');
        const pos = root.querySelector('[data-carousel-pos]');
        if (!track) return;
        const cards = [...track.children];
        const pad = (n) => String(n).padStart(2, '0');
        const step = () => (cards[0]?.offsetWidth ?? 300) + parseFloat(getComputedStyle(track).columnGap || '24');
        const update = () => {
            const max = track.scrollWidth - track.clientWidth;
            if (prev) prev.disabled = track.scrollLeft < 8;
            if (next) next.disabled = track.scrollLeft >= max - 8;
            if (pos && cards.length) {
                const first = Math.min(cards.length - 1, Math.round(track.scrollLeft / step()));
                const shown = Math.max(1, Math.floor((track.clientWidth + 8) / step()));
                pos.textContent = `${pad(first + 1)}–${pad(Math.min(cards.length, first + shown))} / ${pad(cards.length)}`;
            }
        };
        const go = (dir) => track.scrollBy({ left: dir * step(), behavior: reduceMotion() ? 'auto' : 'smooth' });
        prev?.addEventListener('click', () => go(-1));
        next?.addEventListener('click', () => go(1));
        track.addEventListener('keydown', (e) => {
            if (e.target !== track) return;
            if (e.key === 'ArrowRight') { e.preventDefault(); go(1); }
            if (e.key === 'ArrowLeft') { e.preventDefault(); go(-1); }
        });
        track.addEventListener('scroll', update, { passive: true });
        window.addEventListener('resize', update);
        update();
    });
}

/**
 * The browser jumps to a #anchor before web fonts and images finish loading; content above can then grow and push
 * the target under the sticky header. Jump again once everything has settled (scroll-margin applies), unless the
 * visitor has already scrolled themselves.
 */
function initAnchorSettle() {
    // Website pages (body[data-clean-url]): the jump works, the address bar keeps no # part (owner 2026-12-26).
    const clean = () => {
        if (document.body.hasAttribute('data-clean-url') && location.hash) {
            history.replaceState(history.state, '', location.pathname + location.search);
        }
    };
    window.addEventListener('hashchange', clean);
    const id = decodeURIComponent(location.hash.slice(1));
    if (!id) return;
    let userScrolled = false;
    const mark = () => { userScrolled = true; };
    ['wheel', 'touchmove', 'keydown'].forEach((t) => window.addEventListener(t, mark, { once: true, passive: true }));
    const settle = () => {
        const el = document.getElementById(id);
        if (el && !userScrolled) el.scrollIntoView({ block: 'start' });
        clean();
    };
    const fonts = document.fonts?.ready ?? Promise.resolve();
    window.addEventListener('load', () => fonts.then(settle), { once: true });
}

/* Transfers: tell the client at once whether the email is a registered account (POST, answer is found + message). */
function initTransferLookup() {
    document.querySelectorAll('[data-transfer-lookup]').forEach((input) => {
        const out = document.getElementById(input.dataset.transferLookup);
        const url = input.dataset.lookupUrl;
        if (!out || !url) return;
        let timer;
        let last = '';
        const check = async () => {
            const email = input.value.trim();
            if (email === last) return;
            last = email;
            if (!/^\S+@\S+\.\S+$/.test(email)) { out.hidden = true; return; }
            try {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json', Accept: 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                    },
                    body: JSON.stringify({ email }),
                });
                if (!res.ok || input.value.trim() !== email) return;
                const data = await res.json();
                out.textContent = data.message;
                out.className = `text-sm font-medium ${data.found ? 'text-emerald-strong' : 'text-danger'}`;
                out.hidden = false;
            } catch { /* the server checks again on submit */ }
        };
        input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(check, 600); });
        input.addEventListener('change', check);
    });
}

/**
 * Web console for a server managed over SSH: [data-server-terminal] posts each command (JSON) to the form's action and
 * prints the output. A plain cd moves the working folder (kept in the hidden cwd field). Up/Down walk the history.
 */
function initServerTerminal() {
    document.querySelectorAll('[data-server-terminal]').forEach((root) => {
        const form = root.querySelector('[data-term-form]');
        const out = root.querySelector('[data-term-output]');
        const input = form.querySelector('input[name=command]');
        const cwdField = form.querySelector('input[name=cwd]');
        const promptEl = root.querySelector('[data-term-prompt]');
        const mark = promptEl.textContent.trim().slice(-1);
        const history = [];
        let at = 0;
        const line = (text, cls = '') => {
            const el = document.createElement('div');
            if (cls) el.className = cls;
            el.textContent = text;
            out.append(el);
            out.scrollTop = out.scrollHeight;
        };
        const setPrompt = (cwd) => { promptEl.textContent = `${root.dataset.prompt}:${cwd}${mark}`; };
        input.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowUp' && at > 0) { at -= 1; input.value = history[at]; e.preventDefault(); }
            if (e.key === 'ArrowDown') { at = Math.min(history.length, at + 1); input.value = history[at] ?? ''; e.preventDefault(); }
        });
        form.addEventListener('submit', (e) => {
            e.preventDefault();
            const command = input.value.trim();
            if (!command || form.dataset.busy) return;
            if (command === 'clear') { out.textContent = ''; input.value = ''; return; }
            history.push(command); at = history.length;
            line(`${promptEl.textContent} ${command}`, 'font-semibold text-cobalt');
            input.value = '';
            form.dataset.busy = '1';
            input.disabled = true;
            const wait = document.createElement('div');
            wait.className = 'text-ink-soft';
            wait.textContent = 'Running…';
            out.append(wait);
            fetch(form.action, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '' },
                body: JSON.stringify({ command, cwd: cwdField.value }),
            }).then(async (r) => {
                wait.remove();
                if (r.status === 429) return line('Too many commands in a minute. Wait a moment and try again.', 'text-danger');
                const d = r.ok ? await r.json() : null;
                if (!d) return line('The command could not be sent. Reload the page and try again.', 'text-danger');
                if (d.output) line(d.output, d.ok ? '' : 'text-danger');
                if (d.ok && d.exit) line(`[exit code ${d.exit}]`, 'text-amber-strong');
                cwdField.value = d.cwd || '~';
                setPrompt(cwdField.value);
            }).catch(() => { wait.remove(); line('No connection. Check your internet and try again.', 'text-danger'); })
                .finally(() => { delete form.dataset.busy; input.disabled = false; input.focus(); });
        });
    });
}

/**
 * Admin plan page, Set-up tab (admin/pricing/edit): Manual / Automatic shows the automatic fields; the server list follows
 * the panel, and the package list follows the server (packages read by Servers > Load packages, in data-packages).
 */
function initPlanSetup() {
    document.querySelectorAll('form[data-plan-setup]').forEach((form) => {
        const auto = form.querySelector('[data-setup-auto]');
        const moduleField = form.querySelector('[data-setup-module]');
        const server = form.querySelector('[data-setup-server]');
        const pkg = form.querySelector('[data-setup-package]');
        let byServer = {};
        try { byServer = JSON.parse(form.dataset.packages || '{}'); } catch { byServer = {}; }

        const syncMode = () => {
            const checked = form.querySelector('[data-setup-mode]:checked');
            if (auto && checked) auto.hidden = checked.value !== 'auto';
        };
        form.querySelectorAll('[data-setup-mode]').forEach((r) => r.addEventListener('change', syncMode));

        const syncServers = () => {
            if (!server || !moduleField) return;
            const mod = moduleField.value;
            server.querySelectorAll('option[data-module]').forEach((o) => {
                const fits = o.dataset.module === mod;
                o.hidden = !fits;
                o.disabled = !fits;
            });
            if (server.selectedOptions[0]?.disabled) server.value = '';
        };

        const syncPackages = () => {
            if (!pkg) return;
            const mod = moduleField?.value;
            const sid = server?.value;
            const names = new Set();
            Object.entries(byServer).forEach(([id, info]) => {
                if ((sid && id === sid) || (!sid && info.module === mod)) (info.packages || []).forEach((n) => names.add(n));
            });
            const current = pkg.value || pkg.dataset.current || '';
            const sorted = [...names].sort((a, b) => a.localeCompare(b, undefined, { numeric: true, sensitivity: 'base' }));
            pkg.replaceChildren(new Option(sorted.length ? 'Choose a package' : 'No packages loaded for this server yet', ''));
            if (current && !names.has(current)) pkg.add(new Option(`${current} (not found on the server)`, current));
            sorted.forEach((n) => pkg.add(new Option(n, n)));
            pkg.value = current;
            form.querySelectorAll('[data-setup-load] [data-server]').forEach((b) => {
                b.hidden = b.dataset.module !== mod || (sid && b.dataset.server !== sid);
            });
        };
        pkg?.addEventListener('change', () => { pkg.dataset.current = pkg.value; });

        moduleField?.addEventListener('change', () => { syncServers(); syncPackages(); });
        server?.addEventListener('change', syncPackages);
        syncMode();
    });
}

/**
 * Admin servers list: when the page opens, each active server's row asks its panel for fresh account counts and
 * nameservers (all rows at once, in the background). The page shows the saved figures straight away and swaps in the
 * new ones as each server answers; a slow or failing server never holds up the others.
 */
function initServerLive() {
    const rows = document.querySelectorAll('tr[data-server-live]');
    if (!rows.length) return;
    const token = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

    rows.forEach((row) => {
        const accounts = row.querySelector('[data-live-cell="accounts"]');
        const host = row.querySelector('[data-live-cell="host"]');
        if (!accounts) return;
        const note = document.createElement('span');
        note.className = 'mt-1 flex items-center gap-1.5 text-xs text-ink-soft';
        note.innerHTML = '<span class="size-3 animate-spin rounded-full border-2 border-line-strong border-t-cobalt motion-reduce:animate-none" aria-hidden="true"></span>Refreshing from the panel…';
        accounts.appendChild(note);
        row.setAttribute('aria-busy', 'true');

        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), 75000);
        fetch(row.dataset.serverLive, {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            signal: controller.signal,
        })
            .then((r) => (r.ok ? r.json() : Promise.reject(new Error(r.status === 429 ? 'Too many refreshes, try again in a minute.' : 'Could not refresh.'))))
            .then((d) => {
                accounts.innerHTML = d.accounts;
                if (host && d.host) host.innerHTML = d.host;
                if (d.error) {
                    const err = document.createElement('span');
                    err.className = 'mt-1 block text-xs font-medium text-amber-strong';
                    err.textContent = `Could not refresh: ${d.error}`;
                    accounts.appendChild(err);
                }
            })
            .catch((e) => {
                note.className = 'mt-1 block text-xs font-medium text-amber-strong';
                note.textContent = e.name === 'AbortError' ? 'The panel did not answer in time: showing the last saved figures.' : e.message;
            })
            .finally(() => {
                clearTimeout(timer);
                row.removeAttribute('aria-busy');
            });
    });
}

/**
 * USDT payment page: countdown, "I have sent the payment" (a waiting screen with a running clock over the page), a question before
 * leaving, help after five minutes, and a reload as soon as the chain shows the payment.
 */
function initUsdtStatus() {
    const box = document.querySelector('[data-usdt-status]');
    if (!box) return;
    const waiting = box.dataset.status === 'waiting';
    const key = `ah_usdt_${box.dataset.usdtId}`;
    const wait = document.getElementById('usdt-wait');
    const leave = document.getElementById('usdt-leave');
    const store = { get: () => { try { return Number(localStorage.getItem(key)) || 0; } catch { return 0; } }, set: (v) => { try { localStorage.setItem(key, v); } catch { /* private mode */ } } };
    const clock = (s) => [...(s >= 3600 ? [Math.floor(s / 3600)] : []), Math.floor((s % 3600) / 60), s % 60].map((n) => String(n).padStart(2, '0')).join(':');
    const opened = Date.now();
    let sent = waiting ? store.get() : 0;
    let going = false;

    const ask = async () => {
        try {
            const res = await fetch(box.dataset.usdtStatus, { headers: { Accept: 'application/json' } });
            const typing = document.activeElement?.name === 'tx' && document.activeElement.value;
            const status = res.ok ? (await res.json()).status : null;
            if (status && status !== box.dataset.status && !(typing && status === 'expired')) {
                going = true;
                window.location.reload();
            }
        } catch { /* offline for a moment */ }
    };
    const loop = async () => {
        if (!document.hidden || sent) await ask();
        if (!going) setTimeout(loop, sent ? 6000 : 10000);
    };
    setTimeout(loop, 4000);
    if (!waiting || !wait || !leave) return;

    const tick = () => {
        const left = Math.max(0, Number(box.dataset.left) - Math.floor((Date.now() - opened) / 1000));
        box.querySelector('[data-usdt-left]').textContent = clock(left);
        if (!sent) return;
        const gone = Math.max(0, Math.floor((Date.now() - sent) / 1000));
        wait.querySelector('[data-usdt-elapsed]').textContent = clock(gone);
        wait.querySelector('[data-usdt-late]').hidden = gone < 300;
    };
    const showWait = () => {
        box.querySelector('[data-usdt-step="2"]').setAttribute('data-on', '');
        if (!wait.open) wait.showModal();
        tick();
    };
    const button = box.querySelector('[data-usdt-sent]');
    button.hidden = false;
    button.addEventListener('click', () => {
        if (!sent) store.set(sent = Date.now());
        showWait();
        ask();
    });
    tick();
    setInterval(tick, 1000);
    if (sent && !box.querySelector('.field-error, [aria-invalid="true"]')) showWait();

    // Leaving in the middle of a payment: ask first. New tabs (WhatsApp, ticket) and the page's own form are free to go.
    document.addEventListener('click', (e) => {
        const link = e.target.closest?.('a[href]');
        if (!link || link.target === '_blank' || link.getAttribute('href').startsWith('#') || e.ctrlKey || e.metaKey || e.shiftKey) return;
        if (link.hasAttribute('data-usdt-leave')) { going = true; return; }
        e.preventDefault();
        e.stopPropagation();
        leave.querySelector('[data-usdt-leave]').href = link.href;
        leave.showModal();
    }, true);
    document.addEventListener('submit', () => { going = true; });
    window.addEventListener('beforeunload', (e) => { if (sent && !going) e.preventDefault(); });
}

export function initUi() {
    initUsdtStatus();
    initServerLive();
    initTransferLookup();
    initAnchorSettle();
    initCarousels();
    initZoneEditor();
    initCopy();
    initVpsStatus();
    initServerTerminal();
    initPlanSetup();
    initForms();
    initPasswordReveal();
    initPasswordChecklists();
    initIndianAddress();
    initRazorpay();
    initSpecsSync();
    initTabs();
    initSpeedModels();
    initTicker();
    initDemos();
}

/** 'accept', 'reject' or null while the visitor has not chosen. Optional scripts (analytics, ads) may only run on 'accept'. */
export function cookieConsent() {
    return document.cookie.match(/(?:^|; )ah_consent=(accept|reject)/)?.[1] ?? null;
}

export function initCookieBar() {
    const bar = document.querySelector('[data-cookie-bar]');
    if (!bar || cookieConsent()) return;
    const room = () => { document.body.style.paddingBottom = bar.hidden ? '' : `${bar.offsetHeight}px`; }; // the footer stays readable
    bar.hidden = false;
    room();
    window.addEventListener('resize', room);
    bar.addEventListener('click', (e) => {
        const choice = e.target.closest('[data-cookie-choice]')?.dataset.cookieChoice;
        if (!choice) return;
        const secure = location.protocol === 'https:' ? '; secure' : '';
        document.cookie = `ah_consent=${choice}; path=/; max-age=31536000; samesite=lax${secure}`;
        bar.hidden = true;
        room();
    });
}
