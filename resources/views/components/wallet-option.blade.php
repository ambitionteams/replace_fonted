{{-- "Pay from wallet" radio tile for checkout and invoice pages (same look as x-ui.radio variant="card"). Disabled (with a link to add funds) when the balance is short. --}}
@props(['canPay' => false, 'checked' => false, 'price' => null, 'currency' => 'INR', 'noTax' => false])
@php $user = auth()->user(); @endphp
<label {{ $attributes->class([
    'flex items-start gap-3 rounded-xl border p-4',
    'cursor-pointer border-line-strong bg-paper shadow-xs transition-colors hover:border-cobalt/50 has-checked:border-cobalt has-checked:bg-cobalt-tint/50 has-checked:ring-1 has-checked:ring-cobalt has-focus-visible:ring-[3px] has-focus-visible:ring-ring/25' => $canPay,
    'cursor-not-allowed border-dashed border-line-strong bg-ice' => ! $canPay,
]) }}>
    <input type="radio" name="gateway" value="wallet" class="ui-radio mt-0.5" @checked($canPay && $checked) @disabled(! $canPay)>
    <span class="grid gap-1">
        <span class="flex items-center gap-2 text-sm font-semibold leading-snug text-ink"><x-lucide name="wallet" class="size-4 text-cobalt" />Wallet</span>
        <span class="text-sm text-ink-soft">Balance <x-money :amount="$user->wallet_balance" :currency="$user->wallet_currency ?? 'INR'" class="font-semibold text-ink" /></span>
        @if ($price !== null && $noTax)
            <span class="text-sm font-medium text-emerald-strong">Pay <x-money :amount="$price" :currency="$currency" />, no GST added on top</span>
        @endif
        @unless ($canPay)
            <span class="text-sm text-ink-soft">Not enough balance. <a href="{{ route('dashboard.wallet') }}" class="font-semibold text-cobalt hover:underline">Add funds</a></span>
        @endunless
    </span>
</label>
