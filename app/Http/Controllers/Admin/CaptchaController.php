<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Security\Captcha;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Settings > Login captcha: Google reCAPTCHA keys, and the switch that needs one solved captcha. */
class CaptchaController extends Controller
{
    public function __construct(private readonly Captcha $captcha) {}

    public function update(Request $request): RedirectResponse
    {
        $key = 'regex:/^[A-Za-z0-9_\-]{20,100}$/';
        $data = $request->validateWithBag('captcha', [
            'captcha_site_key' => array_merge(['required', 'string', $key], app()->isProduction() ? ['not_in:'.Captcha::DEMO_SITE_KEY] : []),
            'captcha_secret' => [$this->captcha->configured() ? 'nullable' : 'required', 'string', $key],
        ], [
            'captcha_site_key.required' => 'Enter the site key from Google.',
            'captcha_secret.required' => 'Enter the secret key from Google.',
            '*.regex' => 'That does not look like a Google reCAPTCHA key. Copy it again without spaces.',
            'captcha_site_key.not_in' => 'This is Google\'s demo key. Create your own keys for this website.',
        ]);
        $this->captcha->saveKeys($data['captcha_site_key'], $data['captcha_secret'] ?? null);
        Audit::log('settings.captcha_keys', null, ['secret_changed' => filled($data['captcha_secret'] ?? null)]);

        return $this->back()->with('status', $this->captcha->enabled() ? 'Saved.' : 'Keys saved. Now tick the captcha below and switch it on.');
    }

    public function toggle(Request $request): RedirectResponse
    {
        $on = $request->boolean('on');
        if ($on && ! $this->captcha->configured()) {
            return $this->back()->with('error', 'Save both keys first.');
        }
        if ($on && $this->captcha->solved($request) !== true) {
            return $this->back()->with('error', 'Google did not accept the captcha, so it stays off. Tick it again; if it keeps failing, check both keys and that this domain is added at Google.');
        }
        $this->captcha->switch($on);
        Audit::log($on ? 'settings.captcha_on' : 'settings.captcha_off');

        return $this->back()->with('status', $on ? 'Captcha is on for both logins, sign-up, forgot password and the contact form.' : 'Captcha is off.');
    }

    private function back(): RedirectResponse
    {
        return redirect()->to(route('admin.settings').'#captcha');
    }
}
