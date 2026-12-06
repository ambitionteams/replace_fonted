{{-- Files on a ticket message. $route: dashboard.tickets.attachment (client) or admin.tickets.attachment (staff). --}}
@props(['message', 'route' => 'dashboard.tickets.attachment'])
@if ($message->attachments->isNotEmpty())
    <ul class="mt-4 flex flex-wrap gap-2" aria-label="Attachments">
        @foreach ($message->attachments as $file)
            <li>
                <a href="{{ route($route, [$message->ticket_id, $file]) }}" class="inline-flex max-w-full items-center gap-2 rounded-lg border border-line-sky bg-paper px-3 py-1.5 text-sm font-semibold text-cobalt hover:bg-cobalt-tint">
                    <x-lucide name="paperclip" class="size-4 shrink-0" /><span class="truncate">{{ $file->original_name }}</span>
                    <span class="shrink-0 font-normal text-ink-soft">{{ \Illuminate\Support\Number::fileSize($file->size) }}</span>
                </a>
            </li>
        @endforeach
    </ul>
@endif
