<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\BillingDetailsRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * "Add new client" in the admin (owner 2026-12-16): the billing address a GST invoice needs (BillingDetailsRequest)
 * plus the login email, account type and an optional password. Blank password = the client sets one later with
 * "Forgot password" (a 6-digit code), so staff never need to know or send it.
 */
class StoreClientRequest extends BillingDetailsRequest
{
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['email' => strtolower(trim((string) $this->input('email')))]);
    }

    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'company' => $this->input('account_type') === 'business' ? ['required', 'string', 'max:120'] : ['nullable', 'string', 'max:120'],
        ]) + [
            'account_type' => ['required', Rule::in(['personal', 'business'])],
            'email' => ['required', 'string', 'email', 'max:190', 'unique:users,email'],
            'password' => ['nullable', 'string', Password::min(8)->letters()->numbers()],
            'welcome' => ['boolean'],
            'then' => ['nullable', Rule::in(['order'])],
        ];
    }

    public function messages(): array
    {
        return parent::messages() + [
            'email.unique' => 'An account with this email already exists. Search for it in Clients.',
            'company.required' => 'Enter the company name for a business account.',
        ];
    }
}
