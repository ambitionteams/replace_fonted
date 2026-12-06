{{-- Hands the currency config to resources/js/currency.js. Include once, in <head>. --}}
<script>window.AH = Object.assign(window.AH || {}, { pricing: @json(app(\App\Services\Pricing\PricingService::class)->clientConfig()) });</script>
