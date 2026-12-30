{{-- Google reCAPTCHA box (App\Services\Security\Captcha). Prints nothing while it is off; `force` shows it on the settings page for the test. --}}
@props(['force' => false])
@php $captcha = app(\App\Services\Security\Captcha::class); @endphp
@if ($force || $captcha->enabled())
    <div {{ $attributes->class(["[container:captcha/inline-size]"]) }}>
        {{-- A panel shaped like the form fields around Google's box, whose inside is Google's own (owner 2026-12-30). --}}
        <div class="captcha-panel" data-captcha-panel>
            <div class="captcha-box"><div class="g-recaptcha" data-sitekey="{{ $captcha->siteKey() }}"></div></div>
            <span class="captcha-mark" aria-hidden="true"><x-lucide name="shield-check" class="size-5" /></span>
        </div>
        <noscript><p class="text-sm font-medium text-danger">Switch on JavaScript in your browser to use this form.</p></noscript>
        @error('captcha')<p role="alert" class="mt-2 flex items-center gap-1.5 text-sm font-medium text-danger"><x-lucide name="circle-alert" class="size-4" />{{ $message }}</p>@enderror
        {{-- Google's box is 304px wide: narrow phones get the compact one. --}}
        <script>document.querySelectorAll('.g-recaptcha').forEach(function (b) { if (b.closest('[data-captcha-panel]').clientWidth < 300) b.dataset.size = 'compact'; });</script>
        <script src="https://www.google.com/recaptcha/api.js" async defer></script>
    </div>
@endif
