<ul {{ $attributes->class('flex flex-wrap gap-2') }} aria-label="Payment methods we accept">
    @foreach (config('ambition.trust.payments') as $method)
        <li class="rounded-md border border-line-sky bg-paper px-2.5 py-1 text-xs font-bold tracking-wide text-ink">{{ $method }}</li>
    @endforeach
</ul>
