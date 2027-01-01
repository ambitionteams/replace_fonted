{{-- Google reCAPTCHA box (App\Services\Security\Captcha). Prints nothing while it is off; `force` shows it on the settings page for the test. --}}
@props(['force' => false])
@php $captcha = app(\App\Services\Security\Captcha::class); @endphp
@if ($force || $captcha->enabled())
    <div {{ $attributes->class([]) }}>
        {{-- A frame with the corners of the form fields, exactly as wide as Google's own box: no empty space, no extra icon (owner 2027-01-01). --}}
        <div class="captcha-panel" data-captcha-panel>
            <div class="captcha-box"><div class="g-recaptcha" data-sitekey="{{ $captcha->siteKey() }}"></div></div>
        </div>
        <noscript><p class="text-sm font-medium text-danger">Switch on JavaScript in your browser to use this form.</p></noscript>
        @error('captcha')<p role="alert" class="mt-2 flex items-center gap-1.5 text-sm font-medium text-danger"><x-lucide name="circle-alert" class="size-4" />{{ $message }}</p>@enderror
        {{-- Google's box is 304px wide: narrow phones get the compact one. --}}
        <script>document.querySelectorAll('.g-recaptcha').forEach(function (b) { if (b.closest('[data-captcha-panel]').parentElement.clientWidth < 298) b.dataset.size = 'compact'; });</script>
        <script src="https://www.google.com/recaptcha/api.js" async defer></script>
    </div>
@endif
