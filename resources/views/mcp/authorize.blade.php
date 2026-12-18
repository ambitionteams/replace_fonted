@extends('layouts.app', ['title' => 'Connect an AI app', 'noindex' => true])

@section('content')
<x-auth-shell title="Connect {{ $client->name }}?" icon="bot" :aside="false">
    <p class="mt-2 text-pretty"><span class="font-semibold text-ink">{{ $client->name }}</span> wants to read your {{ config('ambition.brand') }} account
        (signed in as <span class="break-all font-semibold text-ink">{{ auth()->user()->email }}</span>).</p>
    <ul class="mt-4 space-y-2 text-sm">
        <li class="flex gap-2"><x-lucide name="circle-check" class="mt-0.5 size-4 shrink-0 text-emerald-strong" />See your account, services, domains, DNS records, invoices, orders, tickets and wallet.</li>
        <li class="flex gap-2"><x-lucide name="ban" class="mt-0.5 size-4 shrink-0 text-danger" />It cannot pay, order, change or delete anything, and never sees passwords or EPP codes.</li>
    </ul>
    <p class="mt-4 text-sm">After you allow it, you return to <span class="break-all font-semibold text-ink">{{ $host }}</span>. Only allow apps you trust; you can disconnect it any time from AI assistants in your client area.</p>
    <form method="POST" action="{{ route('mcp.oauth.decide') }}" class="mt-6 grid grid-cols-2 gap-3">
        @csrf
        <x-ui.button variant="outline" size="lg" name="decision" value="deny" icon="x">Deny</x-ui.button>
        <x-ui.button variant="primary" size="lg" name="decision" value="allow" icon="check">Allow</x-ui.button>
    </form>
</x-auth-shell>
@endsection
