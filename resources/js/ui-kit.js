/**
 * UI kit behaviours (resources/views/components/ui, notes/UI-KIT.md). Everything is progressive enhancement:
 *
 *  [data-dialog-open="id"]       opens <dialog id> (x-ui.dialog, x-ui.dialog.confirm, x-ui.sheet) as a modal
 *  [data-dialog-close]           closes its dialog; a click on the backdrop closes it too; dialog[data-open-on-load] opens at once
 *  [data-ui-menu][popover]       x-ui.dropdown: placed under its trigger, focus + Arrow/Home/End keys, aria-expanded on the trigger
 *  [data-tooltip]                x-ui.tooltip: aria-describedby on the first focusable child
 *  [data-toaster]                x-ui.toaster: dismiss, auto-hide (success), window.uiToast(text, { tone, title })
 *  [data-alert-dismiss]          x-ui.alert dismissible
 *  form submit                   the x-ui.button that submitted a POST form turns busy (no double orders/payments)
 *  [data-sidebar]                admin/client shell: mobile off-canvas ([data-sidebar-open|close], overlay, Esc) and the
 *                                desktop icon rail ([data-sidebar-toggle], saved in localStorage 'ah_sidebar')
 *  table.ui-table                fits its card without a sideways scroll: tighter, then rows of labelled fields
 *  [data-command-search]         "/" or Ctrl/Cmd+K focuses the shell search
 *  [data-staff-alerts]           admin bell: dismiss one alert or all (localStorage), badge + sidebar count follow
 *  [data-auto-from="id"]          admin pricing: an empty USD / EUR box shows the default-currency box (#id) times
 *                                data-rate as its placeholder, live while typing (empty = converted on the site too);
 *                                [data-auto-clear] empties every such box in its form (all prices back to automatic)
 */
const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]):not([type=hidden]), select, textarea, [tabindex]:not([tabindex="-1"])';

function initDialogs() {
    const open = (dialog) => { if (dialog && !dialog.open) dialog.showModal(); };
    document.addEventListener('click', (e) => {
        const opener = e.target.closest('[data-dialog-open]');
        if (opener) {
            e.preventDefault();
            opener.closest('[popover]')?.hidePopover?.();
            open(document.getElementById(opener.dataset.dialogOpen));
            return;
        }
        const closer = e.target.closest('[data-dialog-close]');
        if (closer) { closer.closest('dialog')?.close(); return; }
        // Backdrop click: the event target is the <dialog> itself and the point lies outside its box.
        if (e.target instanceof HTMLDialogElement && e.target.matches('[data-dialog]')) {
            const r = e.target.getBoundingClientRect();
            if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) e.target.close();
        }
    });
    document.querySelectorAll('dialog[data-open-on-load]').forEach(open);
}

function placeMenu(menu, trigger) {
    const r = trigger.getBoundingClientRect();
    const w = menu.offsetWidth;
    const h = menu.offsetHeight;
    const gap = 6;
    let left = menu.dataset.align === 'start' ? r.left : r.right - w;
    left = Math.max(8, Math.min(left, window.innerWidth - w - 8));
    let top = r.bottom + gap;
    if (top + h > window.innerHeight - 8 && r.top - gap - h > 8) top = r.top - gap - h;
    menu.style.left = `${left}px`;
    menu.style.top = `${top}px`;
    menu.style.transformOrigin = `${menu.dataset.align === 'start' ? 'left' : 'right'} ${top < r.top ? 'bottom' : 'top'}`;
}

function initMenus() {
    document.querySelectorAll('[data-ui-menu]').forEach((menu) => {
        const trigger = document.querySelector(`[data-menu-trigger-for="${menu.id}"]`);
        const items = () => [...menu.querySelectorAll('[role=menuitem]:not([aria-disabled=true])')];
        trigger?.setAttribute('aria-expanded', 'false');
        menu.addEventListener('toggle', (e) => {
            const isOpen = e.newState === 'open';
            trigger?.setAttribute('aria-expanded', String(isOpen));
            if (isOpen && trigger) { placeMenu(menu, trigger); items()[0]?.focus({ preventScroll: true }); }
        });
        menu.addEventListener('keydown', (e) => {
            const list = items();
            const i = list.indexOf(document.activeElement);
            const go = { ArrowDown: i + 1, ArrowUp: i - 1, Home: 0, End: list.length - 1 }[e.key];
            if (go !== undefined) { e.preventDefault(); list[(go + list.length) % list.length]?.focus(); }
            if (e.key === 'Tab') menu.hidePopover();
        });
        menu.addEventListener('click', (e) => {
            const item = e.target.closest('[role=menuitem]');
            if (item && item.type !== 'submit') menu.hidePopover();
        });
        const reposition = () => { if (menu.matches(':popover-open') && trigger) placeMenu(menu, trigger); };
        window.addEventListener('resize', reposition);
        window.addEventListener('scroll', reposition, true);
    });
}

function initTooltips() {
    document.querySelectorAll('[data-tooltip]').forEach((wrap) => {
        const target = wrap.matches(FOCUSABLE) ? wrap : wrap.querySelector(FOCUSABLE);
        if (!target) { wrap.tabIndex = 0; wrap.setAttribute('aria-describedby', wrap.dataset.tooltip); return; }
        const ids = new Set((target.getAttribute('aria-describedby') ?? '').split(' ').filter(Boolean));
        ids.add(wrap.dataset.tooltip);
        target.setAttribute('aria-describedby', [...ids].join(' '));
    });
}

function initToasts() {
    const toaster = document.querySelector('[data-toaster]');
    const dismiss = (toast) => { toast.dataset.leaving = ''; setTimeout(() => toast.remove(), 250); };
    const arm = (toast) => {
        toast.querySelector('[data-toast-close]')?.addEventListener('click', () => dismiss(toast));
        if (toast.dataset.tone === 'bad' || toast.dataset.tone === 'warn') return;
        let timer = setTimeout(() => dismiss(toast), 6000);
        toast.addEventListener('mouseenter', () => clearTimeout(timer));
        toast.addEventListener('mouseleave', () => { timer = setTimeout(() => dismiss(toast), 2500); });
    };
    document.querySelectorAll('[data-toast]').forEach((t) => { if (!t.closest('template')) arm(t); });
    window.uiToast = (text, { tone = 'info', title = '' } = {}) => {
        const tpl = toaster?.querySelector(`template[data-toast-template="${tone}"]`);
        if (!tpl) return null;
        const toast = tpl.content.firstElementChild.cloneNode(true);
        toast.querySelector('[data-toast-title]').textContent = title || { good: 'Done', warn: 'Heads up', bad: 'Something went wrong', info: 'Note' }[tone];
        toast.querySelector('[data-toast-text]').textContent = text;
        toaster.append(toast);
        arm(toast);
        return toast;
    };
    document.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-alert-dismiss]');
        if (btn) btn.closest('[data-slot=alert]')?.remove();
    });
}

function initBusySubmit() {
    document.addEventListener('submit', (e) => {
        const form = e.target;
        const btn = e.submitter;
        // getAttribute: a field named "method" (payment forms) hides form.method.
        if (e.defaultPrevented || !btn?.matches('[data-slot=button]') || (form.getAttribute('method') || '').toLowerCase() !== 'post' || form.getAttribute('target') === '_blank' || form.hasAttribute('data-no-busy')) return;
        setTimeout(() => {
            btn.setAttribute('aria-busy', 'true');
            btn.disabled = true;
            setTimeout(() => { btn.disabled = false; btn.removeAttribute('aria-busy'); }, 8000);
        }, 0);
    });
}

function initSidebar() {
    const sidebar = document.querySelector('[data-sidebar]');
    if (!sidebar) return;
    const overlay = document.querySelector('[data-sidebar-overlay]');
    const opener = document.querySelector('[data-sidebar-open]');
    const setOpen = (open) => {
        sidebar.toggleAttribute('data-open', open);
        overlay?.toggleAttribute('data-open', open);
        opener?.setAttribute('aria-expanded', String(open));
        if (open) sidebar.querySelector('[aria-current=page], a')?.focus();
    };
    opener?.addEventListener('click', () => setOpen(true));
    overlay?.addEventListener('click', () => setOpen(false));
    sidebar.querySelectorAll('[data-sidebar-close]').forEach((b) => b.addEventListener('click', () => { setOpen(false); opener?.focus(); }));
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && sidebar.hasAttribute('data-open')) { setOpen(false); opener?.focus(); }
    });

    const root = document.documentElement;
    document.querySelectorAll('[data-sidebar-toggle]').forEach((btn) => {
        const sync = () => btn.setAttribute('aria-expanded', String(!root.hasAttribute('data-sidebar-collapsed')));
        sync();
        btn.addEventListener('click', () => {
            const collapsed = !root.hasAttribute('data-sidebar-collapsed');
            root.toggleAttribute('data-sidebar-collapsed', collapsed);
            try { localStorage.setItem('ah_sidebar', collapsed ? 'collapsed' : 'open'); } catch { /* private mode */ }
            sync();
        });
    });
}

function initCommandSearch() {
    document.addEventListener('keydown', (e) => {
        const search = document.querySelector('[data-command-search]');
        if (!search) return;
        const typing = /INPUT|TEXTAREA|SELECT/.test(document.activeElement?.tagName ?? '') || document.activeElement?.isContentEditable;
        if ((e.key === '/' && !typing) || (e.key.toLowerCase() === 'k' && (e.metaKey || e.ctrlKey))) {
            e.preventDefault();
            search.focus();
            search.select?.();
        }
    });
}

function initAutoConvert() {
    const boxes = () => document.querySelectorAll('[data-auto-from]');
    // The source is the same box in the main currency; data-auto-fallback names the box it copies when empty
    // (a renewal or renew price left empty = the first price).
    const sourceValue = (box) => {
        const own = document.getElementById(box.dataset.autoFrom)?.value ?? '';
        const fallback = box.dataset.autoFallback ? document.getElementById(box.dataset.autoFallback)?.value ?? '' : '';
        return parseFloat(own !== '' ? own : fallback);
    };
    const paint = (box) => {
        const value = sourceValue(box);
        const rate = parseFloat(box.dataset.rate);
        box.placeholder = Number.isFinite(value) && Number.isFinite(rate) ? (Math.round(value * rate * 100) / 100).toFixed(2) : '';
        box.title = box.value === '' ? 'Automatic: converted from the main currency' : 'Fixed price (empty it to convert automatically)';
    };
    if (!boxes().length) return;
    boxes().forEach(paint);
    document.addEventListener('input', (e) => {
        if (e.target instanceof HTMLInputElement) boxes().forEach(paint);
    });
    document.addEventListener('click', (e) => {
        const clear = e.target.closest('[data-auto-clear]');
        if (!clear) return;
        e.preventDefault();
        (clear.closest('form') ?? document).querySelectorAll('[data-auto-from]').forEach((box) => { box.value = ''; paint(box); });
        window.uiToast?.('Every converted price is automatic again. Save to keep it.', { tone: 'info' });
    });
}

/**
 * [data-add-row="list-id"] adds a copy of <template data-row-template> found in #list-id: __N__ becomes the next index.
 * [data-remove-row] removes its [data-row]. Used by Settings > Other dashboards. The new row's first input gets focus.
 */
function initAddRow() {
    document.addEventListener('click', (event) => {
        const remove = event.target.closest('[data-remove-row]');
        if (remove) {
            remove.closest('[data-row]')?.remove();
            return;
        }
        const button = event.target.closest('[data-add-row]');
        if (!button) return;
        const list = document.getElementById(button.dataset.addRow);
        const template = list?.querySelector('template[data-row-template]');
        if (!template) return;
        const index = Number(list.dataset.next || 0);
        list.dataset.next = String(index + 1);
        const holder = document.createElement('div');
        holder.innerHTML = template.innerHTML.replaceAll('__N__', String(index));
        const row = holder.firstElementChild;
        template.before(row);
        row.querySelector('input')?.focus();
    });
}

/**
 * Admin bell (layouts/admin [data-staff-alerts]): each alert can be dismissed, or all at once. Dismissed keys live in
 * localStorage "ah_dismissed_alerts"; the key is a hash of the alert text, so an alert returns when its count changes.
 * The bell badge and the sidebar "N items need attention" line follow what is still showing.
 */
function initStaffAlerts() {
    const box = document.querySelector("[data-staff-alerts]");
    if (!box) return;
    const STORE = "ah_dismissed_alerts";
    const read = () => { try { return JSON.parse(localStorage.getItem(STORE) || "[]"); } catch { return []; } };
    const rows = [...box.querySelectorAll("[data-alert-key]")];
    const write = (keys) => {
        // Keep only keys of alerts that still exist, so the list never grows.
        const live = new Set(rows.map((r) => r.dataset.alertKey));
        try { localStorage.setItem(STORE, JSON.stringify([...new Set(keys)].filter((k) => live.has(k)))); } catch { /* private mode */ }
    };
    const render = () => {
        const hidden = new Set(read());
        let shown = 0;
        rows.forEach((r) => { const off = hidden.has(r.dataset.alertKey); r.hidden = off; if (!off) shown++; });
        const gone = rows.length - shown;
        box.querySelector("[data-alerts-empty]")?.classList.toggle("hidden", shown > 0);
        box.querySelector("[data-alerts-restore-row]")?.classList.toggle("hidden", gone === 0);
        box.querySelectorAll("[data-alerts-hidden-count]").forEach((el) => { el.textContent = gone; });
        const pill = box.querySelector("[data-alerts-pill]");
        if (pill) { pill.textContent = shown + " new"; pill.hidden = shown === 0; }
        const all = box.querySelector("[data-alerts-dismiss-all]");
        if (all) all.hidden = shown === 0;
        document.querySelectorAll("[data-alerts-badge]").forEach((el) => { el.textContent = shown; el.hidden = shown === 0; });
        document.querySelectorAll("[data-alerts-count]").forEach((el) => { el.textContent = shown; });
        document.querySelectorAll("[data-alerts-noun]").forEach((el) => { el.textContent = shown === 1 ? "item needs" : "items need"; });
        document.querySelectorAll("[data-alerts-attention]").forEach((el) => el.classList.toggle("hidden", shown === 0));
        document.querySelectorAll("[data-alerts-clear]").forEach((el) => el.classList.toggle("hidden", shown > 0));
    };
    box.addEventListener("click", (e) => {
        const one = e.target.closest("[data-staff-alert-dismiss]");
        if (one) { e.preventDefault(); write([...read(), one.closest("[data-alert-key]").dataset.alertKey]); render(); return; }
        if (e.target.closest("[data-alerts-dismiss-all]")) { write(rows.map((r) => r.dataset.alertKey)); render(); return; }
        if (e.target.closest("[data-alerts-restore]")) { write([]); render(); }
    });
    render();
}

/** Domain mapping: choosing a registrar account in [data-reg-select] shows that account's API form ([data-reg-panel="id"]). */
function initRegistrarPanels() {
    document.querySelectorAll("[data-reg-select]").forEach((select) => {
        const show = () => document.querySelectorAll("[data-reg-panel]").forEach((p) => { p.hidden = p.dataset.regPanel !== select.value; });
        select.addEventListener("change", show);
        show();
    });
}

/**
 * Tables never need a sideways scroll (owner 2026-12-25). A .ui-table wider than its card first gets tighter (data-fit="snug", then "tight");
 * when that is not enough each row opens into labelled fields that wrap (data-fit="rows", labels from the column heads).
 * Runs again when the card changes width (window, browser zoom, sidebar, a tab that opens). Without JS the card scrolls.
 */
function initTableFit() {
    const label = (th) => {
        const copy = th.cloneNode(true);
        copy.querySelectorAll('.sr-only, input, svg').forEach((n) => n.remove());
        return copy.textContent.trim().replace(/\s+/g, ' ');
    };
    const prepare = (table) => {
        const heads = [...(table.tHead?.rows[table.tHead.rows.length - 1]?.cells ?? [])].flatMap((th) => Array(th.colSpan).fill(label(th)));
        [...table.tBodies, ...(table.tFoot ? [table.tFoot] : [])].flatMap((b) => [...b.rows]).forEach((row) => {
            let col = 0;
            [...row.cells].forEach((cell) => {
                const text = cell.textContent.trim();
                const box = cell.querySelector('input[type=checkbox]');
                if (heads[col] && cell.colSpan === 1) cell.dataset.label = heads[col];
                cell.toggleAttribute('data-check', Boolean(box) && ! text && ! heads[col]);
                cell.toggleAttribute('data-blank', ! text && ! cell.querySelector('input, select, textarea, button, a, svg, img'));
                cell.toggleAttribute('data-wide', cell.colSpan === 1 && (text.replace(/\s+/g, ' ').length > 44 || Boolean(cell.querySelector('form input:not([type=hidden], [type=checkbox])'))));
                cell.toggleAttribute('data-full', cell.colSpan > 1);
                col += cell.colSpan;
            });
            row.toggleAttribute('data-checkable', Boolean(row.querySelector(':scope > [data-check]')));
        });
    };
    const roles = (table, on) => {
        const set = (els, role) => [...els].forEach((el) => (on ? el.setAttribute('role', role) : el.removeAttribute('role')));
        set([table], 'table'); // display: grid drops the table meaning for screen readers
        set(table.querySelectorAll('thead, tbody, tfoot'), 'rowgroup');
        set(table.rows, 'row');
        set(table.querySelectorAll('thead th'), 'columnheader');
        set(table.querySelectorAll('tbody th'), 'rowheader');
        set(table.querySelectorAll('td'), 'cell');
    };
    const fit = (wrap, table) => {
        const room = wrap.clientWidth;
        if (! room) return;
        const wide = () => table.offsetWidth > wrap.clientWidth + 1;
        const before = table.dataset.fit;
        delete table.dataset.fit;
        if (wide()) table.dataset.fit = 'snug';
        if (wide()) table.dataset.fit = 'tight';
        if (wide()) {
            prepare(table);
            table.dataset.fit = 'rows';
            // A field wider than its column (price boxes, a group of buttons) takes two columns, then the whole row.
            ['data-wide', 'data-full'].forEach((size) => {
                [...table.querySelectorAll('td')].filter((cell) => cell.scrollWidth > cell.clientWidth + 1).forEach((cell) => cell.setAttribute(size, ''));
            });
        }
        if ((before === 'rows') !== (table.dataset.fit === 'rows')) roles(table, table.dataset.fit === 'rows');
    };
    const pairs = [...document.querySelectorAll('table.ui-table')].map((table) => [table.parentElement, table]);
    if (! pairs.length) return;
    const widths = new WeakMap();
    const observer = new ResizeObserver((entries) => entries.forEach(({ target }) => {
        if (widths.get(target) === target.clientWidth) return;
        widths.set(target, target.clientWidth);
        pairs.filter(([wrap]) => wrap === target).forEach(([wrap, table]) => fit(wrap, table));
    }));
    pairs.forEach(([wrap, table]) => {
        widths.set(wrap, wrap.clientWidth);
        fit(wrap, table);
        observer.observe(wrap);
        // Rows that arrive later (live checks, "add row"): measure once more.
        new MutationObserver(() => requestAnimationFrame(() => fit(wrap, table))).observe(table, { childList: true, subtree: true });
    });
    document.fonts?.ready.then(() => pairs.forEach(([wrap, table]) => fit(wrap, table)));
}

export function initUiKit() {
    initTableFit();
    initRegistrarPanels();
    initStaffAlerts();
    initAddRow();
    initAutoConvert();
    initDialogs();
    initMenus();
    initTooltips();
    initToasts();
    initBusySubmit();
    initSidebar();
    initCommandSearch();
}
