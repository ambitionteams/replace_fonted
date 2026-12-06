{{--
    Admin control center shell. Child views: @extends('layouts.admin', ['title' => '…']) and @section('admin').
    Items show only for roles that can open them (EnsureStaff guards the routes as well).
--}}
@extends('layouts.app', ['title' => ($title ?? 'Admin').' · Admin', 'noindex' => true])

@php
    $staff = auth()->user();
    $nav = [
        ['admin.dashboard', 'Overview', 'layout-dashboard', 'admin.dashboard', []],
        ['admin.clients', 'Clients', 'users', 'admin.clients*', ['support', 'billing']],
        ['admin.services', 'Services', 'server', 'admin.services*', ['billing']],
        ['admin.domains', 'Domains', 'globe', 'admin.domains*', ['billing']],
        ['admin.invoices', 'Invoices', 'receipt-indian-rupee', 'admin.invoices*', ['billing']],
        ['admin.wallet', 'Wallet', 'wallet', 'admin.wallet*', ['billing']],
        ['admin.coupons', 'Coupons', 'ticket-percent', 'admin.coupons*', ['billing']],
        ['admin.tickets', 'Tickets', 'life-buoy', 'admin.tickets*', ['support']],
        ['admin.pricing', 'Pricing & TLDs', 'tags', 'admin.pricing*', ['admin']],
        ['admin.servers', 'Servers', 'hard-drive', 'admin.servers*', ['admin']],
        ['admin.registrars', 'Registrars', 'globe-lock', 'admin.registrars*', ['admin']],
        ['admin.vps-nodes', 'VPS nodes', 'cpu', 'admin.vps-nodes*', ['admin']],
        ['admin.themes', 'Themes', 'layout-template', 'admin.themes*', ['admin']],
        ['admin.settings', 'Brand', 'palette', 'admin.settings*', ['admin']],
        ['admin.migrate', 'WHMCS import', 'database', 'admin.migrate*', ['admin']],
        ['admin.audit', 'Audit log', 'scroll-text', 'admin.audit*', ['admin']],
    ];
@endphp

@section('content')
<div class="border-t border-line-sky bg-cloud">
    <div class="mx-auto grid max-w-[90rem] grid-cols-1 gap-6 px-4 py-8 sm:py-10 lg:grid-cols-[14rem_minmax(0,1fr)] lg:gap-10">
        <nav aria-label="Admin" class="min-w-0 lg:sticky lg:top-24 lg:self-start">
            <p class="hidden px-3 text-sm text-ink-soft lg:block">{{ \App\Models\User::ROLES[$staff->role] ?? 'Staff' }}</p>
            <p class="hidden truncate px-3 font-semibold text-ink lg:block">{{ $staff->name }}</p>
            <ul class="-mx-4 flex gap-1 overflow-x-auto px-4 pb-1 lg:mx-0 lg:mt-4 lg:flex-col lg:px-0">
                @foreach ($nav as [$route, $label, $icon, $pattern, $roles])
                    @if (\Illuminate\Support\Facades\Route::has($route) && (! $roles || $staff->hasRole(...$roles)))
                        <li><a href="{{ route($route) }}" class="side-link" @if (request()->routeIs($pattern)) aria-current="page" @endif><x-lucide :name="$icon" class="size-4.5" />{{ $label }}</a></li>
                    @endif
                @endforeach
                <li class="lg:mt-2 lg:border-t lg:border-line-sky lg:pt-3"><a href="{{ route('dashboard') }}" class="side-link"><x-lucide name="arrow-left" class="size-4.5" />Client area</a></li>
            </ul>
        </nav>

        <div class="min-w-0">
            <x-flash class="mb-6" />
            @yield('admin')
        </div>
    </div>
</div>
@endsection
