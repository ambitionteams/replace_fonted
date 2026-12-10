{{-- Audit rows. $logs: AuditLog collection or paginator; $flush: inside a card (no outer border). --}}
<x-ui.table :flush="$flush ?? false" label="Audit log" :empty="$logs->isEmpty()" empty-title="No activity yet" empty-icon="scroll-text">
    <x-slot:head><th scope="col">When</th><th scope="col">Who</th><th scope="col">Action</th><th scope="col">Record</th><th scope="col">IP</th></x-slot:head>
    @foreach ($logs as $log)
        <tr>
            <td class="whitespace-nowrap"><time datetime="{{ $log->created_at?->toIso8601String() }}">{{ $log->created_at?->timezone('Asia/Kolkata')->format('j M, g:i a') }}</time></td>
            <td class="max-w-[13rem] truncate">{{ $log->user?->email ?? 'System' }}</td>
            <td><x-ui.badge variant="muted" class="font-mono">{{ $log->action }}</x-ui.badge></td>
            <td class="text-sm">{{ $log->subject_type ? class_basename($log->subject_type).' #'.$log->subject_id : '' }}@if ($log->meta) <span class="block max-w-[15rem] truncate text-xs text-ink-soft">{{ json_encode($log->meta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</span>@endif</td>
            <td class="whitespace-nowrap font-mono text-xs">{{ $log->ip_address }}</td>
        </tr>
    @endforeach
</x-ui.table>
