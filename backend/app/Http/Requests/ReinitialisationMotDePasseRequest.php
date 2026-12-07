<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rules\Password;

class ReinitialisationMotDePasseRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            // Même exigence qu'à la création d'un compte.
            'password' => ['required', 'string', 'confirmed', Password::min(8)->letters()->numbers()],
        ];
    }
}
