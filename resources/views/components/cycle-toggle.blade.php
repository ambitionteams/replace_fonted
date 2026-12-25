@props([
    'cycles',               // ['monthly', 'annually', ...]
    'selected',
    'name' => 'cycle-toggle',
    'savings' => [],        // [cycle => 76] max % off, from PricingService::cycleSavings()
])
<div {{ $attributes->class(['segmented', 'max-sm:flex max-sm:flex-wrap max-sm:justify-center max-sm:rounded-2xl' => count($cycles) > 4]) }} role="radiogroup" aria-label="Billing period">
    @foreach ($cycles as $c)
        <label class="has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-cobalt">
            <input type="radio" name="{{ $name }}" value="{{ $c }}" data-cycle-option @checked($c === $selected)>
            {{ \App\Enums\BillingCycle::from($c)->label() }}
            @if (! empty($savings[$c]))
                <span class="seg-badge" aria-hidden="true">&minus;{{ $savings[$c] }}%</span><span class="sr-only">, save up to {{ $savings[$c] }}%</span>
            @endif
        </label>
    @endforeach
</div>
