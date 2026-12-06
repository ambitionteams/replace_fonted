@props([
    'cycles',               // ['monthly', 'annually', ...]
    'selected',
    'name' => 'cycle-toggle',
    'onDark' => false,
    'savings' => [],        // [cycle => 76] max % off, from PricingService::cycleSavings()
])
<div {{ $attributes->class(['segmented', 'segmented-on-dark' => $onDark]) }} role="radiogroup" aria-label="Billing period">
    @foreach ($cycles as $c)
        <label>
            <input type="radio" name="{{ $name }}" value="{{ $c }}" data-cycle-option @checked($c === $selected)>
            {{ \App\Enums\BillingCycle::from($c)->label() }}
            @if (! empty($savings[$c]))
                <span class="seg-badge" aria-hidden="true">&minus;{{ $savings[$c] }}%</span><span class="sr-only">, save up to {{ $savings[$c] }}%</span>
            @endif
        </label>
    @endforeach
</div>
