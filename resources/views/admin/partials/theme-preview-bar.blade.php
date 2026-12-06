{{-- Injected after <body> by ApplyTheme while a staff member previews a theme. Lives under admin/, which themes cannot override. --}}
<div role="region" aria-label="Theme preview" class="sticky top-0 z-[60] border-b border-line-sky bg-cobalt-tint">
    <div class="mx-auto flex max-w-7xl flex-wrap items-center gap-x-4 gap-y-2 px-4 py-2 text-sm text-ink">
        <x-lucide name="eye" class="size-4 text-cobalt" />
        <p class="min-w-0 flex-1">
            Previewing <strong>{{ $theme['name'] }}</strong> <span class="text-ink-soft">v{{ $theme['version'] }}</span>.
            Only you see this; visitors get the active theme.
        </p>
        @unless ($active)
            <form method="POST" action="{{ route('admin.themes.activate', $theme['slug']) }}">
                @csrf
                <button class="btn-primary px-3 py-1.5 text-sm">Activate theme</button>
            </form>
        @endunless
        <a href="{{ route('admin.themes') }}" class="btn-outline px-3 py-1.5 text-sm">All themes</a>
        <a href="{{ request()->fullUrlWithQuery(['preview_theme' => 'off']) }}" class="font-semibold text-cobalt hover:underline">Exit preview</a>
    </div>
</div>
