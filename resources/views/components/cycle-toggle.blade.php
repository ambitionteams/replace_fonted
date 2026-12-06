@props([
    'cycles',               // ['monthly', 'annually', ...]
    'selected',
    'name' => 'cycle-toggle',
    'onDark' => false,
])
<div {{ $attributes->class(['segmented', 'segmented-on-dark' => $onDark]) }} role="radiogroup" aria-label="Billing period">
    @foreach ($cycles as $c)
        <label>
            <input type="radio" name="{{ $name }}" value="{{ $c }}" data-cycle-option @checked($c === $selected)>
            {{ \App\Enums\BillingCycle::from($c)->label() }}
        </label>
    @endforeach
</div>
