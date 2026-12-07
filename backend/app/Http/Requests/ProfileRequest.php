<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rules\Password;

class ProfileRequest extends ApiFormRequest
{
    public function rules(): array
    {
        $userId = $this->user()?->id;

        return [
            'nom' => ['sometimes', 'required', 'string', 'max:100'],
            'prenom' => ['sometimes', 'required', 'string', 'max:100'],
            'email' => ['sometimes', 'required', 'email', 'max:255', 'unique:users,email,'.$userId.',id'],
            // Même exigence que pour les comptes créés par l'administrateur.
            'password' => ['nullable', 'string', 'confirmed', Password::min(8)->letters()->numbers()],
            'telephone' => ['nullable', 'string', 'max:30'],
        ];
    }
}
