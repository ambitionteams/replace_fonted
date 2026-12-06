@props(['onDark' => false])
<ul {{ $attributes->class('flex flex-wrap gap-2') }} aria-label="Payment methods we accept">
    @foreach (config('ambition.trust.payments') as $method)
        <li @class([
            'rounded-md border px-2.5 py-1 text-xs font-bold tracking-wide',
            'border-line-dark bg-paper/5 text-paper' => $onDark,
            'border-line bg-paper text-ink' => ! $onDark,
        ])>{{ $method }}</li>
    @endforeach
</ul>
