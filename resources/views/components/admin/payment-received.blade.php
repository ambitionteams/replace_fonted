{{-- Payment a client made outside the website (WhatsApp, UPI, bank): method, transaction ID and what was received (owner 2027-01-01).
     client: for the GST invoice, the client's GSTIN is shown, or asked for when the account has none (OrderManager::addGstin()).
     price / full: the two amounts when they are known. tax: false hides the choice (client abroad, or no GST on the invoice). --}}
@props(['id' => 'pay', 'client' => null, 'price' => null, 'full' => null, 'currency' => 'INR', 'tax' => true, 'required' => false])
<div {{ $attributes->class('grid grid-cols-1 gap-4 sm:grid-cols-2') }}>
    <div>
        <label for="{{ $id }}-method" class="field-label">How was it paid?</label>
        <select id="{{ $id }}-method" name="method" class="field h-9.5 py-1.5 text-sm">@foreach (\App\Models\Payment::RECEIVED_BY as $v => $l)<option value="{{ $v }}" @selected(old('method', 'whatsapp') === $v)>{{ $l }}</option>@endforeach</select>
    </div>
    <x-form.field name="reference" :id="$id.'-reference'" label="Transaction ID" :required="$required" maxlength="80" autocomplete="off" hint="UTR or UPI reference from the screenshot" />
    @if ($tax)
        <fieldset class="sm:col-span-2">
            <legend class="field-label">Amount received</legend>
            <div class="mt-1 grid gap-2 sm:grid-cols-2">
                @foreach (['price' => ['Price only', 'Normal invoice without GST', $price], 'gst' => ['Price + 18% GST', 'GST invoice when the client has a GSTIN', $full]] as $value => [$label, $hint, $amount])
                    <label class="flex items-start gap-3 rounded-lg border border-line-sky p-3 text-sm transition-colors hover:bg-ice has-checked:border-cobalt has-checked:bg-cobalt-tint/40"><input type="radio" name="received" value="{{ $value }}" class="ui-radio mt-0.5" @checked(old('received') === $value) @required($required)>
                        <span><span class="font-semibold text-ink">{{ $label }}@if ($amount !== null): <x-money :amount="$amount" :currency="$currency" />@endif</span><span class="block">{{ $hint }}</span></span></label>
                @endforeach
            </div>
            @error('received')<p class="field-error">{{ $message }}</p>@enderror
            @if ($client)
                <div class="mt-3 hidden [fieldset:has([name=received][value=gst]:checked)_&]:block">
                    @if (filled($client->gstin))
                        <p class="text-sm">GST invoice for GSTIN <span class="font-mono font-semibold text-ink">{{ $client->gstin }}</span></p>
                    @else
                        <x-form.field name="gstin" :id="$id.'-gstin'" label="Client's GSTIN (for a GST invoice)" maxlength="20" autocomplete="off" hint="Saved on the client's account. Empty = normal invoice in the brand's name." />
                    @endif
                </div>
            @endif
        </fieldset>
    @endif
</div>
