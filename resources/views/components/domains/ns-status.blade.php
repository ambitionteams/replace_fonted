@props(['domain'])
@php
    $labels = \App\Services\Domains\NameserverCheck::LABELS;
    $live = (array) $domain->ns_live;
@endphp
@if ($domain->ns_status && isset($labels[$domain->ns_status]))
    <span class="{{ $labels[$domain->ns_status][1] }}"><span class="pill-dot" aria-hidden="true"></span>{{ $labels[$domain->ns_status][0] }}</span>
    <span class="mt-0.5 block truncate text-xs text-ink-soft" title="{{ implode(', ', $live) }} · checked {{ $domain->ns_checked_at?->diffForHumans() }}">{{ $live ? implode(', ', $live) : 'No answer from public DNS' }}</span>
@else
    <span class="pill-muted"><span class="pill-dot" aria-hidden="true"></span>Not checked yet</span>
@endif
