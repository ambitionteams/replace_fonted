{{-- OAuth consent for the client MCP (owner 2026-12-18): what the app can do, the two optional rights (ticked once,
     here; unticked = not allowed) and what AI apps can never do. --}}
@extends('layouts.app', ['title' => 'Connect an AI app', 'noindex' => true])

@section('content')
<x-auth-shell title="Connect {{ $client->name }}?" icon="bot" :aside="false">
    <p class="mt-2 text-pretty"><span class="font-semibold text-ink">{{ $client->name }}</span> wants to use your {{ config('ambition.brand') }} account
        (signed in as <span class="break-all font-semibold text-ink">{{ auth()->user()->email }}</span>).</p>

    <form method="POST" action="{{ route('mcp.oauth.decide') }}" class="mt-5 grid gap-5">
        @csrf
        <div>
            <h2 class="text-sm font-semibold text-ink">It can</h2>
            <ul class="mt-2 space-y-2 text-sm">
                <li class="flex gap-2"><x-lucide name="circle-check" class="mt-0.5 size-4 shrink-0 text-emerald-strong" />See your account, services, domains, DNS records, invoices, orders, tickets and wallet.</li>
                @if ($actions)
                    <li class="flex gap-2"><x-lucide name="circle-check" class="mt-0.5 size-4 shrink-0 text-emerald-strong" />Make changes you ask for: nameservers, DNS records (add / edit), renewal invoices, support tickets, VPS start / stop / reboot.</li>
                @endif
            </ul>
        </div>

        @if ($actions)
            <fieldset class="rounded-lg border border-line-sky bg-cloud/60 p-4">
                <legend class="px-1 text-sm font-semibold text-ink">Also allow (optional)</legend>
                <div class="grid gap-3">
                    @foreach ($scopes as $key => [$label, $text])
                        <x-ui.checkbox name="scopes[]" :value="$key" :id="'scope-'.$key" :label="$label" :description="$text" />
                    @endforeach
                </div>
                <p class="mt-3 text-xs text-ink-soft">Leave them unticked and the app cannot do these. To change later, disconnect the app and connect again.</p>
            </fieldset>
        @endif

        <div>
            <h2 class="text-sm font-semibold text-ink">Never allowed for AI apps</h2>
            <ul class="mt-2 space-y-2 text-sm">
                @foreach ($never as $what => $why)
                    <li class="flex gap-2"><x-lucide name="ban" class="mt-0.5 size-4 shrink-0 text-danger" /><span><span class="font-semibold text-ink">{{ $what }}:</span> {{ $why }}</span></li>
                @endforeach
            </ul>
        </div>

        <p class="text-sm">After you allow it, you return to <span class="break-all font-semibold text-ink">{{ $host }}</span>. Only allow apps you trust; disconnect it any time from AI assistants in your client area.</p>
        <div class="grid grid-cols-2 gap-3">
            <x-ui.button variant="outline" size="lg" name="decision" value="deny" icon="x">Deny</x-ui.button>
            <x-ui.button variant="primary" size="lg" name="decision" value="allow" icon="check">Allow</x-ui.button>
        </div>
    </form>
</x-auth-shell>
@endsection
