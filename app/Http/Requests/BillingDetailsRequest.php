<?php

namespace App\Http\Requests;

use App\Rules\Gstin;
use App\Rules\PhoneNumber;
use App\Support\IndianAddress;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Name, contact and billing address, as a GST invoice needs them. Used by registration, the account page and
 * checkout. Indian addresses pick a GST state (its code decides CGST+SGST vs IGST) and the PIN code must belong to it;
 * others type a region.
 */
class BillingDetailsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $country = strtoupper((string) $this->input('country', 'IN'));
        $this->merge([
            'country' => $country,
            'state' => $country === 'IN' ? $this->input('state') : trim((string) $this->input('region')),
            'gstin' => $country === 'IN' ? (strtoupper(str_replace(' ', '', (string) $this->input('gstin'))) ?: null) : null,
            'postcode' => $country === 'IN' ? str_replace(' ', '', (string) $this->input('postcode')) : trim((string) $this->input('postcode')),
        ]);
    }

    public function rules(): array
    {
        $india = $this->input('country') === 'IN';

        return [
            'name' => ['required', 'string', 'max:120'],
            'company' => ['nullable', 'string', 'max:120'],
            'phone' => ['required', 'string', new PhoneNumber($india)],
            'gstin' => ['nullable', new Gstin($india ? (string) $this->input('state') : null)],
            'address_line1' => ['required', 'string', 'max:160'], // the size of the column
            'address_line2' => ['nullable', 'string', 'max:160'],
            'city' => ['required', 'string', 'max:80'],
            'state' => $india ? ['required', Rule::in(array_keys(config('billing.states')))] : ['required', 'string', 'max:80'],
            'postcode' => $india ? ['required', 'regex:/^[1-9][0-9]{5}$/', function (string $attribute, mixed $value, \Closure $fail) {
                $state = $this->input('state');
                if (is_string($state) && isset(config('billing.states')[$state]) && preg_match('/^[1-9][0-9]{5}$/', (string) $value) && ($error = IndianAddress::pinError((string) $value, $state))) {
                    $fail($error);
                }
            }] : ['required', 'regex:/^[A-Za-z0-9 -]{2,12}$/'],
            'country' => ['required', Rule::in(array_keys(config('countries')))],
        ];
    }

    public function messages(): array
    {
        return [
            'state.required' => 'Choose your state.',
            'state.in' => 'Choose your state.',
            'postcode.regex' => $this->input('country') === 'IN' ? 'Enter your 6-digit PIN code.' : 'Enter a valid postal code.',
        ];
    }

    public function attributes(): array
    {
        return ['address_line1' => 'address', 'postcode' => 'PIN / postal code', 'gstin' => 'GSTIN'];
    }

    /** @return array<string, mixed> the billing fields to save on the user */
    public function billingDetails(): array
    {
        return $this->safe()->only(['name', 'company', 'phone', 'gstin', 'address_line1', 'address_line2', 'city', 'state', 'postcode', 'country']);
    }
}
