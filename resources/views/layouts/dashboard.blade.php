{{--
    Client-area shell: side navigation + page. Child views: @extends('layouts.dashboard', ['title' => '…'])
    and @section('dashboard'). Private pages: noindex, and the routes sit behind the auth middleware.
--}}
@extends('layouts.app', ['title' => $title ?? 'Client area', 'noindex' => true])

@php
    $nav = [
        ['dashboard', 'Overview', 'layout-dashboard', 'dashboard'],
        ['dashboard.services', 'Services', 'server', 'dashboard.services*'],
        ['dashboard.domains', 'Domains', 'globe', 'dashboard.domains*'],
        ['dashboard.invoices', 'Invoices', 'receipt-indian-rupee', 'dashboard.invoices*'],
        ['dashboard.tickets', 'Support tickets', 'life-buoy', 'dashboard.tickets*'],
        ['dashboard.account', 'Account', 'user-round', 'dashboard.account*'],
        ['dashboard.security', 'Security', 'shield-check', 'dashboard.security*'],
    ];
@endphp

@section('content')
<div class="border-t border-line-sky bg-cloud print:border-0 print:bg-paper">
    <div class="mx-auto grid max-w-7xl grid-cols-1 gap-6 px-4 py-8 sm:py-10 lg:grid-cols-[14rem_minmax(0,1fr)] lg:gap-10 print:block print:max-w-none print:p-0">
        <nav aria-label="Client area" class="min-w-0 print:hidden lg:sticky lg:top-24 lg:self-start">
            <p class="hidden px-3 text-sm text-ink-soft lg:block">Signed in as</p>
            <p class="hidden truncate px-3 font-semibold text-ink lg:block">{{ auth()->user()->name }}</p>
            <ul class="-mx-4 flex gap-1 overflow-x-auto px-4 pb-1 lg:mx-0 lg:mt-4 lg:flex-col lg:px-0">
                @foreach ($nav as [$route, $label, $icon, $pattern])
                    <li><a href="{{ route($route) }}" class="side-link" @if (request()->routeIs($pattern)) aria-current="page" @endif><x-lucide :name="$icon" class="size-4.5" />{{ $label }}</a></li>
                @endforeach
                <li class="lg:mt-2 lg:border-t lg:border-line-sky lg:pt-3">
                    <form method="POST" action="{{ route('logout') }}">@csrf<button class="side-link w-full"><x-lucide name="log-out" class="size-4.5" />Log out</button></form>
                </li>
            </ul>
        </nav>

        <div class="min-w-0">
            <x-flash class="mb-6 print:hidden" />
            @yield('dashboard')
        </div>
    </div>
</div>
@endsection
