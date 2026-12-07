<?php

namespace App\Http\Requests;

class JuryRequest extends ApiFormRequest
{
    public function rules(): array
    {
        $regles = [
            'nom' => ['required', 'string', 'max:100'],
            'prenom' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', $this->uniqueOuIgnore('users', 'email')],
            'password' => $this->regleMotDePasse(),
        ];

        if (! $this->estCreation()) {
            $regles['nom'] = ['sometimes', 'required', 'string', 'max:100'];
            $regles['prenom'] = ['sometimes', 'required', 'string', 'max:100'];
            $regles['email'] = ['sometimes', 'required', 'email', 'max:255', $this->uniqueOuIgnore('users', 'email')];
        }

        return $regles;
    }
}
