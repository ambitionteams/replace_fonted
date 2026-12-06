/**
 * Mega-menu + mobile drawer.
 *   [data-menu-item] > button[data-menu-trigger][aria-controls=ID] + #ID[data-menu-panel]
 *   button[data-drawer-toggle][aria-controls=mobile-drawer] + #mobile-drawer[hidden]
 * Click/Enter toggles, hover opens on pointer devices, Esc closes and returns focus.
 */
export function initMenu() {
    const triggers = [...document.querySelectorAll('[data-menu-trigger]')];
    const panelOf = (t) => document.getElementById(t.getAttribute('aria-controls'));
    const set = (t, open) => {
        t.setAttribute('aria-expanded', String(open));
        panelOf(t)?.classList.toggle('is-open', open);
    };
    const closeAll = (except) => triggers.forEach((t) => t !== except && set(t, false));
    const canHover = window.matchMedia('(hover: hover) and (pointer: fine)').matches;

    triggers.forEach((t) => {
        const item = t.closest('[data-menu-item]');
        t.addEventListener('click', () => {
            const open = t.getAttribute('aria-expanded') !== 'true';
            closeAll(t);
            set(t, open);
        });
        item.addEventListener('focusout', (e) => {
            if (!item.contains(e.relatedTarget)) set(t, false);
        });
        if (canHover) {
            let timer;
            item.addEventListener('mouseenter', () => { clearTimeout(timer); closeAll(t); set(t, true); });
            item.addEventListener('mouseleave', () => { timer = setTimeout(() => set(t, false), 140); });
        }
    });

    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape') return;
        const open = triggers.find((t) => t.getAttribute('aria-expanded') === 'true');
        closeAll();
        open?.focus();
        closeDrawer();
    });
    document.addEventListener('click', (e) => {
        if (!e.target.closest('[data-menu-item]')) closeAll();
    });

    const toggle = document.querySelector('[data-drawer-toggle]');
    const drawer = document.getElementById('mobile-drawer');
    function closeDrawer() {
        if (!toggle || toggle.getAttribute('aria-expanded') !== 'true') return;
        toggle.setAttribute('aria-expanded', 'false');
        drawer.hidden = true;
        document.body.classList.remove('overflow-hidden');
    }
    toggle?.addEventListener('click', () => {
        const open = toggle.getAttribute('aria-expanded') !== 'true';
        toggle.setAttribute('aria-expanded', String(open));
        drawer.hidden = !open;
        document.body.classList.toggle('overflow-hidden', open);
    });
}
