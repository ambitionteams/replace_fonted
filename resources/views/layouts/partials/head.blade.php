{{-- <head> contents shared by the site, client and admin layouts: SEO meta, Organization JSON-LD, pricing boot, theme assets. --}}
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @php
        // "Page | Brand", unless the page title already names the brand or the suffix would push it past 60 characters.
        $seoBrand = config('ambition.brand');
        $seoTitle = ! isset($title) ? $seoBrand
            : (str_contains($title, $seoBrand) || mb_strlen($title) + mb_strlen($seoBrand) + 3 > 60 ? $title : $title.' | '.$seoBrand);
        $seoDescription = $description ?? config('ambition.seo.description');
        $seoImage = asset($ogImage ?? config('ambition.seo.og_image'));
        $canonical = $canonical ?? url()->current();
    @endphp
    <title>{{ $seoTitle }}</title>
    <meta name="description" content="{{ $seoDescription }}">
    @if (! empty($keywords))<meta name="keywords" content="{{ $keywords }}">@endif
    <link rel="canonical" href="{{ $canonical }}">
    @if (! empty($noindex))<meta name="robots" content="noindex">@endif
    <meta name="theme-color" content="#ffffff">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ config('ambition.brand') }}">
    <meta property="og:locale" content="en_IN">
    <meta property="og:title" content="{{ $seoTitle }}">
    <meta property="og:description" content="{{ $seoDescription }}">
    <meta property="og:url" content="{{ $canonical }}">
    <meta property="og:image" content="{{ $seoImage }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $seoTitle }}">
    <meta name="twitter:description" content="{{ $seoDescription }}">
    <meta name="twitter:image" content="{{ $seoImage }}">
    @if (config('ambition.seo.twitter'))<meta name="twitter:site" content="{{ config('ambition.seo.twitter') }}">@endif
    <script type="application/ld+json">{!! \App\Support\JsonLd::encode(array_filter([
        '@type' => 'Organization',
        'name' => config('ambition.brand'),
        'legalName' => config('ambition.legal_name'),
        'url' => route('home'),
        'logo' => config('ambition.logo_url') ?: asset('images/logo.png'),
        'email' => config('ambition.contact.support_email'),
        'telephone' => config('ambition.contact.phone') ?: null,
        'taxID' => config('ambition.gstin') ?: null,
        'address' => ['@type' => 'PostalAddress', 'addressCountry' => 'IN', 'streetAddress' => config('ambition.address')],
        'contactPoint' => [
            ['@type' => 'ContactPoint', 'contactType' => 'sales', 'email' => config('ambition.contact.sales_email'), 'areaServed' => 'IN', 'availableLanguage' => ['en', 'hi']],
            ['@type' => 'ContactPoint', 'contactType' => 'technical support', 'email' => config('ambition.contact.support_email'), 'areaServed' => 'IN', 'availableLanguage' => ['en', 'hi'], 'hoursAvailable' => 'Mo-Su 00:00-23:59'],
        ],
        'sameAs' => config('ambition.seo.same_as') ?: null,
    ])) !!}</script>
    @stack('schema')
    {{-- Preload the two fonts every page paints first (hashed build files, cached for a year). --}}
    @foreach (['node_modules/@fontsource/hanken-grotesk/files/hanken-grotesk-latin-400-normal.woff2', 'node_modules/@fontsource/familjen-grotesk/files/familjen-grotesk-latin-700-normal.woff2'] as $font)
        @php try { $fontUrl = \Illuminate\Support\Facades\Vite::asset($font); } catch (\Throwable) { $fontUrl = null; } @endphp
        @if ($fontUrl)<link rel="preload" href="{{ $fontUrl }}" as="font" type="font/woff2" crossorigin>@endif
    @endforeach
    <x-pricing-boot />
    @vite(app(\App\Services\Brand\ThemeManager::class)->assets())
    @foreach (app(\App\Services\Brand\ThemeManager::class)->stylesheets() as $themeCss)
        <link rel="stylesheet" href="{{ $themeCss }}">
    @endforeach
    @stack('head')
