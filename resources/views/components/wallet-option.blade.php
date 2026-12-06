{{-- "Pay from wallet" radio for checkout and invoice pages. Disabled (with a link to add funds) when the balance is short. --}}
@props(['canPay' => false, 'checked' => false])
@php $user = auth()->user(); @endphp
<label @class([
    'flex items-start gap-3 rounded-[var(--radius-control)] border px-4 py-3',
    'cursor-pointer border-line-strong has-[:checked]:border-cobalt has-[:checked]:bg-cobalt-tint' => $canPay,
    'border-dashed border-line-strong bg-ice' => ! $canPay,
]) {{ $attributes }}>
    <input type="radio" name="gateway" value="wallet" class="mt-1 size-4 accent-cobalt" @checked($canPay && $checked) @disabled(! $canPay)>
    <span>
        <span class="flex items-center gap-2 font-semibold text-ink"><x-lucide name="wallet" class="size-4 text-cobalt" />Wallet</span>
        <span class="block text-sm">Balance <x-money :amount="$user->wallet_balance" :currency="$user->wallet_currency ?? 'INR'" /></span>
        @unless ($canPay)
            <span class="block text-sm">Not enough balance. <a href="{{ route('dashboard.wallet') }}" class="font-semibold text-cobalt hover:underline">Add funds</a></span>
        @endunless
    </span>
</label>
