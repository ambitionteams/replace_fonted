{{-- Phase 1/2 client-area shell. Phase 4 fills services, domains, invoices and tickets. --}}
@extends('layouts.app', ['title' => 'Client area', 'noindex' => true])

@section('content')
<section class="bg-cloud px-4 py-16">
    <div class="mx-auto max-w-7xl">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-4xl font-bold">Hello, {{ auth()->user()->name }}</h1>
                <p class="mt-2">Everything you host with us, in one place.</p>
            </div>
            <form method="POST" action="{{ route('logout') }}">@csrf<button class="btn-outline">Log out</button></form>
        </div>
        <div class="mt-10 grid gap-6 md:grid-cols-2">
            @foreach ([
                ['My services', 'Hosting, VPS and AI servers you order appear here.'],
                ['Domains', 'Domains you register or transfer appear here.'],
                ['Invoices', 'GST invoices for every payment appear here.'],
                ['Support tickets', 'Open a ticket by emailing '.config('ambition.contact.support_email').'.'],
            ] as [$h, $p])
                <div class="card p-7">
                    <h2 class="text-xl font-bold">{{ $h }}</h2>
                    <p class="mt-2">{{ $p }}</p>
                </div>
            @endforeach
        </div>
        <a href="{{ route('home') }}#plans" class="btn-primary mt-10">Browse hosting plans</a>
    </div>
</section>
@endsection
