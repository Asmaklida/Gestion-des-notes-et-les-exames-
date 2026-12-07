<?php

namespace App\Http\Requests;

use App\Models\Enseignant;

class EnseignantRequest extends ApiFormRequest
{
    public function rules(): array
    {
        $regles = [
            'specialite' => ['nullable', 'string', 'max:150'],
            'telephone' => ['nullable', 'string', 'max:30'],
            'password' => $this->regleMotDePasse(),
        ];

        if ($this->estCreation()) {
            $regles = array_merge($regles, [
                'nom' => ['required', 'string', 'max:100'],
                'prenom' => ['required', 'string', 'max:100'],
                'email' => ['required', 'email', 'max:255', $this->uniqueOuIgnore('users', 'email')],
            ]);
        } else {
            $enseignant = $this->enseignantCourant();

            $regles = array_merge($regles, [
                'nom' => ['sometimes', 'required', 'string', 'max:100'],
                'prenom' => ['sometimes', 'required', 'string', 'max:100'],
                'email' => ['sometimes', 'required', 'email', 'max:255', $this->uniqueOuIgnore('users', 'email', $enseignant?->user_id ?? 0)],
            ]);
        }

        return $regles;
    }

    private function enseignantCourant(): ?Enseignant
    {
        $valeur = $this->route('enseignant');

        return $valeur instanceof Enseignant ? $valeur : Enseignant::find($valeur);
    }
}
