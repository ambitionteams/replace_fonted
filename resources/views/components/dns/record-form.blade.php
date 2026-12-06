{{-- Add / edit one DNS record in a modal (included by zone-editor). --}}
@php
    $id = $record ? 'dns-edit-'.$record->id : 'dns-add';
    $formKey = $record ? 'edit-'.$record->id : 'add';
    $mine = old('_form') === $formKey;
    $val = fn (string $field, $default = null) => $mine ? old($field, $default) : ($record?->{$field} ?? $default);
    $type = $val('type', 'A');
    $err = $errors->getBag($bag);
@endphp
<div id="{{ $id }}" popover @if ($open) data-open-on-load @endif class="modal w-[min(36rem,calc(100vw-2rem))]" aria-labelledby="{{ $id }}-title">
    <form method="POST" action="{{ $record ? route($routes.'.update', [$domain, $record]) : route($routes.'.store', $domain) }}" data-dns-form novalidate>
        @csrf
        @if ($record) @method('PUT') @endif
        <input type="hidden" name="_form" value="{{ $formKey }}">
        <div class="flex items-start justify-between gap-3">
            <div>
                <h3 id="{{ $id }}-title" class="font-display text-xl font-semibold text-ink">{{ $record ? 'Edit record' : 'Add a DNS record' }}</h3>
                <p class="mt-0.5 text-sm">{{ $domain->name }}</p>
            </div>
            <button type="button" popovertarget="{{ $id }}" popovertargetaction="hide" class="grid size-9 place-items-center rounded-lg hover:bg-ice hover:text-ink" aria-label="Close"><x-lucide name="x" class="size-5" /></button>
        </div>

        @if ($mine && $err->any())
            <p role="alert" class="mt-4 rounded-[var(--radius-control)] border border-danger/30 bg-danger-tint px-3 py-2 text-sm font-medium text-danger">{{ $err->first() }}</p>
        @endif

        <div class="mt-5 grid gap-4 sm:grid-cols-[8rem_minmax(0,1fr)]">
            <div>
                <label for="{{ $id }}-type" class="field-label">Type</label>
                <select id="{{ $id }}-type" name="type" class="field py-2.5" data-dns-type>
                    @foreach ($types as $t)<option value="{{ $t }}" @selected($type === $t)>{{ $t }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="{{ $id }}-name" class="field-label">Name</label>
                <div class="mt-1.5 flex items-stretch">
                    <input id="{{ $id }}-name" name="name" value="{{ $val('name', '@') }}" class="field mt-0 rounded-r-none font-mono text-sm" autocomplete="off" spellcheck="false" placeholder="@">
                    <span class="flex max-w-[60%] items-center truncate rounded-r-[var(--radius-control)] border border-l-0 border-line-strong bg-ice px-3 text-sm text-ink-soft">.{{ $domain->name }}</span>
                </div>
                <p class="field-hint">Use @ for {{ $domain->name }} itself.</p>
            </div>
        </div>

        <div class="mt-4">
            <label for="{{ $id }}-content" class="field-label" data-dns-content-label>Content</label>
            <input id="{{ $id }}-content" name="content" value="{{ $val('content') }}" class="field font-mono text-sm" autocomplete="off" spellcheck="false" placeholder="{{ $hints[$type][0] ?? '' }}" data-dns-content
                   @if ($mine && $err->has('content')) aria-invalid="true" @endif>
            <p class="field-hint" data-dns-hint>{{ $hints[$type][1] ?? '' }}</p>
            @if ($mine && $err->has('content'))<p class="field-error">{{ $err->first('content') }}</p>@endif
        </div>

        <div class="mt-4 grid gap-4 sm:grid-cols-2">
            <div data-dns-priority @if (! in_array($type, ['MX', 'SRV'], true)) hidden @endif>
                <label for="{{ $id }}-priority" class="field-label">Priority</label>
                <input id="{{ $id }}-priority" name="priority" type="number" min="0" max="65535" value="{{ $val('priority', 10) }}" class="field">
            </div>
            <div>
                <label for="{{ $id }}-ttl" class="field-label">TTL</label>
                <select id="{{ $id }}-ttl" name="ttl" class="field py-2.5">
                    @foreach ($ttls as $sec => $label)
                        @if ($sec > 1 || $canProxy)<option value="{{ $sec }}" @selected((int) $val('ttl', 3600) === $sec)>{{ $label }}</option>@endif
                    @endforeach
                </select>
            </div>
        </div>

        @if ($canProxy)
            <label class="mt-4 flex items-start gap-3 rounded-[var(--radius-control)] border border-line-sky bg-cloud p-3" data-dns-proxy @if (! in_array($type, \App\Models\DnsRecord::PROXYABLE, true)) hidden @endif>
                <input type="hidden" name="proxied" value="0">
                <input type="checkbox" name="proxied" value="1" class="mt-1 size-4 accent-cobalt" @checked($val('proxied'))>
                <span><span class="block font-semibold text-ink">Proxy through Cloudflare</span><span class="block text-sm">Hides the server IP and adds Cloudflare caching and DDoS protection. Turn off for mail and SSH hostnames.</span></span>
            </label>
        @endif

        <div class="mt-6 flex flex-wrap justify-end gap-2">
            <button type="button" popovertarget="{{ $id }}" popovertargetaction="hide" class="btn-outline px-4 py-2.5 text-sm">Cancel</button>
            <button class="btn-primary px-4 py-2.5 text-sm"><x-lucide name="check" class="size-4" />{{ $record ? 'Save record' : 'Add record' }}</button>
        </div>
    </form>
</div>
