<?php

namespace App\Http\Requests;

use App\Rules\Gstin;
use App\Rules\PhoneNumber;
use App\Support\PasswordRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Short sign-up: account type (personal / business), name, email, phone with country code, password.
 * Business accounts add the company name and, optionally, a GSTIN (India) or VAT / tax ID (elsewhere).
 * The billing address is asked once, at checkout (CheckoutController), where it decides GST.
 */
class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => strtolower(trim((string) $this->input('email'))),
            'phone_country' => strtoupper((string) $this->input('phone_country', 'IN')),
            'tax_id' => strtoupper(str_replace(' ', '', (string) $this->input('tax_id'))) ?: null,
        ]);
    }

    public function rules(): array
    {
        $business = $this->input('account_type') === 'business';
        $india = $this->input('phone_country') === 'IN';

        return [
            'account_type' => ['required', Rule::in(['personal', 'business'])],
            'name' => ['required', 'string', 'max:120'],
            'company' => $business ? ['required', 'string', 'max:120'] : ['nullable', 'string', 'max:120'],
            'tax_id' => $business && $india ? ['nullable', new Gstin] : ['nullable', 'string', 'max:40', 'regex:/^[A-Z0-9\/.-]{4,40}$/'],
            'email' => ['required', 'string', 'email', 'max:190', 'unique:users,email'],
            'phone_country' => ['required', Rule::in([...array_keys(config('dial_codes')), 'OTHER'])],
            'phone' => $this->input('phone_country') === 'OTHER'
                ? ['required', 'string', 'regex:/^\+[1-9][0-9 ()-]{6,19}$/']
                : ($india ? ['required', 'string', new PhoneNumber(true)] : ['required', 'string', 'regex:/^[0-9][0-9 ()-]{5,17}$/']),
            'password' => ['required', 'confirmed', PasswordRules::account()],
        ];
    }

    public function messages(): array
    {
        return [
            'email.unique' => 'An account with this email already exists. Log in or reset your password.',
            'company.required' => 'Enter your company name for a business account.',
            'tax_id.regex' => 'Enter a valid VAT / tax ID, letters and numbers only.',
            'phone.regex' => $this->input('phone_country') === 'OTHER'
                ? 'Enter the number with its country code, for example +44 20 7946 0000.'
                : 'Enter a valid phone number, for example 98765 43210.',
        ];
    }

    public function attributes(): array
    {
        return ['tax_id' => 'GSTIN / tax ID', 'phone_country' => 'country code'];
    }

    /** @return array<string, mixed> the account fields to save on the new user */
    public function account(): array
    {
        $data = $this->validated();
        $country = $data['phone_country'] === 'OTHER' ? null : $data['phone_country'];
        $phone = $country ? config('dial_codes')[$country].' '.trim($data['phone']) : trim($data['phone']);
        $business = $data['account_type'] === 'business';
        $taxId = $business ? ($data['tax_id'] ?? null) : null;

        return [
            'account_type' => $data['account_type'],
            'name' => trim($data['name']),
            'company' => $business ? trim($data['company']) : null,
            'gstin' => $country === 'IN' ? $taxId : null,
            'tax_id' => $country === 'IN' ? null : $taxId,
            'email' => $data['email'],
            'phone' => $phone,
            'country' => $country,
            'password' => $data['password'],
        ];
    }
}
