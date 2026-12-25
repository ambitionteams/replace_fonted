{{-- Network choice for a USDT payment (config usdt.networks, only the ones with an address in the admin). --}}
@props(['networks' => []])
<fieldset>
    <legend class="text-sm font-semibold text-ink">Network</legend>
    <div class="mt-2 grid grid-cols-1 gap-3 sm:grid-cols-2">
        @foreach ($networks as $network)
            <x-ui.radio variant="card" name="network" :value="$network" :id="'net-'.$network" :label="'USDT '.config('usdt.networks.'.$network.'.name')" :description="config('usdt.networks.'.$network.'.chain').' network'" :checked="old('network', $networks[0]) === $network" />
        @endforeach
    </div>
    @error('network')<p class="field-error">{{ $message }}</p>@enderror
</fieldset>
