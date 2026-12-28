{{-- Settings > Login captcha (Google reCAPTCHA v2). The secret key is write-only. --}}
@php $cap = app(\App\Services\Security\Captcha::class); @endphp
<section id="captcha" class="scroll-mt-24" aria-labelledby="h-captcha">
    <x-ui.card :padding="false">
        <x-ui.card.header border>
            <x-ui.card.title id="h-captcha" class="flex flex-wrap items-center gap-2">Login captcha
                @if ($cap->enabled())<span class="pill-good"><span class="pill-dot"></span>On</span>@else<span class="pill-muted"><span class="pill-dot"></span>Off</span>@endif
            </x-ui.card.title>
            <x-ui.card.description>Google's "I'm not a robot" box on the client login, the staff login, sign-up, forgot password and the contact form. Create the keys at google.com/recaptcha/admin: type "Challenge (v2)", "I'm not a robot" checkbox, and add this domain ({{ request()->getHost() }}).</x-ui.card.description>
        </x-ui.card.header>
        @if ($errors->captcha->any())
            <div class="px-6 pt-6"><x-ui.alert variant="destructive" icon="circle-alert" title="Please check the keys">{{ $errors->captcha->first() }}</x-ui.alert></div>
        @endif
        <form method="POST" action="{{ route('admin.settings.captcha') }}" novalidate>
            @csrf @method('PUT')
            <div class="grid gap-5 p-6 md:grid-cols-2">
                <x-form.field name="captcha_site_key" id="captcha-site" bag="captcha" label="Site key" :value="old('captcha_site_key', $cap->siteKey())" spellcheck="false" autocomplete="off" />
                <x-form.field name="captcha_secret" id="captcha-secret" type="password" bag="captcha" label="Secret key" autocomplete="new-password" spellcheck="false"
                              :placeholder="$cap->configured() ? 'Saved. Leave blank to keep it' : ''" hint="Stored encrypted and never shown again." />
            </div>
            <x-ui.card.footer><x-ui.button variant="primary" icon="check">Save keys</x-ui.button></x-ui.card.footer>
        </form>
        @if ($cap->configured())
            <form method="POST" action="{{ route('admin.settings.captcha.toggle') }}" class="grid justify-items-start gap-4 border-t border-line-sky p-6">
                @csrf
                @if ($cap->enabled())
                    <x-ui.button variant="outline" name="on" value="0">Switch captcha off</x-ui.button>
                @else
                    <p class="text-sm">Tick the box once to prove that both keys work, then switch it on.</p>
                    <x-captcha force />
                    <x-ui.button variant="primary" icon="shield-check" name="on" value="1">Switch captcha on</x-ui.button>
                @endif
            </form>
        @endif
    </x-ui.card>
</section>
