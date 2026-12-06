<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class AccountRequest extends BillingDetailsRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'email' => ['required', 'string', 'email', 'max:190', Rule::unique('users', 'email')->ignore($this->user()->id)],
        ];
    }
}
