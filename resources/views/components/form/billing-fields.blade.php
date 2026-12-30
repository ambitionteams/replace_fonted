{{--
    Name, contact and billing address, as a GST invoice needs them (BillingDetailsRequest validates).
    Indian addresses choose a GST state, then a city of that state (or type one), and the PIN code must be in that state;
    elsewhere a free-text region. ui.js shows the right one ([data-country]).
--}}
@props(['user' => null])
@php
    $country = old('country', $user?->country ?? 'IN');
    $state = old('state', ($user?->country ?? 'IN') === 'IN' ? $user?->state : null);
    $region = old('region', ($user?->country ?? 'IN') !== 'IN' ? $user?->state : null);
@endphp
<div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
    <x-form.field name="name" label="Full name" :value="$user?->name" autocomplete="name" required />
    <x-form.field name="company" label="Company (optional)" :value="$user?->company" autocomplete="organization" />
    <x-form.field name="phone" label="Mobile number" type="tel" :value="$user?->phone" autocomplete="tel" placeholder="+91 98765 43210" required />

    <div>
        <label for="f-country" class="field-label">Country</label>
        <select id="f-country" name="country" autocomplete="country" data-country class="field" @error('country') aria-invalid="true" @enderror>
            @foreach (config('countries') as $code => $label)
                <option value="{{ $code }}" @selected($country === $code)>{{ $label }}</option>
            @endforeach
        </select>
        @error('country')<p class="field-error">{{ $message }}</p>@enderror
    </div>

    <x-form.field name="address_line1" label="Address" :value="$user?->address_line1" autocomplete="address-line1" placeholder="Building, street" class="sm:col-span-2" required />
    <x-form.field name="address_line2" label="Address line 2 (optional)" :value="$user?->address_line2" autocomplete="address-line2" placeholder="Area, landmark" class="sm:col-span-2" />
    <div data-for-country="IN" @if ($country !== 'IN') hidden @endif>
        <label for="f-state" class="field-label">State <span class="font-normal text-ink-soft">(decides CGST + SGST or IGST)</span></label>
        <select id="f-state" name="state" autocomplete="address-level1" class="field" @error('state') aria-invalid="true" aria-describedby="f-state-error" @enderror @disabled($country !== 'IN')>
            <option value="">Choose your state</option>
            @foreach (config('billing.states') as $code => $label)
                <option value="{{ $code }}" @selected((string) $state === (string) $code)>{{ $label }}</option>
            @endforeach
        </select>
        @error('state')<p id="f-state-error" class="field-error">{{ $message }}</p>@enderror
    </div>
    <div data-for-country="other" @if ($country === 'IN') hidden @endif>
        <x-form.field name="region" label="State / region" :value="$region" autocomplete="address-level1" :disabled="$country === 'IN'" />
        @error('state')<p class="field-error">{{ $message }}</p>@enderror
    </div>
    <div class="grid content-start gap-2" data-city>
        {{-- With JS and an Indian state this list shows first; "not in the list" opens the text box. Without JS: the box only. --}}
        <div data-city-pick hidden>
            <label for="f-city-pick" class="field-label">City</label>
            <select id="f-city-pick" class="field"></select>
        </div>
        <div data-city-type>
            <x-form.field name="city" label="City" :value="$user?->city" autocomplete="address-level2" maxlength="80" required />
        </div>
    </div>
    <x-form.field name="postcode" label="PIN / postal code" :value="$user?->postcode" autocomplete="postal-code" inputmode="text" maxlength="12" data-pin required />

    <div data-for-country="IN" @if ($country !== 'IN') hidden @endif>
        <x-form.field name="gstin" label="GSTIN (optional)" :value="$user?->gstin" placeholder="27ABCDE1234F1Z5" maxlength="15" autocapitalize="characters" class="[&_input]:uppercase"
                      hint="With a GSTIN you get a GST invoice, without one a normal invoice. It must match the state above." :disabled="$country !== 'IN'" />
    </div>
    <script type="application/json" data-india-address>{!! json_encode(\App\Support\IndianAddress::forForm(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
</div>
