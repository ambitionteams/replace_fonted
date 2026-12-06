{{--
    Public review rating badge. Renders ONLY when a real aggregate score and a link to its source are configured
    (AMBITION_RATING_SCORE / _COUNT / _SOURCE / _URL), so we never show an invented rating.
--}}
@props(['onDark' => true])
@php
    $r = config('ambition.reviews.rating');
    $score = is_numeric($r['score'] ?? null) ? (float) $r['score'] : null;
@endphp
@if ($score && ! empty($r['url']))
    <a href="{{ $r['url'] }}" rel="noopener" target="_blank" {{ $attributes->class([
        'inline-flex items-center gap-2.5 rounded-full border px-3.5 py-1.5 text-sm font-medium',
        'border-line-dark bg-paper/5 text-paper hover:border-mute' => $onDark,
        'border-line bg-paper text-ink hover:border-cobalt' => ! $onDark,
    ]) }}>
        <span class="flex text-amber-400" aria-hidden="true">
            @foreach (range(1, 5) as $i)
                <svg class="size-4" viewBox="0 0 24 24" fill="{{ $score >= $i - 0.25 ? 'currentColor' : 'none' }}" stroke="currentColor" stroke-width="1.75" stroke-linejoin="round"><path d="M12 2.5l2.9 6.1 6.6.8-4.9 4.6 1.3 6.6L12 17.3l-5.9 3.3 1.3-6.6-4.9-4.6 6.6-.8L12 2.5Z"/></svg>
            @endforeach
        </span>
        <span><strong class="font-bold">{{ rtrim(rtrim(number_format($score, 1), '0'), '.') }}</strong>/5 on {{ $r['source'] }}@if (! empty($r['count']))<span @class(['text-mute' => $onDark, 'text-ink-soft' => ! $onDark])> · {{ $r['count'] }} reviews</span>@endif</span>
        <span class="sr-only">(opens in a new tab)</span>
    </a>
@endif
