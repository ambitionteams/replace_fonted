<div class="mt-4 overflow-x-auto">
    <table class="data-table w-full min-w-[40rem]">
        <caption class="sr-only">Audit log</caption>
        <thead><tr><th scope="col">When</th><th scope="col">Who</th><th scope="col">Action</th><th scope="col">Record</th><th scope="col">IP</th></tr></thead>
        <tbody>
            @forelse ($logs as $log)
                <tr>
                    <td class="whitespace-nowrap"><time datetime="{{ $log->created_at?->toIso8601String() }}">{{ $log->created_at?->timezone('Asia/Kolkata')->format('j M, g:i a') }}</time></td>
                    <td>{{ $log->user?->email ?? 'System' }}</td>
                    <td class="font-mono text-sm text-ink">{{ $log->action }}</td>
                    <td class="text-sm">{{ $log->subject_type ? class_basename($log->subject_type).' #'.$log->subject_id : '' }}@if ($log->meta) <span class="block max-w-xs truncate text-ink-soft">{{ json_encode($log->meta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</span>@endif</td>
                    <td class="text-sm">{{ $log->ip_address }}</td>
                </tr>
            @empty
                <tr><td colspan="5">No activity yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
