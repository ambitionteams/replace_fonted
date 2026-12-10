{{--
    Breadcrumb (shadcn/ui breadcrumb). :items = [[label, url], …, [label]]; the last item is the current page.
    <x-ui.breadcrumb :items="[['Clients', route('admin.clients')], [$client->name]]" />
--}}
@props(['items' => []])
<nav aria-label="Breadcrumb" {{ $attributes->class('min-w-0') }}>
    <ol class="flex min-w-0 flex-wrap items-center gap-1.5 text-sm text-ink-soft">
        @foreach ($items as $i => $item)
            @php [$label, $url] = array_pad((array) $item, 2, null); $last = $loop->last; @endphp
            <li class="inline-flex min-w-0 items-center gap-1.5">
                @if ($last || ! $url)
                    <span @class(['truncate', 'font-semibold text-ink' => $last]) @if ($last) aria-current="page" @endif>{{ $label }}</span>
                @else
                    <a href="{{ $url }}" class="truncate font-medium transition-colors hover:text-cobalt">{{ $label }}</a>
                @endif
            </li>
            @unless ($last)<li role="presentation" aria-hidden="true"><x-lucide name="chevron-right" class="size-3.5 text-line-strong" /></li>@endunless
        @endforeach
    </ol>
</nav>
