@extends('layouts.client', ['title' => 'AI assistants (MCP)'])

@php $brand = config('ambition.brand'); $slug = \Illuminate\Support\Str::slug($brand); @endphp

@section('client')
<x-ui.page-header icon="bot" tone="violet" title="AI assistants (MCP)" description="Connect Claude, ChatGPT, Cursor and other AI apps to your account, so you can check and manage your services, domains, invoices and tickets in plain words." />

@unless ($enabled)
    <x-ui.alert variant="warning" icon="pause" title="AI assistant access is switched off for now" class="mb-6">
        Our team has paused it. Your connections are kept and work again as soon as it is back on.
    </x-ui.alert>
@endunless

@if ($newToken)
    <x-ui.alert variant="success" icon="key-round" title="Your new token (shown only once)" class="mb-6">
        <p>Copy it now and paste it into your AI app. We keep only a fingerprint of it, so it cannot be shown again.</p>
        <div class="mt-3 rounded-lg border border-line-sky bg-paper px-3 py-2"><x-copy :value="$newToken" label="Copy token" /></div>
    </x-ui.alert>
@endif

<div class="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)]">
    <div class="grid min-w-0 gap-6">
        <x-ui.card as="section" aria-labelledby="h-connect">
            <x-ui.card.header>
                <x-ui.card.title id="h-connect">Connect an AI app</x-ui.card.title>
                <x-ui.card.description>Your server address for every app:</x-ui.card.description>
            </x-ui.card.header>
            <x-ui.card.content class="space-y-5 text-sm">
                <div class="rounded-lg border border-line-sky bg-ice px-3 py-2"><x-copy :value="$endpoint" label="Copy address" /></div>
                <div>
                    <h3 class="font-semibold text-ink">Claude and ChatGPT (sign in, no token)</h3>
                    <ol class="mt-2 list-decimal space-y-1 pl-5">
                        <li>Claude: Settings &gt; Connectors &gt; Add custom connector. ChatGPT: turn on Developer mode, then add a custom app / connector.</li>
                        <li>Paste the address above and save.</li>
                        <li>Press Connect. Our sign-in page opens: log in, tick <span class="font-semibold text-ink">Make payments</span> or <span class="font-semibold text-ink">Change account details</span> only if you want them, and press Allow.</li>
                    </ol>
                </div>
                <div>
                    <h3 class="font-semibold text-ink">Claude Code, Cursor and other apps (token)</h3>
                    <p class="mt-1">Create a personal token below, then add the server with the header <code class="font-mono text-ink">Authorization: Bearer YOUR_TOKEN</code>. For example:</p>
                    <pre class="mt-2 overflow-x-auto rounded-lg border border-line-sky bg-ice p-3 font-mono text-xs text-ink">claude mcp add --transport http {{ $slug }} {{ $endpoint }} --header "Authorization: Bearer YOUR_TOKEN"</pre>
                </div>
                <x-ui.alert variant="info" icon="shield-check" title="What an AI app can do">
                    It reads your account, services, domains (with DNS records), invoices, orders, tickets and wallet, and checks if a domain name is free.
                    @if ($actions) When you ask, it changes nameservers, adds or edits DNS records, creates renewal invoices, opens or answers tickets and starts, stops or reboots your VPS. Payments and billing details only if you ticked them. @endif
                    <span class="mt-2 block font-semibold text-ink">Never allowed: {{ implode(', ', array_keys($never)) }}.</span>
                </x-ui.alert>
            </x-ui.card.content>
        </x-ui.card>

        <x-ui.card as="section" :padding="false" aria-labelledby="h-connections">
            <x-ui.card.header border>
                <x-ui.card.title id="h-connections">Connected apps and tokens</x-ui.card.title>
                <x-ui.card.description>Disconnect anything you do not recognise. It stops working at once.</x-ui.card.description>
            </x-ui.card.header>
            <x-ui.table flush label="Connections" :empty="$connections->isEmpty()" empty-title="Nothing connected yet" empty-icon="bot">
                <x-slot:head><th scope="col">Name</th><th scope="col">Type</th><th scope="col">Also allowed</th><th scope="col">Last used</th><th scope="col">Expires</th><th scope="col"><span class="sr-only">Actions</span></th></x-slot:head>
                @foreach ($connections as $c)
                    <tr>
                        <td class="font-medium text-ink">{{ $c->name }}</td>
                        <td>{{ $c->mcp_client_id ? 'Signed-in app' : 'Personal token' }}</td>
                        <td>{{ collect(\App\Support\Mcp::cleanScopes($c->scopes))->map(fn ($s) => $scopes[$s][0])->implode(', ') ?: 'Nothing extra' }}</td>
                        <td class="whitespace-nowrap">{{ $c->last_used_at?->diffForHumans() ?? 'Never' }}</td>
                        <td class="whitespace-nowrap">{{ $c->mcp_client_id ? 'Renews while in use' : ($c->expires_at?->format('j M Y') ?? 'Never') }}</td>
                        <td class="num">
                            <form method="POST" action="{{ route('dashboard.mcp.destroy', $c) }}">@csrf @method('DELETE')
                                <x-ui.button size="sm" variant="destructive-outline" icon="unplug">Disconnect</x-ui.button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
        </x-ui.card>
    </div>

    <x-ui.card as="section" aria-labelledby="h-token" class="h-fit">
        <x-ui.card.header>
            <x-ui.card.title id="h-token">Create a personal token</x-ui.card.title>
            <x-ui.card.description>For apps that ask for a token instead of a sign-in. Treat it like a password.</x-ui.card.description>
        </x-ui.card.header>
        <x-ui.card.content>
            @if ($enabled)
                <form method="POST" action="{{ route('dashboard.mcp.store') }}" class="grid gap-4" novalidate>
                    @csrf
                    <x-ui.field name="name" label="Name" placeholder="Claude Code on my laptop" maxlength="60" required />
                    <x-ui.field name="expires" label="Expires after" type="select" :options="$expiry" value="90" />
                    @if ($actions)
                        <fieldset class="grid gap-3 rounded-lg border border-line-sky bg-cloud/60 p-3">
                            <legend class="px-1 text-sm font-semibold text-ink">Also allow (optional)</legend>
                            @foreach ($scopes as $key => [$label, $text])
                                <x-ui.checkbox name="scopes[]" :value="$key" :id="'token-scope-'.$key" :label="$label" :description="$text" />
                            @endforeach
                        </fieldset>
                    @endif
                    <x-ui.button variant="primary" icon="key-round">Create token</x-ui.button>
                </form>
            @else
                <p class="text-sm">Tokens can be created again when AI assistant access is back on.</p>
            @endif
            <p class="mt-4 text-sm"><a href="{{ route('mcp.page') }}" class="font-medium text-cobalt hover:underline">Step-by-step guides for ChatGPT, Claude, Cursor and more</a></p>
        </x-ui.card.content>
    </x-ui.card>
</div>
@endsection
