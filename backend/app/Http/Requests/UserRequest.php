<?php

namespace App\Http\Requests;

class UserRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'nom' => ['required', 'string', 'max:100'],
            'prenom' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', $this->uniqueOuIgnore('users', 'email')],
            'role' => ['required', 'in:administrateur,enseignant,jury,etudiant'],
            'is_active' => ['sometimes', 'boolean'],
            'password' => $this->regleMotDePasse(),
        ];
    }
}
