{{-- Google reCAPTCHA box (App\Services\Security\Captcha). Prints nothing while it is off; `force` shows it on the settings page for the test.
     The look is the owner's sample (2027-01-02): Google's own checkbox cannot be restyled, so our face lies over it and lets every click,
     tap and key through to the real one. The face comes off by itself when Google does not answer, so its message can be read. --}}
@props(['force' => false])
@php $captcha = app(\App\Services\Security\Captcha::class); @endphp
@if ($force || $captcha->enabled())
    <div {{ $attributes->class([]) }}>
        <div class="captcha-fit" data-captcha-fit>
            <div class="captcha-panel" data-captcha-panel>
                <div class="g-recaptcha" data-sitekey="{{ $captcha->siteKey() }}" data-callback="ahCaptchaDone" data-expired-callback="ahCaptchaExpired" data-error-callback="ahCaptchaError"></div>
                <div class="captcha-face" aria-hidden="true">
                    <span class="captcha-check"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5" /></svg></span>
                    <span class="captcha-label">I'm not a robot</span>
                    <span class="captcha-brand">
                        <span class="captcha-shield"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linejoin="round"><path d="M12 2.5 4 5.5v6c0 5 3.4 8.4 8 10 4.6-1.6 8-5 8-10v-6z" /><path d="M12 2.5v19c4.6-1.6 8-5 8-10v-6z" fill="currentColor" /></svg></span>
                        <b>reCAPTCHA</b>
                        <span class="captcha-links"><a href="https://policies.google.com/privacy" target="_blank" rel="noopener" tabindex="-1">Privacy</a> – <a href="https://policies.google.com/terms" target="_blank" rel="noopener" tabindex="-1">Terms</a></span>
                    </span>
                </div>
            </div>
        </div>
        <p class="sr-only" role="status" data-captcha-status></p>
        <noscript><p class="text-sm font-medium text-danger">Switch on JavaScript in your browser to use this form.</p></noscript>
        @error('captcha')<p role="alert" class="mt-2 flex items-center gap-1.5 text-sm font-medium text-danger"><x-lucide name="circle-alert" class="size-4" />{{ $message }}</p>@enderror
        <script>
        (function () {
            var fit = document.querySelector('[data-captcha-fit]'), panel = fit.firstElementChild, says = document.querySelector('[data-captcha-status]'), timer;
            var state = function (s, text) { clearInterval(timer); panel.dataset.state = s; if (text !== undefined) says.textContent = text; };
            // Google's box is always 304 x 78: a narrower phone gets the same box a little smaller.
            var size = function () { var k = Math.min(1, fit.parentElement.clientWidth / 306); panel.style.transform = k < 1 ? 'scale(' + k + ')' : ''; fit.style.height = k < 1 ? 80 * k + 'px' : ''; };
            size(); addEventListener('resize', size);
            window.ahCaptchaDone = function () { state('done', 'Captcha solved.'); };
            window.ahCaptchaExpired = function () { state('', 'The captcha has expired. Tick the box again.'); };
            window.ahCaptchaError = function () { state('plain'); };
            new MutationObserver(function (_, seen) {
                var frame = panel.querySelector('iframe'); if (!frame) return;
                seen.disconnect(); frame.addEventListener('load', function () { if (!panel.dataset.state) panel.dataset.ready = ''; });
            }).observe(panel.firstElementChild, { childList: true, subtree: true });
            // A click lands in Google's frame: show that it is checking until Google answers or opens its pictures.
            addEventListener('blur', function () {
                if (!panel.contains(document.activeElement) || !panel.matches(':hover') || panel.dataset.state) return;
                state('busy'); var tries = 0;
                timer = setInterval(function () {
                    var open = Array.prototype.some.call(document.querySelectorAll('iframe[src*="/bframe"]'), function (f) { return getComputedStyle(f).visibility === 'visible' && f.getBoundingClientRect().top > -500; });
                    if (open) state(''); else if (++tries > 30) state('plain');
                }, 400);
            });
        })();
        </script>
        <script src="https://www.google.com/recaptcha/api.js" async defer></script>
    </div>
@endif
