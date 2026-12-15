@props(['links' => []])
{{-- Web addresses WHMCS staff wrote on an invoice line (payment screenshots…): staff only, never on the client's invoice. --}}
<ul {{ $attributes->class('grid gap-1') }}>
    @foreach ($links as $link)
        @php $href = preg_match('~^https?://~i', $link) ? $link : 'https://'.$link; @endphp
        <li class="min-w-0"><a href="{{ $href }}" target="_blank" rel="noopener noreferrer nofollow" class="inline-flex max-w-full items-center gap-1.5 font-medium text-cobalt hover:underline" title="{{ $link }}"><x-lucide name="external-link" class="size-3.5 shrink-0" /><span class="truncate">{{ \Illuminate\Support\Str::limit(preg_replace('~^https?://~i', '', $link), 48) }}</span></a></li>
    @endforeach
</ul>
