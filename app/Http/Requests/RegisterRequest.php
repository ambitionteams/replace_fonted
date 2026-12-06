<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rules\Password;

class RegisterRequest extends BillingDetailsRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'email' => ['required', 'string', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
            'terms' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return parent::messages() + [
            'email.unique' => 'An account with this email already exists. Log in or reset your password.',
            'terms.accepted' => 'Please accept the terms of service to continue.',
        ];
    }
}
