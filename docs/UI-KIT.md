# UI kit (shadcn/ui on Daylight & Cobalt)

Blade + vanilla JS port of shadcn/ui (v4, new-york) shapes, spacing and states, on the brand's light palette.
Live reference: **`/{admin}/ui`** (route `admin.ui`, any staff member). Everything below renders there.

## Rules

- New UI uses `<x-ui.*>` components. Do not hand-roll buttons, inputs, cards, tables, badges or dialogs.
- Colours: brand tokens (`cobalt`, `ink-soft`, `line-sky`, ...) or their shadcn aliases (below). Never raw hex in Blade.
- Light only. No dark surfaces, no dark scrims (dialog backdrops are frosted `cloud`). White text only on cobalt, indigo,
  emerald-strong, danger or the CTA gradient.
- Cobalt to indigo gradient = `variant="primary"`, one main CTA per view. Everything else is `default`, `outline`, `secondary` or `ghost`.
- Prices still come only from `<x-price>`, `<x-tld-price>`, `<x-money>`; status pills from `<x-status>`.
- Lucide icons only (`<x-lucide>`, component `icon` props). After using a new icon name run `npm run icons`.
- Grid layouts that hold tables or long content: use `grid-cols-[minmax(0,1fr)]` or `min-w-0` on the items, or a phone
  view gets horizontal overflow (tables scroll inside their own wrapper).

## Tokens (resources/css/app.css)

| shadcn alias | maps to | | shadcn alias | maps to |
|---|---|---|---|---|
| `background`, `card`, `popover` | paper | | `primary` / `primary-foreground` | cobalt / paper |
| `foreground` | ink | | `secondary` / `secondary-foreground` | cobalt-tint / cobalt |
| `card-foreground`, `muted-foreground` | ink-soft | | `accent` / `accent-foreground` | cloud / ink |
| `muted` | ice | | `destructive` | danger |
| `border` | line | | `success` / `warning` / `info` | emerald-strong / amber-strong / cobalt |
| `input` | line-strong | | `ring` | cobalt |
| `sidebar`, `sidebar-accent`, `sidebar-border` | paper, cloud, line-sky | | | |

Radius: `--radius` 0.625rem; `rounded-sm/md/lg/xl/2xl` derive from it (controls `rounded-lg`, cards `rounded-xl`).
Shadows: `shadow-xs` (controls), `shadow-sm`, `--shadow-card` (cards), `--shadow-popover` (menus, toasts, tooltips), `--shadow-mock`.
Focus: controls use `focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/25`; other elements keep the global 3px cobalt outline.

Legacy classes keep working and got the same polish: `.btn-primary`, `.btn-outline`, `.btn-soft`, `.card`, `.field`, `.field-label`,
`.pill-*`, `.data-table`, `.dropdown[popover]`, `.menu-item`, `.icon-btn`, `.count-badge`, `.meter`, `.toast`, `.mock*`, `.glass`, `.hero-light`.

## Components (resources/views/components/ui)

| Component | Key props / slots |
|---|---|
| `x-ui.button` | `variant` default, primary, secondary, outline, ghost, destructive, destructive-outline, link; `size` sm, default, lg, icon, icon-sm; `href` (renders `<a>`); `type` (default submit); `icon`, `icon-right`; `loading`; `disabled` |
| `x-ui.input` | `type`, `icon` (leading Lucide), `invalid`; all attributes on the `<input>` |
| `x-ui.textarea` | `invalid`, `value` or slot |
| `x-ui.select` | `:options` (value => label, or group => [value => label]), `selected`, `placeholder`, `size` sm/default; or `<option>`s in the slot |
| `x-ui.checkbox` / `x-ui.radio` | `label`, `description`, `checked`, `id`; radio `variant="card"` (selectable tile) |
| `x-ui.switch` | native checkbox `role="switch"`; `label`, `description`, `checked` |
| `x-ui.label` | `for`, `required` |
| `x-ui.field` | `name`, `label`, `type` (any input type, `textarea`, `select` + `:options`), `value`, `hint`, `placeholder`, `required`, `bag`, `id`, `input-class`; slot = custom control. Old input, error, `aria-invalid`, `aria-describedby` handled. `x-form.field` delegates here. |
| `x-ui.card` | `title`, `description`, `actions` slot, `as`, `padding`; or sub-components `x-ui.card.header` (`border`), `.title` (`as`), `.description`, `.action`, `.content` (`flush`), `.footer` |
| `x-ui.badge` | `variant` default, solid, secondary, outline, success, warning, info, danger, muted, popular; `dot`, `icon` |
| `x-ui.alert` | `variant` default, info, success, warning, destructive; `title`, `icon` (false hides), `dismissible`; slot + `actions` slot |
| `x-ui.table` | slots `head` (the `<th>`s), default (rows), `foot`, `emptyState`; `empty`, `empty-title`, `empty-text`, `empty-icon`, `sticky`, `max-height`, `flush`, `caption`, `label`. Right-align numbers with `class="num"` |
| `x-ui.tabs` + `x-ui.tabs.panel` | `:tabs` (name => label or [label, icon, count]), `id`, `active`, `variant` pill/line, `hash`, `label`; panel `name` |
| `x-ui.dialog` | `id`, `title`, `description`, `size` sm/md/lg/xl, `open`; slots default + `footer`. Open with `data-dialog-open="id"`, close with `data-dialog-close` |
| `x-ui.dialog.confirm` | `id`, `title`, `action`, `method` (POST/PUT/PATCH/DELETE/GET), `confirm`, `cancel`, `variant` destructive/primary; slot = message, `fields` slot |
| `x-ui.sheet` | `id`, `title`, `description`, `side` left/right; slots default, `header`, `footer`. Same open/close hooks as dialog |
| `x-ui.dropdown` | `id`, `align` end/start, `width`, `trigger-class`, `label`; slot `trigger`. Items `x-ui.dropdown.item` (`href`, `icon`, `variant="destructive"`, `shortcut`, `disabled`, `type`), `.label`, `.separator` |
| `x-ui.breadcrumb` | `:items` = [[label, url], ..., [label]] |
| `x-ui.pagination` | `:paginator`. Also the app default: every `->links()` uses `vendor/pagination/ui` (`admin.partials.pager` includes it) |
| `x-ui.tooltip` | `text`, `side` top/bottom/right; slot = the trigger (gets `aria-describedby`) |
| `x-ui.skeleton`, `x-ui.separator` (`orientation`), `x-ui.kbd` | |
| `x-ui.avatar` | `name` (initials), `src`, `size` sm/default/lg, `variant` gradient/soft |
| `x-ui.progress` | `value`, `max`, `label`, `show-value`, `level` good/warn/bad (auto at 80% / 95%) |
| `x-ui.stat` | KPI tile: `label`, `value` or slot (use `<x-money>`), `icon`, `tone` cobalt/indigo/emerald/amber/danger, `delta`, `trend` up/down/flat, `good`, `hint`, `href` |
| `x-ui.empty-state` | `icon`, `title`, `description`; slot = actions |
| `x-ui.page-header` | `title`, `description`, `icon`, `:breadcrumb`; slot `actions` |
| `x-ui.toaster` | once per shell; shows `session('status'|'success'|'warning'|'error')`; JS `uiToast(text, { tone: 'good'|'warn'|'bad'|'info', title })` |

Example:

```blade
<x-ui.page-header title="Coupons" description="Discount codes for the cart.">
    <x-slot:actions><x-ui.button variant="primary" icon="plus" :href="route('admin.coupons.create')">New coupon</x-ui.button></x-slot:actions>
</x-ui.page-header>
<x-ui.table :empty="$coupons->isEmpty()" empty-title="No coupons yet" empty-icon="ticket-percent">
    <x-slot:head><th>Code</th><th>Status</th><th class="num">Uses</th></x-slot:head>
    @foreach ($coupons as $c)
        <tr><td class="font-semibold text-ink">{{ $c->code }}</td><td><x-status :status="$c->status" /></td><td class="num">{{ $c->uses }}</td></tr>
    @endforeach
</x-ui.table>
<x-ui.pagination :paginator="$coupons" />
```

## JavaScript (resources/js/ui-kit.js, loaded by app.js)

Dialogs and sheets (`data-dialog-open`, `data-dialog-close`, backdrop click, `data-open-on-load`), dropdown placement + Arrow/Home/End
keys + `aria-expanded`, tooltip `aria-describedby`, toasts (`window.uiToast`), dismissible alerts, busy state on the submitting
`x-ui.button` of POST forms (opt out with `data-no-busy` on the form), shell sidebar (mobile off-canvas, desktop icon rail saved in
`localStorage.ah_sidebar`), `/` or Ctrl/Cmd+K focuses `[data-command-search]`. Tabs live in `resources/js/ui.js` (`initTabs`, now with
`data-tabs-hash`). Motion respects `prefers-reduced-motion` (global rule in app.css).

## Shells

- `layouts/admin`: sidebar (`.sb*` classes, groups, badges, permission-filtered items), top bar (`.topbar`) with breadcrumb,
  command search, bell (`#admin-notifications`), account menu (`#admin-user-menu`), `x-ui.toaster`. Always the default theme.
- `layouts/client`: same family; nav, support PIN (`#client-pin`), notifications (`#client-notifications`), currency, cart,
  "Order new service", `x-ui.toaster` (the shell no longer prints `x-flash`).
- `layouts/app`: glass header and mega-menu with Lucide group icons (`ambition.group_icons`), kit buttons, mobile drawer, footer unchanged in structure.
