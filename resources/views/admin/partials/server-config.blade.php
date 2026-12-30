{{-- What was ordered: CPU, RAM, storage… of a VPS, so staff can order the same server (owner 2026-12-30). $service: any Service; prints nothing for the rest. --}}
@if ($config = $service->serverConfig())
    <dl class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-sm">
        @foreach ($config as $label => $value)
            <div class="flex gap-1"><dt>{{ $label }}:</dt><dd class="font-semibold text-ink">{{ $value }}</dd></div>
        @endforeach
    </dl>
@endif
