{{-- Shown while staff are signed in as this client from the admin ("Log in as client", App\Support\Impersonation). --}}
@if ($impersonator = \App\Support\Impersonation::current())
    <div class="sticky top-0 z-[55] border-b border-amber bg-amber-tint px-4 py-2 text-sm text-amber-strong" role="status">
        <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-2">
            <p class="flex items-center gap-2 font-medium"><x-lucide name="user-cog" class="size-4 shrink-0" />
                {{ $impersonator['name'] }}, you are signed in as {{ auth()->user()->name }}. Passwords, two-step, AI access and transfers are locked.</p>
            <form method="POST" action="{{ route('impersonation.stop') }}">
                @csrf
                <button type="submit" class="inline-flex h-8 items-center gap-1.5 rounded-lg border border-amber-strong bg-paper px-3 text-xs font-semibold text-amber-strong hover:bg-amber-tint focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-ring/30"><x-lucide name="arrow-left" class="size-3.5" />Back to admin</button>
            </form>
        </div>
    </div>
@endif
